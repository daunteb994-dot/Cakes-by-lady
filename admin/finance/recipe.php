<?php
defined('IN_FINANCE') or exit;

$pid = (int) ($_GET['id'] ?? 0);
$product = null;
foreach ($products as $p) if ($p['id'] === $pid) $product = $p;
if (!$product) fin_redirect('finance.php?view=recipes', 'That product could not be found.', 'error');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO fin_recipes (product_id, yield_qty, other_cost) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE yield_qty = VALUES(yield_qty), other_cost = VALUES(other_cost)')
        ->execute([$pid, max(1, (int) ($_POST['yield'] ?? 1)), max(0, round((float) ($_POST['other_cost'] ?? 0), 2))]);
    $pdo->prepare('DELETE FROM fin_recipe_lines WHERE product_id = ?')->execute([$pid]);
    $ins = $pdo->prepare('INSERT INTO fin_recipe_lines (product_id, item_id, qty) VALUES (?, ?, ?)');
    foreach (['ing' => 'ingredients', 'pack' => 'packaging'] as $key => $kind) {
        foreach ((array) ($_POST[$key] ?? []) as $row) {
            $itemId = (int) ($row['id'] ?? 0);
            $qty = (float) ($row['qty'] ?? 0);
            if ($itemId && $qty > 0 && fin_find($finance[$kind], $itemId)) $ins->execute([$pid, $itemId, $qty]);
        }
    }
    $price = $_POST['price'] ?? '';
    $priceChanged = false;
    if (is_numeric($price) && $price >= 0 && (int) round($price * 100) !== (int) round($product['price'] * 100)) {
        $pdo->prepare('UPDATE products SET price_pence = ? WHERE id = ?')->execute([(int) round($price * 100), $pid]);
        $priceChanged = true;
    }
    $pdo->commit();
    fin_redirect("finance.php?view=recipe&id=$pid", 'Costing saved.' . ($priceChanged ? ' The new price is live on the website now.' : ''));
}

$c = fin_costing($product, $finance, $s);
$recipe = $c['recipe'];
$ingRows = array_merge($recipe['ingredients'], array_fill(0, 4, ['id' => 0, 'qty' => '']));
$packRows = array_merge($recipe['packaging'], array_fill(0, 2, ['id' => 0, 'qty' => '']));

fin_head('Costing: ' . $product['name'], 'recipes');
?>
<div class="page-head">
    <div>
        <a class="back-link" href="finance.php?view=recipes">← All products</a>
        <h1><?= e($product['name']) ?></h1>
        <p class="muted">Build the recipe from your ingredients and packaging to see the true cost of each item.</p>
    </div>
</div>

<div class="fin-grid wide-left">
    <form method="post" class="panel form">
        <?= csrf_field() ?>
        <div class="two-col">
            <label>One batch makes <small>how many items you sell from one batch (e.g. 12 cupcakes, or 1 cake)</small>
                <input name="yield" type="number" min="1" value="<?= (int) $recipe['yield'] ?>"></label>
            <label>Selling price (£) <small>what customers pay<?= $s['vat_registered'] ? ', including VAT' : '' ?>. Changing it updates the shop.</small>
                <input name="price" type="number" min="0" step="0.01" value="<?= e(number_format($product['price'], 2, '.', '')) ?>"></label>
        </div>

        <fieldset>
            <legend>Ingredients for one batch</legend>
            <?php if (!$finance['ingredients']): ?><p class="muted small">No ingredients yet. <a href="finance.php?view=costs">Add them first →</a></p><?php endif; ?>
            <?php foreach ($ingRows as $i => $row): ?>
                <div class="recipe-row">
                    <select name="ing[<?= $i ?>][id]" aria-label="Ingredient <?= $i + 1 ?>">
                        <option value="">— Ingredient —</option>
                        <?php foreach ($finance['ingredients'] as $ing): ?>
                            <option value="<?= $ing['id'] ?>" <?= $row['id'] === $ing['id'] ? 'selected' : '' ?>><?= e($ing['name']) ?> (<?= e($ing['unit']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <input name="ing[<?= $i ?>][qty]" type="number" step="any" min="0" value="<?= $row['id'] ? e(fin_num($row['qty'], 3)) : '' ?>" placeholder="Amount" aria-label="Amount <?= $i + 1 ?>">
                </div>
            <?php endforeach; ?>
            <p class="muted small">Amounts are in each ingredient's unit (g, ml or each). Save to get more empty rows.</p>
        </fieldset>

        <fieldset>
            <legend>Packaging for one item</legend>
            <?php foreach ($packRows as $i => $row): ?>
                <div class="recipe-row">
                    <select name="pack[<?= $i ?>][id]" aria-label="Packaging <?= $i + 1 ?>">
                        <option value="">— Packaging —</option>
                        <?php foreach ($finance['packaging'] as $pk): ?>
                            <option value="<?= $pk['id'] ?>" <?= $row['id'] === $pk['id'] ? 'selected' : '' ?>><?= e($pk['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input name="pack[<?= $i ?>][qty]" type="number" step="any" min="0" value="<?= $row['id'] ? e(fin_num($row['qty'], 3)) : '' ?>" placeholder="How many" aria-label="How many <?= $i + 1 ?>">
                </div>
            <?php endforeach; ?>
        </fieldset>

        <label>Other costs per item (£) <small>e.g. toppers, ribbon, gas/electric, a share of delivery</small>
            <input name="other_cost" type="number" step="0.01" min="0" value="<?= e(number_format($recipe['other_cost'], 2, '.', '')) ?>"></label>
        <div class="save-bar"><button class="btn">Save costing</button></div>
    </form>

    <section class="panel costing-summary">
        <h2>Per item</h2>
        <table class="table">
            <tbody>
            <?php foreach ($c['lines'] as $line): ?>
                <tr><td><?= e($line['name']) ?> <small class="muted"><?= fin_num($line['qty']) ?> <?= e($line['unit']) ?><?= $line['type'] === 'Ingredient' && $recipe['yield'] > 1 ? ' ÷ ' . (int) $recipe['yield'] : '' ?></small></td><td class="num"><?= fin_money($line['cost']) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($c['other'] > 0): ?><tr><td>Other costs</td><td class="num"><?= fin_money($c['other']) ?></td></tr><?php endif; ?>
            <tr class="total-row"><td>Cost to make</td><td class="num"><?= fin_money($c['cost']) ?></td></tr>
            <tr><td>Selling price</td><td class="num"><?= fin_money($c['price']) ?></td></tr>
            <?php if ($s['vat_registered']): ?><tr><td>VAT to pay HMRC</td><td class="num">−<?= fin_money($c['vat']) ?></td></tr><?php endif; ?>
            <tr class="total-row <?= $c['profit'] < 0 ? 'text-error' : 'text-good' ?>"><td>Profit per item</td><td class="num"><?= fin_money($c['profit']) ?></td></tr>
            <tr><td>Margin</td><td class="num"><?= round($c['margin']) ?>%</td></tr>
            </tbody>
        </table>
        <p class="suggest">For a <?= fin_num($s['target_margin']) ?>% margin, charge about <strong><?= fin_money($c['suggested']) ?></strong>.</p>
        <p class="muted small">Stripe card fees are not included here; add them under Expenses.</p>
    </section>
</div>
