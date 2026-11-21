<?php
require '../includes/cart_lib.php'; require '../includes/stripe.php'; require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf(); $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
  if ($a === 'sync') {
    try { flash('Stripe says this order is: '.order_sync($id).'.'); } catch (Throwable $t) { flash('Could not check with Stripe: '.$t->getMessage()); }
  } elseif ($a === 'done') { db()->prepare("UPDATE orders SET fulfilled = 1 - fulfilled WHERE id=? AND status='paid'")->execute([$id]); flash('Updated.'); }
  header('Location: orders.php'); exit;
}
admin_head('Orders'); ?>
<h1>Online orders</h1>
<?php if (!stripe_ready()): ?><p class="flash err">Online payment is not switched on. Create <code>includes/stripe_config.php</code> from <code>stripe_config.sample.php</code> and add your Stripe secret key.</p><?php endif; ?>
<p>A basket becomes <strong>paid</strong> when the customer returns to the site after paying. If someone pays but closes the page early, the order stays <strong>pending</strong>: press "Check payment with Stripe" to update it, and compare with your Stripe Dashboard.</p>
<?php $orders = rows('SELECT * FROM orders ORDER BY id DESC LIMIT 80'); $itq = db()->prepare('SELECT * FROM order_items WHERE order_id=?');
foreach ($orders as $o): $itq->execute([$o['id']]); $items = $itq->fetchAll(); ?>
<div class="card<?= $o['status'] === 'cancelled' ? ' hidden' : '' ?>">
  <p><strong>CK<?= str_pad((string)$o['id'], 5, '0', STR_PAD_LEFT) ?></strong> · <?= e($o['created']) ?> · <strong><?= e(strtoupper($o['status'])) ?></strong><?= $o['fulfilled'] ? ' · fulfilled' : '' ?> · <strong><?= e(money((int)$o['total_pence'])) ?></strong>
  <?php if ($o['customer_email'] || $o['customer_name']): ?><br><?= e($o['customer_name']) ?> · <a href="mailto:<?= e($o['customer_email']) ?>"><?= e($o['customer_email']) ?></a><?= $o['phone'] ? ' · '.e($o['phone']) : '' ?><?php endif; ?></p>
  <ul><?php foreach ($items as $i): ?><li><?= (int)$i['qty'] ?> × <?= e($i['title']) ?> (<?= e(money((int)$i['unit_pence'])) ?> each)</li><?php endforeach; ?></ul>
  <?php if ($o['notes']): ?><p><em>Notes:</em> <?= nl2br(e($o['notes'])) ?></p><?php endif; ?>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
    <?php if ($o['status'] === 'pending' && stripe_ready()): ?><button class="btn sm" name="action" value="sync">Check payment with Stripe</button><?php endif; ?>
    <?php if ($o['status'] === 'paid'): ?><button class="btn sm" name="action" value="done"><?= $o['fulfilled'] ? 'Mark not fulfilled' : 'Mark fulfilled' ?></button><?php endif; ?></form>
</div>
<?php endforeach; if (!$orders) echo '<p>No orders yet.</p>'; ?>
<?php admin_foot();
