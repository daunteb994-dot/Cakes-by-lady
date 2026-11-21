<?php
defined('IN_FINANCE') or exit;

fin_head('Product costing & prices', 'recipes');
?>
<div class="page-head">
    <div><h1>Product costing &amp; prices</h1><p class="muted">What each product costs you to make, what you charge, and the profit on every sale. Suggested prices aim for a <?= fin_num($s['target_margin']) ?>% margin (change it in Alerts &amp; settings).</p></div>
</div>

<?php if (!$finance['ingredients'] && !$finance['packaging']): ?>
    <div class="alert alert-warn">Start by adding your <a href="finance.php?view=costs">ingredients and packaging</a>, then open a product below to build its costing.</div>
<?php endif; ?>

<div class="panel">
    <div class="table-scroll">
        <table class="table">
            <thead><tr><th>Product</th><th class="num">Ingredients</th><th class="num">Packaging</th><th class="num">Other</th><th class="num">Cost / item</th><th class="num">Your price</th><th class="num">Profit / item</th><th class="num">Margin</th><th class="num">Suggested</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($products as $p): $c = fin_costing($p, $finance, $s); ?>
                <tr>
                    <td><strong><?= e($p['name']) ?></strong><?= $c['has_recipe'] ? '' : '<br><small class="muted">No costing yet</small>' ?><?= $p['visible'] ? '' : '<br><small class="muted">Hidden on the website</small>' ?></td>
                    <td class="num"><?= fin_money($c['ingredients']) ?></td>
                    <td class="num"><?= fin_money($c['packaging']) ?></td>
                    <td class="num"><?= fin_money($c['other']) ?></td>
                    <td class="num"><strong><?= fin_money($c['cost']) ?></strong></td>
                    <td class="num"><?= fin_money($c['price']) ?></td>
                    <td class="num <?= $c['profit'] < 0 ? 'text-error' : 'text-good' ?>"><?= fin_money($c['profit']) ?></td>
                    <td class="num"><?= $c['has_recipe'] ? round($c['margin']) . '%' : '—' ?></td>
                    <td class="num muted"><?= $c['has_recipe'] ? fin_money($c['suggested']) : '—' ?></td>
                    <td><a class="btn btn-small btn-light" href="finance.php?view=recipe&amp;id=<?= $p['id'] ?>"><?= $c['has_recipe'] ? 'Edit' : 'Add costing' ?></a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$products): ?><tr><td colspan="10" class="muted">No products yet. Add them on the main admin's Products page.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($s['vat_registered']): ?><p class="muted small">Profit and margin are worked out on your price without VAT, because the VAT goes to HMRC.</p><?php endif; ?>
</div>
