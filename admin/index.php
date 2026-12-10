<?php
require '../includes/auth.php'; require_admin();
require_once '../includes/social_lib.php';
function save_image(array $f): string {
  if ($f['error'] !== UPLOAD_ERR_OK) throw new Exception('Upload failed (code '.$f['error'].'). Try a smaller image.');
  if ($f['size'] > 6*1024*1024) throw new Exception('Image is over 6 MB. Resize it and try again.');
  $info = @getimagesize($f['tmp_name']);
  $ext = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_WEBP=>'webp'][$info[2] ?? 0] ?? null;
  if (!$ext) throw new Exception('Only JPG, PNG or WebP images are allowed.');
  $name = 'uploads/'.bin2hex(random_bytes(8)).'.'.$ext;
  if (!move_uploaded_file($f['tmp_name'], __DIR__.'/../'.$name)) throw new Exception('Could not save the file.');
  return $name;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf(); $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
  try {
    if ($a === 'upload') {
      $title = trim($_POST['title'] ?? ''); if ($title === '') throw new Exception('Give the photo a title (used as its description).');
      $path = save_image($_FILES['photo'] ?? ['error'=>UPLOAD_ERR_NO_FILE]);
      db()->prepare('INSERT INTO gallery (title,image_path,category,featured) VALUES (?,?,?,?)')
        ->execute([$title, $path, trim($_POST['category'] ?? '') ?: 'Cakes', isset($_POST['featured']) ? 1 : 0]);
      $soc = !empty($_POST['share_social']) ? ck_soc_share('gallery', $title, 'New in the gallery: ' . $title, 'gallery.php', $path) : '';
      flash('Photo added. It is live on the site now.' . ($soc !== '' ? ' ' . $soc : ''));
    } elseif ($a === 'visible' || $a === 'featured') {
      $col = $a; db()->prepare("UPDATE gallery SET $col = 1 - $col WHERE id=?")->execute([$id]); flash('Updated.');
    } elseif ($a === 'delete') {
      $st = db()->prepare('SELECT image_path FROM gallery WHERE id=?'); $st->execute([$id]); $p = $st->fetchColumn();
      if ($p && preg_match('#^uploads/[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp)$#', $p) && is_file(__DIR__.'/../'.$p)) unlink(__DIR__.'/../'.$p);
      db()->prepare('DELETE FROM gallery WHERE id=?')->execute([$id]); flash('Photo deleted.');
    }
  } catch (Exception $ex) { flash($ex->getMessage()); }
  header('Location: index.php'); exit;
}
$rows = db()->query('SELECT * FROM gallery ORDER BY sort_order, id DESC')->fetchAll();
admin_head('Photos'); ?>
<h1>Gallery photos</h1>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
<h2>Add a photo</h2>
<label>Photo (JPG, PNG or WebP, max 6 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
<label>Title<input name="title" maxlength="120" required></label>
<label>Category<input name="category" list="cats" placeholder="Cakes" maxlength="60"></label>
<datalist id="cats"><?php foreach (db()->query('SELECT DISTINCT category FROM gallery') as $c) echo '<option value="'.e($c['category']).'">'; ?></datalist>
<label class="chk"><input type="checkbox" name="featured"> Show on the homepage</label>
<?= ck_soc_checkbox('gallery') ?>
<button class="btn">Upload</button></form>
<div class="grid">
<?php foreach ($rows as $r): ?>
<div class="card item<?= $r['visible'] ? '' : ' hidden' ?>">
  <img src="../<?= e($r['image_path']) ?>" alt="<?= e($r['title']) ?>" loading="lazy">
  <p><strong><?= e($r['title']) ?></strong><br><small><?= e($r['category']) ?><?= $r['featured'] ? ' · Homepage' : '' ?><?= $r['visible'] ? '' : ' · Hidden' ?></small></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <button class="btn sm" name="action" value="visible"><?= $r['visible'] ? 'Hide' : 'Show' ?></button>
    <button class="btn sm" name="action" value="featured"><?= $r['featured'] ? 'Unfeature' : 'Feature' ?></button>
    <button class="btn sm danger" name="action" value="delete" onclick="return confirm('Delete this photo for good?')">Delete</button></form>
</div>
<?php endforeach; if (!$rows) echo '<p>No photos yet. Add your first one above.</p>'; ?>
</div>
<?php admin_foot();
