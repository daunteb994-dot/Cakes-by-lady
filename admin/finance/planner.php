<?php
defined('IN_FINANCE') or exit;

// How many of each product to make: typed in, or taken from paid orders not yet completed.
$qty = [];
if (($_GET['from'] ?? '') === 'orders') {
    foreach ($orders as $o) {
        if ($o['paid_at'] && in_array($o['status'], ['new', 'confirmed'], true)) {
            foreach ($o['items'] as $i) if ($i['product_id']) $qty[$i['product_id']] = ($qty[$i['product_id']] ?? 0) + $i['qty'];
        }
    }
} else {
    foreach ((array) ($_GET['qty'] ?? []) as $id => $n) if ((int) $n > 0) $qty[(int) $id] = min(10000, (int) $n);
}

$need = ['ingredients' => [], 'packaging' => []];
$plan = [];
foreach ($products as $p) {
    $n = $qty[$p['id']] ?? 0;
    if ($n <= 0) continue;
    $recipe = $finance['recipes'][$p['id']] ?? null;
    $yield = max(1, (int) ($recipe['yield'] ?? 1));
    $batches = (int) ceil($n / $yield);
    $plan[] = ['product' => $p, 'qty' => $n, 'batches' => $batches, 'yield' => $yield, 'has_recipe' => (bool) $recipe];
    foreach ($recipe['ingredients'] ?? [] as $row) $need['ingredients'][$row['id']] = ($need['ingredients'][$row['id']] ?? 0) + $row['qty'] * $batches;
    foreach ($recipe['packaging'] ?? [] as $row) $need['packaging'][$row['id']] = ($need['packaging'][$row['id']] ?? 0) + $row['qty'] * $n;
}

$shopping = [];
$totalCost = $buyCost = 0.0;
foreach ($need as $kind => $items) {
    foreach ($items as $id => $amount) {
        $item = fin_find($finance[$kind], $id);
        if (!$item) continue;
        $short = max(0, $amount - $item['on_hand']);
        $packs = $item['pack_size'] > 0 ? (int) ceil($short / $item['pack_size']) : 0;
        $cost = $amount * fin_unit_cost($item);
        $totalCost += $cost;
        $buyCost += $packs * $item['pack_price'];
        $shopping[$kind][] = ['item' => $item, 'amount' => $amount, 'short' => $short, 'packs' => $packs, 'cost' => $cost];
    }
}

function fin_amount($n, string $unit): string
{
    if ($unit === 'g' && $n >= 1000) return fin_num($n / 1000) . ' kg';
    if ($unit === 'ml' && $n >= 1000) return fin_num($n / 1000) . ' l';
    return fin_num($n) . ($unit === 'each' ? '' : ' ' . $unit);
}

fin_head('Production planner', 'planner');
?>
<div class="page-head">
    <div><h1>Production planner</h1><p class="muted">Enter how many of each product you want to make, and get the ingredients, packaging and shopping list you need.</p></div>
    <a class="btn btn-light" href="finance.php?view=planner&amp;from=orders">Fill from open orders</a>
</div>

<form method="get" class="panel form planner-form">
    <input type="hidden" name="view" value="planner">
    <div class="planner-grid">
        <?php foreach ($products as $p): ?>
            <label><?= e($p['name']) ?>
                <input name="qty[<?= $p['id'] ?>]" type="number" min="0" value="<?= ($qty[$p['id']] ?? 0) ?: '' ?>" placeholder="0">
            </label>
        <?php endforeach; ?>
    </div>
    <div class="save-bar"><button class="btn">Work it out</button></div>
</form>

<?php if ($plan): ?>
    <section class="panel">
        <div class="panel-head"><h2>Plan</h2><button class="btn btn-small btn-light" onclick="window.print()">🖨 Print</button></div>
        <div class="table-scroll"><table class="table">
            <thead><tr><th>Product</th><th class="num">Items</th><th class="num">Batches</th></tr></thead>
            <tbody>
            <?php foreach ($plan as $row): ?>
                <tr><td><?= e($row['product']['name']) ?><?= $row['has_recipe'] ? '' : ' <small class="text-error">no costing, so not included below</small>' ?></td><td class="num"><?= $row['qty'] ?></td><td class="num"><?= $row['batches'] ?><?= $row['yield'] > 1 ? ' <small class="muted">(makes ' . $row['batches'] * $row['yield'] . ')</small>' : '' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

        <?php foreach (['ingredients' => 'Ingredients', 'packaging' => 'Packaging'] as $kind => $label): if (empty($shopping[$kind])) continue; ?>
            <h3><?= $label ?></h3>
            <div class="table-scroll"><table class="table">
                <thead><tr><th><?= $label ?></th><th class="num">Needed</th><th class="num">In stock</th><th class="num">To buy</th><th class="num">Packs to buy</th><th class="num">Cost used</th></tr></thead>
                <tbody>
                <?php foreach ($shopping[$kind] as $row): $u = $row['item']['unit']; ?>
                    <tr class="<?= $row['short'] > 0 ? 'row-new' : '' ?>">
                        <td><?= e($row['item']['name']) ?><?= $row['item']['supplier'] ? ' <small class="muted">' . e($row['item']['supplier']) . '</small>' : '' ?></td>
                        <td class="num"><?= fin_amount($row['amount'], $u) ?></td>
                        <td class="num"><?= fin_amount($row['item']['on_hand'], $u) ?></td>
                        <td class="num"><?= $row['short'] > 0 ? '<strong>' . fin_amount($row['short'], $u) . '</strong>' : '✓' ?></td>
                        <td class="num"><?= $row['packs'] ? $row['packs'] . ' × ' . fin_amount($row['item']['pack_size'], $u) : '—' ?></td>
                        <td class="num"><?= fin_money($row['cost']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endforeach; ?>

        <div class="stat-row">
            <div class="stat"><span>Ingredients &amp; packaging used</span><strong><?= fin_money($totalCost) ?></strong></div>
            <div class="stat"><span>Shopping to buy</span><strong><?= fin_money($buyCost) ?></strong><small>full packs</small></div>
        </div>
        <p class="muted small">"In stock" comes from the amounts on the <a href="finance.php?view=costs">ingredients &amp; packaging</a> page. Remember to record what you buy under <a href="finance.php?view=expenses">Expenses</a>.</p>
    </section>
<?php elseif (isset($_GET['from'])): ?>
    <div class="panel"><p class="muted empty">There are no paid orders waiting to be made.</p></div>
<?php endif; ?>
