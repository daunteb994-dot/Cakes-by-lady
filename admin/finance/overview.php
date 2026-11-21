<?php
defined('IN_FINANCE') or exit;

$f = fin_year_figures($taxYear);
$tax = $f['tax'];
$low = array_filter($products, fn($p) => fin_tracked($p) && $p['stock'] < (int) $s['low_stock_threshold']);
$recent = array_slice(array_values(array_filter($orders, fn($o) => $o['paid_at'] || $o['source'] === 'manual' || $o['status'] !== 'new')), 0, 6);
$rolling = fin_rolling_turnover();
$maxMonth = max(1, max(array_map(fn($m) => max($m['sales'], $m['expenses']), $f['months'])));
$toConfirm = count(array_filter($orders, fn($o) => $o['status'] === 'new' && $o['paid_at']));
$unpaid = count(array_filter($orders, fn($o) => !$o['paid_at'] && $o['status'] !== 'cancelled'));
$noCosting = array_filter($products, fn($p) => $p['visible'] && !fin_costing($p, $finance, $s)['has_recipe']);

fin_head('Finances', 'overview');
?>
<div class="page-head">
    <div><h1>Finances</h1><p class="muted">Your business at a glance for the <?= fin_tax_year_label($taxYear) ?> tax year.</p></div>
    <?php fin_year_picker('overview', $taxYear); ?>
</div>

<?php if (!$s['vat_registered'] && $rolling > $s['vat_threshold'] * 0.85): ?>
    <div class="alert alert-error">Your sales over the last 12 months are <?= fin_money($rolling) ?>. You must register for VAT if they go over <?= fin_money($s['vat_threshold']) ?>.</div>
<?php endif; ?>
<?php if ($s['alert_email'] === '' && $s['alert_phone'] === ''): ?>
    <div class="alert alert-warn">Alerts are not set up yet. <a href="finance.php?view=settings">Add your email and phone number</a> to be told about new orders, messages and low stock.</div>
<?php endif; ?>

<div class="stat-row">
    <div class="stat"><span>Sales<?= $s['vat_registered'] ? ' (excl. VAT)' : '' ?></span><strong><?= fin_money($f['turnover']) ?></strong><small><?= count($f['paid']) ?> paid orders</small></div>
    <div class="stat"><span>Expenses</span><strong><?= fin_money($f['net_expenses']) ?></strong><small><?= count($f['expenses']) ?> recorded</small></div>
    <div class="stat <?= $tax['actual_profit'] < 0 ? 'stat-warn' : 'stat-good' ?>"><span>Profit</span><strong><?= fin_money($tax['actual_profit']) ?></strong><small>sales minus expenses</small></div>
    <div class="stat"><span>Set aside for tax</span><strong><?= fin_money($tax['total_tax']) ?></strong><small>estimate only: Income Tax + NI</small></div>
</div>

<div class="fin-grid">
    <section class="panel">
        <h2>Month by month</h2>
        <div class="bars" role="img" aria-label="Sales and expenses for each month of the tax year">
            <?php foreach ($f['months'] as $m): ?>
                <div class="bar-col" title="<?= e($m['label']) ?>: sales <?= fin_money($m['sales']) ?>, expenses <?= fin_money($m['expenses']) ?>">
                    <div class="bar-pair">
                        <span class="bar bar-sales" style="height:<?= round($m['sales'] / $maxMonth * 100) ?>%"></span>
                        <span class="bar bar-exp" style="height:<?= round($m['expenses'] / $maxMonth * 100) ?>%"></span>
                    </div>
                    <small><?= e(substr($m['label'], 0, 3)) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="legend"><span class="key key-sales"></span> Sales <span class="key key-exp"></span> Expenses</p>
        <p class="muted small">Estimated cost of ingredients &amp; packaging for what you sold (from your product costings): <strong><?= fin_money($f['cogs']) ?></strong>.</p>
    </section>

    <section class="panel">
        <h2>Needs attention</h2>
        <ul class="todo">
            <li><a href="finance.php?view=orders&amp;status=new"><?= $toConfirm ?> paid orders to confirm</a></li>
            <li><a href="finance.php?view=orders&amp;status=unpaid"><?= $unpaid ?> orders not yet paid</a>
                <?php if ($unpaid): ?><span class="muted small">Usually a checkout the customer didn't finish. Check them in Stripe or the main Orders page.</span><?php endif; ?></li>
            <li><a href="finance.php?view=stock"><?= count($low) ?> products low on stock</a>
                <?php if ($low): ?><span class="muted small"><?= e(implode(', ', array_map(fn($p) => $p['name'] . ' (' . $p['stock'] . ')', $low))) ?></span><?php endif; ?></li>
            <li><a href="finance.php?view=recipes"><?= count($noCosting) ?> products without a costing</a></li>
        </ul>
    </section>
</div>

<section class="panel">
    <div class="panel-head"><h2>Recent orders</h2><a href="finance.php?view=orders">All orders →</a></div>
    <?php if ($recent): ?>
        <div class="table-scroll"><table class="table">
            <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th class="num">Total</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $o): ?>
                <tr>
                    <td><a href="finance.php?view=order&amp;id=<?= $o['id'] ?>"><?= e($o['number']) ?></a></td>
                    <td><?= e(date('j M', strtotime($o['created']))) ?></td>
                    <td><?= e($o['customer']['name'] ?: ($o['source'] === 'manual' ? 'Walk-in sale' : '—')) ?></td>
                    <td class="num"><?= fin_money($o['total']) ?></td>
                    <td><?= fin_status_badge($o) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <p class="muted empty">No orders yet. Orders paid on the website, and sales you record yourself, appear here.</p>
    <?php endif; ?>
</section>
