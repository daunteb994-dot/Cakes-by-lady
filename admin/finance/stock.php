<?php
defined('IN_FINANCE') or exit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $errors = [];
    $save = db()->prepare('INSERT INTO fin_stock (product_id, stock) VALUES (?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
    foreach ($products as $p) {
        $value = trim((string) ($_POST['stock'][$p['id']] ?? ''));
        if ($value !== '' && !ctype_digit($value)) {
            $errors[] = $p['name'] . ': stock must be a whole number.';
            continue;
        }
        $save->execute([$p['id'], $value === '' ? null : (int) $value]);
    }
    $s['low_stock_threshold'] = max(1, (int) ($_POST['threshold'] ?? 3));
    fin_save_settings(['low_stock_threshold' => $s['low_stock_threshold']]);
    $low = fin_check_low_stock();
    fin_redirect('finance.php?view=stock', $errors ? implode("\n", $errors) : 'Stock saved.' . ($low ? ' ' . count($low) . ' product(s) are now low on stock' . ($s['alert_email'] !== '' || $s['alert_phone'] !== '' ? '; an alert has been sent.' : '.') : ''), $errors ? 'error' : 'success');
}

$threshold = (int) $s['low_stock_threshold'];
fin_head('Stock', 'stock');
?>
<div class="page-head">
    <div><h1>Stock</h1><p class="muted">How many of each ready-made product you have to sell. Stock goes down when a website payment goes through or you record a sale, and back up if an order is cancelled.</p></div>
</div>

<form method="post" class="panel form">
    <?= csrf_field() ?>
    <label class="threshold">Send a low stock alert when a product drops below
        <input name="threshold" type="number" min="1" value="<?= $threshold ?>"> pieces
    </label>
    <div class="table-scroll"><table class="table">
        <thead><tr><th>Product</th><th class="num">Price</th><th>Pieces in stock</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($products as $p): $tracked = fin_tracked($p); $n = $p['stock']; ?>
            <tr>
                <td><strong><?= e($p['name']) ?></strong><br><small class="muted"><?= e($p['category']) ?><?= $p['visible'] ? '' : ' · hidden on the website' ?></small></td>
                <td class="num"><?= fin_money($p['price']) ?></td>
                <td>
                    <div class="stepper">
                        <button type="button" class="icon-btn" data-step="-1" aria-label="One less <?= e($p['name']) ?>">−</button>
                        <input name="stock[<?= $p['id'] ?>]" type="number" min="0" value="<?= $tracked ? $n : '' ?>" placeholder="Not tracked" aria-label="Stock of <?= e($p['name']) ?>">
                        <button type="button" class="icon-btn" data-step="1" aria-label="One more <?= e($p['name']) ?>">+</button>
                    </div>
                </td>
                <td>
                    <?php if (!$tracked): ?><span class="muted small">Made to order</span>
                    <?php elseif ($n === 0): ?><span class="pill pill-cancelled">Sold out</span>
                    <?php elseif ($n < $threshold): ?><span class="pill pill-unpaid">Low</span>
                    <?php else: ?><span class="pill pill-paid">OK</span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$products): ?><tr><td colspan="4" class="muted">No products yet. Add them on the main admin's Products page.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <p class="muted small">Leave a box empty for cakes you make to order. A product with 0 in stock can't be added to the basket, and customers can't buy more than you have.</p>
    <div class="save-bar"><button class="btn">Save stock</button></div>
</form>
<script>
    document.querySelectorAll('.stepper').forEach(function (box) {
        var input = box.querySelector('input');
        box.querySelectorAll('[data-step]').forEach(function (b) {
            b.addEventListener('click', function () {
                input.value = Math.max(0, (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10));
            });
        });
    });
</script>
