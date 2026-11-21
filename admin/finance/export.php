<?php
defined('IN_FINANCE') or exit;

// Spreadsheet (CSV) downloads of sales or expenses for a tax year.
$type = ($_GET['type'] ?? '') === 'expenses' ? 'expenses' : 'sales';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="cakes-by-lady-' . $type . '-' . str_replace('/', '-', fin_tax_year_label($taxYear)) . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // so Excel reads £ signs correctly

// Stop spreadsheet apps treating text that starts with = + - @ as a formula.
$cell = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

if ($type === 'sales') {
    fputcsv($out, ['Invoice', 'Order', 'Date paid', 'Customer', 'Items', 'Payment method', 'Net', 'VAT', 'Total']);
    $paid = fin_paid_orders($orders, $taxYear);
    usort($paid, fn($a, $b) => $a['invoice_no'] <=> $b['invoice_no']);
    foreach ($paid as $o) {
        $items = implode('; ', array_map(fn($i) => $i['qty'] . ' x ' . $i['name'], $o['items']));
        fputcsv($out, array_map($cell, [fin_invoice_number($o['invoice_no']), $o['number'], substr($o['paid_at'], 0, 10), $o['customer']['name'], $items, $o['payment_method'],
            number_format($o['total'] - $o['vat'], 2, '.', ''), number_format($o['vat'], 2, '.', ''), number_format($o['total'], 2, '.', '')]));
    }
} else {
    fputcsv($out, ['Date', 'Category', 'Description', 'Supplier', 'Net', 'VAT', 'Total']);
    $list = array_filter($finance['expenses'], fn($x) => fin_in_tax_year($x['date'], $taxYear));
    usort($list, fn($a, $b) => strcmp($a['date'], $b['date']));
    foreach ($list as $x) {
        fputcsv($out, array_map($cell, [$x['date'], $x['category'], $x['description'], $x['supplier'],
            number_format($x['amount'] - $x['vat'], 2, '.', ''), number_format($x['vat'], 2, '.', ''), number_format($x['amount'], 2, '.', '')]));
    }
}
fclose($out);
exit;
