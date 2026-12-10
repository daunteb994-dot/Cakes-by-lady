<?php
/** Cakes by Lady: social media settings, sharing and post log (uses includes/social_core.php). */
require_once __DIR__ . '/social_core.php';

/** Own tables, made the first time they are needed, so no SQL import is required. */
function ck_soc_tables(): void {
    static $done = false; if ($done) return; $done = true;
    db()->exec('CREATE TABLE IF NOT EXISTS social_settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NOT NULL) DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS social_log (id INT AUTO_INCREMENT PRIMARY KEY, created DATETIME NOT NULL, source VARCHAR(40) NOT NULL, title VARCHAR(200) NOT NULL, result TEXT NOT NULL, ok TINYINT(1) NOT NULL DEFAULT 0) DEFAULT CHARSET=utf8mb4');
}
function ck_soc_cfg(): array {
    ck_soc_tables();
    $c = db()->query('SELECT k,v FROM social_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $c + ['auto_gallery' => '1', 'auto_products' => '1', 'auto_events' => '1'];
}
function ck_soc_save(array $kv): void {
    ck_soc_tables();
    $up = db()->prepare('INSERT INTO social_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
    foreach ($kv as $k => $v) $up->execute([$k, (string)$v]);
}
function ck_soc_base(): string {
    $s = __DIR__ . '/stripe.php';
    if (is_file($s)) { require_once $s; if (function_exists('site_url')) return site_url(); }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
}
function ck_soc_connected(?array $cfg = null): bool { return in_array(true, soc_status($cfg ?? ck_soc_cfg()), true); }
/** Should the "share" box be ticked for this kind of post (gallery, products, events)? */
function ck_soc_auto(string $kind): bool { $c = ck_soc_cfg(); return ck_soc_connected($c) && ($c['auto_' . $kind] ?? '1') === '1'; }

/**
 * Share something that was just added. $image is a site path like uploads/x.jpg.
 * Returns a one-line summary for the admin's flash message ('' if nothing is connected).
 */
function ck_soc_share(string $source, string $title, string $text, string $path, string $image = ''): string {
    try {
        $cfg = ck_soc_cfg();
        if (!ck_soc_connected($cfg)) return '';
        $base = ck_soc_base();
        $file = '';
        if ($image !== '' && preg_match('#^uploads/[A-Za-z0-9._-]+$#', $image) && is_file(dirname(__DIR__) . '/' . $image)) $file = dirname(__DIR__) . '/' . $image;
        $post = ['title' => $title, 'text' => $text, 'link' => $base . '/' . ltrim($path, '/'), 'source' => $source,
                 'image_file' => $file, 'image_url' => $file ? $base . '/' . $image : ''];
        $res = soc_post($cfg, $post);
        ck_soc_log($source, $title, $res);
        return soc_summary($res);
    } catch (Throwable $t) {
        error_log('Social share failed: ' . $t->getMessage());
        return '✗ Social media: ' . $t->getMessage();
    }
}
function ck_soc_log(string $source, string $title, array $res): void {
    if (!$res) return;
    ck_soc_tables();
    $ok = !in_array(false, array_column($res, 'ok'), true);
    db()->prepare('INSERT INTO social_log (created,source,title,result,ok) VALUES (NOW(),?,?,?,?)')->execute([$source, mb_substr($title, 0, 200), json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $ok ? 1 : 0]);
    db()->exec('DELETE FROM social_log WHERE id < (SELECT m FROM (SELECT MAX(id) - 100 AS m FROM social_log) t)');
}

/** The tick box shown under each "add" form. */
function ck_soc_checkbox(string $kind): string {
    if (!ck_soc_connected()) return '<p><small>Want this to post to Facebook and Instagram too? <a href="social.php">Connect your social media</a>.</small></p>';
    return '<label class="chk"><input type="checkbox" name="share_social" value="1"' . (ck_soc_auto($kind) ? ' checked' : '') . '> Also post this to social media</label>';
}
