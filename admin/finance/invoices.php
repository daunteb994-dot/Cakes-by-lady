<?php
defined('IN_FINANCE') or exit;

$paid = fin_paid_orders($orders, $taxYear);
usort($paid, fn($a, $b) => $b['invoice_no'] <=> $a['invoice_no']);

fin_head('Invoices & receipts', 'invoices');
?>
<div class="page-head">
    <div><h1>Invoices &amp; receipts</h1><p class="muted">Every paid order gets a numbered invoice. Open one to print it or save it as a PDF, or email the receipt from the order page.</p></div>
    <?php fin_year_picker('invoices', $taxYear); ?>
</div>

<div class="panel">
    <?php if ($paid): ?>
        <div class="table-scroll"><table class="table">
            <thead><tr><th>Invoice</th><th>Paid</th><th>Order</th><th>Customer</th><th>Method</th><?= $s['vat_registered'] ? '<th class="num">VAT</th>' : '' ?><th class="num">Total</th><th>Receipt</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($paid as $o): ?>
                <tr>
                    <td><strong><?= e(fin_invoice_number($o['invoice_no'])) ?></strong></td>
                    <td><?= e(date('j M Y', strtotime($o['paid_at']))) ?></td>
                    <td><a href="finance.php?view=order&amp;id=<?= $o['id'] ?>"><?= e($o['number']) ?></a></td>
                    <td><?= e($o['customer']['name'] ?: ($o['source'] === 'manual' ? 'Walk-in sale' : '—')) ?></td>
                    <td><?= e($o['payment_method']) ?></td>
                    <?= $s['vat_registered'] ? '<td class="num">' . fin_money($o['vat']) . '</td>' : '' ?>
                    <td class="num"><?= fin_money($o['total']) ?></td>
                    <td><?= $o['receipt_sent_at'] ? '<span class="pill pill-paid">Emailed</span>' : ($o['customer']['email'] !== '' ? '<span class="pill pill-unpaid">Not sent</span>' : '<span class="muted small">No email</span>') ?></td>
                    <td><a href="finance.php?view=invoice&amp;id=<?= $o['id'] ?>" target="_blank">View / print</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td colspan="5">Total for <?= fin_tax_year_label($taxYear) ?></td><?= $s['vat_registered'] ? '<td class="num">' . fin_money(array_sum(array_column($paid, 'vat'))) . '</td>' : '' ?><td class="num"><?= fin_money(array_sum(array_column($paid, 'total'))) ?></td><td colspan="2"></td></tr></tfoot>
        </table></div>
        <p class="muted small"><a href="finance.php?view=export&amp;type=sales&amp;year=<?= $taxYear ?>">⬇ Download these sales as a spreadsheet (CSV)</a></p>
    <?php else: ?>
        <p class="muted empty">No paid orders in this tax year yet.</p>
    <?php endif; ?>
</div>
