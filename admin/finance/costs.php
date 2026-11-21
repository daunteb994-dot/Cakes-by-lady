<?php
defined('IN_FINANCE') or exit;

$kinds = [
    'ingredients' => ['db' => 'ingredient', 'title' => 'Ingredients', 'singular' => 'ingredient', 'example' => 'e.g. Self-raising flour'],
    'packaging'   => ['db' => 'packaging', 'title' => 'Packaging', 'singular' => 'packaging item', 'example' => 'e.g. 10" cake box'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $kind = $_POST['kind'] ?? '';
    if (isset($kinds[$kind])) {
        $pdo = db();
        $existing = array_column($finance[$kind], null, 'id');
        $ins = $pdo->prepare('INSERT INTO fin_items (kind, name, unit, pack_size, pack_price, on_hand, supplier) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $upd = $pdo->prepare('UPDATE fin_items SET name = ?, unit = ?, pack_size = ?, pack_price = ?, on_hand = ?, supplier = ? WHERE id = ? AND kind = ?');
        $del = $pdo->prepare('DELETE FROM fin_items WHERE id = ? AND kind = ?');
        $delLines = $pdo->prepare('DELETE FROM fin_recipe_lines WHERE item_id = ?');
        foreach ((array) ($_POST['rows'] ?? []) as $row) {
            $id = (int) ($row['id'] ?? 0);
            $name = mb_substr(trim((string) ($row['name'] ?? '')), 0, 160);
            if ($id && !isset($existing[$id])) continue;
            if ($id && (!empty($row['delete']) || $name === '')) {
                $del->execute([$id, $kinds[$kind]['db']]);
                $delLines->execute([$id]);
                continue;
            }
            if ($name === '') continue;
            $vals = [
                $name,
                isset(FIN_UNITS[$row['unit'] ?? '']) ? $row['unit'] : 'each',
                max(0, (float) ($row['pack_size'] ?? 0)),
                max(0, round((float) ($row['pack_price'] ?? 0), 2)),
                max(0, (float) ($row['on_hand'] ?? 0)),
                mb_substr(trim((string) ($row['supplier'] ?? '')), 0, 160),
            ];
            $id ? $upd->execute([...$vals, $id, $kinds[$kind]['db']]) : $ins->execute([$kinds[$kind]['db'], ...$vals]);
        }
        fin_redirect('finance.php?view=costs#' . $kind, $kinds[$kind]['title'] . ' saved.');
    }
}

fin_head('Ingredients & packaging', 'costs');
?>
<div class="page-head">
    <div><h1>Ingredients &amp; packaging</h1><p class="muted">Enter what you pay and how much you get. The site works out the cost per gram, millilitre or item, and uses it to cost every cake.</p></div>
    <a class="btn btn-light" href="finance.php?view=recipes">Product costing →</a>
</div>

<?php foreach ($kinds as $kind => $k): $rows = $finance[$kind]; ?>
    <form method="post" class="panel form cost-table" id="<?= $kind ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="kind" value="<?= $kind ?>">
        <h2><?= $k['title'] ?></h2>
        <div class="table-scroll">
            <table class="table edit-table">
                <thead><tr><th>Name</th><th>Unit</th><th>Pack size</th><th>Pack price (£)</th><th>Cost per unit</th><th>In stock <small>(units)</small></th><th>Supplier</th><th>Remove</th></tr></thead>
                <tbody>
                <?php foreach (array_merge($rows, array_fill(0, 3, ['id' => 0, 'name' => '', 'unit' => $kind === 'packaging' ? 'each' : 'g', 'pack_size' => '', 'pack_price' => '', 'on_hand' => '', 'supplier' => ''])) as $i => $r): ?>
                    <tr class="<?= $r['id'] ? '' : 'new-row' ?>">
                        <td><input type="hidden" name="rows[<?= $i ?>][id]" value="<?= (int) $r['id'] ?>"><input name="rows[<?= $i ?>][name]" value="<?= e($r['name']) ?>" placeholder="<?= $r['id'] ? '' : e($k['example']) ?>" aria-label="Name"></td>
                        <td><select name="rows[<?= $i ?>][unit]" aria-label="Unit"><?php foreach (FIN_UNITS as $u => $label): ?><option value="<?= $u ?>" <?= $r['unit'] === $u ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></td>
                        <td><input name="rows[<?= $i ?>][pack_size]" type="number" step="any" min="0" value="<?= $r['id'] ? e(fin_num($r['pack_size'], 3)) : '' ?>" placeholder="1500" aria-label="Pack size"></td>
                        <td><input name="rows[<?= $i ?>][pack_price]" type="number" step="0.01" min="0" value="<?= $r['id'] ? e(number_format($r['pack_price'], 2, '.', '')) : '' ?>" placeholder="1.20" aria-label="Pack price"></td>
                        <td class="num muted"><?= $r['id'] ? '£' . fin_num(fin_unit_cost($r), 4) . ' / ' . e($r['unit']) : '' ?></td>
                        <td><input name="rows[<?= $i ?>][on_hand]" type="number" step="any" min="0" value="<?= $r['id'] ? e(fin_num($r['on_hand'], 3)) : '' ?>" aria-label="In stock"></td>
                        <td><input name="rows[<?= $i ?>][supplier]" value="<?= e($r['supplier']) ?>" aria-label="Supplier"></td>
                        <td class="center"><?php if ($r['id']): ?><input type="checkbox" name="rows[<?= $i ?>][delete]" value="1" aria-label="Remove <?= e($r['name']) ?>"><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted small">Example: a 1.5 kg bag of flour for £1.20 → unit <strong>g</strong>, pack size <strong>1500</strong>, pack price <strong>1.20</strong>. Use <strong>each</strong> for things you count, like eggs, cake boards or boxes. Empty rows at the bottom add new <?= $k['singular'] ?>s; save to get more.</p>
        <div class="save-bar"><button class="btn">Save <?= strtolower($k['title']) ?></button></div>
    </form>
<?php endforeach; ?>
