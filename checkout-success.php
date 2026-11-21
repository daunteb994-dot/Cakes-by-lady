<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/cart_lib.php';
require_once __DIR__ . '/includes/stripe.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$title = "Payment Confirmation | Cakes by Lady";
$desc = "Check the status of your Cakes by Lady order.";

$paymentStatus = 'unverified';
$orderId = 0;

try {
    $sessionId = trim((string)($_GET['session_id'] ?? ''));

    if (
        $sessionId === '' ||
        preg_match('/^cs_(test|live)_[A-Za-z0-9_]+$/', $sessionId) !== 1
    ) {
        throw new RuntimeException('Missing or invalid Stripe session ID.');
    }

    // Find the saved order associated with this Stripe session.
    $stmt = db()->prepare(
        'SELECT id, total_pence, status, stripe_session
         FROM orders
         WHERE stripe_session = ?
         LIMIT 1'
    );

    $stmt->execute([$sessionId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        throw new RuntimeException(
            'No order was found for this Stripe session.'
        );
    }

    $orderId = (int)$order['id'];

    // Ask Stripe for the current session status.
    $stripeSession = stripe(
        'GET',
        'checkout/sessions/' . rawurlencode($sessionId)
    );

    $referenceMatches =
        (string)($stripeSession['client_reference_id'] ?? '') === (string)$orderId;

    $metadataMatches =
        (string)($stripeSession['metadata']['order_id'] ?? '') === (string)$orderId;

    $amountMatches =
        isset($stripeSession['amount_total']) &&
        (int)$stripeSession['amount_total'] === (int)$order['total_pence'];

    $currencyMatches =
        strtolower((string)($stripeSession['currency'] ?? '')) === 'gbp';

    if (
        !$referenceMatches ||
        !$metadataMatches ||
        !$amountMatches ||
        !$currencyMatches
    ) {
        throw new RuntimeException(
            'Stripe session details did not match the saved order.'
        );
    }

    // Do not treat a session as paid merely because the customer
    // returned to this page. Stripe must confirm payment.
    if (($stripeSession['status'] ?? '') === 'expired') {
        $paymentStatus = order_sync($orderId);
    } elseif (($stripeSession['payment_status'] ?? '') === 'paid') {
        $paymentStatus = order_sync($orderId);
    } else {
        $paymentStatus = 'unpaid';
    }

    if ($paymentStatus === 'paid') {
        cart_set([]);
    }

} catch (Throwable $e) {
    error_log(
        'Cakes by Lady payment confirmation error: ' .
        get_class($e) . ': ' . $e->getMessage()
    );

    $paymentStatus = 'unverified';
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="container payment-result">
    <section class="form-card">

        <?php if ($paymentStatus === 'paid'): ?>

            <h1>Thank you for your order!</h1>

            <p>Your payment has been confirmed by Stripe.</p>

            <p>
                Your order number is
                <strong>CK<?= htmlspecialchars(
                    str_pad((string)$orderId, 5, '0', STR_PAD_LEFT),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?></strong>.
            </p>

            <p>
                Thank you for ordering from Cakes by Lady.
                We will use your saved order details to process your purchase.
            </p>

            <p><a href="shop.php">Continue shopping</a></p>

        <?php elseif ($paymentStatus === 'expired'): ?>

            <h1>Payment session expired</h1>

            <p>
                Your Stripe Checkout Session expired before payment
                was completed. You can return to your basket to try again.
            </p>

            <p><a href="cart.php">Return to basket</a></p>

        <?php elseif ($paymentStatus === 'unpaid'): ?>

            <h1>Payment not yet confirmed</h1>

            <p>
                Stripe has not confirmed payment for this order.
                Please wait a moment before checking again.
            </p>

            <p>
                If money has left your account, contact us before
                placing another order.
            </p>

            <p><a href="contact.php">Contact us</a></p>

        <?php else: ?>

            <h1>We are checking your payment</h1>

            <p>
                We could not confirm your payment automatically.
                This does not establish whether a payment was taken.
            </p>

            <p>
                If you completed payment, please contact us before
                trying to pay again.
            </p>

            <p><a href="contact.php">Contact Cakes by Lady</a></p>

        <?php endif; ?>

    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>