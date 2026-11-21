<?php
require '../includes/auth.php'; require_admin();
function pence(string $v): ?int { $v = str_replace(['£', ','], '', trim($v)); return (is_numeric($v) && (float)$v > 0) ? (int)round((float)$v * 100) : null; }
function f(string $k, int $max = 200): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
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
    if ($a === 'add') {
      $p = pence(f('price_gbp', 10));
      if (f('name') === '' || $p === null) throw new Exception('A product needs a name and a price above £0.');
      $img = (!empty($_FILES['photo']['name'])) ? save_image($_FILES['photo']) : '';
      db()->prepare('INSERT INTO products (name,description,price_pence,image_path,sort_order) VALUES (?,?,?,?,99)')->execute([f('name',120), f('description',400), $p, $img]);
      flash('Product added. It is live in the shop now.');
    } elseif ($a === 'save') {
      $p = pence(f('price_gbp', 10));
      if (f('name') === '' || $p === null) throw new Exception('A product needs a name and a price above £0.');
      db()->prepare('UPDATE products SET name=?, description=?, price_pence=? WHERE id=?')->execute([f('name',120), f('description',400), $p, $id]);
      flash('Product saved.');
    } elseif ($a === 'toggle') { db()->prepare('UPDATE products SET visible = 1 - visible WHERE id=?')->execute([$id]); flash('Updated.'); }
    elseif ($a === 'del') { db()->prepare('DELETE FROM products WHERE id=?')->execute([$id]); flash('Product deleted. Past orders keep their details.'); }
  } catch (Exception $ex) { flash($ex->getMessage()); }
  header('Location: products.php'); exit;
}
admin_head('Products'); ?>
<h1>Shop products</h1>
<p>These appear in the shop under "Order online" with an Add to basket button. Prices are what customers pay through Stripe.</p>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="add"><h2>Add a product</h2>
  <label>Name<input name="name" maxlength="120" required></label>
  <label>Description<textarea name="description" rows="2" maxlength="400"></textarea></label>
  <label>Price in £ (for example 11.99)<input name="price_gbp" inputmode="decimal" maxlength="10" required></label>
  <label>Photo (JPG, PNG or WebP, max 6 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
  <button class="btn">Add product</button></form>
<?php foreach (rows('SELECT * FROM products ORDER BY sort_order, id') as $r): ?>
<form method="post" class="card<?= $r['visible'] ? '' : ' hidden' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
  <?php if ($r['image_path'] && is_file(__DIR__.'/../'.$r['image_path'])): ?><img src="../<?= e($r['image_path']) ?>" alt="" style="width:90px;height:90px;object-fit:cover;border-radius:12px"><?php endif; ?>
  <label>Name<input name="name" value="<?= e($r['name']) ?>" maxlength="120"></label>
  <label>Description<textarea name="description" rows="2" maxlength="400"><?= e($r['description']) ?></textarea></label>
  <label>Price in £<input name="price_gbp" value="<?= e(number_format($r['price_pence'] / 100, 2, '.', '')) ?>" inputmode="decimal"></label>
  <button class="btn sm" name="action" value="save">Save</button>
  <button class="btn sm" name="action" value="toggle"><?= $r['visible'] ? 'Hide' : 'Show' ?></button>
  <button class="btn sm danger" name="action" value="del" onclick="return confirm('Delete this product?')">Delete</button>
</form>
<?php endforeach; ?>
<?php admin_foot();
