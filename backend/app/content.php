<?php
declare(strict_types=1);

/*
 * Schema v14: factory templates for the editor, screenshots of factories, web push notifications.
 * Loaded by api.php; the routes are in dispatch() there.
 */

/* ================================================================== templates */

/** public factories the team marked as templates ("Vorlage einfügen…" in the editor) */
function h_templates(): never
{
    $viewer = current_user();
    $rows = q('SELECT ' . LIST_COLUMNS . ' FROM factories f JOIN users u ON u.id = f.user_id
        WHERE ' . PUBLIC_FACTORY_WHERE . ' AND f.is_template = 1 ORDER BY f.title COLLATE NOCASE LIMIT 100')->fetchAll();
    json_out(['factories' => array_map(fn ($f) => factory_meta($f, $viewer), $rows)]);
}

function h_admin_template(string $pid): never
{
    $admin = require_perm('factories.feature');
    $f = find_factory($pid);
    if ($f['visibility'] !== 'public' || $f['removed_at'] !== null) {
        fail(422, 'Nur öffentliche Factories können Vorlagen sein.');
    }
    q('UPDATE factories SET is_template = 1 WHERE id = ?', [$f['id']]);
    admin_log($admin, 'factory.template', $pid . ' „' . $f['title'] . '“ von ' . $f['username']);
    json_out(['factory' => factory_meta(find_factory($pid), $admin)]);
}

function h_admin_untemplate(string $pid): never
{
    $admin = require_perm('factories.feature');
    $f = find_factory($pid);
    q('UPDATE factories SET is_template = 0 WHERE id = ?', [$f['id']]);
    admin_log($admin, 'factory.untemplate', $pid . ' „' . $f['title'] . '“ von ' . $f['username']);
    json_out(['factory' => factory_meta(find_factory($pid), $admin)]);
}

/* ================================================================== screenshots */

const SCREENS_PER_FACTORY = 8;
const SCREEN_MAX_BYTES = 8 * 1024 * 1024;
const SCREEN_MAX_SIDE = 1920;
const SCREEN_THUMB_SIDE = 480;

function screens_dir(): string
{
    $dir = APP_ROOT . '/data/screens';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    return $dir;
}

function screen_out(array $s, string $pid): array
{
    $base = '/api/factories/' . $pid . '/screens/' . (int) $s['id'];
    return [
        'id' => (int) $s['id'],
        'url' => $base . '?v=' . $s['file'],
        'thumb' => $base . '?size=thumb&v=' . $s['file'],
        'caption' => $s['caption'],
        'width' => (int) $s['width'],
        'height' => (int) $s['height'],
        'author' => $s['author'] ?? null,
        'created_at' => (int) $s['created_at'],
    ];
}

function viewable_factory(string $pid): array
{
    $f = find_factory($pid);
    if (!can_view($f, current_user())) {
        fail(404, 'Factory nicht gefunden.');
    }
    return $f;
}

function h_screens(string $pid): never
{
    $f = viewable_factory($pid);
    $rows = q('SELECT s.*, u.username AS author FROM factory_screens s LEFT JOIN users u ON u.id = s.user_id WHERE s.factory_id = ? ORDER BY s.sort, s.id', [$f['id']])->fetchAll();
    json_out(['screens' => array_map(fn ($s) => screen_out($s, $pid), $rows), 'max' => SCREENS_PER_FACTORY]);
}

/** resized copy as WebP (JPEG when WebP is missing); returns [bytes, width, height] */
function encode_screen(GdImage $src, int $maxSide, int $quality): array
{
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, $maxSide / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = $scale < 1 ? imagescale($src, $nw, $nh, IMG_BICUBIC) : $src;
    ob_start();
    if (function_exists('imagewebp')) {
        imagewebp($dst, null, $quality);
    } else {
        imagejpeg($dst, null, $quality);
    }
    $bytes = (string) ob_get_clean();
    return [$bytes, imagesx($dst), imagesy($dst)];
}

/** multipart: image (JPEG/PNG/WebP, max 8 MB), caption (optional) */
function h_screen_upload(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_edit($f, $u)) {
        fail(403, 'Nur Ersteller und Co-Autoren können Bilder hinzufügen.');
    }
    if (!function_exists('imagecreatefromstring')) {
        fail(503, 'Die Bildverarbeitung ist auf dem Server nicht verfügbar.');
    }
    rate_limit('screen-upload:' . $u['id'], 30, 3600);
    $count = (int) q('SELECT COUNT(*) FROM factory_screens WHERE factory_id = ?', [$f['id']])->fetchColumn();
    if ($count >= SCREENS_PER_FACTORY) {
        fail(422, t('Höchstens {n} Bilder pro Factory.', ['n' => SCREENS_PER_FACTORY]));
    }
    $file = $_FILES['image'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        fail(422, 'Bitte wähle ein Bild aus.');
    }
    if ($file['size'] > SCREEN_MAX_BYTES) {
        fail(422, 'Das Bild ist zu groß (höchstens 8 MB).');
    }
    $data = (string) file_get_contents($file['tmp_name']);
    $info = @getimagesizefromstring($data);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 16_000_000) {
        fail(422, 'Bitte lade ein JPEG-, PNG- oder WebP-Bild hoch.');
    }
    $img = @imagecreatefromstring($data);
    if (!$img) {
        fail(422, 'Das Bild konnte nicht gelesen werden.');
    }
    // EXIF rotation of phone photos
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($file['tmp_name']);
        $rot = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($rot !== 0) {
            $img = imagerotate($img, $rot, 0) ?: $img;
        }
    }
    [$full, $w, $h] = encode_screen($img, SCREEN_MAX_SIDE, 82);
    [$thumb] = encode_screen($img, SCREEN_THUMB_SIDE, 75);
    $name = bin2hex(random_bytes(12));
    $dir = screens_dir();
    file_put_contents("$dir/$name.img", $full);
    file_put_contents("$dir/{$name}_t.img", $thumb);
    $caption = mb_substr(trim((string) ($_POST['caption'] ?? '')), 0, 200);
    q('INSERT INTO factory_screens (factory_id, user_id, file, width, height, bytes, caption, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$f['id'], $u['id'], $name, $w, $h, strlen($full), $caption, $count, time()]);
    h_screens($pid);
}

function h_screen_get(string $pid, string $id): never
{
    $f = viewable_factory($pid);
    $s = row('SELECT * FROM factory_screens WHERE id = ? AND factory_id = ?', [(int) $id, $f['id']]);
    if ($s === null || !preg_match('/^[a-f0-9]{24}$/', $s['file'])) {
        fail(404, 'Bild nicht gefunden.');
    }
    $path = screens_dir() . '/' . $s['file'] . (($_GET['size'] ?? '') === 'thumb' ? '_t' : '') . '.img';
    if (!is_file($path)) {
        fail(404, 'Bild nicht gefunden.');
    }
    $bytes = (string) file_get_contents($path);
    $type = str_starts_with($bytes, 'RIFF') ? 'image/webp' : 'image/jpeg';
    header('Content-Type: ' . $type);
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    // the file name changes with every upload (?v=), so it can be cached; private factories only in the browser
    header('Cache-Control: ' . ($f['visibility'] === 'public' ? 'public' : 'private') . ', max-age=31536000, immutable');
    echo $bytes;
    exit;
}

function h_screen_update(string $pid, string $id): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_edit($f, $u)) {
        fail(403, 'Dafür fehlt dir die Berechtigung.');
    }
    $caption = str_in(body(), 'caption', 200, false, 'Beschreibung');
    q('UPDATE factory_screens SET caption = ? WHERE id = ? AND factory_id = ?', [$caption, (int) $id, $f['id']]);
    h_screens($pid);
}

function h_screen_delete(string $pid, string $id): never
{
    $u = require_user();
    $f = find_factory($pid);
    $staff = can($u, 'factories.remove');
    if (!can_edit($f, $u) && !$staff) {
        fail(403, 'Dafür fehlt dir die Berechtigung.');
    }
    $s = row('SELECT * FROM factory_screens WHERE id = ? AND factory_id = ?', [(int) $id, $f['id']]);
    if ($s === null) {
        fail(404, 'Bild nicht gefunden.');
    }
    q('DELETE FROM factory_screens WHERE id = ?', [$s['id']]);
    delete_screen_files($s['file']);
    if ($staff && !can_edit($f, $u)) {
        admin_log($u, 'factory.screen_delete', $pid . ' „' . $f['title'] . '“ von ' . $f['username']);
    }
    h_screens($pid);
}

function delete_screen_files(string $name): void
{
    if (!preg_match('/^[a-f0-9]{24}$/', $name)) {
        return;
    }
    $dir = screens_dir();
    @unlink("$dir/$name.img");
    @unlink("$dir/{$name}_t.img");
}

/** files whose rows are gone (factory or account deleted: the rows go by cascade) – background job */
function prune_orphan_screens(): void
{
    $dir = APP_ROOT . '/data/screens';
    if (!is_dir($dir)) {
        return;
    }
    $known = array_flip(q('SELECT file FROM factory_screens')->fetchAll(PDO::FETCH_COLUMN));
    foreach (glob("$dir/*.img") ?: [] as $path) {
        $name = preg_replace('/(_t)?\.img$/', '', basename($path));
        if (!isset($known[$name]) && filemtime($path) < time() - 3600) {
            @unlink($path);
        }
    }
}

/* ================================================================== web push */

/** VAPID key pair (P-256), created on first use in data/vapid.pem */
function vapid_key()
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $file = APP_ROOT . '/data/vapid.pem';
    if (!is_file($file)) {
        $opts = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        // PHP on Windows has no default openssl.cnf (Linux servers do)
        $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
        if (is_file($cnf) && !getenv('OPENSSL_CONF')) {
            $opts['config'] = $cnf;
        }
        $new = openssl_pkey_new($opts);
        if (!$new || !openssl_pkey_export($new, $pem, null, isset($opts['config']) ? ['config' => $opts['config']] : [])) {
            fail(503, 'Push-Benachrichtigungen sind auf dem Server nicht verfügbar.');
        }
        file_put_contents($file, $pem, LOCK_EX);
        @chmod($file, 0600);
    }
    $key = openssl_pkey_get_private((string) file_get_contents($file));
    if (!$key) {
        fail(503, 'Push-Benachrichtigungen sind auf dem Server nicht verfügbar.');
    }
    return $key;
}

/** public key as the browser wants it (uncompressed point, base64url) */
function vapid_public(): string
{
    $d = openssl_pkey_get_details(vapid_key());
    return b64url("\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT));
}

/** ES256 JWT for the push service of $endpoint */
function vapid_jwt(string $endpoint): string
{
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $from = (string) config()['mail_from'];
    $data = b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64url(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:' . $from]));
    openssl_sign($data, $der, vapid_key(), OPENSSL_ALGO_SHA256);
    // DER sequence of two integers -> 64 bytes r||s
    $off = 3;
    $rLen = ord($der[$off]);
    $r = substr($der, $off + 1, $rLen);
    $off += 2 + $rLen;
    $sLen = ord($der[$off]);
    $s = substr($der, $off + 1, $sLen);
    $fix = fn ($n) => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT);
    return $data . '.' . b64url($fix($r) . $fix($s));
}

const MAX_PUSH_DEVICES = 5;

/**
 * Push goes only to the push services of the browsers (the server sends requests to this URL, so it must not be any
 * address a client makes up).
 */
function push_endpoint_ok(string $endpoint): bool
{
    $p = parse_url($endpoint);
    $host = strtolower((string) ($p['host'] ?? ''));
    if (($p['scheme'] ?? '') !== 'https' || $host === '' || isset($p['port']) || isset($p['user'])) {
        return false;
    }
    foreach (['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'] as $service) {
        if ($host === $service || str_ends_with($host, '.' . $service)) {
            return true;
        }
    }
    return false;
}

function h_push_key(): never
{
    json_out(['key' => vapid_public()]);
}

/** body {endpoint, keys: {p256dh, auth}} */
function h_push_subscribe(): never
{
    $u = require_user();
    $b = body();
    $endpoint = str_in($b, 'endpoint', 1000, true, 'Endpoint');
    if (!push_endpoint_ok($endpoint)) {
        fail(422, 'Ungültiges Push-Abonnement.');
    }
    $keys = is_array($b['keys'] ?? null) ? $b['keys'] : [];
    rate_limit('push-sub:' . $u['id'], 20, 3600);
    // a few devices per account; the oldest subscriptions make room
    q('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint != ? AND id NOT IN (SELECT id FROM push_subscriptions WHERE user_id = ? AND endpoint != ? ORDER BY created_at DESC LIMIT ?)',
        [$u['id'], $endpoint, $u['id'], $endpoint, MAX_PUSH_DEVICES - 1]);
    q('INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, created_at) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(endpoint) DO UPDATE SET user_id = excluded.user_id, p256dh = excluded.p256dh, auth = excluded.auth, fails = 0',
        [$u['id'], $endpoint, mb_substr((string) ($keys['p256dh'] ?? ''), 0, 200), mb_substr((string) ($keys['auth'] ?? ''), 0, 100), time()]);
    json_out(['ok' => true]);
}

function h_push_unsubscribe(): never
{
    $u = require_user();
    $endpoint = str_in(body(), 'endpoint', 1000, true, 'Endpoint');
    q('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?', [$u['id'], $endpoint]);
    json_out(['ok' => true]);
}

/**
 * Wakes the user's devices (push without payload: the service worker then asks /api/push/latest what to show).
 * At most one push per user every 20 seconds; gone subscriptions (404/410) are removed.
 */
function send_push(int $userId): void
{
    $subs = q('SELECT * FROM push_subscriptions WHERE user_id = ?', [$userId])->fetchAll();
    if (!$subs || !rate_allow('push-send:' . $userId, 1, 20)) {
        return;
    }
    $k = vapid_public();
    foreach ($subs as $s) {
        if (!push_endpoint_ok((string) $s['endpoint'])) {
            q('DELETE FROM push_subscriptions WHERE id = ?', [$s['id']]);
            continue;
        }
        $ch = curl_init($s['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: normal', 'Content-Length: 0', 'Authorization: vapid t=' . vapid_jwt($s['endpoint']) . ', k=' . $k],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if (PHP_OS_FAMILY === 'Windows') {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($status === 404 || $status === 410) {
            q('DELETE FROM push_subscriptions WHERE id = ?', [$s['id']]);
        } elseif ($status >= 200 && $status < 300) {
            q('UPDATE push_subscriptions SET last_ok_at = ?, fails = 0 WHERE id = ?', [time(), $s['id']]);
        } else {
            q('UPDATE push_subscriptions SET fails = fails + 1 WHERE id = ?', [$s['id']]);
            q('DELETE FROM push_subscriptions WHERE id = ? AND fails >= 20', [$s['id']]);
            app_error("push to {$s['id']} failed: HTTP $status");
        }
    }
}

/** called by notify(): push when the user wants this type as push */
function push_for_notification(int $userId, string $type): void
{
    if ((notify_prefs($userId)[$type]['push'] ?? true) === false) {
        return;
    }
    if (!row('SELECT 1 FROM push_subscriptions WHERE user_id = ? LIMIT 1', [$userId])) {
        return;
    }
    after_response(fn () => send_push($userId));
}

/** what the service worker shows: the newest unread notification, in the user's language */
function h_push_latest(): never
{
    $u = current_user();
    if ($u === null) {
        json_out(['notification' => null]);
    }
    $rows = notification_rows((int) $u['id'], 5);
    $n = null;
    foreach ($rows as $r) {
        if ($r['read_at'] === null) {
            $n = $r;
            break;
        }
    }
    if ($n === null) {
        json_out(['notification' => null, 'unread' => 0]);
    }
    $lang = ($u['lang'] ?? 'de') === 'en' ? 'en' : 'de';
    $url = match ($n['type']) {
        'comment', 'reply', 'mention' => $n['factory_pid'] ? '/f/' . $n['factory_pid'] . '#kommentare' : '/benachrichtigungen',
        'follow' => $n['actor'] ? '/u/' . rawurlencode($n['actor']) : '/benachrichtigungen',
        'invite' => '/benachrichtigungen',
        default => $n['factory_pid'] ? '/f/' . $n['factory_pid'] : '/benachrichtigungen',
    };
    json_out(['notification' => [
        'id' => (int) $n['id'],
        'title' => 'Satisfactory Architect',
        'body' => notification_text($n, $lang),
        'url' => $url,
    ], 'unread' => notifications_unread($u)]);
}
