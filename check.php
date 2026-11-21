<?php
// Temporary diagnostic page. DELETE after use.
ini_set('display_errors', '1'); error_reporting(E_ALL);
header('Content-Type: text/plain; charset=utf-8');
echo "PHP ".PHP_VERSION."\n\n";
foreach (['index.php','page.php','includes/db.php','includes/header.php','includes/footer.php','includes/auth.php','assets/style.css','assets/admin.css','assets/img/logo.png','admin/login.php','admin/setup.php'] as $f)
  echo (is_file(__DIR__.'/'.$f) ? 'OK       ' : 'MISSING  ').$f."\n";
$h = (string)@file_get_contents(__DIR__.'/includes/header.php');
$d = (string)@file_get_contents(__DIR__.'/includes/db.php'); $cfg = (string)@file_get_contents(__DIR__.'/includes/config.php');
echo "\n".(strpos($h,'logo-fb') !== false ? 'OK       ' : 'OLD      ')."includes/header.php is the latest version\n";
echo (strpos($d,'function rows') !== false ? 'OK       ' : 'OLD      ')."includes/db.php is the latest version\n";
echo ((strpos($cfg,'sqlXXX') !== false || strpos($cfg,'your-password') !== false || $cfg === '') ? 'EDIT ME  ' : 'OK       ')."database details filled in (includes/config.php)\n\n";
try {
  require __DIR__.'/includes/db.php'; $p = db(); echo "OK       database connected\n";
  foreach (['gallery','reviews','opening_hours','settings','admin_users','pages'] as $t) {
    try { echo "OK       table $t (".$p->query("SELECT COUNT(*) FROM `$t`")->fetchColumn()." rows)\n"; }
    catch (Throwable $e) { echo "MISSING  table $t\n"; }
  }
} catch (Throwable $e) { echo "FAILED   database: ".$e->getMessage()."\n"; }
echo "\nFILE PLACEMENT (every line should say OK)\n";
foreach ([
  ['index.php','paras($hp)','the HOMEPAGE'],
  ['admin/index.php','save_image','the admin PHOTO MANAGER'],
  ['shop.php','pics(','the SHOP page'],
  ['admin/shop.php','cat_save','the admin SHOP MANAGER'],
  ['customise.php','cake_requests','the cake CUSTOMISER'],
  ['includes/auth.php','Shop &amp; requests','the latest admin helper'],
  ['includes/db.php','ATTR_TIMEOUT','the latest database helper'],
  ['includes/footer.php','adm-link','the latest footer (has the Admin login button)'],
  ['contact.php','ct-card','the new contact page'],
  ['terms.php','tsec','the new terms page'],
  ['shop.php','product_card','the latest shop page'],
  ['classes.php','stepper(','the latest classes page'],
  ['cart.php','stepper(','the latest basket page'],
  ['includes/auth.php','admin_nav','the new admin layout'],
  ['includes/fx.php','function stepper','the shared helpers'],
  ['includes/shop_ui.php','ALLERGENS','the shop card helpers'],
  ['admin/dashboard.php','Welcome back','the admin dashboard'],
  ['admin/lessons.php','lp_render','the lesson planning page'],
  ['admin/login.php','dashboard.php','the new admin login'],
] as [$f,$needle,$what]) {
  $t = (string)@file_get_contents(__DIR__.'/'.$f);
  echo (strpos($t,$needle) !== false ? 'OK       ' : 'WRONG    ').$f." should be $what\n";
}
$ai = (string)@file_get_contents(__DIR__.'/admin/index.php');
if (strpos($ai,"include '") !== false) echo "WRONG    admin/index.php has extra include lines near the top: delete them\n";
echo (is_file(__DIR__.'/auth.php') ? 'STRAY    auth.php in the top folder: delete it (the real one lives in includes)' : 'OK       no stray auth.php in the top folder')."\n";
echo "\nDelete check.php when you're done.\n";
