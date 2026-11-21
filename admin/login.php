<?php
require '../includes/auth.php';
if (is_admin()) { header('Location: dashboard.php'); exit; }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  if (($_SESSION['fails'] ?? 0) >= 5 && time() - ($_SESSION['last_fail'] ?? 0) < 300) {
    $err = 'Too many attempts. Wait 5 minutes and try again.';
  } else {
    $st = db()->prepare('SELECT id,password_hash FROM admin_users WHERE username=?');
    $st->execute([trim($_POST['username'] ?? '')]);
    $u = $st->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
      session_regenerate_id(true); $_SESSION['admin_id'] = $u['id']; $_SESSION['fails'] = 0;
      header('Location: dashboard.php'); exit;
    }
    $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1; $_SESSION['last_fail'] = time(); usleep(500000);
    $err = 'Username or password is incorrect.';
  }
}
admin_head('Log in'); $logo = is_file(dirname(__DIR__).'/assets/img/logo.png'); ?>
<form method="post" class="narrow">
  <?php if ($logo): ?><img class="logo" src="../assets/img/logo.png" alt="Cakes by Lady"><?php endif; ?>
  <h1>Admin portal</h1><p>Log in to manage your website, orders and enquiries.</p>
  <?php if ($err): ?><p class="flash err"><?= e($err) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username<input name="username" autocomplete="username" required autofocus></label>
  <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
  <button class="btn pink">Log in</button>
  <p style="margin-top:1rem"><a href="../index.php">Back to the website</a></p>
</form>
<?php admin_foot();
