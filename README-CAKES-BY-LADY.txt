CAKES BY LADY - BLACK & GOLD REBUILD

Upload everything to the site root, overwriting the old files. Your database, admin, basket and Stripe code are unchanged.

New / changed:
  includes/header.php   new sticky menu, gold "Order a cake" button, basket count, mobile menu
  includes/footer.php   new footer
  index.php             new homepage
  assets/luxe.css       the whole black & gold theme (all public pages use it)
  assets/luxe.js        mobile menu
  assets/img/logo.png   logo cropped from the Instagram screenshot (swap in the original file for a sharper version)
  uploads/              8 sample photos cropped from the Instagram feed
  cakes_by_lady_update.sql  optional: swaps the gallery to the new photos

Still to do by you:
  - Replace the cropped photos with the clean originals (some carry Instagram text overlays), via Admin > Add a gallery photo.
  - Update the shop products, class types, events, opening hours, phone and email in the admin.
  - includes/stripe_config.php still has the old SITE_URL; includes/config.php still has the old database details.
