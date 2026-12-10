<?php
require '../includes/auth.php'; require_admin();
require_once '../includes/social_lib.php';
$T = ['events', 'class_types', 'venues'];
$hints = [
  'Public liability insurance' => 'e.g. Insured with [provider], £[amount] public liability cover',
  'Food hygiene rating'        => 'e.g. Rated [number] by [local authority] on [date]',
  'Food hygiene training'      => 'e.g. Level 2 Food Hygiene certificate, [year]',
  'DBS / background checks'    => 'e.g. Enhanced DBS check, certificate dated [date]',
  'Safeguarding'               => 'e.g. Safeguarding policy available on request',
  'Allergen management'        => 'e.g. Allergen information provided for every session',
  'Risk assessments'           => 'e.g. Written risk assessment provided for school visits',
];
function f(string $k, int $max = 200): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
function tm(string $v): ?string { return preg_match('/^\d{2}:\d{2}$/', $v) ? $v : null; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf(); $a = $_POST['action'] ?? ''; $t = $_POST['t'] ?? ''; $id = (int)($_POST['id'] ?? 0);
  if ($a === 'trust_save') {
    $up = db()->prepare('UPDATE trust_items SET detail=? WHERE id=?');
    foreach ((array)($_POST['trust'] ?? []) as $tid => $txt) $up->execute([mb_substr(trim((string)$txt), 0, 400), (int)$tid]);
    flash('Safety & credentials saved. Only the lines you filled in are shown on the Classes page.');
  } elseif ($a === 'book_toggle') { db()->prepare("UPDATE event_bookings SET status=IF(status='new','done','new') WHERE id=?")->execute([$id]); flash('Updated.'); }
  elseif ($a === 'book_del') { db()->prepare('DELETE FROM event_bookings WHERE id=?')->execute([$id]); flash('Booking request deleted.'); }
  elseif (in_array($t, $T, true)) {
    if ($a === 'toggle') { db()->prepare("UPDATE `$t` SET visible = 1 - visible WHERE id=?")->execute([$id]); flash('Updated.'); }
    elseif ($a === 'del') { db()->prepare("DELETE FROM `$t` WHERE id=?")->execute([$id]); flash('Deleted.'); }
    elseif ($a === 'add' && $t === 'events') {
      if (f('title') === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', f('event_date', 10))) { flash('An event needs a title and a date.'); }
      else {
        db()->prepare('INSERT INTO events (title,event_date,start_time,end_time,location,audience,price,spaces,description) VALUES (?,?,?,?,?,?,?,?,?)')
          ->execute([f('title',120), f('event_date',10), tm(f('start_time',5)), tm(f('end_time',5)), f('location',160), f('audience',80), f('price',30), f('spaces',4) !== '' ? (int)f('spaces',4) : null, f('description',600)]);
        $soc = '';
        if (!empty($_POST['share_social'])) {
          $when = date('l j F', strtotime(f('event_date', 10))) . (tm(f('start_time', 5)) ? ', ' . f('start_time', 5) : '');
          $soc = ck_soc_share('event', f('title', 120), trim(f('title', 120) . "\n" . $when . (f('location', 160) !== '' ? ' at ' . f('location', 160) : '') . (f('price', 30) !== '' ? ' · ' . f('price', 30) : '') . "\n\n" . f('description', 600)), 'classes.php');
        }
        flash('Event added. It is live on the Classes page.' . ($soc !== '' ? ' ' . $soc : ''));
      }
    } elseif ($a === 'add' && $t === 'class_types') {
      if (f('title') === '') { flash('A class needs a title.'); }
      else { db()->prepare('INSERT INTO class_types (title,audience,ages,duration,group_size,description,sort_order) VALUES (?,?,?,?,?,?,99)')
        ->execute([f('title',120), f('audience',80), f('ages',60), f('duration',60), f('group_size',60), f('description',600)]); flash('Class added.'); }
    } elseif ($a === 'add' && $t === 'venues') {
      if (f('name') === '') { flash('A place needs a name.'); }
      else { db()->prepare('INSERT INTO venues (name,description,sort_order) VALUES (?,?,99)')->execute([f('name',120), f('description',255)]); flash('Place added.'); }
    }
  }
  header('Location: classes.php'); exit;
}
function ctl(string $t, array $r): void { ?>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <button class="btn sm" name="action" value="toggle"><?= $r['visible'] ? 'Hide' : 'Show' ?></button>
    <button class="btn sm danger" name="action" value="del" onclick="return confirm('Delete this for good?')">Delete</button></form>
<?php }
admin_head('Classes & events'); ?>
<h1>Booking requests</h1>
<?php $bk = rows('SELECT b.*, e.title AS etitle, e.event_date FROM event_bookings b LEFT JOIN events e ON e.id=b.event_id ORDER BY b.id DESC LIMIT 60');
foreach ($bk as $b): ?>
<div class="card<?= $b['status'] === 'done' ? ' hidden' : '' ?>">
  <p><strong><?= e($b['etitle'] ?? 'Event removed') ?></strong> · <?= e($b['event_date'] ?? '') ?> · <?= $b['status'] === 'new' ? 'NEW' : 'done' ?><br>
  <?= e($b['name']) ?> · <a href="mailto:<?= e($b['email']) ?>"><?= e($b['email']) ?></a><?= $b['phone'] ? ' · '.e($b['phone']) : '' ?> · <strong><?= (int)$b['places'] ?> place(s)</strong> · <small><?= e($b['created']) ?></small></p>
  <?php if ($b['details']): ?><p><?= nl2br(e($b['details'])) ?></p><?php endif; ?>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
    <button class="btn sm" name="action" value="book_toggle"><?= $b['status'] === 'new' ? 'Mark done' : 'Mark new' ?></button>
    <button class="btn sm danger" name="action" value="book_del" onclick="return confirm('Delete this request?')">Delete</button></form>
</div>
<?php endforeach; if (!$bk) echo '<p>No booking requests yet.</p>'; ?>

<h1>Safety &amp; credentials</h1>
<p>Fill in <strong>only what is true and current</strong>. Each line you complete appears on the Classes page; empty lines are not shown. The heading and an introduction sentence can be changed on the Pages &amp; details page (Credentials page).</p>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="trust_save">
<?php foreach (rows('SELECT * FROM trust_items ORDER BY sort_order, id') as $r): ?>
  <label><?= e($r['label']) ?><input name="trust[<?= (int)$r['id'] ?>]" maxlength="400" value="<?= e($r['detail']) ?>" placeholder="<?= e($hints[$r['label']] ?? '') ?>"></label>
<?php endforeach; ?>
<button class="btn">Save</button></form>

<h1>Events</h1>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="t" value="events"><input type="hidden" name="action" value="add"><h2>Add an event</h2>
  <label>Title<input name="title" maxlength="120" required></label>
  <label>Date<input type="date" name="event_date" required></label>
  <label>Start time<input type="time" name="start_time"></label><label>End time<input type="time" name="end_time"></label>
  <label>Location<input name="location" maxlength="160"></label><label>Who it is for<input name="audience" maxlength="80"></label>
  <label>Price (for example £12.00 per child)<input name="price" maxlength="30"></label><label>Spaces<input type="number" name="spaces" min="0"></label>
  <label>Description<textarea name="description" rows="3" maxlength="600"></textarea></label><?= ck_soc_checkbox('events') ?><button class="btn">Add event</button></form>
<?php foreach (rows('SELECT * FROM events ORDER BY event_date DESC, start_time') as $r): ?>
<div class="card<?= $r['visible'] ? '' : ' hidden' ?>"><p><strong><?= e($r['title']) ?></strong><br><small><?= e($r['event_date']) ?> · <?= e(substr((string)$r['start_time'],0,5)) ?> · <?= e($r['location']) ?> · <?= e($r['price']) ?><?= $r['visible'] ? '' : ' · Hidden' ?></small></p><?php ctl('events', $r); ?></div>
<?php endforeach; ?>
<p><small>Events whose date has passed disappear from the public page automatically.</small></p>

<h1>Class types</h1>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="t" value="class_types"><input type="hidden" name="action" value="add"><h2>Add a class</h2>
  <label>Title<input name="title" maxlength="120" required></label><label>Who it is for<input name="audience" maxlength="80"></label>
  <label>Ages<input name="ages" maxlength="60"></label><label>Duration<input name="duration" maxlength="60"></label><label>Group size<input name="group_size" maxlength="60"></label>
  <label>Description<textarea name="description" rows="3" maxlength="600"></textarea></label><button class="btn">Add class</button></form>
<?php foreach (rows('SELECT * FROM class_types ORDER BY sort_order, id') as $r): ?>
<div class="card<?= $r['visible'] ? '' : ' hidden' ?>"><p><strong><?= e($r['title']) ?></strong><br><small><?= e($r['audience']) ?><?= $r['visible'] ? '' : ' · Hidden' ?></small></p><?php ctl('class_types', $r); ?></div>
<?php endforeach; ?>

<h1>Places we work</h1>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="t" value="venues"><input type="hidden" name="action" value="add"><h2>Add a place</h2>
  <label>Name<input name="name" maxlength="120" required></label><label>Short description<input name="description" maxlength="255"></label><button class="btn">Add place</button></form>
<?php foreach (rows('SELECT * FROM venues ORDER BY sort_order, id') as $r): ?>
<div class="card<?= $r['visible'] ? '' : ' hidden' ?>"><p><strong><?= e($r['name']) ?></strong><br><small><?= e($r['description']) ?><?= $r['visible'] ? '' : ' · Hidden' ?></small></p><?php ctl('venues', $r); ?></div>
<?php endforeach; ?>
<?php admin_foot();
