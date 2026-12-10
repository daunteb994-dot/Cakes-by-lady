<?php
require_once __DIR__.'/db.php';
if (session_status() === PHP_SESSION_NONE) {
  session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
  session_start();
}
function is_admin(): bool { return !empty($_SESSION['admin_id']); }
function require_admin(): void { if (!is_admin()) { header('Location: login.php'); exit; } }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.csrf().'">'; }
function check_csrf(): void {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf(), $_POST['csrf'] ?? '')) {
    http_response_code(400); exit('Your session expired. Go back, refresh and try again.');
  }
}
function flash(?string $m = null) { if ($m) { $_SESSION['flash'] = $m; return; } $f = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $f; }
function admin_head(string $t): void { $f = flash(); ?>
<!DOCTYPE html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= e($t) ?> | Admin</title>
<link rel="icon" type="image/jpeg" href="/uploads/cakes-by-lady-logo.jpg">
<link rel="apple-touch-icon" href="/uploads/cakes-by-lady-logo.jpg">
<link href="https://fonts.googleapis.com/css2?family=Lobster+Two:ital,wght@1,700&family=Lora:wght@400;600&family=Marcellus&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css?v=2"></head><body class="admin">
<?php if (is_admin()): ?><header class="top adm"><nav><a href="index.php">Photos</a><a href="content.php">Pages &amp; details</a><a href="shop.php">Shop &amp; requests</a><a href="classes.php">Classes &amp; events</a><a href="finance.php">Finances</a><a href="social.php">Social media</a><a href="../index.php" target="_blank">View site</a></nav>
<form method="post" action="logout.php"><?= csrf_field() ?><button class="btn sm">Log out</button></form></header><?php endif; ?>
<main class="wrap"><?php if ($f): ?><p class="flash" role="status"><?= e($f) ?></p><?php endif;
}
function admin_foot(): void { echo '</main></body></html>'; }
