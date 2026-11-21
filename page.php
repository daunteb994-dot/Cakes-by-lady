<?php
$slug = $_GET['slug'] ?? '';

if ($slug === 'classes') {
    header('Location: classes.php', true, 302);
    exit;
}

if ($slug === 'contact') {
    header('Location: contact.php', true, 302);
    exit;
}

require_once 'includes/db.php';
$st = db()->prepare('SELECT title,body FROM pages WHERE slug=?'); $st->execute([$_GET['slug'] ?? '']);
$pg = $st->fetch();
if (!$pg) { http_response_code(404); $pg = ['title'=>'Page not found','body'=>'Sorry, we could not find that page.']; }
$title = $pg['title']." | Cakes by Lady";

// Photo shown beside the text on particular pages
$photos = [
    'about' => ['src' => 'uploads/wolverhampton-market-stall.jpg', 'alt' => 'The Cakes by Lady stall at a Wolverhampton market'],
];
$photo = $pg && isset($photos[$slug]) && is_file(__DIR__.'/'.$photos[$slug]['src']) ? $photos[$slug] : null;

require 'includes/header.php'; ?>
<?php if ($photo): ?>
<style>
.pg-split{max-width:1200px;margin:0 auto;padding:3rem 4vw 4rem;display:grid;grid-template-columns:1.1fr .9fr;gap:3.5rem;align-items:center}
.pg-split figure{margin:0;justify-self:center;width:100%;max-width:440px;border-radius:999px 999px 20px 20px;overflow:hidden;border:1px solid var(--gold-lo,#9c7a22);padding:7px;background:var(--char,#0f0e0c)}
.pg-split img{display:block;width:100%;aspect-ratio:4/5;object-fit:cover;object-position:center top;border-radius:999px 999px 14px 14px}
@media(max-width:860px){.pg-split{grid-template-columns:1fr;gap:2rem}.pg-split figure{max-width:340px}}
</style>
<section class="pg-split">
  <div class="prose" style="padding:0;margin:0"><h1><?= e($pg['title']) ?></h1><?php paras($pg['body']); ?></div>
  <figure><img src="<?= e($photo['src']) ?>" alt="<?= e($photo['alt']) ?>"></figure>
</section>
<?php else: ?>
<section class="prose"><h1><?= e($pg['title']) ?></h1><?php paras($pg['body']); ?></section>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
