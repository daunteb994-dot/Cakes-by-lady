<?php
defined('IN_FINANCE') or exit;

$f = fin_year_figures($taxYear);
$t = $f['tax'];
$rolling = fin_rolling_turnover();

// VAT by calendar quarter inside the tax year.
$quarters = [];
if ($s['vat_registered']) {
    foreach ($f['paid'] as $o) {
        $q = date('Y', strtotime($o['paid_at'])) . ' Q' . ceil(date('n', strtotime($o['paid_at'])) / 3);
        $quarters[$q]['out'] = ($quarters[$q]['out'] ?? 0) + $o['vat'];
    }
    foreach ($f['expenses'] as $x) {
        $q = date('Y', strtotime($x['date'])) . ' Q' . ceil(date('n', strtotime($x['date'])) / 3);
        $quarters[$q]['in'] = ($quarters[$q]['in'] ?? 0) + $x['vat'];
    }
    ksort($quarters);
}

fin_head('Tax & VAT', 'tax');
?>
<div class="page-head">
    <div><h1>Tax &amp; VAT</h1><p class="muted">An <strong>estimate</strong> of what you might owe for the <?= fin_tax_year_label($taxYear) ?> tax year (6 April <?= $taxYear ?> to 5 April <?= $taxYear + 1 ?>) as a self-employed sole trader.</p></div>
    <?php fin_year_picker('tax', $taxYear); ?>
</div>

<div class="alert alert-warn"><strong>Estimate only, not tax advice.</strong> These figures help you plan and put money aside. Check them with HMRC or an accountant before you file your Self Assessment. The rates used can be changed in <a href="finance.php?view=settings#tax">Alerts &amp; settings</a>.</div>

<div class="stat-row">
    <div class="stat"><span>Turnover</span><strong><?= fin_money($t['turnover']) ?></strong></div>
    <div class="stat"><span>Allowable expenses</span><strong><?= fin_money($t['expenses']) ?></strong></div>
    <div class="stat"><span>Taxable profit (est.)</span><strong><?= fin_money($t['taxable']) ?></strong><small><?= $t['use_allowance'] ? 'using the trading allowance' : 'turnover − expenses' ?></small></div>
    <div class="stat stat-warn"><span>Estimated tax</span><strong><?= fin_money($t['total_tax']) ?></strong><small>Income Tax + Class 4 NI</small></div>
</div>

<div class="fin-grid">
    <section class="panel">
        <h2>Breakdown (estimate)</h2>
        <table class="table">
            <tbody>
                <tr><td>Sales (paid orders)<?= $s['vat_registered'] ? ' including VAT' : '' ?></td><td class="num"><?= fin_money($f['gross']) ?></td></tr>
                <?php if ($s['vat_registered']): ?><tr><td>less VAT collected (paid to HMRC)</td><td class="num">−<?= fin_money($f['vat_out']) ?></td></tr><?php endif; ?>
                <tr class="total-row"><td>Turnover</td><td class="num"><?= fin_money($t['turnover']) ?></td></tr>
                <tr><td>less allowable expenses</td><td class="num">−<?= fin_money($t['expenses']) ?></td></tr>
                <tr class="total-row"><td>Profit</td><td class="num"><?= fin_money($t['actual_profit']) ?></td></tr>
                <?php if ($t['use_allowance']): ?>
                    <tr><td colspan="2" class="muted small">Your expenses are less than the <?= fin_money($s['trading_allowance']) ?> trading allowance, so claiming the allowance instead gives a lower taxable profit of <?= fin_money($t['taxable']) ?>.</td></tr>
                <?php endif; ?>
                <tr><td>Income Tax (est.)<?= $s['other_income'] > 0 ? ' <small class="muted">(on top of ' . fin_money($s['other_income']) . ' other income)</small>' : '' ?></td><td class="num"><?= fin_money($t['income_tax']) ?></td></tr>
                <tr><td>Class 4 National Insurance (est.)</td><td class="num"><?= fin_money($t['ni']) ?></td></tr>
                <tr class="total-row"><td>Total estimated tax</td><td class="num"><?= fin_money($t['total_tax']) ?></td></tr>
                <tr class="total-row text-good"><td>What you might keep after tax</td><td class="num"><?= fin_money($t['keep']) ?></td></tr>
            </tbody>
        </table>
        <p class="muted small">Stripe card fees are an allowable expense: add them under Expenses (category "Bank &amp; card fees").</p>
    </section>

    <section class="panel">
        <h2>Key dates for <?= fin_tax_year_label($taxYear) ?></h2>
        <ul class="todo">
            <li><strong>5 April <?= $taxYear + 1 ?></strong>: tax year ends</li>
            <li><strong>5 October <?= $taxYear + 1 ?></strong>: register for Self Assessment if this is your first year</li>
            <li><strong>31 January <?= $taxYear + 2 ?></strong>: file your online tax return and pay the tax</li>
            <li><strong>31 July <?= $taxYear + 2 ?></strong>: second payment on account (if your bill is over £1,000)</li>
        </ul>
        <p class="muted small">From April 2026 some sole traders must use Making Tax Digital for Income Tax (quarterly updates), depending on income. Check gov.uk to see if it applies to you.</p>
        <h3>Expenses by category</h3>
        <?php if ($f['by_category']): ?>
            <table class="table"><tbody>
                <?php foreach ($f['by_category'] as $cat => $total): ?><tr><td><?= e($cat) ?></td><td class="num"><?= fin_money($total) ?></td></tr><?php endforeach; ?>
            </tbody></table>
        <?php else: ?><p class="muted small">No expenses recorded. <a href="finance.php?view=expenses">Add expenses →</a></p><?php endif; ?>
        <p class="muted small">
            <a href="finance.php?view=export&amp;type=sales&amp;year=<?= $taxYear ?>">⬇ Sales CSV</a> ·
            <a href="finance.php?view=export&amp;type=expenses&amp;year=<?= $taxYear ?>">⬇ Expenses CSV</a>, for your accountant or tax return.
        </p>
    </section>
</div>

<section class="panel">
    <h2>VAT</h2>
    <?php if ($s['vat_registered']): ?>
        <div class="table-scroll"><table class="table">
            <thead><tr><th>Quarter</th><th class="num">VAT on sales</th><th class="num">VAT on expenses</th><th class="num">To pay HMRC (est.)</th></tr></thead>
            <tbody>
            <?php foreach ($quarters as $q => $v): ?>
                <tr><td><?= e($q) ?></td><td class="num"><?= fin_money($v['out'] ?? 0) ?></td><td class="num"><?= fin_money($v['in'] ?? 0) ?></td><td class="num"><strong><?= fin_money(($v['out'] ?? 0) - ($v['in'] ?? 0)) ?></strong></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td>Year total</td><td class="num"><?= fin_money($f['vat_out']) ?></td><td class="num"><?= fin_money($f['vat_in']) ?></td><td class="num"><?= fin_money($f['vat_out'] - $f['vat_in']) ?></td></tr></tfoot>
        </table></div>
        <p class="muted small">Your VAT return periods may not match calendar quarters; check the dates HMRC gave you.</p>
    <?php else: ?>
        <p>You are not VAT registered. Sales in the last 12 months: <strong><?= fin_money($rolling) ?></strong> of the <?= fin_money($s['vat_threshold']) ?> registration threshold.</p>
        <div class="progress" role="img" aria-label="<?= min(100, round($rolling / max(1, $s['vat_threshold']) * 100)) ?>% of the VAT threshold"><i style="width:<?= min(100, round($rolling / max(1, $s['vat_threshold']) * 100)) ?>%"></i></div>
        <p class="muted small">If you register, switch VAT on in <a href="finance.php?view=settings#tax">Alerts &amp; settings</a>. Invoices will then show VAT and your VAT number.</p>
    <?php endif; ?>
</section>
