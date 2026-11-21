<?php
require '../includes/cart_lib.php'; require_admin();
function cnt(string $sql): int { $r = rows($sql); return $r ? (int)array_values($r[0])[0] : -1; }
function cnt_new(string $table): int { $n = cnt("SELECT COUNT(*) FROM $table WHERE ck_done = 0"); return $n >= 0 ? $n : max(0, cnt("SELECT COUNT(*) FROM $table")); }
$tiles = [
  ['Paid orders to fulfil', max(0, cnt("SELECT COUNT(*) FROM orders WHERE status='paid' AND fulfilled=0")), 'orders.php', 'good'],
  ['General enquiries', cnt_new('contact_messages'), 'enquiries.php', ''],
  ['Class callback requests', cnt_new('class_callback_requests'), 'enquiries.php?v=callbacks', ''],
  ['Class booking requests', max(0, cnt("SELECT COUNT(*) FROM event_bookings WHERE status='new'")), 'classes.php', ''],
  ['New cake requests', max(0, cnt("SELECT COUNT(*) FROM cake_requests WHERE status='new'")), 'shop.php', ''],
  ['Upcoming events', max(0, cnt("SELECT COUNT(*) FROM events WHERE visible=1 AND event_date >= CURDATE()")), 'classes.php', ''],
  ['Products needing allergen check', max(0, cnt("SELECT COUNT(*) FROM products WHERE visible=1 AND allergen_checked=0")), 'products.php', 'warn'],
];
$orders = rows("SELECT id,created,customer_name,total_pence FROM orders WHERE status='paid' ORDER BY id DESC LIMIT 5");
$msgs = rows('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 5');
$cbs = rows('SELECT c.*, t.title AS class_title FROM class_callback_requests c LEFT JOIN class_types t ON t.id=c.class_type_id ORDER BY c.id DESC LIMIT 5');
admin_head('Dashboard'); ?>
<h1>Welcome back</h1>
<p>Here is what needs your attention today.</p>
<div class="tiles">
  <?php foreach ($tiles as $t): ?><a class="tile <?= ($t[1] > 0 && $t[3] === 'warn') ? 'warn' : (($t[1] > 0 && $t[3] === 'good') ? 'good' : '') ?>" href="<?= e($t[2]) ?>"><b><?= (int)$t[1] ?></b><span><?= e($t[0]) ?></span></a><?php endforeach; ?>
</div>
<div class="card"><h2>Quick actions</h2>
  <a class="btn" href="index.php">Add a gallery photo</a><a class="btn" href="products.php">Add a product</a><a class="btn" href="classes.php">Add an event</a><a class="btn" href="lessons.php">Lesson plans</a><a class="btn" href="terms.php">Edit terms</a><a class="btn" href="content.php">Edit pages</a></div>
<div class="card"><h2>Latest paid orders</h2>
  <?php if (!$orders): ?><p>No paid orders yet.</p><?php else: ?><table><tr><th>Order</th><th>Date</th><th>Customer</th><th>Total</th></tr>
    <?php foreach ($orders as $o): ?><tr><td>CK<?= str_pad((string)$o['id'], 5, '0', STR_PAD_LEFT) ?></td><td><?= e($o['created']) ?></td><td><?= e($o['customer_name']) ?></td><td><?= e(money((int)$o['total_pence'])) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<div class="card"><h2>Latest enquiries</h2>
  <?php if (!$msgs): ?><p>No enquiries yet.</p><?php else: ?><table><tr><th>From</th><th>About</th><th>Date</th></tr>
    <?php foreach ($msgs as $q): ?><tr><td><?= e((string)$q['name']) ?></td><td><?= e((string)($q['enquiry_type'] ?? '')) ?></td><td><?= e((string)($q['created_at'] ?? '')) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<div class="card"><h2>Latest class callback requests</h2>
  <?php if (!$cbs): ?><p>No callback requests yet.</p><?php else: ?><table><tr><th>From</th><th>Class</th><th>Phone</th><th>Date</th></tr>
    <?php foreach ($cbs as $q): ?><tr><td><?= e((string)$q['name']) ?></td><td><?= e((string)($q['class_title'] ?? 'Not sure yet')) ?></td><td><?= e((string)$q['phone']) ?></td><td><?= e((string)($q['created_at'] ?? '')) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<?php admin_foot();
