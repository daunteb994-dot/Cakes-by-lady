<?php
/** Helpers for cake designs, nutrition, allergen panels and recipe-guide access. */
require_once __DIR__.'/cart_lib.php'; require_once __DIR__.'/shop_ui.php';
if (!function_exists('img_ok')) { function img_ok(string $p): bool { return $p !== '' && strpos($p, '..') === false && (bool)preg_match('#^uploads/[^/]+$#', $p) && is_file(dirname(__DIR__).'/'.$p); } }
function slugify(string $s): string { $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($s))), '-'); return $s !== '' ? $s : 'cake'; }
function mins_text(?int $m): string { if (!$m) return ''; if ($m < 60) return $m.' min'; $h = intdiv($m, 60); $r = $m % 60; return $h.' hr'.($r ? ' '.$r.' min' : ''); }
function guide_secret(): string { return hash('sha256', (defined('DB_PASS') ? DB_PASS : '').'|'.(defined('DB_NAME') ? DB_NAME : '').'|ck-guides'); }
function guide_sig(int $orderId, int $designId): string { return substr(hash_hmac('sha256', $orderId.'|'.$designId, guide_secret()), 0, 32); }
function guide_url(int $orderId, int $designId): string { return 'guide.php?o='.$orderId.'&d='.$designId.'&k='.guide_sig($orderId, $designId); }
function design_by_slug(string $slug): ?array {
  try {
    $s = db()->prepare('SELECT d.*, p.id AS pid, p.price_pence AS price FROM cake_designs d LEFT JOIN products p ON p.id=d.product_id AND p.visible=1 AND p.price_pence>0 WHERE d.slug=? AND d.visible=1 LIMIT 1');
    $s->execute([$slug]); return $s->fetch() ?: null;
  } catch (Throwable $t) { return null; }
}
/** Plain text to HTML: "- " bullets, "1. " steps, short lines ending in ":" become sub-headings. */
function rich_text(string $text): void {
  $text = trim($text); if ($text === '') return;
  $mode = ''; $close = function () use (&$mode) { if ($mode !== '') echo '</'.$mode.'>'; $mode = ''; };
  foreach (preg_split('/\R/', $text) as $line) {
    $line = rtrim($line);
    if ($line === '') { $close(); continue; }
    if (preg_match('/^\s*-\s+(.*)$/', $line, $m)) { if ($mode !== 'ul') { $close(); echo '<ul>'; $mode = 'ul'; } echo '<li>'.e($m[1]).'</li>'; }
    elseif (preg_match('/^\s*\d+[.)]\s+(.*)$/', $line, $m)) { if ($mode !== 'ol') { $close(); echo '<ol>'; $mode = 'ol'; } echo '<li>'.e($m[1]).'</li>'; }
    elseif (preg_match('/^[^.!?]{3,80}:$/', $line)) { $close(); echo '<h4>'.e(rtrim($line, ':')).'</h4>'; }
    else { $close(); echo '<p>'.e($line).'</p>'; }
  }
  $close();
}
function nutrition_block(array $d): void {
  if (!isset($d['kcal']) || $d['kcal'] === null || $d['kcal'] === '') { echo '<p>Nutrition information is available on request.</p>'; return; }
  $rows = [['Energy', round($d['kcal'] * 4.184).' kJ / '.(int)$d['kcal'].' kcal', false], ['Fat', $d['fat'], true], ['of which saturates', $d['sat_fat'], 'sub'],
           ['Carbohydrate', $d['carbs'], true], ['of which sugars', $d['sugars'], 'sub'], ['Protein', $d['protein'], true], ['Salt', $d['salt'], true]]; ?>
  <table class="nt"><caption>Typical values per slice<?= !empty($d['serves']) ? ' (serves '.e($d['serves']).')' : '' ?></caption>
    <tr><th scope="col">Nutrient</th><th scope="col">Per slice</th></tr>
    <?php foreach ($rows as $r): if ($r[1] === null || $r[1] === '') continue; ?>
      <tr<?= $r[2] === 'sub' ? ' class="sub"' : '' ?>><td><?= e($r[0]) ?></td><td><?= $r[2] === false ? e((string)$r[1]) : e(rtrim(rtrim(number_format((float)$r[1], 2, '.', ''), '0'), '.')).' g' ?></td></tr>
    <?php endforeach; ?></table>
  <p class="nt-note"><?= e($d['nutrition_note'] !== '' ? $d['nutrition_note'] : 'Approximate values calculated from typical ingredients. Actual values vary with ingredients and portion size.') ?></p>
<?php }
function allergen_block(array $d): void {
  $names = []; foreach (array_filter(explode(',', (string)($d['allergens'] ?? ''))) as $k) if (isset(ALLERGENS[$k])) $names[] = ALLERGENS[$k];
  $ing = trim((string)($d['ingredients'] ?? '')); ?>
  <div class="pinfo">
    <?php if (!empty($d['allergen_checked'])): ?>
      <?php if ($ing !== ''): ?><p><strong>Ingredients:</strong> <?= e($ing) ?></p><?php endif; ?>
      <p><strong>Allergens:</strong> <?php if ($names): foreach ($names as $n): ?><span class="chip al"><?= e($n) ?></span><?php endforeach; else: ?>none of the 14 main allergens<?php endif; ?></p>
    <?php else: ?><p><strong>Ingredients and allergens:</strong> available on request. Please ask us before ordering.</p><?php endif; ?>
    <p>Made in a kitchen that handles allergens. See our <a href="terms.php#allergies">allergy terms</a>.</p>
  </div>
<?php }
function cakes_css(): void { ?>
<style>
.nt{border-collapse:collapse;width:100%;max-width:460px;margin:.6rem 0;font-size:.95rem}
.nt caption{text-align:left;font-weight:600;margin-bottom:.4rem}
.nt th,.nt td{border-bottom:1px solid #f0dcec;padding:.45rem .6rem;text-align:left}.nt th{background:var(--pink);font-weight:600}
.nt tr.sub td:first-child{padding-left:1.6rem;opacity:.85}.nt td:last-child,.nt th:last-child{text-align:right}
.nt-note{font-size:.85rem;opacity:.8;margin:.2rem 0 1rem}
</style>
<?php }
