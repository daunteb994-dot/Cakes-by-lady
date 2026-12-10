<?php
/**
 * Social posting engine (shared by Diagos Sites PHP sites).
 *
 * Posts to a Facebook Page, an Instagram business account and an optional
 * webhook (Make / Zapier / Pipedream) for TikTok, X, LinkedIn and anything else.
 * Storage-free: every function takes the config array, so each site keeps its
 * own way of saving settings.
 *
 * Config keys: fb_page_id, fb_page_name, fb_token, ig_id, ig_username,
 *              webhook_url, hashtags, graph_version
 * A post:      ['title','text','link','image_url','image_file']
 */

if (!defined('SOC_DEFAULT_GRAPH')) define('SOC_DEFAULT_GRAPH', 'v26.0');
if (!defined('SOC_GRAPH_HOST')) define('SOC_GRAPH_HOST', 'https://graph.facebook.com');

function soc_graph(array $cfg): string {
    $v = (string)($cfg['graph_version'] ?? '');
    return SOC_GRAPH_HOST . '/' . (preg_match('/^v\d{2,3}\.0$/', $v) ? $v : SOC_DEFAULT_GRAPH);
}

/** Small curl wrapper. Returns [http_code, decoded_json_or_null, raw]. */
function soc_http(string $method, string $url, $fields = null, bool $json = false): array {
    if (!function_exists('curl_init')) return [0, null, 'The curl extension is not switched on for this host.'];
    $ch = curl_init($url);
    $opts = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10];
    if ($fields !== null) {
        if ($json) { $opts[CURLOPT_POSTFIELDS] = json_encode($fields); $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json']; }
        else $opts[CURLOPT_POSTFIELDS] = $fields; // array (multipart when it holds a CURLFile)
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return [0, null, $err ?: 'No response'];
    return [$code, json_decode((string)$raw, true), (string)$raw];
}

/** Turns a Graph API reply into a short, human error (or '' when fine). */
function soc_err($code, $j, string $raw = ''): string {
    if ($code >= 200 && $code < 300 && empty($j['error'])) return '';
    $m = $j['error']['message'] ?? ($raw !== '' ? mb_substr(strip_tags($raw), 0, 160) : 'No reply from the server');
    if (($j['error']['code'] ?? 0) == 190) $m = 'The connection has expired or been removed. Reconnect on the Social media page. (' . $m . ')';
    return $m;
}

function soc_caption(array $cfg, array $post, bool $instagram = false): string {
    $parts = [];
    $title = trim((string)($post['title'] ?? ''));
    $text = trim((string)($post['text'] ?? ''));
    if ($title !== '' && stripos($text, $title) !== 0) $parts[] = $title;
    if ($text !== '') $parts[] = $text;
    $link = trim((string)($post['link'] ?? ''));
    if ($link !== '') $parts[] = $instagram ? 'Link in bio · ' . preg_replace('#^https?://#', '', $link) : $link;
    $tags = trim((string)($cfg['hashtags'] ?? ''));
    if ($tags !== '') $parts[] = $tags;
    $c = implode("\n\n", $parts);
    return mb_substr($c, 0, $instagram ? 2200 : 60000);
}

function soc_status(array $cfg): array {
    return [
        'facebook'  => !empty($cfg['fb_page_id']) && !empty($cfg['fb_token']),
        'instagram' => !empty($cfg['ig_id']) && !empty($cfg['fb_token']),
        'webhook'   => !empty($cfg['webhook_url']),
    ];
}

/**
 * Post everywhere that is connected. $only limits to some channels (e.g. ['facebook']).
 * Returns ['facebook' => ['ok'=>bool,'msg'=>..,'url'=>..], ...] for each channel tried.
 */
function soc_post(array $cfg, array $post, ?array $only = null): array {
    $on = soc_status($cfg);
    $want = fn($ch) => $on[$ch] && ($only === null || in_array($ch, $only, true));
    $g = soc_graph($cfg); $tok = (string)($cfg['fb_token'] ?? ''); $page = (string)($cfg['fb_page_id'] ?? '');
    $file = (string)($post['image_file'] ?? '');
    $imgUrl = trim((string)($post['image_url'] ?? ''));
    $hasFile = $file !== '' && is_file($file);
    $out = [];
    $fbPhotoId = null;

    if ($want('facebook')) {
        $msg = soc_caption($cfg, $post);
        if ($hasFile) {
            [$c, $j, $r] = soc_http('POST', "$g/$page/photos", ['source' => new CURLFile($file), 'message' => $msg, 'access_token' => $tok]);
        } elseif ($imgUrl !== '') {
            [$c, $j, $r] = soc_http('POST', "$g/$page/photos", ['url' => $imgUrl, 'message' => $msg, 'access_token' => $tok]);
        } else {
            $f = ['message' => $msg, 'access_token' => $tok];
            if (!empty($post['link'])) $f['link'] = $post['link'];
            [$c, $j, $r] = soc_http('POST', "$g/$page/feed", $f);
        }
        $e = soc_err($c, $j, $r);
        if ($e === '' && ($hasFile || $imgUrl !== '')) $fbPhotoId = $j['id'] ?? null;
        $pid = $j['post_id'] ?? $j['id'] ?? '';
        $out['facebook'] = $e === '' ? ['ok' => true, 'msg' => 'Posted to Facebook', 'url' => $pid ? 'https://www.facebook.com/' . $pid : '']
                                     : ['ok' => false, 'msg' => 'Facebook: ' . $e];
    }

    if ($want('instagram')) {
        $out['instagram'] = soc_post_instagram($cfg, $post, $fbPhotoId, $hasFile ? $file : '', $imgUrl);
    }

    if ($want('webhook')) {
        $payload = ['title' => (string)($post['title'] ?? ''), 'text' => (string)($post['text'] ?? ''), 'caption' => soc_caption($cfg, $post),
                    'link' => (string)($post['link'] ?? ''), 'image_url' => $imgUrl, 'hashtags' => (string)($cfg['hashtags'] ?? ''),
                    'source' => (string)($post['source'] ?? 'manual'), 'sent_at' => date('c')];
        [$c, $j, $r] = soc_http('POST', (string)$cfg['webhook_url'], $payload, true);
        $out['webhook'] = ($c >= 200 && $c < 300) ? ['ok' => true, 'msg' => 'Sent to your automation (webhook)']
                                                  : ['ok' => false, 'msg' => 'Webhook: ' . ($c ? "the address replied with error $c" : $r)];
    }
    return $out;
}

/**
 * Instagram needs a public photo link. Free hosts often block Meta's photo fetcher
 * with a browser check, so when a Facebook Page is connected we host the photo on
 * Facebook first (posted or as an unpublished photo) and give Instagram that link.
 */
function soc_post_instagram(array $cfg, array $post, ?string $fbPhotoId, string $file, string $imgUrl): array {
    $g = soc_graph($cfg); $tok = (string)$cfg['fb_token']; $ig = (string)$cfg['ig_id']; $page = (string)($cfg['fb_page_id'] ?? '');
    if ($file === '' && $imgUrl === '') return ['ok' => false, 'msg' => 'Instagram: skipped, Instagram posts need a photo'];
    $src = '';
    if ($page !== '') {
        if (!$fbPhotoId) {
            $f = ['published' => 'false', 'access_token' => $tok];
            if ($file !== '') $f['source'] = new CURLFile($file); else $f['url'] = $imgUrl;
            [$c, $j, $r] = soc_http('POST', "$g/$page/photos", $f);
            if (soc_err($c, $j, $r) === '') $fbPhotoId = $j['id'] ?? null;
        }
        if ($fbPhotoId) {
            [$c, $j] = soc_http('GET', "$g/$fbPhotoId?fields=images&access_token=" . urlencode($tok));
            $src = (string)($j['images'][0]['source'] ?? '');
        }
    }
    if ($src === '') $src = $imgUrl;
    if ($src === '') return ['ok' => false, 'msg' => 'Instagram: could not get a public link for the photo'];

    [$c, $j, $r] = soc_http('POST', "$g/$ig/media", ['image_url' => $src, 'caption' => soc_caption($cfg, $post, true), 'access_token' => $tok]);
    if (($e = soc_err($c, $j, $r)) !== '') return ['ok' => false, 'msg' => 'Instagram: ' . $e];
    $cid = (string)$j['id'];
    for ($i = 0; $i < 6; $i++) { // wait for Instagram to finish processing the photo
        [$c, $s] = soc_http('GET', "$g/$cid?fields=status_code&access_token=" . urlencode($tok));
        $st = $s['status_code'] ?? 'FINISHED';
        if ($st === 'FINISHED') break;
        if ($st === 'ERROR' || $st === 'EXPIRED') return ['ok' => false, 'msg' => 'Instagram could not process the photo (use a JPG under 8 MB, not too tall or wide)'];
        sleep(2);
    }
    [$c, $j, $r] = soc_http('POST', "$g/$ig/media_publish", ['creation_id' => $cid, 'access_token' => $tok]);
    if (($e = soc_err($c, $j, $r)) !== '') return ['ok' => false, 'msg' => 'Instagram: ' . $e];
    $link = '';
    if (!empty($j['id'])) { [, $p] = soc_http('GET', "$g/{$j['id']}?fields=permalink&access_token=" . urlencode($tok)); $link = (string)($p['permalink'] ?? ''); }
    return ['ok' => true, 'msg' => 'Posted to Instagram', 'url' => $link];
}

/**
 * The "connect" helper: swaps a short-lived token from Graph API Explorer for a
 * long-lived one, then lists the Pages it can post to. Page tokens made from a
 * long-lived user token do not expire. The app secret is used once and not kept.
 */
function soc_connect(string $appId, string $appSecret, string $userToken, string $version = ''): array {
    $g = soc_graph(['graph_version' => $version]);
    $appId = preg_replace('/\D/', '', $appId); $userToken = trim($userToken); $appSecret = trim($appSecret);
    if ($userToken === '') return ['error' => 'Paste the access token from Graph API Explorer.'];
    $long = $userToken;
    if ($appId !== '' && $appSecret !== '') {
        [$c, $j, $r] = soc_http('GET', "$g/oauth/access_token?" . http_build_query(['grant_type' => 'fb_exchange_token', 'client_id' => $appId, 'client_secret' => $appSecret, 'fb_exchange_token' => $userToken]));
        if (($e = soc_err($c, $j, $r)) !== '') return ['error' => 'Meta rejected the token swap: ' . $e];
        $long = (string)$j['access_token'];
    }
    [$c, $j, $r] = soc_http('GET', "$g/me/accounts?" . http_build_query(['fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 50, 'access_token' => $long]));
    if (($e = soc_err($c, $j, $r)) !== '') return ['error' => 'Could not list your Pages: ' . $e];
    $pages = [];
    foreach ($j['data'] ?? [] as $p) {
        $pages[] = ['id' => (string)$p['id'], 'name' => (string)$p['name'], 'token' => (string)$p['access_token'],
                    'ig_id' => (string)($p['instagram_business_account']['id'] ?? ''), 'ig_username' => (string)($p['instagram_business_account']['username'] ?? '')];
    }
    if (!$pages) return ['error' => 'No Facebook Pages came back. When you made the token, tick your Page and the permissions listed in the guide.'];
    return ['pages' => $pages, 'long_lived' => $long !== $userToken];
}

/** Quick health check of the saved connection. */
function soc_check(array $cfg): array {
    $on = soc_status($cfg); $out = [];
    $g = soc_graph($cfg); $tok = (string)($cfg['fb_token'] ?? '');
    if ($on['facebook']) {
        [$c, $j, $r] = soc_http('GET', "$g/{$cfg['fb_page_id']}?fields=name&access_token=" . urlencode($tok));
        $e = soc_err($c, $j, $r); $out['facebook'] = $e === '' ? ['ok' => true, 'msg' => 'Facebook Page "' . ($j['name'] ?? '') . '" is connected'] : ['ok' => false, 'msg' => 'Facebook: ' . $e];
    }
    if ($on['instagram']) {
        [$c, $j, $r] = soc_http('GET', "$g/{$cfg['ig_id']}?fields=username&access_token=" . urlencode($tok));
        $e = soc_err($c, $j, $r); $out['instagram'] = $e === '' ? ['ok' => true, 'msg' => 'Instagram @' . ($j['username'] ?? '') . ' is connected'] : ['ok' => false, 'msg' => 'Instagram: ' . $e];
    }
    if ($on['webhook']) $out['webhook'] = ['ok' => true, 'msg' => 'Webhook address saved (use "Post now" to send a test)'];
    return $out;
}

function soc_summary(array $res): string {
    if (!$res) return '';
    return implode(' · ', array_map(fn($r) => ($r['ok'] ? '✓ ' : '✗ ') . $r['msg'], $res));
}

/** Platforms people link to from the site (profile links). */
function soc_profile_fields(): array {
    return ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'x' => 'X (Twitter)',
            'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'threads' => 'Threads', 'pinterest' => 'Pinterest'];
}
