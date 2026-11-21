<?php
defined('IN_FINANCE') or exit;

$id = (int) ($_GET['id'] ?? 0);
$order = fin_order($id);
if (!$order) fin_redirect('finance.php?view=orders', 'That order could not be found.', 'error');
$back = "finance.php?view=order&id=$id";
$methods = fin_payment_methods();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if ($order['status'] === 'cancelled' && $action !== 'note') fin_redirect($back, 'This order is cancelled.', 'error');
    switch ($action) {
        case 'status':
            $status = $_POST['status'] ?? '';
            if ($status === 'confirmed') {
                db()->prepare('UPDATE orders SET fulfilled = 0 WHERE id = ?')->execute([$id]);
                fin_meta_set($id, ['workflow' => 'confirmed']);
            } elseif ($status === 'completed') {
                db()->prepare('UPDATE orders SET fulfilled = 1 WHERE id = ?')->execute([$id]);
                fin_meta_set($id, ['workflow' => 'completed']);
            } else {
                break;
            }
            fin_redirect($back, 'Order marked as ' . strtolower(FIN_STATUSES[$status]) . '.');

        case 'paid':
            $method = in_array($_POST['method'] ?? '', $methods, true) ? $_POST['method'] : $methods[0];
            $date = (string) ($_POST['date'] ?? '');
            $paidAt = (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date >= date('Y-m-d')) ? date('Y-m-d H:i:s') : $date . ' 12:00:00';
            $u = fin_mark_paid($id, $method, $paidAt);
            $msg = 'Payment recorded: ' . fin_invoice_number($u['invoice_no']) . '.';
            if ($u['customer']['email'] !== '') {
                $msg .= $u['receipt_sent_at'] && !$u['receipt_error'] ? ' Receipt emailed to ' . $u['customer']['email'] . '.' : ' The receipt could not be emailed: ' . $u['receipt_error'];
            }
            fin_redirect($back, $msg, $u['receipt_error'] ? 'error' : 'success');

        case 'unpaid':
            db()->prepare("UPDATE orders SET status = 'pending' WHERE id = ? AND status = 'paid'")->execute([$id]);
            fin_meta_set($id, ['paid_at' => null, 'payment_method' => '']);
            fin_redirect($back, 'Payment removed. The invoice number is kept for your records.' . ($order['stripe'] ? ' If the customer really paid by card, use "Check payment with Stripe" on the main Orders page to restore it.' : ''));

        case 'resend':
            $ok = fin_send_receipt($order);
            fin_redirect($back, $ok ? 'Receipt sent to ' . $order['customer']['email'] . '.' : 'Could not send: ' . (fin_order($id)['receipt_error'] ?? 'unknown error'), $ok ? 'success' : 'error');

        case 'cancel':
            db()->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$id]);
            fin_meta_set($id, ['workflow' => 'cancelled', 'stock_taken' => 0]);
            if ($order['stock_taken']) fin_adjust_stock($order['items'], 1);
            fin_redirect($back, 'Order cancelled' . ($order['stock_taken'] ? ' and the items put back into stock.' : '.') . ($order['paid_at'] && $order['stripe'] ? ' Remember to refund the customer in your Stripe Dashboard.' : ''));

        case 'note':
            fin_meta_set($id, ['admin_note' => mb_substr(trim((string) ($_POST['admin_note'] ?? '')), 0, 2000)]);
            fin_redirect($back, 'Note saved.');
    }
    fin_redirect($back);
}

fin_head('Order ' . $order['number'], 'orders');
$c = $order['customer'];
?>
<div class="page-head">
    <div>
        <a class="back-link" href="finance.php?view=orders">← All orders</a>
        <h1>Order <?= e($order['number']) ?> <?= fin_status_badge($order) ?></h1>
        <p class="muted">Placed <?= e(date('j F Y \a\t H:i', strtotime($order['created']))) ?> · <?= $order['source'] === 'manual' ? 'recorded by you' : 'website order' ?></p>
    </div>
    <?php if ($order['invoice_no']): ?>
        <a class="btn btn-light" href="finance.php?view=invoice&amp;id=<?= $id ?>" target="_blank">📄 View / print <?= e(fin_invoice_number($order['invoice_no'])) ?></a>
    <?php endif; ?>
</div>

<div class="fin-grid">
    <section class="panel">
        <h2>Items</h2>
        <div class="order-lines"><?= fin_order_table_html($order) ?></div>
        <?php if ($order['notes'] !== ''): ?><p class="order-notes"><strong>Customer notes:</strong> <?= nl2br(e($order['notes'])) ?></p><?php endif; ?>
    </section>

    <section class="panel">
        <h2>Customer</h2>
        <dl class="details">
            <dt>Name</dt><dd><?= e($c['name'] ?: '—') ?></dd>
            <dt>Email</dt><dd><?= $c['email'] ? '<a href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : '—' ?></dd>
            <dt>Phone</dt><dd><?= $c['phone'] ? '<a href="tel:' . e($c['phone']) . '">' . e($c['phone']) . '</a>' : '—' ?></dd>
            <dt>How</dt><dd><?= e(ucfirst($order['fulfilment'])) ?></dd>
            <dt>Payment</dt><dd><?= $order['paid_at'] ? 'Paid ' . e(date('j M Y', strtotime($order['paid_at']))) . ' by ' . e($order['payment_method']) : ($order['status'] === 'cancelled' ? 'Not paid' : 'Not paid yet') ?></dd>
            <?php if ($order['invoice_no']): ?>
                <dt>Receipt</dt><dd><?= $order['receipt_sent_at'] ? 'Emailed ' . e(date('j M, H:i', strtotime($order['receipt_sent_at']))) : ($order['receipt_error'] ? '<span class="text-error">Not sent: ' . e($order['receipt_error']) . '</span>' : 'Not emailed' . ($order['stripe'] ? ' <small>(Stripe may have sent its own receipt)</small>' : '')) ?></dd>
            <?php endif; ?>
        </dl>
    </section>
</div>

<?php if ($order['status'] !== 'cancelled'): ?>
<section class="panel actions-panel">
    <h2>Actions</h2>
    <div class="action-grid">
        <?php if (!$order['paid_at']): ?>
            <form method="post" class="action-card">
                <?= csrf_field() ?><input type="hidden" name="action" value="paid">
                <strong>💷 Take payment</strong>
                <span class="muted small">For cash or bank transfer. Card payments through the website are marked paid automatically. Creates the invoice number<?= $c['email'] ? ' and emails the receipt' : '' ?>.</span>
                <div class="inline-fields">
                    <select name="method" aria-label="Paid by"><?php foreach ($methods as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select>
                    <input name="date" type="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" aria-label="Date paid">
                </div>
                <button class="btn btn-small">Mark as paid</button>
            </form>
        <?php else: ?>
            <form method="post" class="action-card">
                <?= csrf_field() ?><input type="hidden" name="action" value="resend">
                <strong>✉️ Receipt</strong>
                <span class="muted small"><?= $c['email'] ? 'Email the receipt to ' . e($c['email']) . '.' : 'No customer email on this order.' ?></span>
                <button class="btn btn-small" <?= $c['email'] ? '' : 'disabled' ?>><?= $order['receipt_sent_at'] ? 'Resend receipt' : 'Send receipt' ?></button>
            </form>
        <?php endif; ?>

        <form method="post" class="action-card">
            <?= csrf_field() ?><input type="hidden" name="action" value="status">
            <strong>📋 Progress</strong>
            <span class="muted small">Currently <?= e(strtolower(FIN_STATUSES[$order['status']])) ?>. "Completed" is the same as "fulfilled" on the main Orders page.</span>
            <div class="inline-fields">
                <?php if ($order['status'] === 'new'): ?><button class="btn btn-small" name="status" value="confirmed">Confirm order</button><?php endif; ?>
                <?php if ($order['status'] !== 'completed'): ?><button class="btn btn-small btn-light" name="status" value="completed">Mark completed</button><?php endif; ?>
                <?php if ($order['status'] === 'completed'): ?><button class="btn btn-small btn-light" name="status" value="confirmed">Reopen</button><?php endif; ?>
            </div>
        </form>

        <form method="post" class="action-card" onsubmit="return confirm('Cancel this order?<?= $order['paid_at'] ? ' It is marked as paid, so remember to refund the customer.' : '' ?>')">
            <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
            <strong>✖ Cancel</strong>
            <span class="muted small">Puts the items back into stock and removes it from your sales. It does not refund a card payment; do that in Stripe.</span>
            <button class="btn btn-small btn-danger">Cancel order</button>
        </form>

        <?php if ($order['paid_at']): ?>
            <form method="post" class="action-card" onsubmit="return confirm('Remove the payment from this order?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="unpaid">
                <strong>↩ Undo payment</strong>
                <span class="muted small">If it was marked paid by mistake.</span>
                <button class="btn btn-small btn-light">Mark as unpaid</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<form method="post" class="panel form">
    <?= csrf_field() ?><input type="hidden" name="action" value="note">
    <label>Private note <small>Only you can see this.</small><textarea name="admin_note" rows="2"><?= e($order['admin_note']) ?></textarea></label>
    <button class="btn btn-small btn-light">Save note</button>
</form>
