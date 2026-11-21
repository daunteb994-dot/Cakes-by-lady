<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/cart_lib.php';
require_once __DIR__ . '/includes/stripe.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/**
 * Shorten text safely whether or not mbstring is enabled.
 */
if (!function_exists('checkout_text_limit')) {
    function checkout_text_limit(string $value, int $limit): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }

        return substr($value, 0, $limit);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

check_csrf();

function checkout_fail(string $message): void
{
    flash($message);
    header('Location: cart.php');
    exit;
}

try {
    if (!stripe_ready()) {
        checkout_fail(
            'Online payment is not switched on yet. Please contact us to order.'
        );
    }

    $result = cart_lines(cart_get());
    cart_set($result['cart']);

    if (empty($result['lines'])) {
        checkout_fail('Your basket is empty.');
    }

    $total = (int) $result['total'];

    if ($total < 10) {
        checkout_fail('The minimum online payment is 10p.');
    }

    $lineTotal = 0;

    foreach ($result['lines'] as $line) {
        $quantity = (int) ($line['qty'] ?? 0);
        $unit = (int) ($line['unit'] ?? -1);
        $title = trim((string) ($line['title'] ?? ''));

        if (
            $quantity < 1 ||
            $unit < 0 ||
            $title === '' ||
            $unit > intdiv(PHP_INT_MAX, $quantity)
        ) {
            throw new RuntimeException(
                'The basket contains an invalid item.'
            );
        }

        $lineTotal += $unit * $quantity;
    }

    if ($lineTotal !== $total) {
        throw new RuntimeException(
            'The basket total does not match its item prices.'
        );
    }

    $notes = checkout_text_limit(
        trim((string) ($_POST['notes'] ?? '')),
        500
    );

    $pdo = db();

    // Save the order and its items in one transaction.
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "INSERT INTO orders (notes, total_pence, status)
         VALUES (?, ?, 'pending')"
    );

    $stmt->execute([$notes, $total]);
    $orderId = (int) $pdo->lastInsertId();

    if ($orderId < 1) {
        throw new RuntimeException(
            'Could not create the order.'
        );
    }

    $itemStmt = $pdo->prepare(
        'INSERT INTO order_items
         (order_id, kind, ref_id, title, unit_pence, qty)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $params = [
        'mode' => 'payment',
        'locale' => 'en-GB',
        'client_reference_id' => (string) $orderId,
        'success_url' => site_url()
            . '/checkout-success.php?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => site_url() . '/cart.php',
        'phone_number_collection' => [
            'enabled' => 'true'
        ],
        'metadata' => [
            'order_id' => (string) $orderId
        ],
        'payment_intent_data' => [
            'description' => "Cakes by Lady order CK"
                . str_pad(
                    (string) $orderId,
                    5,
                    '0',
                    STR_PAD_LEFT
                ),
            'metadata' => [
                'order_id' => (string) $orderId
            ]
        ],
        'line_items' => []
    ];

    foreach ($result['lines'] as $i => $line) {
        $itemStmt->execute([
            $orderId,
            $line['kind'],
            $line['ref'],
            $line['title'],
            (int) $line['unit'],
            (int) $line['qty']
        ]);

        $product = [
            'name' => checkout_text_limit(
                (string) $line['title'],
                120
            )
        ];

        $description = trim(
            (string) ($line['desc'] ?? '')
        );

        if ($description !== '') {
            $product['description'] = checkout_text_limit(
                $description,
                250
            );
        }

        $params['line_items'][$i] = [
            'quantity' => (int) $line['qty'],
            'price_data' => [
                'currency' => 'gbp',
                'unit_amount' => (int) $line['unit'],
                'product_data' => $product
            ]
        ];
    }

    $pdo->commit();

    // Create the Stripe Checkout Session.
    $stripeSession = stripe(
        'POST',
        'checkout/sessions',
        $params
    );

    $sessionId = (string) ($stripeSession['id'] ?? '');
    $sessionUrl = (string) ($stripeSession['url'] ?? '');

    if (
        !preg_match(
            '/^cs_(test|live)_[A-Za-z0-9]+$/',
            $sessionId
        ) ||
        !filter_var($sessionUrl, FILTER_VALIDATE_URL) ||
        parse_url($sessionUrl, PHP_URL_HOST)
            !== 'checkout.stripe.com' ||
        parse_url($sessionUrl, PHP_URL_SCHEME) !== 'https'
    ) {
        throw new RuntimeException(
            'Stripe did not return a valid Checkout Session.'
        );
    }

    $saveSession = $pdo->prepare(
        "UPDATE orders
         SET stripe_session = ?
         WHERE id = ?
           AND status = 'pending'"
    );

    $saveSession->execute([$sessionId, $orderId]);

    if ($saveSession->rowCount() !== 1) {
        throw new RuntimeException(
            'Could not save the Stripe session to the order.'
        );
    }

    header('Location: ' . $sessionUrl, true, 303);
    exit;

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Cakes by Lady checkout error: '
        . get_class($e)
        . ': '
        . $e->getMessage()
    );

    checkout_fail(
        'Sorry, we could not start the payment just now. '
        . 'Please try again, or contact us to order.'
    );
}