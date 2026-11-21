<?php
require_once __DIR__.'/auth.php';   // session, CSRF, database
if (is_file(__DIR__.'/finance_lib.php')) require_once __DIR__.'/finance_lib.php';   // Finances: stock levels
function money(int $p): string { return '£'.number_format($p / 100, 2); }
function cart_get(): array { return is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : []; }
function cart_set(array $c): void {
  $_SESSION['cart'] = $c;
  @setcookie('ck_cart', (string)array_sum($c), ['expires' => time() + 1209600, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
}
/** Places still available for an event (null = no limit). Counts paid orders only. */
function event_remaining(array $ev): ?int {
  if (!isset($ev['spaces']) || $ev['spaces'] === null) return null;
  $s = db()->prepare("SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.kind='event' AND oi.ref_id=? AND o.status='paid'");
  $s->execute([(int)$ev['id']]);
  return max(0, (int)$ev['spaces'] - (int)$s->fetchColumn());
}
/** Rebuilds the basket from the database so prices and availability can never be faked from the browser. */
function cart_lines(array $c): array {
  $lines = []; $clean = []; $total = 0;
  foreach ($c as $key => $qty) {
    if (!is_string($key) || !preg_match('/^([pe]):(\d+)$/', $key, $m)) continue;
    $id = (int)$m[2]; $qty = (int)$qty; if ($qty < 1) continue;
    if ($m[1] === 'p') {
      $s = db()->prepare('SELECT * FROM products WHERE id=? AND visible=1 AND price_pence>0'); $s->execute([$id]); $r = $s->fetch();
      if (!$r) continue;
      $max = 20;
      // Finances > Stock: sold-out products drop out of the basket, and you can't buy more than are left.
      if (function_exists('fin_stock_of')) { $left = fin_stock_of($id); if ($left !== null) { if ($left < 1) continue; $max = min($max, $left); } }
      $qty = min($qty, $max); $unit = (int)$r['price_pence'];
      $lines[] = ['key'=>$key,'kind'=>'product','ref'=>$id,'title'=>$r['name'],'desc'=>'','unit'=>$unit,'qty'=>$qty,'img'=>(string)$r['image_path'],'max'=>$max];
    } else {
      $s = db()->prepare('SELECT * FROM events WHERE id=? AND visible=1 AND event_date >= CURDATE() AND price_pence>0'); $s->execute([$id]); $r = $s->fetch();
      if (!$r) continue;
      $left = event_remaining($r); $max = $left === null ? 10 : min(10, $left);
      if ($max < 1) continue;
      $qty = min($qty, $max); $unit = (int)$r['price_pence'];
      $when = date('j M Y', strtotime($r['event_date']));
      $lines[] = ['key'=>$key,'kind'=>'event','ref'=>$id,'title'=>$r['title'].' ('.$when.')','desc'=>trim($r['location'].' · '.$r['audience'], ' ·'),'unit'=>$unit,'qty'=>$qty,'img'=>'','max'=>$max];
    }
    $clean[$key] = $qty; $total += $unit * $qty;
  }
  return ['lines' => $lines, 'total' => $total, 'cart' => $clean];
}
