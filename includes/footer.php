</main>

<?php
$ig = setting('instagram') ?: 'https://www.instagram.com/cakesbylady/';
$fb = setting('facebook');
$tt = setting('tiktok');
$li = setting('linkedin');
$xx = setting('x');
$yt = setting('youtube');
?>
<footer class="lx-foot" id="contact">
  <div class="lx-wrap">

    <div class="brand">
      <img src="assets/img/logo.png" alt="Cakes by Lady" width="96" height="96">
      <p>Luxury &amp; bespoke cakes from the West Midlands. Nominated Baker of the Year 2024.</p>
      <div class="lx-soc">
        <a href="<?= e($ig) ?>" target="_blank" rel="noopener" aria-label="Instagram"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/></svg></a>
        <?php if ($fb): ?><a href="<?= e($fb) ?>" target="_blank" rel="noopener" aria-label="Facebook"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M15 3h-2.5A4.5 4.5 0 0 0 8 7.5V10H5v4h3v7h4v-7h3l1-4h-4V7.5c0-.3.2-.5.5-.5H15z"/></svg></a><?php endif; ?>
        <?php if ($tt): ?><a href="<?= e($tt) ?>" target="_blank" rel="noopener" aria-label="TikTok"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M16 3c.3 2.4 1.8 4 4 4.2v3.2c-1.5 0-2.8-.4-4-1.2v6.3a6 6 0 1 1-6-6c.3 0 .7 0 1 .1v3.3a2.8 2.8 0 1 0 1.8 2.6V3z"/></svg></a><?php endif; ?>
        <?php if ($li): ?><a href="<?= e($li) ?>" target="_blank" rel="noopener" aria-label="LinkedIn"><svg viewBox="0 0 24 24" fill="currentColor"><rect x="3" y="9" width="4" height="12"/><circle cx="5" cy="5" r="2.2"/><path d="M10 9h4v2c.8-1.4 2.2-2.4 4.2-2.4C21 8.6 22 10.5 22 13.5V21h-4v-6.5c0-1.6-.5-2.5-1.8-2.5S14 13 14 14.6V21h-4z"/></svg></a><?php endif; ?>
        <?php if ($xx): ?><a href="<?= e($xx) ?>" target="_blank" rel="noopener" aria-label="X"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.8 3h3.3l-7.2 8.2L22.4 21h-6.6l-5.2-6.8L4.7 21H1.4l7.7-8.8L1 3h6.8l4.7 6.2zm-1.2 16h1.8L7.3 4.9H5.4z"/></svg></a><?php endif; ?>
        <?php if ($yt): ?><a href="<?= e($yt) ?>" target="_blank" rel="noopener" aria-label="YouTube"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M22 8.2a3 3 0 0 0-2.1-2.1C18 5.6 12 5.6 12 5.6s-6 0-7.9.5A3 3 0 0 0 2 8.2 31 31 0 0 0 1.6 12 31 31 0 0 0 2 15.8a3 3 0 0 0 2.1 2.1c1.9.5 7.9.5 7.9.5s6 0 7.9-.5a3 3 0 0 0 2.1-2.1 31 31 0 0 0 .4-3.8 31 31 0 0 0-.4-3.8zM10 15.1V8.9l5.2 3.1z"/></svg></a><?php endif; ?>
      </div>
    </div>

    <div>
      <h3>Explore</h3>
      <ul>
        <li><a href="shop.php">Shop</a></li>
        <li><a href="gallery.php">Gallery</a></li>
        <li><a href="classes.php">Classes &amp; workshops</a></li>
        <li><a href="page.php?slug=about">About</a></li>
        <li><a href="terms.php">Terms &amp; conditions</a></li>
      </ul>
    </div>

    <div>
      <h3>Opening hours</h3>
      <?php foreach (rows('SELECT label,hours FROM opening_hours ORDER BY sort_order') as $h): ?>
        <p><?= e($h['label']) ?>: <?= e($h['hours']) ?></p>
      <?php endforeach; ?>
    </div>

    <div>
      <h3>Get in touch</h3>
      <?php if (setting('phone')): ?><p><a href="tel:<?= e(setting('phone')) ?>"><?= e(setting('phone')) ?></a></p><?php endif; ?>
      <?php if (setting('email')): ?><p><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></p><?php endif; ?>
      <p>West Midlands, UK</p>
      <a class="btn sm" href="contact.php">Request a quote</a>
    </div>

  </div>

  <div class="lx-legal">
    <span>&copy; <?= date('Y') ?> Cakes by Lady. All rights reserved.</span>
    <a href="admin/login.php">Admin login</a>
  </div>
</footer>
</body>
</html>
