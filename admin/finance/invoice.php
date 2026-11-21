<?php
defined('IN_FINANCE') or exit;
// Printable invoice / receipt for a paid order (a standalone page, not inside the sidebar layout).

$order = fin_order((int) ($_GET['id'] ?? 0));
if (!$order || !$order['invoice_no']) fin_redirect('finance.php?view=invoices', 'That invoice could not be found.', 'error');
$business = $s['business_name'] ?: FIN_SITE_NAME;
$c = $order['customer'];
$logo = is_file(dirname(__DIR__, 2) . '/assets/img/logo.png');
$css = dirname(__DIR__, 2) . '/assets/finance.css';
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e(fin_invoice_number($order['invoice_no'])) ?> | <?= e($business) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/finance.css?v=<?= is_file($css) ? filemtime($css) : 1 ?>">
</head>
<body class="invoice-page">
<div class="invoice-tools">
    <a href="finance.php?view=order&amp;id=<?= $order['id'] ?>">← Back to order</a>
    <button class="btn btn-small" onclick="window.print()">🖨 Print or save as PDF</button>
</div>
<article class="invoice">
    <header>
        <div>
            <?php if ($logo): ?><img src="../assets/img/logo.png" alt=""><?php endif; ?>
            <h1><?= e($business) ?></h1>
            <p><?= nl2br(e($s['business_address'])) ?><?= $s['business_address'] !== '' ? '<br>' : '' ?>
                <?= e($s['business_email'] ?: setting('email')) ?><br><?= e($s['business_phone'] ?: setting('phone')) ?>
                <?php if ($s['vat_registered'] && $s['vat_number'] !== ''): ?><br>VAT no. <?= e($s['vat_number']) ?><?php endif; ?>
            </p>
        </div>
        <div class="invoice-meta">
            <h2><?= $order['vat'] > 0 ? 'VAT invoice' : 'Invoice / receipt' ?></h2>
            <dl>
                <dt>Invoice no.</dt><dd><?= e(fin_invoice_number($order['invoice_no'])) ?></dd>
                <dt>Order</dt><dd><?= e($order['number']) ?></dd>
                <dt>Date</dt><dd><?= $order['paid_at'] ? e(date('j F Y', strtotime($order['paid_at']))) : 'Not paid' ?></dd>
                <dt>Paid by</dt><dd><?= e($order['payment_method'] ?: '—') ?></dd>
            </dl>
        </div>
    </header>

    <?php if ($c['name'] || $c['email']): ?>
        <section class="bill-to">
            <h3>Billed to</h3>
            <p><?= e($c['name']) ?><?= $c['email'] ? '<br>' . e($c['email']) : '' ?><?= $c['phone'] ? '<br>' . e($c['phone']) : '' ?></p>
        </section>
    <?php endif; ?>

    <table class="invoice-lines">
        <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($order['items'] as $item): ?>
            <tr><td><?= e($item['name']) ?></td><td class="num"><?= (int) $item['qty'] ?></td><td class="num"><?= fin_money($item['price']) ?></td><td class="num"><?= fin_money($item['price'] * $item['qty']) ?></td></tr>
        <?php endforeach; ?>
        <?php if ($order['delivery_fee'] > 0): ?>
            <tr><td>Delivery</td><td class="num">1</td><td class="num"><?= fin_money($order['delivery_fee']) ?></td><td class="num"><?= fin_money($order['delivery_fee']) ?></td></tr>
        <?php endif; ?>
        </tbody>
        <tfoot>
            <?php if ($order['vat'] > 0): ?>
                <tr><td colspan="3">Total excluding VAT</td><td class="num"><?= fin_money($order['total'] - $order['vat']) ?></td></tr>
                <tr><td colspan="3">VAT at <?= fin_num($order['vat_rate']) ?>%</td><td class="num"><?= fin_money($order['vat']) ?></td></tr>
            <?php endif; ?>
            <tr class="grand"><td colspan="3">Total paid</td><td class="num"><?= fin_money($order['total']) ?></td></tr>
        </tfoot>
    </table>

    <?php if ($s['invoice_footer'] !== ''): ?><p class="invoice-footer"><?= nl2br(e($s['invoice_footer'])) ?></p><?php endif; ?>
    <?php if ($order['vat'] <= 0): ?><p class="invoice-small">Not registered for VAT. No VAT has been charged.</p><?php endif; ?>
</article>
</body>
</html>
<?php exit;
