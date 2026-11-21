<?php

require_once __DIR__ . '/db.php';

$page = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
$currentSlug = (string) ($_GET['slug'] ?? '');
$basketCount = (int) ($_COOKIE['ck_cart'] ?? 0);

function nav_current(bool $on): string { return $on ? ' aria-current="page"' : ''; }

?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- App install -->
    <link rel="manifest" href="/manifest.json" crossorigin="use-credentials">
    <meta name="theme-color" content="#050505">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Cakes by Lady">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <link rel="apple-touch-icon" href="/app-icons/icon-180.png">
    <script src="/pwa.js" defer></script>

    <title><?= e($title ?? 'Cakes by Lady | Luxury & Bespoke Cakes') ?></title>
    <meta name="description" content="<?= e($desc ?? 'Luxury and bespoke celebration cakes, cupcakes and cake decorating classes in the West Midlands. Making the impossible delicious.') ?>">
    <link rel="icon" type="image/jpeg" href="/uploads/cakes-by-lady-logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,500&family=Jost:wght@400;500&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/luxe.css?v=1">
    <script src="assets/luxe.js?v=1" defer></script>

    <?php if ($page === 'contact' || ($page === 'page' && $currentSlug === 'contact')): ?>
        <link rel="stylesheet" href="assets/contact.css">
        <link rel="stylesheet" href="assets/luxe.css?v=1">
    <?php endif; ?>
</head>
<body class="lx <?= e($page) ?>">

<header class="lx-head" id="top">
    <div class="lx-bar">

        <a class="lx-logo" href="index.php" aria-label="Cakes by Lady home">
            <img src="assets/img/logo.png" alt="" width="58" height="58">
            <span>Cakes by Lady<small>Making the impossible delicious</small></span>
        </a>

        <nav class="lx-nav" id="lx-nav" aria-label="Main navigation">
            <a href="index.php"<?= nav_current($page === 'index') ?>>Home</a>
            <a href="shop.php"<?= nav_current($page === 'shop') ?>>Shop</a>
            <a href="gallery.php"<?= nav_current($page === 'gallery') ?>>Gallery</a>
            <a href="classes.php"<?= nav_current($page === 'classes') ?>>Classes</a>
            <a href="page.php?slug=about"<?= nav_current($page === 'page' && $currentSlug === 'about') ?>>About</a>
            <a href="contact.php"<?= nav_current($page === 'contact') ?>>Contact</a>
            <a class="lx-navcta" href="contact.php">Order a cake</a>
        </nav>

        <div class="lx-tools">
            <a class="btn lx-cta" href="contact.php">Order a cake</a>

            <a class="lx-ico" href="cart.php" aria-label="Basket<?= $basketCount ? ' (' . $basketCount . ' items)' : '' ?>" title="Basket">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.2 11.2a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 1.9-1.4L22 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
                <?php if ($basketCount > 0): ?><span class="lx-count"><?= $basketCount ?></span><?php endif; ?>
            </a>

            <a class="lx-ico" href="admin/login.php" aria-label="Login" title="Login">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg>
            </a>

            <button class="lx-burger" type="button" aria-label="Menu" aria-expanded="false" aria-controls="lx-nav"><span></span></button>
        </div>

    </div>
</header>

<main>
