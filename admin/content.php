<?php
require '../includes/auth.php'; require_admin();
$keys = ['phone','email','facebook','instagram','tiktok','linkedin'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf(); $a = $_POST['action'] ?? '';
  if ($a === 'page') {
    db()->prepare('UPDATE pages SET title=?, body=? WHERE slug=?')->execute([trim($_POST['title']), trim($_POST['body']), $_POST['slug']]); flash('Page saved.');
  } elseif ($a === 'settings') {
    $up = db()->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
    foreach ($keys as $k) { $v = trim($_POST['s'][$k] ?? '');
      if ($k === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) continue;
      if (in_array($k, ['facebook','instagram','tiktok','linkedin']) && $v !== '' && !preg_match('#^https?://#', $v)) continue;
      $up->execute([$k, $v]); }
    flash('Contact details saved.');
  } elseif ($a === 'hours') {
    $up = db()->prepare('UPDATE opening_hours SET label=?, hours=? WHERE id=?');
    foreach ($_POST['h'] ?? [] as $id => $h) $up->execute([trim($h['label']), trim($h['hours']), (int)$id]); flash('Opening hours saved.');
  } elseif ($a === 'review_add') {
    db()->prepare('INSERT INTO reviews (name,quote,rating) VALUES (?,?,?)')->execute([trim($_POST['name']), trim($_POST['quote']), max(1, min(5, (int)$_POST['rating']))]); flash('Review added.');
  } elseif ($a === 'review_del') {
    db()->prepare('DELETE FROM reviews WHERE id=?')->execute([(int)$_POST['id']]); flash('Review removed.');
  }
  header('Location: content.php'); exit;
}
$pages = db()->query('SELECT * FROM pages')->fetchAll();
admin_head('Pages & details'); ?>
<h1>Pages &amp; details</h1>
<p>Write in plain text. Leave a blank line between paragraphs. Changes go live straight away.</p>
<?php foreach ($pages as $p): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="page"><input type="hidden" name="slug" value="<?= e($p['slug']) ?>">
<h2><?= e(ucfirst($p['slug'])) ?> page</h2>
<label>Heading<input name="title" value="<?= e($p['title']) ?>" maxlength="120" required></label>
<label>Text<textarea name="body" rows="8"><?= e($p['body']) ?></textarea></label><button class="btn">Save page</button></form>
<?php endforeach; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="settings"><h2>Contact &amp; social links</h2>
<?php foreach ($keys as $k): ?><label><?= e(ucfirst($k)) ?><input name="s[<?= $k ?>]" value="<?= e(setting($k)) ?>"></label><?php endforeach; ?>
<p><small>Social links must start with https://. More platforms, and auto-posting, are on the <a href="social.php">Social media</a> page.</small></p><button class="btn">Save details</button></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="hours"><h2>Opening hours</h2>
<?php foreach (db()->query('SELECT * FROM opening_hours ORDER BY sort_order') as $h): ?>
<div class="row"><input name="h[<?= (int)$h['id'] ?>][label]" value="<?= e($h['label']) ?>" aria-label="Days"><input name="h[<?= (int)$h['id'] ?>][hours]" value="<?= e($h['hours']) ?>" aria-label="Hours"></div><?php endforeach; ?>
<button class="btn">Save hours</button></form>
<div class="card"><h2>Reviews</h2>
<?php foreach (db()->query('SELECT * FROM reviews ORDER BY id DESC') as $r): ?>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><span><?= e($r['name']) ?>: <?= e($r['quote']) ?></span>
<button class="btn sm danger" name="action" value="review_del" onclick="return confirm('Remove this review?')">Remove</button></form><?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review_add"><h3>Add a review</h3>
<label>Name<input name="name" maxlength="80" required></label><label>Review<textarea name="quote" rows="3" required></textarea></label>
<label>Stars (1-5)<input type="number" name="rating" min="1" max="5" value="5"></label><button class="btn">Add review</button></form></div>
<?php admin_foot();
