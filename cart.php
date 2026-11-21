<?php
require 'includes/cart_lib.php';
$title = "Your basket | Cakes by Lady";
function back_url(): string {
  $b = (string)($_POST['back'] ?? '');
  return preg_match('/^[A-Za-z0-9_\-]+\.php(\?[A-Za-z0-9_=&%\-]*)?(#[A-Za-z0-9_\-]*)?$/', $b) ? $b : 'cart.php';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf(); $a = $_POST['action'] ?? ''; $c = cart_get();
  if ($a === 'add') {
    $kind = ($_POST['kind'] ?? '') === 'e' ? 'e' : 'p'; $id = (int)($_POST['id'] ?? 0);
    $q = max(1, min(10, (int)($_POST['qty'] ?? 1))); $key = $kind.':'.$id;
    $try = cart_lines([$key => ($c[$key] ?? 0) + $q]);
    if ($try['lines']) { $c[$key] = $try['cart'][$key]; cart_set($c); flash('Added to your basket.'); }
    else { flash('Sorry, that item is not available right now.'); }
    header('Location: '.back_url()); exit;
  } elseif ($a === 'update') {
    $rm = $_POST['remove'] ?? '';
    if (is_string($rm) && $rm !== '') unset($c[$rm]);
    foreach ((array)($_POST['qty'] ?? []) as $k => $q) { if (isset($c[$k])) { if ((int)$q < 1) unset($c[$k]); else $c[$k] = (int)$q; } }
    cart_set(cart_lines($c)['cart']); flash('Basket updated.');
  } elseif ($a === 'clear') { cart_set([]); flash('Basket emptied.'); }
  header('Location: cart.php'); exit;
}
$r = cart_lines(cart_get()); cart_set($r['cart']);
$msg = flash();
require 'includes/header.php'; ?>
<style>
.bag-page{max-width:900px;margin:0 auto;padding:3rem 5vw 4rem}
.bag{margin:1.5rem 0}
.bag-row{display:grid;grid-template-columns:84px 1fr auto auto auto;gap:1rem;align-items:center;border:2px solid var(--pink);border-radius:20px;padding:.8rem 1rem;margin:.8rem 0;background:#fff;text-align:left}
.bag-row img,.bag-ph{width:84px;height:84px;border-radius:14px;object-fit:cover;background:var(--pink)}
.bag-qty{font-size:.85rem}.bag-qty input{display:block;width:72px;margin-top:.2rem;padding:.4rem .5rem;border:2px solid #e6cfe0;border-radius:10px;font:inherit}
.bag-line{font-weight:600;min-width:70px;text-align:right}
.bag-x{background:none;border:2px solid var(--ink);border-radius:50%;width:2rem;height:2rem;cursor:pointer;line-height:1;font-size:1.1rem}
.bag-total{display:flex;justify-content:space-between;font-size:1.4rem;border-top:2px solid var(--pink);padding:1rem .5rem}
.bag-page label.notes{display:block;font-weight:600;margin-top:1rem}
.bag-page textarea{display:block;width:100%;box-sizing:border-box;margin-top:.3rem;padding:.6rem .9rem;border:2px solid #e6cfe0;border-radius:14px;font:inherit}
.bag-actions{display:flex;gap:1rem;flex-wrap:wrap;margin-top:1.2rem}
.bag-actions .btn{cursor:pointer;margin:0}
.bag-secure{font-size:.9rem;opacity:.85;margin-top:1rem}
.vh{position:absolute;left:-9999px}
.flash{background:var(--ice);border:2px solid var(--ink);border-radius:12px;padding:.7rem 1rem}
@media(max-width:640px){.bag-row{grid-template-columns:64px 1fr auto}.bag-row img,.bag-ph{width:64px;height:64px}.bag-qty,.bag-line{grid-column:2}.bag-x{grid-column:3;grid-row:1}}
</style>
<section class="bag-page">
  <h1>Your basket</h1>
  <?php if ($msg): ?><p class="flash" role="status"><?= e($msg) ?></p><?php endif; ?>
  <?php if (!$r['lines']): ?>
    <p>Your basket is empty.</p>
    <p><a class="btn" href="shop.php#products">Visit the shop</a> <a class="btn pink" href="classes.php#events">See classes</a></p>
  <?php else: ?>
  <form method="post" action="cart.php"><?= csrf_field() ?><input type="hidden" name="action" value="update">
    <button type="submit" class="vh" tabindex="-1">Update basket</button>
    <div class="bag">
      <?php foreach ($r['lines'] as $l): ?>
      <div class="bag-row">
        <?php if ($l['img'] && is_file(__DIR__.'/'.$l['img'])): ?><img src="<?= e($l['img']) ?>" alt=""><?php else: ?><div class="bag-ph"></div><?php endif; ?>
        <div><strong><?= e($l['title']) ?></strong><?php if ($l['desc']): ?><br><small><?= e($l['desc']) ?></small><?php endif; ?><br><small><?= e(money($l['unit'])) ?> each</small></div>
        <label class="bag-qty">Qty<input type="number" name="qty[<?= e($l['key']) ?>]" value="<?= (int)$l['qty'] ?>" min="0" max="<?= (int)$l['max'] ?>"></label>
        <div class="bag-line"><?= e(money($l['unit'] * $l['qty'])) ?></div>
        <button type="submit" class="bag-x" name="remove" value="<?= e($l['key']) ?>" aria-label="Remove <?= e($l['title']) ?>">&times;</button>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="bag-total"><span>Total</span><strong><?= e(money($r['total'])) ?></strong></div>
    <label class="notes">Order notes <small>(optional: collection details, allergies, a message)</small>
      <textarea name="notes" rows="3" maxlength="500"></textarea></label>
    <div class="bag-actions">
      <button type="submit" class="btn">Update basket</button>
      <button type="submit" class="btn pink" formaction="checkout.php">Pay securely</button>
    </div>
    <p class="bag-secure">You will pay on Stripe's secure page by card, Apple Pay or Google Pay (shown automatically on supported devices). We never see your card details.</p>
  </form>
  <form method="post" action="cart.php" style="margin-top:1rem"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="bag-x" style="width:auto;padding:0 1rem;border-radius:999px" onclick="return confirm('Empty your basket?')">Empty basket</button></form>
  <?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>
