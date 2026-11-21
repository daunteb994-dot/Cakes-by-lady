<?php
require 'includes/cart_lib.php';   // session, CSRF helpers, database and basket
$title = "Classes & Workshops | Cakes by Lady";
$desc  = "Hands-on baking classes for children, families, schools and community groups, plus adult masterclasses.";
$bkErr = ''; $bkOpen = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'book') {
  check_csrf();
  $eid = (int)($_POST['event_id'] ?? 0); $bkOpen = $eid;
  $q = db()->prepare('SELECT * FROM events WHERE id=? AND visible=1 AND event_date >= CURDATE()'); $q->execute([$eid]); $evt = $q->fetch();
  $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
  $email = trim((string)($_POST['email'] ?? ''));
  $places = (int)($_POST['places'] ?? 0);
  if (!empty($_POST['website'])) { header('Location: classes.php#events'); exit; }
  elseif (!$evt) { $bkErr = 'Sorry, that event is no longer available.'; }
  elseif (time() - ($_SESSION['last_book'] ?? 0) < 30) { $bkErr = 'Please wait a few seconds before sending another request.'; }
  elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $bkErr = 'Please enter your name and a valid email address.'; }
  elseif ($places < 1 || $places > 10) { $bkErr = 'Please choose between 1 and 10 places. For larger groups, contact us for a quote.'; }
  else {
    $lines = [];
    foreach (['org'=>'Organisation','attendees'=>'Attending','diet'=>'Dietary needs and allergies','msg'=>'Message'] as $k => $l)
      if (($v = trim((string)($_POST[$k] ?? ''))) !== '') $lines[] = "$l: ".mb_substr($v, 0, 500);
    db()->prepare('INSERT INTO event_bookings (event_id,name,email,phone,places,details) VALUES (?,?,?,?,?,?)')
      ->execute([$eid, $name, $email, mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 30), $places, implode("\n", $lines)]);
    $_SESSION['last_book'] = time();
    header('Location: classes.php?booked='.$eid.'#events'); exit;
  }
}
require 'includes/header.php';
function pg(string $slug, string $t, string $b): array { $r = rows("SELECT title,body FROM pages WHERE slug='$slug'"); return $r ? $r[0] : ['title'=>$t,'body'=>$b]; }
$intro  = pg('classes', 'Classes & Workshops', 'Hands-on baking and decorating classes for children, families, schools and community groups.');
$sch    = pg('schools', 'Schools & Community Settings', 'We are developing practical food skills workshops and classroom activity packs for primary-aged children. Get in touch to find out more.');
$types  = rows('SELECT * FROM class_types WHERE visible=1 ORDER BY sort_order, id');
$places = rows('SELECT * FROM venues WHERE visible=1 ORDER BY sort_order, id');
$events = rows('SELECT * FROM events WHERE visible=1 AND event_date >= CURDATE() ORDER BY event_date, start_time');
$cred   = pg('credentials', 'Safety & credentials', '');
$trust  = rows("SELECT label,detail FROM trust_items WHERE detail <> '' ORDER BY sort_order, id");
$mail   = setting('email');
$hasImg = is_file(__DIR__.'/uploads/festival-stall-set-up.jpg');
?>
<style>
.cl{max-width:1200px;margin:0 auto;padding:3rem 5vw}
.cl h2{text-align:center;margin-top:3rem}
.cl-head{text-align:center;max-width:820px;margin:0 auto}.cl-head .lede{font-size:1.1rem}
.cl-cta{display:flex;gap:1rem;justify-content:center;flex-wrap:wrap}
.cl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:1.5rem;margin:2rem 0}
.cl-card{border:2px solid var(--pink);border-radius:24px;padding:1.5rem;background:#fff;text-align:left}
.cl-card h3{font:italic 700 1.6rem 'Lobster Two',cursive;margin:0 0 .3rem}.cl-card p{margin:.4rem 0}
.cl-tag{display:inline-block;background:var(--ice);border-radius:999px;padding:.1rem .8rem;font-size:.85rem;margin-bottom:.5rem}
.cl-meta{list-style:none;padding:.6rem 0 0;margin:.8rem 0 0;font-size:.95rem;border-top:1px solid var(--pink)}.cl-meta li{margin:.25rem 0}
.cl-places{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:1rem;margin:2rem 0}
.cl-place{background:var(--ice);border-radius:18px;padding:1rem 1.2rem;text-align:left}
.cl-place h3{font:600 1.1rem Lora,serif;margin:0 0 .2rem}.cl-place p{margin:0;font-size:.95rem}
.cl-admin{border:2px dashed #c0397d;border-radius:18px;padding:1rem 1.2rem;margin:2rem 0;background:#fff7fb;text-align:left}
.cl-admin ul{margin:.4rem 0 0;padding-left:1.2rem}
.split{display:grid;grid-template-columns:1fr 1fr;gap:3rem;align-items:center;margin:3rem 0}
.split img{width:100%;border-radius:28px;aspect-ratio:4/5;object-fit:cover;object-position:center top;border:1px solid var(--gold-lo,#9c7a22)}.split h2{text-align:left;margin-top:0}
.cl-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1.2rem;margin:2rem 0;padding:0;list-style:none;counter-reset:s}
.cl-steps li{counter-increment:s;background:var(--pink);border-radius:20px;padding:1.2rem;text-align:left}
.cl-steps li::before{content:counter(s);display:block;font:italic 700 2rem 'Lobster Two',cursive}.cl-steps strong{display:block;margin-bottom:.2rem}
.ev{display:grid;grid-template-columns:90px 1fr auto;gap:1.2rem;align-items:center;border:2px solid var(--pink);border-radius:22px;padding:1rem 1.4rem;margin:1rem 0;background:#fff;text-align:left}
.ev-date{background:var(--aqua);border-radius:16px;text-align:center;padding:.5rem 0;line-height:1.15}
.ev-date b{display:block;font-size:2rem}.ev-date span{font-size:.8rem;text-transform:uppercase;letter-spacing:.1em}
.ev h3{margin:0;font:600 1.25rem Lora,serif}.ev p{margin:.3rem 0 0;font-size:.95rem}.ev-meta{font-size:.9rem;opacity:.85;margin-top:.2rem}
.ev .btn{padding:.6rem 1.6rem;margin:0;font-size:.95rem}
.flash{background:var(--ice);border:2px solid var(--ink);border-radius:12px;padding:.7rem 1rem}.flash.err{background:#ffd9d9}
.hp{position:absolute;left:-9999px}
.ev-act{display:flex;flex-direction:column;gap:.5rem;align-items:stretch;min-width:200px}.ev-act form{margin:0}.ev-act .btn{width:100%;box-sizing:border-box;text-align:center;cursor:pointer}.ev-full{font-size:.9rem;text-align:center;opacity:.8}
/* booking pop-ups */
dialog.bk{border:0;padding:0;border-radius:26px;width:min(620px,calc(100% - 2rem));max-height:92vh;overflow:auto;box-shadow:0 24px 70px rgba(0,0,0,.4);color:var(--ink);background:#fff;font-family:Lora,serif;text-align:left}
dialog.bk::backdrop{background:rgba(26,26,26,.6)}
html:has(dialog.bk[open]){overflow:hidden}
.bk-top{background:var(--pink);padding:1.6rem 4rem 1.2rem 1.8rem;position:relative}
.bk-kicker{margin:0;font:.8rem Marcellus,serif;letter-spacing:.18em;text-transform:uppercase}
.bk h3{font:italic 700 2rem/1.15 'Lobster Two',cursive;margin:.2rem 0 .6rem}
.bk-chips{display:flex;flex-wrap:wrap;gap:.4rem;list-style:none;padding:0;margin:0}
.bk-chips li{background:#fff;border-radius:999px;padding:.2rem .85rem;font-size:.85rem}
.bk-x{position:absolute;top:.9rem;right:1rem;width:2.4rem;height:2.4rem;border-radius:50%;border:2px solid var(--ink);background:#fff;font-size:1.5rem;line-height:1;cursor:pointer;display:grid;place-items:center;padding:0;color:var(--ink)}
.bk-x:hover{background:var(--aqua)}
.bk-in{padding:1.4rem 1.8rem 1.8rem}
.bk-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}.bk-full{grid-column:1/-1}
.bk label{display:block;font-weight:600;font-size:.95rem}.bk-opt{font-weight:400;opacity:.7}
.bk input:not([type=checkbox]),.bk textarea{display:block;width:100%;box-sizing:border-box;margin-top:.3rem;padding:.65rem .9rem;border:2px solid #e6cfe0;border-radius:14px;font:inherit;font-weight:400;background:#fff;color:var(--ink)}
.bk textarea{resize:vertical}
.bk input:focus,.bk textarea:focus{outline:none;border-color:var(--ink);box-shadow:0 0 0 3px var(--ice)}
.bk-note{font-size:.9rem;opacity:.85;margin:1rem 0 0}
.bk .btn{width:100%;cursor:pointer;margin-top:1rem;padding:.8rem 1rem;box-sizing:border-box}
@media(max-width:700px){.split{grid-template-columns:1fr}.split h2{text-align:center}.ev{grid-template-columns:72px 1fr}.ev-act{grid-column:1/-1}.bk-grid{grid-template-columns:1fr}.bk-top{padding-left:1.2rem}.bk-in{padding:1.2rem}}
/* scroll effects (only switched on by the small script below) */
.cr-on .cr{opacity:0;transform:translateY(22px);transition:opacity .8s ease,transform .8s ease}
.cr-on .cr-l{opacity:0;transform:translateX(-90px);transition:opacity .8s ease,transform .8s ease}
.cr-on .cr-in{opacity:1!important;transform:none!important;transition-delay:var(--d,0ms)!important}
.cr-on .cr-out{opacity:0!important}
.cr-on .cr-l.cr-out{transform:translateX(90px)!important}
.cr-on .cr-reset{transition:none!important}
</style>
<script>if ('IntersectionObserver' in window && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) document.documentElement.classList.add('cr-on');</script>
<section class="cl">
  <div class="cl-head cr">
    <h1><?= e($intro['title']) ?></h1>
    <div class="lede"><?php paras($intro['body']); ?></div>
    <p class="cl-cta"><a class="btn" href="#events">See upcoming events</a> <a class="btn pink" href="page.php?slug=contact">Enquire about a booking</a></p>
  </div>

  <?php if ($types): ?>
  <h2 class="cr">Classes we offer</h2>
  <div class="cl-grid">
    <?php foreach ($types as $c): ?>
    <article class="cl-card cr">
      <?php if ($c['audience']): ?><span class="cl-tag"><?= e($c['audience']) ?></span><?php endif; ?>
      <h3><?= e($c['title']) ?></h3>
      <p><?= e($c['description']) ?></p>
      <ul class="cl-meta">
        <?php if ($c['ages']): ?><li><strong>Ages:</strong> <?= e($c['ages']) ?></li><?php endif; ?>
        <?php if ($c['duration']): ?><li><strong>Duration:</strong> <?= e($c['duration']) ?></li><?php endif; ?>
        <?php if ($c['group_size']): ?><li><strong>Group size:</strong> <?= e($c['group_size']) ?></li><?php endif; ?>
      </ul>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="split">
    <div class="cr"><h2><?= e($sch['title']) ?></h2><?php paras($sch['body']); ?><p><a class="btn" href="page.php?slug=contact">Talk to us about your setting</a></p></div>
    <?php if ($hasImg): ?><img class="cr-l" src="uploads/festival-stall-set-up.jpg" alt="Lady at her Cakes by Lady festival stall" loading="lazy"><?php endif; ?>
  </div>

  <?php if (is_admin()): $tt = rows("SHOW TABLES LIKE 'trust_items'"); $emptyT = rows("SELECT label FROM trust_items WHERE detail = '' ORDER BY sort_order, id");
    if (!$tt): ?><div class="cl-admin"><strong>Only you can see this box (you are logged in as admin).</strong><br>The Safety &amp; credentials tables are missing. Import <code>sql/classes2.sql</code> in phpMyAdmin.</div>
    <?php elseif ($emptyT): ?><div class="cl-admin"><strong>Only you can see this box (you are logged in as admin).</strong><br>The <em>Safety &amp; credentials</em> section appears here for visitors, but only for lines you have filled in. Not shown publicly yet:
      <ul><?php foreach ($emptyT as $x): ?><li><?= e($x['label']) ?></li><?php endforeach; ?></ul>
      <a href="admin/classes.php">Fill in your details</a></div><?php endif; endif; ?>

  <?php if ($trust || trim($cred['body']) !== ''): ?>
  <h2 class="cr"><?= e($cred['title']) ?></h2>
  <?php if (trim($cred['body']) !== ''): ?><div class="lede" style="text-align:center;max-width:760px;margin:0 auto"><?php paras($cred['body']); ?></div><?php endif; ?>
  <div class="cl-places">
    <?php foreach ($trust as $t): ?><div class="cl-place cr"><h3><?= e($t['label']) ?></h3><p><?= e($t['detail']) ?></p></div><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($places): ?>
  <h2 class="cr">Where we work</h2>
  <p class="lede" style="text-align:center">We bring our classes to a wide range of venues and groups.</p>
  <div class="cl-places">
    <?php foreach ($places as $p): ?><div class="cl-place cr"><h3><?= e($p['name']) ?></h3><p><?= e($p['description']) ?></p></div><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h2 class="cr">How it works</h2>
  <ol class="cl-steps">
    <li class="cr"><strong>Get in touch</strong>Tell us who the session is for, how many people, the age group and any dietary needs.</li>
    <li class="cr"><strong>We plan it</strong>We recommend a class, agree a date, venue and price, and send you a clear quote.</li>
    <li class="cr"><strong>We deliver</strong>We bring the ingredients, equipment and instructions, and lead a relaxed, hands-on session.</li>
    <li class="cr"><strong>Everyone takes home</strong>Participants leave with what they made, and group leaders receive any recipe cards or allergen information.</li>
  </ol>

  <h2 id="events" class="cr">Upcoming events</h2>
  <?php if (isset($_GET['booked'])): ?><p class="flash" role="status">Thank you! Your booking request has been sent. We will email you to confirm your place.</p><?php endif; ?>
  <?php if ($fm = flash()): ?><p class="flash" role="status"><?= e($fm) ?> <a href="cart.php">View basket</a></p><?php endif; ?>
  <?php if (!$events): ?><p style="text-align:center">There are no events scheduled right now. Get in touch to arrange a private session.</p><?php endif; ?>
  <?php foreach ($events as $ev): $d = new DateTime($ev['event_date']); $id = (int)$ev['id']; $left = event_remaining($ev); $payable = !empty($ev['price_pence']) && (int)$ev['price_pence'] > 0;
    $when = substr((string)$ev['start_time'], 0, 5).($ev['end_time'] ? ' - '.substr((string)$ev['end_time'], 0, 5) : '');
    $mine = ($bkOpen === $id); $val = fn($k) => $mine ? e($_POST[$k] ?? '') : '';
    $kids = stripos($ev['audience'], 'famil') !== false || stripos($ev['audience'], 'child') !== false;
    $org  = stripos($ev['audience'].' '.$ev['title'], 'teacher') !== false || stripos($ev['audience'].' '.$ev['title'], 'school') !== false; ?>
  <article class="ev cr">
    <div class="ev-date"><span><?= e($d->format('D')) ?></span><b><?= e($d->format('j')) ?></b><span><?= e($d->format('M Y')) ?></span></div>
    <div>
      <h3><?= e($ev['title']) ?></h3>
      <div class="ev-meta"><?= e($when) ?> · <?= e($ev['location']) ?> · <?= e($ev['audience']) ?> · <?= e($ev['price']) ?><?= $left !== null ? ' · '.($left > 0 ? $left.' places left' : 'Fully booked') : '' ?></div>
      <?php if ($ev['description']): ?><p><?= e($ev['description']) ?></p><?php endif; ?>
    </div>
    <div class="ev-act">
      <?php if ($payable && ($left === null || $left > 0)): ?>
      <form method="post" action="cart.php"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="kind" value="e"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="qty" value="1"><input type="hidden" name="back" value="classes.php#events"><button class="btn pink">Add to basket · <?= e(money((int)$ev['price_pence'])) ?></button></form>
      <?php elseif ($payable): ?><span class="ev-full">Fully booked</span><?php endif; ?>
      <a class="btn" data-book="bk-<?= $id ?>" href="mailto:<?= e($mail) ?>?subject=<?= rawurlencode('Booking enquiry: '.$ev['title'].' ('.$d->format('j M Y').')') ?>">Enquire to book</a>
    </div>
  </article>
  <dialog class="bk" id="bk-<?= $id ?>"<?= $mine ? ' data-open="1"' : '' ?> aria-labelledby="bkt-<?= $id ?>">
    <div class="bk-top">
      <button type="button" class="bk-x" data-close aria-label="Close">&times;</button>
      <p class="bk-kicker">Booking request</p>
      <h3 id="bkt-<?= $id ?>"><?= e($ev['title']) ?></h3>
      <ul class="bk-chips">
        <li><?= e($d->format('l j F Y')) ?></li>
        <?php if ($when !== ''): ?><li><?= e($when) ?></li><?php endif; ?>
        <?php if ($ev['location']): ?><li><?= e($ev['location']) ?></li><?php endif; ?>
        <?php if ($ev['price']): ?><li><?= e($ev['price']) ?></li><?php endif; ?>
        <?php if ($ev['audience']): ?><li><?= e($ev['audience']) ?></li><?php endif; ?>
      </ul>
    </div>
    <div class="bk-in">
      <?php if ($mine && $bkErr): ?><p class="flash err" role="alert"><?= e($bkErr) ?></p><?php endif; ?>
      <form method="post" action="classes.php">
        <?= csrf_field() ?><input type="hidden" name="action" value="book"><input type="hidden" name="event_id" value="<?= $id ?>">
        <div class="hp" aria-hidden="true"><label>Leave empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="bk-grid">
          <label>Your name<input name="name" required maxlength="80" autocomplete="name" autofocus value="<?= $val('name') ?>"></label>
          <label>Email<input type="email" name="email" required maxlength="120" autocomplete="email" value="<?= $val('email') ?>"></label>
          <label>Phone <span class="bk-opt">(optional)</span><input name="phone" maxlength="30" autocomplete="tel" value="<?= $val('phone') ?>"></label>
          <label>Number of places<input type="number" name="places" min="1" max="10" value="<?= $mine ? (int)($_POST['places'] ?? 1) : 1 ?>" required></label>
          <?php if ($org): ?><label class="bk-full">School or organisation<input name="org" maxlength="120" value="<?= $val('org') ?>"></label><?php endif; ?>
          <label class="bk-full"><?= $kids ? 'Names and ages of children attending' : 'Names of everyone attending' ?><textarea name="attendees" rows="2" maxlength="500"><?= $val('attendees') ?></textarea></label>
          <label class="bk-full">Dietary needs or allergies<textarea name="diet" rows="2" maxlength="500"><?= $val('diet') ?></textarea></label>
          <label class="bk-full">Anything else we should know <span class="bk-opt">(optional)</span><textarea name="msg" rows="2" maxlength="500"><?= $val('msg') ?></textarea></label>
        </div>
        <p class="bk-note">This is a booking request. Your place is confirmed when we reply by email.</p>
        <button class="btn">Send booking request</button>
      </form>
    </div>
  </dialog>
  <?php endforeach; ?>
</section>
<script>
(function () {
  try {
    // pop-up booking forms
    Array.prototype.forEach.call(document.querySelectorAll('[data-book]'), function (a) {
      a.addEventListener('click', function (ev) {
        var d = document.getElementById(a.getAttribute('data-book'));
        if (d && d.showModal) { ev.preventDefault(); d.showModal(); }
      });
    });
    Array.prototype.forEach.call(document.querySelectorAll('dialog.bk'), function (d) {
      d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
      Array.prototype.forEach.call(d.querySelectorAll('[data-close]'), function (b) { b.addEventListener('click', function () { d.close(); }); });
      if (d.getAttribute('data-open') && d.showModal) d.showModal();
    });
    // fade / slide effects (self-contained: does not need site.js)
    if (document.documentElement.classList.contains('cr-on')) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          var t = en.target;
          if (en.isIntersecting) {
            if (t.classList.contains('cr-out')) { t.classList.add('cr-reset'); t.classList.remove('cr-out'); void t.offsetWidth; t.classList.remove('cr-reset'); }
            t.classList.add('cr-in');
          } else if (t.classList.contains('cr-in')) { t.classList.remove('cr-in'); t.classList.add('cr-out'); }
        });
      }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
      Array.prototype.forEach.call(document.querySelectorAll('.cr, .cr-l'), function (el) {
        el.style.setProperty('--d', ((Array.prototype.indexOf.call(el.parentNode.children, el) % 3) * 110) + 'ms');
        io.observe(el);
      });
    }
  } catch (err) { document.documentElement.classList.remove('cr-on'); }
})();
</script>
<?php require 'includes/footer.php'; ?>
