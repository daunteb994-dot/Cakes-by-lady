<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$configFile = __DIR__ . '/stripe_config.php';

if (is_file($configFile)) {
    require_once $configFile;
}

/**
 * Check whether a Stripe secret key is configured.
 */
if (!function_exists('stripe_ready')) {
    function stripe_ready(): bool
    {
        if (!defined('STRIPE_SECRET_KEY')) {
            return false;
        }

        $key = trim((string) STRIPE_SECRET_KEY);

        // Accept standard Stripe secret keys and restricted API keys.
        return preg_match(
            '/^(?:sk|rk)_(?:test|live)_[A-Za-z0-9_]+$/',
            $key
        ) === 1;
    }
}
/**
 * Return the public website URL.
 * SITE_URL in stripe_config.php is preferred.
 */
if (!function_exists('site_url')) {
    function site_url(): string
    {
        if (defined('SITE_URL') && SITE_URL !== '') {
            return rtrim((string) SITE_URL, '/');
        }

        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');

        if (
            $host === ''
            || !preg_match(
                '/^(?:[A-Za-z0-9-]+\.)*[A-Za-z0-9-]+(?::\d{1,5})?$/',
                $host
            )
        ) {
            throw new RuntimeException(
                'Website URL is not configured.'
            );
        }

        $https = !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off';

        return ($https ? 'https://' : 'http://') . $host;
    }
}

/**
 * Send a GET or POST request to the Stripe API.
 */
if (!function_exists('stripe')) {
    function stripe(
        string $method,
        string $path,
        array $params = []
    ): array {
        if (!stripe_ready()) {
            throw new RuntimeException(
                'Stripe is not configured. Check includes/stripe_config.php.'
            );
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException(
                'PHP cURL is not enabled on this hosting account.'
            );
        }

        $method = strtoupper($method);

        if (!in_array($method, ['GET', 'POST'], true)) {
            throw new RuntimeException(
                'Unsupported Stripe request method.'
            );
        }

        $path = ltrim($path, '/');

        if (
            $path === ''
            || str_contains($path, '..')
            || preg_match('/[\r\n]/', $path)
        ) {
            throw new RuntimeException(
                'Invalid Stripe API path.'
            );
        }

        $url = 'https://api.stripe.com/v1/' . $path;

        if ($method === 'GET' && $params !== []) {
            $url .= '?' . http_build_query($params);
        }

        $ch = curl_init($url);

        if ($ch === false) {
            throw new RuntimeException(
                'Could not initialise the Stripe connection.'
            );
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => STRIPE_SECRET_KEY . ':',
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
            ],
        ];

        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($params);
        }

        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException(
                'Could not connect to Stripe: ' . $error
            );
        }

        $response = json_decode($body, true);

        if (!is_array($response)) {
            throw new RuntimeException(
                'Stripe returned an invalid response.'
            );
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $message = $response['error']['message']
                ?? 'Stripe request failed.';

            throw new RuntimeException(
                'Stripe API error (' . $httpCode . '): ' . $message
            );
        }

        return $response;
    }
}

/**
 * Safely shorten text, including on hosting without mbstring.
 */
if (!function_exists('stripe_text_limit')) {
    function stripe_text_limit(string $value, int $limit): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }

        return substr($value, 0, $limit);
    }
}

/**
 * Synchronise an order's payment status with Stripe.
 *
 * Returns: paid, unpaid, expired, nosession, or missing.
 */
if (!function_exists('order_sync')) {
    function order_sync(int $id): string
    {
        if ($id < 1) {
            return 'missing';
        }

        $pdo = db();

        $stmt = $pdo->prepare(
            'SELECT id, status, total_pence, stripe_session
             FROM orders
             WHERE id = ?
             LIMIT 1'
        );

        $stmt->execute([$id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return 'missing';
        }

        if (($order['status'] ?? '') === 'paid') {
            return 'paid';
        }

        if (($order['status'] ?? '') !== 'pending') {
            return 'unpaid';
        }

        $sessionId = trim(
            (string) ($order['stripe_session'] ?? '')
        );

        if ($sessionId === '') {
            return 'nosession';
        }

        if (
            preg_match(
                '/^cs_(test|live)_[A-Za-z0-9]+$/',
                $sessionId
            ) !== 1
        ) {
            throw new RuntimeException(
                'Invalid Stripe Checkout Session ID.'
            );
        }

        $session = stripe(
            'GET',
            'checkout/sessions/' . rawurlencode($sessionId)
        );

        /* Verify that the Stripe session belongs to this order. */
        $referenceMatches =
            (string) ($session['client_reference_id'] ?? '')
            === (string) $id;

        $metadataMatches =
            (string) ($session['metadata']['order_id'] ?? '')
            === (string) $id;

        if (!$referenceMatches || !$metadataMatches) {
            throw new RuntimeException(
                'Stripe session does not match the saved order.'
            );
        }

        $amountMatches =
            isset($session['amount_total'])
            && (int) $session['amount_total']
                === (int) $order['total_pence'];

        $currencyMatches =
            strtolower((string) ($session['currency'] ?? ''))
            === 'gbp';

        /* Only mark the order paid when Stripe confirms payment. */
        if (
            ($session['payment_status'] ?? '') === 'paid'
            && $amountMatches
            && $currencyMatches
        ) {
            $details = $session['customer_details'] ?? [];

            $email = stripe_text_limit(
                (string) ($details['email'] ?? ''),
                160
            );

            $name = stripe_text_limit(
                (string) ($details['name'] ?? ''),
                120
            );

            $phone = stripe_text_limit(
                (string) ($details['phone'] ?? ''),
                40
            );

            $update = $pdo->prepare(
                "UPDATE orders
                 SET status = 'paid',
                     customer_email = ?,
                     customer_name = ?,
                     phone = ?
                 WHERE id = ?
                   AND status = 'pending'"
            );

            $update->execute([
                $email,
                $name,
                $phone,
                $id,
            ]);

            /* Confirm the final status from the database. */
            $check = $pdo->prepare(
                'SELECT status
                 FROM orders
                 WHERE id = ?
                 LIMIT 1'
            );

            $check->execute([$id]);

            $isPaid = $check->fetchColumn() === 'paid';

            /* Finances: invoice number, stock and new-order alert. Never blocks the payment. */
            if ($isPaid && $update->rowCount() === 1 && is_file(__DIR__ . '/finance_lib.php')) {
                try {
                    require_once __DIR__ . '/finance_lib.php';
                    fin_order_paid($id);
                } catch (Throwable $finError) {
                    error_log('Finances hook failed for order ' . $id . ': ' . $finError->getMessage());
                }
            }

            return $isPaid ? 'paid' : 'unpaid';
        }

        /* Only expire an order if Stripe reports the session expired. */
        if (($session['status'] ?? '') === 'expired') {
            $expire = $pdo->prepare(
                "UPDATE orders
                 SET status = 'cancelled'
                 WHERE id = ?
                   AND status = 'pending'"
            );

            $expire->execute([$id]);

            return 'expired';
        }

        return 'unpaid';
    }
}