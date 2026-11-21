<?php
require '../includes/auth.php'; require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf(); $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
  if ($a === 'toggle') { db()->prepare("UPDATE enquiries SET status=IF(status='new','done','new') WHERE id=?")->execute([$id]); flash('Updated.'); }
  elseif ($a === 'del') { db()->prepare('DELETE FROM enquiries WHERE id=?')->execute([$id]); flash('Deleted.'); }
  header('Location: enquiries.php'); exit;
}
$filter = ($_GET['f'] ?? '') === 'new' ? "WHERE status='new'" : '';
$rows_ = rows("SELECT * FROM enquiries $filter ORDER BY id DESC LIMIT 100");
admin_head('Enquiries & callbacks'); ?>
<h1>Enquiries &amp; callbacks</h1>
<p><a class="btn sm" href="enquiries.php">All</a><a class="btn sm" href="enquiries.php?f=new">New only</a></p>
<?php foreach ($rows_ as $q): ?>
<div class="card<?= $q['status'] === 'done' ? ' hidden' : '' ?>">
  <p><span class="pill <?= $q['status'] === 'new' ? 'new' : '' ?>"><?= $q['kind'] === 'callback' ? 'Class callback' : 'General enquiry' ?></span>
  <strong><?= e($q['name']) ?></strong> · <a href="mailto:<?= e($q['email']) ?>"><?= e($q['email']) ?></a><?= $q['phone'] ? ' · <a href="tel:'.e($q['phone']).'">'.e($q['phone']).'</a>' : '' ?> · <small><?= e($q['created']) ?></small></p>
  <p><strong><?= $q['kind'] === 'callback' ? 'Class' : 'About' ?>:</strong> <?= e($q['topic']) ?>
  <?php if ($q['pref_date']): ?> · <strong>Preferred date:</strong> <?= e($q['pref_date']) ?><?php endif; ?>
  <?php if ($q['best_time']): ?> · <strong>Best time:</strong> <?= e($q['best_time']) ?><?php endif; ?></p>
  <?php if ($q['message']): ?><p><?= nl2br(e($q['message'])) ?></p><?php endif; ?>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
    <span><button class="btn sm" name="action" value="toggle"><?= $q['status'] === 'new' ? 'Mark done' : 'Mark new' ?></button>
    <a class="btn sm" href="mailto:<?= e($q['email']) ?>?subject=<?= rawurlencode("Your enquiry to Cakes by Lady") ?>">Reply by email</a></span>
    <button class="btn sm danger" name="action" value="del" onclick="return confirm('Delete this enquiry?')">Delete</button></form>
</div>
<?php endforeach; if (!$rows_) echo '<p>Nothing here yet.</p>'; ?>
<?php admin_foot();
