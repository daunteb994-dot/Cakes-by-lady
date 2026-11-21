<?php
require 'includes/auth.php';
$title = "Customise a cake | Cakes by Lady";
$opts = []; foreach (rows('SELECT grp,label FROM cake_options WHERE visible=1 ORDER BY sort_order, id') as $o) $opts[$o['grp']][] = $o['label'];
$cats = array_column(rows('SELECT slug,name FROM shop_categories WHERE visible=1 ORDER BY sort_order, id'), 'name', 'slug');
$err = ''; $done = false;
$pick = fn($g) => in_array($_POST[$g] ?? '', $opts[$g] ?? [], true) ? $_POST[$g] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $by = $_POST['needed_by'] ?? '';
  if (!empty($_POST['website'])) { $done = true; }
  elseif (time() - ($_SESSION['last_req'] ?? 0) < 60) { $err = 'Please wait a minute before sending another request.'; }
  elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = 'Please add your name and a valid email address.'; }
  elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $by) || $by < date('Y-m-d')) { $err = 'Please choose the date you need the cake (today or later).'; }
  else {
    $lines = [];
    foreach (['size'=>'Size','shape'=>'Shape','flavour'=>'Sponge','filling'=>'Filling','finish'=>'Finish'] as $g => $l) if ($v = $pick($g)) $lines[] = "$l: $v";
    $decs = array_values(array_intersect((array)($_POST['decor'] ?? []), $opts['decoration'] ?? []));
    if ($decs) $lines[] = 'Decorations: '.implode(', ', $decs);
    foreach (['colours'=>'Colours / theme','message'=>'Message on cake','allergies'=>'Allergies','notes'=>'Notes'] as $k => $l)
      if (($v = trim((string)($_POST[$k] ?? ''))) !== '') $lines[] = "$l: ".mb_substr($v, 0, 500);
    if (!empty($_POST['gf'])) $lines[] = 'GLUTEN-FREE requested';
    db()->prepare('INSERT INTO cake_requests (name,email,phone,needed_by,occasion,details) VALUES (?,?,?,?,?,?)')
      ->execute([mb_substr($name,0,80), $email, mb_substr(trim($_POST['phone'] ?? ''),0,30), $by, $cats[$_POST['occasion'] ?? ''] ?? 'Other', implode("\n", $lines)]);
    $_SESSION['last_req'] = time(); $done = true;
  }
}
$sel = $_POST['occasion'] ?? ($_GET['type'] ?? '');
function sel(string $g, string $label, array $opts): void { if (empty($opts[$g])) return;
  echo '<label>'.e($label).'<select name="'.e($g).'"><option value="">No preference</option>';
  foreach ($opts[$g] as $o) echo '<option'.(($_POST[$g] ?? '') === $o ? ' selected' : '').'>'.e($o).'</option>';
  echo '</select></label>'; }
require 'includes/header.php'; ?>
<section class="form">
<?php if ($done): ?>
  <h1>Thank you!</h1><p>Your cake request has been sent. We'll be in touch by email or phone to talk through the design and give you a quote.</p>
  <p><a class="btn" href="shop.php">Back to the shop</a></p>
<?php else: ?>
  <h1>Customise your cake</h1><p>Choose what you like and leave the rest to us. This is a request, not an order, and we'll confirm details and a quote with you.</p>
  <?php if ($err): ?><p class="flash err" role="alert"><?= e($err) ?></p><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <div class="hp" aria-hidden="true"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
    <fieldset><legend>The cake</legend>
      <label>Occasion<select name="occasion"><option value="">Other</option><?php foreach ($cats as $s => $n): ?><option value="<?= e($s) ?>" <?= $sel === $s ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
      <?php sel('size','Size',$opts); sel('shape','Shape',$opts); sel('flavour','Sponge flavour',$opts); sel('filling','Filling',$opts); sel('finish','Finish',$opts); ?>
      <label class="chk"><input type="checkbox" name="gf" value="1" <?= !empty($_POST['gf']) ? 'checked' : '' ?>> Gluten-free</label>
    </fieldset>
    <?php if (!empty($opts['decoration'])): ?><fieldset><legend>Decorations</legend><div class="checks">
      <?php foreach ($opts['decoration'] as $d): ?><label><input type="checkbox" name="decor[]" value="<?= e($d) ?>" <?= in_array($d, (array)($_POST['decor'] ?? []), true) ? 'checked' : '' ?>> <?= e($d) ?></label><?php endforeach; ?></div></fieldset><?php endif; ?>
    <fieldset><legend>Details</legend>
      <label>Colours or theme<input name="colours" maxlength="200" value="<?= e($_POST['colours'] ?? '') ?>"></label>
      <label>Message on the cake<input name="message" maxlength="60" value="<?= e($_POST['message'] ?? '') ?>"></label>
      <label>Allergies or dietary needs<input name="allergies" maxlength="200" value="<?= e($_POST['allergies'] ?? '') ?>"></label>
      <label>Anything else (ideas, inspiration, number of guests)<textarea name="notes" rows="4" maxlength="500"><?= e($_POST['notes'] ?? '') ?></textarea></label>
    </fieldset>
    <fieldset><legend>About you</legend>
      <label>Your name<input name="name" required maxlength="80" value="<?= e($_POST['name'] ?? '') ?>"></label>
      <label>Email<input type="email" name="email" required maxlength="120" value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label>Phone (optional)<input name="phone" maxlength="30" value="<?= e($_POST['phone'] ?? '') ?>"></label>
      <label>Date needed<input type="date" name="needed_by" required min="<?= date('Y-m-d') ?>" value="<?= e($_POST['needed_by'] ?? '') ?>"></label>
    </fieldset>
    <button class="btn">Send request</button>
  </form>
<?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>
