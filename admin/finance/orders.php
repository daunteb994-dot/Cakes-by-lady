<?php
defined('IN_FINANCE') or exit;

$methods = fin_payment_methods();
$byId = [];
foreach ($products as $p) $byId[$p['id']] = $p;

// Record a sale made in person (market stall, a paid phone order, cash on collection...).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'record_sale') {
    check_csrf();
    $lines = [];
    foreach ((array) ($_POST['line'] ?? []) as $row) {
        $pid = (int) ($row['product'] ?? 0);
        $qty = (int) ($row['qty'] ?? 0);
        if ($pid && $qty > 0) $lines[$pid] = ($lines[$pid] ?? 0) + $qty;
    }
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
    $email = mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 160);
    $phone = mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 40);
    $notes = mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 500);
    $fee = max(0, round((float) ($_POST['delivery_fee'] ?? 0), 2));
    $method = in_array($_POST['method'] ?? '', $methods, true) ? $_POST['method'] : $methods[0];
    $date = (string) ($_POST['date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) $date = date('Y-m-d');

    $errors = [];
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'The customer email address is not valid.';
    $items = [];
    foreach ($lines as $pid => $qty) {
        $p = $byId[$pid] ?? null;
        if (!$p) { $errors[] = 'A product in the sale could not be found.'; continue; }
        if (fin_tracked($p) && $qty > $p['stock']) { $errors[] = 'There are only ' . $p['stock'] . ' of ' . $p['name'] . ' in stock. Update the stock first if you have more.'; continue; }
        $items[] = ['kind' => 'product', 'product_id' => $pid, 'name' => $p['name'], 'pence' => (int) round($p['price'] * 100), 'qty' => $qty];
    }
    if (!$items && !$errors) $errors[] = 'Choose at least one product and quantity.';
    if ($errors) fin_redirect('finance.php?view=orders', implode("\n", $errors), 'error');

    $total = array_sum(array_map(fn($i) => $i['pence'] * $i['qty'], $items)) + (int) round($fee * 100);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO orders (customer_name, customer_email, phone, notes, total_pence, status, stripe_session, fulfilled) VALUES (?, ?, ?, ?, ?, 'paid', '', 1)")
            ->execute([$name, $email, $phone, $notes, $total]);
        $id = (int) $pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO order_items (order_id, kind, ref_id, title, unit_pence, qty) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($items as $i) $st->execute([$id, 'product', $i['product_id'], $i['name'], $i['pence'], $i['qty']]);
        if ($fee > 0) $st->execute([$id, 'delivery', 0, 'Delivery', (int) round($fee * 100), 1]);
        $paidAt = $date === date('Y-m-d') ? date('Y-m-d H:i:s') : $date . ' 12:00:00';
        $pdo->prepare("INSERT INTO fin_order_meta (order_id, source, workflow, fulfilment, paid_at, payment_method, vat_rate, stock_taken) VALUES (?, 'manual', 'completed', 'in person', ?, ?, ?, 1)")
            ->execute([$id, $paidAt, $method, fin_current_vat_rate()]);
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        error_log('Record sale failed: ' . $t->getMessage());
        fin_redirect('finance.php?view=orders', 'The sale could not be saved. Please try again.', 'error');
    }
    fin_assign_invoice($id);
    fin_adjust_stock(array_map(fn($i) => $i + ['price' => 0], $items), -1);
    $order = fin_order($id);
    $msg = 'Sale recorded as ' . fin_invoice_number($order['invoice_no']) . '.';
    $type = 'success';
    if ($email !== '') {
        if (fin_send_receipt($order)) {
            $msg .= ' Receipt emailed to ' . $email . '.';
        } else {
            $msg .= ' The receipt email could not be sent: ' . (fin_order($id)['receipt_error'] ?? 'unknown error');
            $type = 'error';
        }
    }
    fin_redirect('finance.php?view=order&id=' . $id, $msg, $type);
}

$filter = $_GET['status'] ?? 'all';
$tabs = ['all' => 'All', 'new' => 'New', 'confirmed' => 'Confirmed', 'unpaid' => 'Unpaid', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
if (!isset($tabs[$filter])) $filter = 'all';
$shown = array_filter($orders, function ($o) use ($filter) {
    if ($filter === 'all') return true;
    if ($filter === 'unpaid') return !$o['paid_at'] && $o['status'] !== 'cancelled';
    if ($filter === 'new') return $o['status'] === 'new' && $o['paid_at'];
    return $o['status'] === $filter;
});

fin_head('Orders', 'orders');
?>
<div class="page-head">
    <div><h1>Orders</h1><p class="muted">Website orders (paid through Stripe) and sales you record yourself. Open an order to confirm it, mark it done, take a payment or send the receipt.</p></div>
</div>

<details class="panel record-sale" <?= !$orders ? 'open' : '' ?>>
    <summary><strong>+ Record a sale</strong> <span class="muted">for sales in person, e.g. at a market, or a phone order paid by cash or bank transfer</span></summary>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="record_sale">
        <div class="sale-lines">
            <?php for ($i = 0; $i < 5; $i++): ?>
                <div class="sale-line">
                    <select name="line[<?= $i ?>][product]" aria-label="Product <?= $i + 1 ?>">
                        <option value="">— Product —</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= e($p['name']) ?> (<?= fin_money($p['price']) ?><?= fin_tracked($p) ? ', ' . $p['stock'] . ' in stock' : '' ?><?= $p['visible'] ? '' : ', hidden' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <input name="line[<?= $i ?>][qty]" type="number" min="0" value="<?= $i === 0 ? 1 : 0 ?>" aria-label="Quantity <?= $i + 1 ?>">
                </div>
            <?php endfor; ?>
        </div>
        <div class="three-col">
            <label>Date<input name="date" type="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
            <label>Paid by<select name="method"><?php foreach ($methods as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></label>
            <label>Delivery charge (£)<input name="delivery_fee" type="number" step="0.01" min="0" value="0"></label>
        </div>
        <div class="three-col">
            <label>Customer name <small>optional</small><input name="name" maxlength="120"></label>
            <label>Customer email <small>to email them a receipt</small><input name="email" type="email" maxlength="160"></label>
            <label>Customer phone <small>optional</small><input name="phone" maxlength="40"></label>
        </div>
        <label>Notes<input name="notes" maxlength="500"></label>
        <div class="save-bar"><button class="btn">Record sale &amp; create receipt</button></div>
    </form>
</details>

<nav class="tabs" aria-label="Filter orders">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="finance.php?view=orders&amp;status=<?= $key ?>" class="<?= $filter === $key ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
</nav>

<div class="panel">
    <?php if ($shown): ?>
        <div class="table-scroll"><table class="table">
            <thead><tr><th>Order</th><th>Placed</th><th>Customer</th><th>Items</th><th>How</th><th class="num">Total</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($shown as $o): ?>
                <tr class="<?= $o['status'] === 'new' && $o['paid_at'] ? 'row-new' : '' ?>">
                    <td><a href="finance.php?view=order&amp;id=<?= $o['id'] ?>"><strong><?= e($o['number']) ?></strong></a></td>
                    <td><?= e(date('j M Y, H:i', strtotime($o['created']))) ?></td>
                    <td><?= e($o['customer']['name'] ?: ($o['source'] === 'manual' ? 'Walk-in sale' : '—')) ?></td>
                    <td><?= array_sum(array_column($o['items'], 'qty')) ?></td>
                    <td><?= e(ucfirst($o['fulfilment'])) ?></td>
                    <td class="num"><?= fin_money($o['total']) ?></td>
                    <td><?= fin_status_badge($o) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <p class="muted empty">No orders here.</p>
    <?php endif; ?>
</div>
