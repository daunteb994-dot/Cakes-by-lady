<?php
require '../includes/auth.php'; require_admin();
require_once '../includes/social_lib.php';

$profileKeys = ['facebook', 'instagram', 'tiktok', 'x', 'linkedin', 'youtube'];
$labels = soc_profile_fields();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = $_POST['action'] ?? '';
    try {
        if ($a === 'profiles') {
            $up = db()->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
            $bad = [];
            foreach ($profileKeys as $k) {
                $v = trim((string)($_POST['p'][$k] ?? ''));
                if ($v !== '' && !preg_match('#^https://[^\s"<>]+$#i', $v)) { $bad[] = $labels[$k]; continue; }
                $up->execute([$k, mb_substr($v, 0, 250)]);
            }
            flash($bad ? 'Saved, except ' . implode(', ', $bad) . ': links must start with https://' : 'Profile links saved. They show in the website footer.');
        } elseif ($a === 'connect') {
            $r = soc_connect((string)($_POST['app_id'] ?? ''), (string)($_POST['app_secret'] ?? ''), (string)($_POST['user_token'] ?? ''), (string)(ck_soc_cfg()['graph_version'] ?? ''));
            if (!empty($r['error'])) throw new Exception($r['error']);
            $_SESSION['soc_pages'] = $r['pages'];
            if (count($r['pages']) === 1) { $_POST['page'] = 0; $a = 'pick'; }
            else flash('Found ' . count($r['pages']) . ' Pages. Choose the one for this website below.' . ($r['long_lived'] ? '' : ' (No App Secret given, so this connection will expire in about an hour.)'));
        }
        if ($a === 'pick') {
            $p = $_SESSION['soc_pages'][(int)($_POST['page'] ?? -1)] ?? null;
            if (!$p) throw new Exception('That Page was not found. Connect again.');
            ck_soc_save(['fb_page_id' => $p['id'], 'fb_page_name' => $p['name'], 'fb_token' => $p['token'], 'ig_id' => $p['ig_id'], 'ig_username' => $p['ig_username']]);
            unset($_SESSION['soc_pages']);
            flash('Connected to Facebook Page "' . $p['name'] . '"' . ($p['ig_id'] ? ' and Instagram @' . $p['ig_username'] : '. No Instagram business account is linked to this Page yet, see the guide') . '.');
        } elseif ($a === 'manual') {
            $id = preg_replace('/\D/', '', (string)$_POST['fb_page_id']); $ig = preg_replace('/\D/', '', (string)$_POST['ig_id']); $tok = trim((string)$_POST['fb_token']);
            $save = ['fb_page_id' => $id, 'ig_id' => $ig, 'fb_page_name' => trim((string)$_POST['fb_page_name']), 'ig_username' => ltrim(trim((string)$_POST['ig_username']), '@')];
            if ($tok !== '') $save['fb_token'] = $tok;
            ck_soc_save($save); flash('Connection details saved. Press "Test connection" to check them.');
        } elseif ($a === 'disconnect') {
            ck_soc_save(['fb_page_id' => '', 'fb_page_name' => '', 'fb_token' => '', 'ig_id' => '', 'ig_username' => '']); flash('Facebook and Instagram disconnected.');
        } elseif ($a === 'options') {
            $hook = trim((string)($_POST['webhook_url'] ?? ''));
            if ($hook !== '' && !preg_match('#^https://[^\s"<>]+$#i', $hook)) throw new Exception('The webhook address must start with https://');
            $gv = trim((string)($_POST['graph_version'] ?? ''));
            ck_soc_save(['webhook_url' => $hook, 'hashtags' => mb_substr(trim((string)($_POST['hashtags'] ?? '')), 0, 300),
                         'graph_version' => preg_match('/^v\d{2,3}\.0$/', $gv) ? $gv : '',
                         'auto_gallery' => isset($_POST['auto_gallery']) ? '1' : '0', 'auto_products' => isset($_POST['auto_products']) ? '1' : '0', 'auto_events' => isset($_POST['auto_events']) ? '1' : '0']);
            flash('Social media settings saved.');
        } elseif ($a === 'test') {
            $r = soc_check(ck_soc_cfg()); flash($r ? soc_summary($r) : 'Nothing is connected yet.');
        } elseif ($a === 'post') {
            $cfg = ck_soc_cfg();
            $text = trim((string)($_POST['text'] ?? '')); $title = trim((string)($_POST['title'] ?? ''));
            if ($text === '' && $title === '') throw new Exception('Write something to post.');
            $file = ''; $url = '';
            $up = $_FILES['photo'] ?? null;
            if ($up && $up['error'] === UPLOAD_ERR_OK) {
                $info = @getimagesize($up['tmp_name']);
                if (!in_array($info[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) throw new Exception('Use a JPG or PNG photo (Instagram does not take WebP).');
                if ($up['size'] > 8 * 1024 * 1024) throw new Exception('Photo must be under 8 MB.');
                // Keep a copy in uploads/ so Instagram and the webhook have a public link to it.
                $name = 'uploads/social-' . bin2hex(random_bytes(8)) . (($info[2] ?? 0) === IMAGETYPE_PNG ? '.png' : '.jpg');
                if (!move_uploaded_file($up['tmp_name'], dirname(__DIR__) . '/' . $name)) throw new Exception('Could not save the photo. Check the uploads folder can be written to.');
                $file = dirname(__DIR__) . '/' . $name; $url = ck_soc_base() . '/' . $name;
            } elseif ($up && $up['error'] !== UPLOAD_ERR_NO_FILE) throw new Exception('The photo did not upload (it may be too big for the host).');
            $link = trim((string)($_POST['link'] ?? ''));
            if ($link !== '' && !preg_match('#^https?://\S+$#', $link)) throw new Exception('The link must start with https://');
            $only = array_values(array_intersect((array)($_POST['to'] ?? []), ['facebook', 'instagram', 'webhook']));
            if (!$only) throw new Exception('Tick at least one place to post to.');
            $res = soc_post($cfg, ['title' => $title, 'text' => $text, 'link' => $link, 'image_file' => $file, 'image_url' => $url, 'source' => 'manual'], $only);
            ck_soc_log('manual', $title ?: mb_substr($text, 0, 60), $res);
            flash($res ? soc_summary($res) : 'None of the ticked places are connected.');
        }
    } catch (Throwable $ex) { flash($ex->getMessage()); }
    header('Location: social.php'); exit;
}

$cfg = ck_soc_cfg(); $on = soc_status($cfg);
$pages = $_SESSION['soc_pages'] ?? [];
$log = rows('SELECT * FROM social_log ORDER BY id DESC LIMIT 20');
$names = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'webhook' => 'Automation (webhook)'];
admin_head('Social media'); ?>
<h1>Social media</h1>
<p>Link your social pages to the website, and post new photos, products and events to them automatically. New to this? Read the <a href="social-guide.php">step-by-step guide to linking your accounts</a>.</p>

<div class="card"><h2>Connections</h2>
  <table><tr><th>Where</th><th>Status</th></tr>
    <tr><td>Facebook Page</td><td><?= $on['facebook'] ? '✓ ' . e($cfg['fb_page_name'] ?: $cfg['fb_page_id']) : 'Not connected' ?></td></tr>
    <tr><td>Instagram</td><td><?= $on['instagram'] ? '✓ @' . e($cfg['ig_username'] ?: $cfg['ig_id']) : 'Not connected' ?></td></tr>
    <tr><td>TikTok, X, LinkedIn and others</td><td><?= $on['webhook'] ? '✓ Through your automation webhook' : 'Not set up (optional, see the guide)' ?></td></tr>
  </table>
  <form method="post"><?= csrf_field() ?><button class="btn sm" name="action" value="test">Test connection</button>
  <?php if ($on['facebook'] || $on['instagram']): ?><button class="btn sm danger" name="action" value="disconnect" onclick="return confirm('Disconnect Facebook and Instagram?')">Disconnect Facebook &amp; Instagram</button><?php endif; ?></form>
</div>

<?php if (in_array(true, $on, true)): ?>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="post">
  <h2>Post now</h2>
  <p><small>For anything that is not added through the admin, like an offer or a cake you've just finished.</small></p>
  <label>Heading (optional)<input name="title" maxlength="120"></label>
  <label>Text<textarea name="text" rows="4" maxlength="2000"></textarea></label>
  <label>Link (optional)<input name="link" type="url" value="<?= e(ck_soc_base()) ?>"></label>
  <label>Photo (JPG or PNG, needed for Instagram)<input type="file" name="photo" accept="image/jpeg,image/png"></label>
  <p><?php foreach ($on as $k => $isOn): if ($isOn): ?><label class="chk"><input type="checkbox" name="to[]" value="<?= $k ?>" checked> <?= e($names[$k]) ?></label><?php endif; endforeach; ?></p>
  <button class="btn" onclick="this.textContent='Posting…'">Post</button>
</form>
<?php endif; ?>

<div class="card"><h2>Connect Facebook &amp; Instagram</h2>
<?php if ($pages): ?>
  <p>Choose the Page for this website. Its linked Instagram account is connected with it.</p>
  <?php foreach ($pages as $i => $p): ?>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="pick"><input type="hidden" name="page" value="<?= (int)$i ?>">
      <span><strong><?= e($p['name']) ?></strong><?= $p['ig_id'] ? ' · Instagram @' . e($p['ig_username']) : ' · no Instagram linked' ?></span><button class="btn sm">Use this Page</button></form>
  <?php endforeach; ?>
<?php else: ?>
  <p>Follow steps 1 to 4 of the <a href="social-guide.php#meta">guide</a>, then paste the three values here. The App Secret is only used once to make a connection that doesn't expire, and is not saved.</p>
  <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="connect">
    <label>App ID<input name="app_id" inputmode="numeric" maxlength="30"></label>
    <label>App Secret<input name="app_secret" type="password" maxlength="64"></label>
    <label>Access token from Graph API Explorer<textarea name="user_token" rows="3" required></textarea></label>
    <button class="btn">Connect</button></form>
  <details><summary>Enter the details by hand instead</summary>
    <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="manual">
      <label>Facebook Page ID<input name="fb_page_id" value="<?= e($cfg['fb_page_id'] ?? '') ?>" inputmode="numeric"></label>
      <label>Page name<input name="fb_page_name" value="<?= e($cfg['fb_page_name'] ?? '') ?>"></label>
      <label>Page access token<?= !empty($cfg['fb_token']) ? ' (saved, leave empty to keep it)' : '' ?><textarea name="fb_token" rows="3"></textarea></label>
      <label>Instagram business account ID<input name="ig_id" value="<?= e($cfg['ig_id'] ?? '') ?>" inputmode="numeric"></label>
      <label>Instagram username<input name="ig_username" value="<?= e($cfg['ig_username'] ?? '') ?>"></label>
      <button class="btn">Save details</button></form>
  </details>
<?php endif; ?>
</div>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="options">
  <h2>Posting settings</h2>
  <p>When these are ticked, the "Also post this to social media" box is ticked for you on each add form. You can still untick it for a single item.</p>
  <label class="chk"><input type="checkbox" name="auto_gallery" <?= ($cfg['auto_gallery'] ?? '1') === '1' ? 'checked' : '' ?>> New gallery photos</label>
  <label class="chk"><input type="checkbox" name="auto_products" <?= ($cfg['auto_products'] ?? '1') === '1' ? 'checked' : '' ?>> New shop products</label>
  <label class="chk"><input type="checkbox" name="auto_events" <?= ($cfg['auto_events'] ?? '1') === '1' ? 'checked' : '' ?>> New classes &amp; events</label>
  <label>Hashtags added to every post<input name="hashtags" maxlength="300" value="<?= e($cfg['hashtags'] ?? '') ?>" placeholder="#cakesbylady #birminghamcakes"></label>
  <label>Automation webhook for TikTok, X, LinkedIn and others (optional)<input name="webhook_url" type="url" value="<?= e($cfg['webhook_url'] ?? '') ?>" placeholder="https://hook.eu2.make.com/…"></label>
  <details><summary>Advanced</summary><label>Meta Graph API version<input name="graph_version" value="<?= e($cfg['graph_version'] ?? '') ?>" placeholder="<?= e(SOC_DEFAULT_GRAPH) ?>"></label></details>
  <button class="btn">Save settings</button></form>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="profiles">
  <h2>Your profile links</h2>
  <p>Paste the full address of each page (open your profile, copy the link from the address bar or Share &gt; Copy link). Empty ones are hidden on the website.</p>
  <?php foreach ($profileKeys as $k): ?><label><?= e($labels[$k]) ?><input name="p[<?= $k ?>]" type="url" value="<?= e(setting($k)) ?>" placeholder="https://"></label><?php endforeach; ?>
  <button class="btn">Save links</button></form>

<div class="card"><h2>Recent posts</h2>
<?php if (!$log): ?><p>Nothing posted yet.</p><?php else: ?><table><tr><th>When</th><th>What</th><th>Result</th></tr>
  <?php foreach ($log as $l): $res = json_decode($l['result'], true) ?: []; ?><tr><td><?= e(date('j M H:i', strtotime($l['created']))) ?></td><td><?= e($l['title']) ?><br><small><?= e($l['source']) ?></small></td><td>
    <?php foreach ($res as $r): ?><?= $r['ok'] ? '✓' : '✗' ?> <?php if (!empty($r['url'])): ?><a href="<?= e($r['url']) ?>" target="_blank" rel="noopener"><?= e($r['msg']) ?></a><?php else: ?><?= e($r['msg']) ?><?php endif; ?><br><?php endforeach; ?></td></tr><?php endforeach; ?></table><?php endif; ?>
</div>
<?php admin_foot();
