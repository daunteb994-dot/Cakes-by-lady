<?php
set_exception_handler(function ($t) { error_log($t); http_response_code(500); exit('Sorry, something went wrong with the database. Check includes/db.php and that schema.sql and admin.sql are both imported.'); });

require_once __DIR__.'/config.php';

function db(): PDO {
  static $pdo;
  return $pdo ??= new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function setting(string $k): string {
  static $all;
  if ($all === null) { try { $all = db()->query('SELECT k,v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR); } catch (Throwable $t) { $all = []; } }
  return $all[$k] ?? '';
}
function paras(string $t): void {
  foreach (preg_split('/\R{2,}/', trim($t)) as $p) if ($p !== '') echo '<p>'.nl2br(e($p)).'</p>';
}
function rows(string $sql): array { try { return db()->query($sql)->fetchAll(); } catch (Throwable $t) { return []; } }
