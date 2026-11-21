<?php
defined('IN_FINANCE') or exit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $date = (string) ($_POST['date'] ?? '');
        $amount = round((float) ($_POST['amount'] ?? 0), 2);
        $vat = $s['vat_registered'] ? max(0, round((float) ($_POST['vat'] ?? 0), 2)) : 0;
        $desc = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 255);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date) || $amount <= 0 || $desc === '') {
            fin_redirect('finance.php?view=expenses', 'Please enter a date, a description and an amount.', 'error');
        }
        if ($vat > $amount) fin_redirect('finance.php?view=expenses', 'The VAT can not be more than the total amount.', 'error');
        db()->prepare('INSERT INTO fin_expenses (spent_on, category, description, supplier, amount, vat) VALUES (?, ?, ?, ?, ?, ?)')->execute([
            $date,
            in_array($_POST['category'] ?? '', FIN_EXPENSE_CATEGORIES, true) ? $_POST['category'] : 'Other',
            $desc,
            mb_substr(trim((string) ($_POST['supplier'] ?? '')), 0, 160),
            $amount, $vat,
        ]);
        fin_redirect('finance.php?view=expenses&year=' . fin_tax_year_of($date), 'Expense added.');
    }
    if ($action === 'delete') {
        db()->prepare('DELETE FROM fin_expenses WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        fin_redirect("finance.php?view=expenses&year=$taxYear", 'Expense deleted.');
    }
}

$list = array_values(array_filter($finance['expenses'], fn($x) => fin_in_tax_year($x['date'], $taxYear)));
$byCategory = [];
foreach ($list as $x) $byCategory[$x['category']] = ($byCategory[$x['category']] ?? 0) + $x['amount'];
arsort($byCategory);

fin_head('Expenses', 'expenses');
?>
<div class="page-head">
    <div><h1>Expenses</h1><p class="muted">Record everything you spend on the business. Allowable expenses lower the profit you pay tax on, so keep your receipts.</p></div>
    <?php fin_year_picker('expenses', $taxYear); ?>
</div>

<form method="post" class="panel form">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h2>Add an expense</h2>
    <div class="three-col">
        <label>Date<input name="date" type="date" value="<?= date('Y-m-d') ?>" required></label>
        <label>Category<select name="category"><?php foreach (FIN_EXPENSE_CATEGORIES as $cat): ?><option><?= e($cat) ?></option><?php endforeach; ?></select></label>
        <label>Total paid (£)<input name="amount" type="number" step="0.01" min="0.01" required></label>
    </div>
    <div class="three-col">
        <label>Description<input name="description" maxlength="255" placeholder="e.g. Weekly shop: flour, butter, eggs" required></label>
        <label>Supplier <small>optional</small><input name="supplier" maxlength="160"></label>
        <?php if ($s['vat_registered']): ?>
            <label>VAT included (£) <small>from the receipt, to reclaim</small><input name="vat" type="number" step="0.01" min="0" value="0"></label>
        <?php endif; ?>
    </div>
    <div class="save-bar"><button class="btn">Add expense</button></div>
</form>

<div class="fin-grid wide-left">
    <section class="panel">
        <h2><?= fin_tax_year_label($taxYear) ?> expenses</h2>
        <?php if ($list): ?>
            <div class="table-scroll"><table class="table">
                <thead><tr><th>Date</th><th>Description</th><th>Category</th><?= $s['vat_registered'] ? '<th class="num">VAT</th>' : '' ?><th class="num">Amount</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($list as $x): ?>
                    <tr>
                        <td><?= e(date('j M Y', strtotime($x['date']))) ?></td>
                        <td><?= e($x['description']) ?><?= $x['supplier'] ? '<br><small class="muted">' . e($x['supplier']) . '</small>' : '' ?></td>
                        <td><?= e($x['category']) ?></td>
                        <?= $s['vat_registered'] ? '<td class="num">' . fin_money($x['vat']) . '</td>' : '' ?>
                        <td class="num"><?= fin_money($x['amount']) ?></td>
                        <td><form method="post" onsubmit="return confirm('Delete this expense?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="icon-btn" title="Delete" aria-label="Delete expense">✕</button></form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="3">Total</td><?= $s['vat_registered'] ? '<td class="num">' . fin_money(array_sum(array_column($list, 'vat'))) . '</td>' : '' ?><td class="num"><?= fin_money(array_sum(array_column($list, 'amount'))) ?></td><td></td></tr></tfoot>
            </table></div>
            <p class="muted small"><a href="finance.php?view=export&amp;type=expenses&amp;year=<?= $taxYear ?>">⬇ Download as a spreadsheet (CSV)</a></p>
        <?php else: ?>
            <p class="muted empty">No expenses recorded for this tax year.</p>
        <?php endif; ?>
    </section>
    <section class="panel">
        <h2>By category</h2>
        <?php if ($byCategory): $max = max($byCategory); ?>
            <?php foreach ($byCategory as $cat => $total): ?>
                <div class="cat-bar"><span><?= e($cat) ?></span><strong><?= fin_money($total) ?></strong><i style="width:<?= round($total / $max * 100) ?>%"></i></div>
            <?php endforeach; ?>
        <?php else: ?><p class="muted small">Nothing yet.</p><?php endif; ?>
    </section>
</div>
