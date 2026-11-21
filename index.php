<?php
$title = 'Cakes by Lady | Luxury & Bespoke Cakes, West Midlands';
require_once __DIR__ . '/includes/header.php';

if (!function_exists('galleryImageUrl')) {
    function galleryImageUrl($path)
    {
        $path = trim((string) $path);
        if ($path === '') return '';
        if (preg_match('~^https?://~i', $path)) return $path;
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if (in_array('..', explode('/', $path), true)) return '';
        if (strpos($path, 'uploads/') !== 0) $path = 'uploads/' . $path;
        return $path;
    }
}

/* Cakes shown on the homepage: featured gallery photos first (tick "Show on the homepage" in Admin > Photos),
   then the newest visible ones, or the built-in set if the gallery is empty */
$fallback = [
    ['title' => 'Beauty and the Beast cake',         'image_path' => 'uploads/beauty-and-the-beast-cake.jpg'],
    ['title' => 'Designer three-tier birthday cake', 'image_path' => 'uploads/designer-three-tier-birthday-cake.jpg'],
    ['title' => 'Mickey Mouse crown cake',           'image_path' => 'uploads/mickey-mouse-crown-two-tier-cake.jpg'],
    ['title' => 'Paw Patrol Chase cake',             'image_path' => 'uploads/paw-patrol-chase-cake.jpg'],
    ['title' => 'Cap and trainers birthday cake',    'image_path' => 'uploads/cap-and-trainers-birthday-cake.jpg'],
    ['title' => 'Racing car birthday cake',          'image_path' => 'uploads/racing-car-birthday-cake.jpg'],
];
$cakes = rows('SELECT title, image_path FROM gallery WHERE visible = 1 ORDER BY featured DESC, sort_order ASC, id DESC LIMIT 6');
if (count($cakes) < 2) $cakes = $fallback;

$cats    = rows("SELECT DISTINCT category FROM gallery WHERE visible = 1 AND category <> '' ORDER BY category LIMIT 8");
$classes = rows('SELECT title, description, audience FROM class_types WHERE visible = 1 ORDER BY sort_order, id LIMIT 3');
$reviews = rows('SELECT name, quote, rating FROM reviews WHERE visible = 1 ORDER BY id DESC LIMIT 3');
?>

<!-- HERO -->
<section class="lx-hero">
  <div class="lx-wrap">
    <div>
      <p class="lx-kicker">Luxury &amp; bespoke cakes</p>
      <h1>Making the impossible delicious</h1>
      <p class="lx-lede">Hand-crafted celebration and wedding cakes, sculpted novelty cakes and cupcakes, made to order in the West Midlands.</p>
      <div class="lx-cta-row">
        <a class="btn" href="contact.php">Order a cake</a>
        <a class="btn ghost" href="classes.php">Book a class</a>
      </div>
      <div class="lx-badge">
        <div><b>Baker of the Year 2024</b>Nominated</div>
        <div><b>Made to order</b>Every cake bespoke</div>
        <div><b>West Midlands</b>UK</div>
      </div>
    </div>

    <div class="lx-arches" aria-hidden="false">
      <?php foreach (array_slice($cakes, 0, 2) as $c): ?>
        <figure class="lx-arch"><img src="<?= e(galleryImageUrl($c['image_path'])) ?>" alt="<?= e($c['title']) ?>"></figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- RECENT CREATIONS -->
<section class="lx-sec">
  <div class="lx-wrap">
    <div class="lx-title">
      <div>
        <h2>Recent creations</h2>
        <p>Birthdays, weddings and everything in between. Each cake is designed around you.</p>
      </div>
      <a class="lx-link" href="gallery.php">View the full gallery</a>
    </div>

    <?php if ($cats): ?>
    <nav class="lx-occ" aria-label="Browse by occasion">
      <?php foreach ($cats as $c): ?>
        <a href="gallery.php?cat=<?= urlencode($c['category']) ?>"><?= e($c['category']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <div class="lx-grid">
      <?php foreach ($cakes as $i => $c): ?>
        <figure class="lx-tile">
          <img src="<?= e(galleryImageUrl($c['image_path'])) ?>" alt="<?= e($c['title']) ?>" loading="lazy">
          <figcaption><?= e($c['title']) ?></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- CLASSES -->
<section class="lx-sec alt">
  <div class="lx-wrap lx-split">
    <figure><img src="uploads/lady-at-the-festival-stall.jpg" alt="Lady at the Cakes by Lady festival stall" loading="lazy" style="object-position:center top"></figure>
    <div>
      <h2>Classes &amp; workshops</h2>
      <p class="lx-lede">Hands-on cake decorating for families, schools, festivals and community groups. Learn the craft, then take your creation home.</p>

      <div class="lx-classes">
        <?php if ($classes): foreach ($classes as $k): ?>
          <div class="lx-class">
            <?php if ($k['audience']): ?><i><?= e($k['audience']) ?></i><?php endif; ?>
            <h3><?= e($k['title']) ?></h3>
            <p><?= e($k['description']) ?></p>
          </div>
        <?php endforeach; else: ?>
          <div class="lx-class"><h3>Community cake decorating</h3><p>Relaxed, hands-on sessions for groups of all ages, with everything provided.</p></div>
          <div class="lx-class"><h3>Festival cake workshops</h3><p>Pop-up decorating tables at local festivals and family days.</p></div>
        <?php endif; ?>
      </div>

      <div class="lx-cta-row">
        <a class="btn" href="classes.php">See classes &amp; dates</a>
        <a class="btn ghost" href="contact.php">Enquire about a group</a>
      </div>
    </div>
  </div>
</section>

<!-- REVIEWS -->
<?php if ($reviews): ?>
<section class="lx-sec">
  <div class="lx-wrap">
    <div class="lx-title"><h2>Kind words</h2></div>
    <div class="lx-reviews">
      <?php foreach ($reviews as $r): ?>
        <figure class="lx-rev">
          <div class="stars" aria-label="<?= (int) $r['rating'] ?> out of 5"><?= str_repeat('★', max(0, min(5, (int) $r['rating']))) ?></div>
          <blockquote><?= e($r['quote']) ?></blockquote>
          <figcaption><?= e($r['name']) ?></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- CLOSING CALL TO ACTION -->
<section class="lx-band">
  <h2>Let's design your cake</h2>
  <p>Tell us the occasion, the date and the number of guests, and we will come back with a quote.</p>
  <div class="lx-cta-row">
    <a class="btn" href="contact.php">Request a quote</a>
    <a class="btn ghost" href="shop.php">Browse the shop</a>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
