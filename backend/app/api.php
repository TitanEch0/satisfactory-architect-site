<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/social.php';
require __DIR__ . '/extras.php';
require __DIR__ . '/more.php';
require __DIR__ . '/team.php';
require __DIR__ . '/useradmin.php';
require __DIR__ . '/ops.php';
require __DIR__ . '/content.php';

/* ================================================================== factories */

/** Validates an editor save (AppState JSON) and returns [json, stats]. */
function validate_factory_data(mixed $data): array
{
    if (!is_array($data) || ($data['type'] ?? null) !== 'app-state' || !isset($data['version']) || !is_array($data['pages'] ?? null)) {
        fail(422, 'Die Factory-Daten sind ungültig.');
    }
    if (count($data['pages']) === 0) {
        fail(422, 'Die Factory hat keine Seiten.');
    }
    $nodes = 0;
    $buildings = 0.0;
    foreach ($data['pages'] as $page) {
        if (!is_array($page) || !is_array($page['nodes'] ?? null)) {
            fail(422, 'Die Factory-Daten sind ungültig (Seite).');
        }
        foreach ($page['nodes'] as $node) {
            $nodes++;
            $p = $node['properties'] ?? null;
            if (is_array($p) && ($p['type'] ?? '') === 'production' && in_array($p['details']['type'] ?? '', ['recipe', 'extraction', 'power-production'], true)) {
                // machines = multiplier / clock speed (community: the multiplier is the throughput factor)
                $clock = (float) ($p['clockSpeed'] ?? 100);
                $clock = $clock > 0 ? min(250.0, max(1.0, $clock)) : 100.0;
                $buildings += max(0, (float) ($p['multiplier'] ?? 1)) / ($clock / 100);
            }
        }
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > MAX_FACTORY_BYTES) {
        fail(413, t('Die Factory ist zu groß (max. {mb} MB).', ['mb' => MAX_FACTORY_BYTES / 1024 / 1024]));
    }
    return [$json, ['page_count' => count($data['pages']), 'node_count' => $nodes, 'building_count' => (int) ceil($buildings)]];
}

/** @return list<array{id:string,ref:string,name:string,logo:string}> */
function validate_mods(mixed $mods): array
{
    if ($mods === null) {
        return [];
    }
    if (!is_array($mods) || count($mods) > MAX_MODS) {
        fail(422, t('Die Mod-Liste ist ungültig (max. {max} Mods).', ['max' => MAX_MODS]));
    }
    $out = [];
    foreach ($mods as $m) {
        $id = is_array($m) ? ($m['id'] ?? '') : '';
        $ref = is_array($m) ? ($m['ref'] ?? '') : '';
        $name = is_array($m) ? ($m['name'] ?? '') : '';
        $logo = is_array($m) ? ($m['logo'] ?? '') : '';
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9]{4,32}$/', $id)
            || !is_string($ref) || !preg_match('/^[A-Za-z0-9_\-]{1,80}$/', $ref)
            || !is_string($name) || $name === '' || mb_strlen($name) > 120
            || !is_string($logo) || ($logo !== '' && !preg_match('#^https://storage\.ficsit\.app/[A-Za-z0-9_\-./%]+$#', $logo))) {
            fail(422, 'Ein Mod-Eintrag ist ungültig.');
        }
        $out[$id] = ['id' => $id, 'ref' => $ref, 'name' => $name, 'logo' => $logo];
    }
    return array_values($out);
}

function validate_map(array $src): array
{
    $map = $src['map'] ?? null;
    if ($map === null || $map === '') {
        return [null, ''];
    }
    if (!is_string($map) || !array_key_exists($map, MAP_LABELS)) {
        fail(422, 'Unbekannte Karte.');
    }
    $custom = $map === 'custom' ? str_in($src, 'map_custom', 80, true, 'Name der Karte') : '';
    return [$map, $custom];
}

function find_factory(string $pid): array
{
    $f = row('SELECT f.*, u.username, u.banned_at AS owner_banned FROM factories f JOIN users u ON u.id = f.user_id WHERE f.public_id = ? AND f.deleted_at IS NULL', [$pid]);
    if ($f === null) {
        fail(404, 'Factory nicht gefunden.');
    }
    return $f;
}

/** Owner always; everyone for public and link-shared factories; staff with the matching permission otherwise. */
function can_view(array $f, ?array $u): bool
{
    if (!empty($f['deleted_at'])) {
        return false;
    }
    if ($u !== null && (int) $u['id'] === (int) $f['user_id']) {
        return true;
    }
    if ($f['visibility'] === 'private' && is_coauthor($f, $u)) {
        return true;
    }
    if ($f['visibility'] !== 'private' && $f['removed_at'] === null && $f['owner_banned'] === null) {
        return true;
    }
    if (can($u, 'factories.view_private')) {
        return true;
    }
    // moderators need to see what they removed or what was reported, but never private factories
    return $f['visibility'] !== 'private' && (can($u, 'factories.remove') || can($u, 'reports.manage'));
}

function is_staff_viewer(?array $u): bool
{
    return $u !== null && permissions_of($u) !== [];
}

function factory_meta(array $f, ?array $viewer = null): array
{
    $isOwner = $viewer !== null && (int) $viewer['id'] === (int) $f['user_id'];
    $isStaff = is_staff_viewer($viewer);
    $out = [
        'id' => $f['public_id'],
        'title' => $f['title'],
        'description' => $f['description'],
        'map' => $f['map'],
        'map_label' => $f['map'] === 'custom' ? $f['map_custom'] : map_label($f['map']),
        'map_custom' => $f['map_custom'],
        'mods' => json_decode($f['mods_json'], true) ?: [],
        'page_count' => (int) $f['page_count'],
        'node_count' => (int) $f['node_count'],
        'building_count' => (int) $f['building_count'],
        'data_size' => (int) $f['data_size'],
        'visibility' => $f['visibility'],
        'is_public' => $f['visibility'] === 'public',
        'rating_count' => (int) $f['rating_count'],
        'rating_avg' => (int) $f['rating_count'] > 0 ? round((int) $f['rating_sum'] / (int) $f['rating_count'], 2) : null,
        'views' => (int) $f['views'],
        'copies' => (int) $f['copies'],
        'created_at' => (int) $f['created_at'],
        'updated_at' => (int) $f['updated_at'],
        'shared_at' => $f['shared_at'] !== null ? (int) $f['shared_at'] : null,
        'author' => $f['username'] ?? null,
        'is_owner' => $isOwner,
        'thumb_url' => !empty($f['thumb_version']) ? '/api/factories/' . $f['public_id'] . '/thumb?v=' . $f['thumb_version'] : null,
        'products' => json_decode($f['products_json'] ?? '[]', true) ?: [],
        'removed' => $f['removed_at'] !== null,
        'game_version' => $f['game_version'] ?? '',
        'tags' => json_decode($f['tags_json'] ?? '[]', true) ?: [],
        'comment_count' => (int) ($f['comment_count'] ?? 0),
        'bookmark_count' => (int) ($f['bookmark_count'] ?? 0),
        'stats' => ($stats = json_decode($f['stats_json'] ?? '{}', true)) && isset($stats['v']) ? $stats : null,
        'featured' => !empty($f['featured_at']),
        'featured_note' => !empty($f['featured_at']) ? ($f['featured_note'] ?? '') : '',
        'template' => !empty($f['is_template']),
    ];
    if ($isOwner || $isStaff) {
        $out['removed_reason'] = $f['removed_reason'];
    }
    return $out;
}

/** @return list<array{c:string,n:string,i:string}> end products, computed by the browser from the save */
function validate_products(mixed $products): array
{
    if (!is_array($products) || count($products) > 30) {
        fail(422, 'Die Produktliste ist ungültig.');
    }
    $out = [];
    foreach ($products as $p) {
        $c = is_array($p) ? ($p['c'] ?? '') : '';
        $n = is_array($p) ? ($p['n'] ?? '') : '';
        $i = is_array($p) ? ($p['i'] ?? '') : '';
        if (!is_string($c) || !preg_match('/^[A-Za-z0-9_]{1,80}$/', $c) || !is_string($n) || mb_strlen($n) > 80
            || !is_string($i) || ($i !== '' && !preg_match('#^/img/FactoryGame/[A-Za-z0-9_]+\.webp$#', $i))) {
            fail(422, 'Die Produktliste ist ungültig.');
        }
        $out[$c] = ['c' => $c, 'n' => $n, 'i' => $i];
    }
    return array_values($out);
}

function sync_factory_products(int $factoryId, array $products): void
{
    q('DELETE FROM factory_products WHERE factory_id = ?', [$factoryId]);
    foreach ($products as $p) {
        q('INSERT INTO factory_products (factory_id, item_class, name, icon) VALUES (?, ?, ?, ?)', [$factoryId, $p['c'], $p['n'], $p['i']]);
    }
}

function thumb_path(string $pid): string
{
    return APP_ROOT . '/data/thumbs/' . $pid . '.jpg';
}

/** Stores the browser-rendered JPEG preview (data URL); returns the version stamp. */
function save_thumbnail(string $pid, mixed $dataUrl): int
{
    if (!is_string($dataUrl) || !str_starts_with($dataUrl, 'data:image/jpeg;base64,')) {
        fail(422, 'Das Vorschaubild ist ungültig.');
    }
    $bin = base64_decode(substr($dataUrl, 23), true);
    if ($bin === false || strlen($bin) > 800_000 || !str_starts_with($bin, "\xFF\xD8\xFF")) {
        fail(422, 'Das Vorschaubild ist ungültig.');
    }
    $info = @getimagesizefromstring($bin);
    if (!$info || $info['mime'] !== 'image/jpeg' || $info[0] > 2000 || $info[1] > 1200) {
        fail(422, 'Das Vorschaubild ist ungültig.');
    }
    $dir = dirname(thumb_path($pid));
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $tmp = thumb_path($pid) . '.tmp';
    file_put_contents($tmp, $bin);
    rename($tmp, thumb_path($pid));
    return time();
}

function delete_thumbnail(string $pid): void
{
    @unlink(thumb_path($pid));
}

function sync_factory_mods(int $factoryId, array $mods): void
{
    q('DELETE FROM factory_mods WHERE factory_id = ?', [$factoryId]);
    foreach ($mods as $m) {
        q('INSERT INTO factory_mods (factory_id, mod_id, ref, name, logo) VALUES (?, ?, ?, ?, ?)', [$factoryId, $m['id'], $m['ref'], $m['name'], $m['logo']]);
    }
}

/** Reads "visibility" (or the older boolean "is_public") from the request; null when not given. */
function visibility_in(array $b): ?string
{
    if (array_key_exists('visibility', $b)) {
        if (!is_string($b['visibility']) || !in_array($b['visibility'], VISIBILITIES, true)) {
            fail(422, 'Ungültige Sichtbarkeit.');
        }
        return $b['visibility'];
    }
    if (array_key_exists('is_public', $b)) {
        return $b['is_public'] === true ? 'public' : 'private';
    }
    return null;
}

/** tag keys from TAGS (i18n.php), at most MAX_TAGS */
function validate_tags(mixed $tags): array
{
    if (!is_array($tags) || count($tags) > MAX_TAGS) {
        fail(422, t('Bitte höchstens {n} Tags wählen.', ['n' => MAX_TAGS]));
    }
    foreach ($tags as $tag) {
        if (!is_string($tag) || !array_key_exists($tag, TAGS)) {
            fail(422, 'Unbekannter Tag.');
        }
    }
    return array_values(array_unique($tags));
}

/** '' or one of the versions in the admin settings; a factory may keep a version that was removed from the list since */
function validate_game_version(mixed $v, string $current = ''): string
{
    if ($v === null || $v === '' || $v === $current) {
        return (string) ($v ?? '');
    }
    if (!is_string($v) || !in_array($v, setting_list('game_versions'), true)) {
        fail(422, 'Unbekannte Spielversion.');
    }
    return $v;
}

function sync_factory_tags(int $factoryId, array $tags): void
{
    q('DELETE FROM factory_tags WHERE factory_id = ?', [$factoryId]);
    foreach ($tags as $tag) {
        q('INSERT INTO factory_tags (factory_id, tag) VALUES (?, ?)', [$factoryId, $tag]);
    }
}

/** "based on": only public factories of other users can be named as the original */
function validate_based_on(mixed $pid, array $u): ?int
{
    if ($pid === null || $pid === '') {
        return null;
    }
    if (!is_string($pid) || !preg_match('/^[A-Za-z0-9]{10}$/', $pid)) {
        fail(422, 'Ungültige Angabe zum Original.');
    }
    $src = row('SELECT f.id, f.user_id, f.visibility, f.removed_at, u.banned_at FROM factories f JOIN users u ON u.id = f.user_id WHERE f.public_id = ?', [$pid]);
    if ($src === null || $src['visibility'] !== 'public' || $src['removed_at'] !== null || $src['banned_at'] !== null || (int) $src['user_id'] === (int) $u['id']) {
        return null;   // not public (any more) or own: no attribution, but the save still works
    }
    return (int) $src['id'];
}

/** tells the original's owner that a public factory based on theirs was shared (once per factory) */
function notify_derivative(int $factoryId, int $originalId, array $u): void
{
    $orig = row('SELECT user_id FROM factories WHERE id = ?', [$originalId]);
    if ($orig !== null && !row("SELECT 1 FROM notifications WHERE type = 'derivative' AND factory_id = ?", [$factoryId])) {
        notify((int) $orig['user_id'], 'derivative', (int) $u['id'], $factoryId);
    }
}

function require_publish_allowed(array $u): void
{
    if ($u['email_verified_at'] === null) {
        fail(403, 'Bitte bestätige zuerst deine E-Mail-Adresse, um Factories zu teilen.', ['code' => 'email_unverified']);
    }
}

/* ================================================================== mods (ficsit.app) */

function ficsit_search(string $search, int $offset): array
{
    $key = 'search:' . mb_strtolower($search) . ':' . $offset;
    $cached = row('SELECT json, fetched_at FROM mod_cache WHERE key = ?', [$key]);
    if ($cached !== null && time() - (int) $cached['fetched_at'] < 6 * 3600) {
        return json_decode($cached['json'], true);
    }
    $order = $search === '' ? 'popularity' : 'search';
    $query = 'query($s: String, $o: Int) { getMods(filter: {search: $s, limit: 20, offset: $o, order_by: ' . $order . ', order: desc}) '
        . '{ count mods { id name mod_reference logo short_description downloads } } }';
    $payload = json_encode(['query' => $query, 'variables' => ['s' => $search === '' ? null : $search, 'o' => $offset]]);
    $ch = curl_init('https://api.ficsit.app/v2/query');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_USERAGENT => 'satisfactory-architect-community/1.0',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    if (PHP_OS_FAMILY === 'Windows') {
        curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);   // local development only
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $res = $data['data']['getMods'] ?? null;
    if ($status !== 200 || !is_array($res)) {
        if ($cached !== null) {
            return json_decode($cached['json'], true);
        }
        fail(502, 'ficsit.app ist gerade nicht erreichbar.');
    }
    $out = [
        'count' => (int) ($res['count'] ?? 0),
        'mods' => array_map(fn ($m) => [
            'id' => (string) $m['id'],
            'ref' => (string) $m['mod_reference'],
            'name' => (string) $m['name'],
            'logo' => (string) ($m['logo'] ?? ''),
            'description' => mb_substr((string) ($m['short_description'] ?? ''), 0, 200),
            'downloads' => (int) ($m['downloads'] ?? 0),
        ], $res['mods'] ?? []),
    ];
    q('INSERT INTO mod_cache (key, json, fetched_at) VALUES (?, ?, ?) ON CONFLICT(key) DO UPDATE SET json = excluded.json, fetched_at = excluded.fetched_at',
        [$key, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), time()]);
    return $out;
}

/* ================================================================== listing helpers */

function page_param(): int
{
    return max(1, min(1000, (int) ($_GET['page'] ?? 1)));
}

function like(string $s): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s) . '%';
}

/** Limits for the collaboration server, which loads them every minute (not secret). */
function h_collab_limits(): never
{
    json_out([
        'max_clients' => setting('collab_max_clients'),
        'max_rooms' => setting('collab_max_rooms'),
        'max_rooms_per_user' => setting('collab_max_rooms_per_user'),
    ]);
}

function h_admin_settings(): never
{
    require_perm('settings.manage');
    $out = [];
    foreach (SETTINGS as $key => [$type, $default, $min, $max]) {
        $out[$key] = $type === 'int'
            ? ['type' => 'int', 'value' => setting($key), 'default' => $default, 'min' => $min, 'max' => $max]
            : ['type' => 'list', 'value' => setting($key), 'default' => $default, 'max_items' => $min, 'max_length' => $max];
    }
    json_out(['settings' => $out]);
}

function h_admin_settings_update(): never
{
    $admin = require_perm('settings.manage');
    $b = body();
    $changes = [];
    foreach (SETTINGS as $key => [$type, , $min, $max]) {
        if (!array_key_exists($key, $b)) {
            continue;
        }
        $v = $b[$key];
        if ($type === 'int') {
            if (!is_int($v) || $v < $min || $v > $max) {
                fail(422, t('Ungültiger Wert für {key} (erlaubt: {min}–{max}).', ['key' => $key, 'min' => $min, 'max' => $max]));
            }
        } else {
            $items = is_string($v) ? array_values(array_unique(array_filter(array_map('trim', explode(',', $v)), fn ($x) => $x !== ''))) : null;
            if ($items === null || count($items) > $min || array_filter($items, fn ($x) => mb_strlen($x) > $max || !preg_match('/^[\p{L}\p{N} ._\-+]+$/u', $x))) {
                fail(422, t('Ungültige Liste für {key} (höchstens {n} Einträge, je bis {len} Zeichen, ohne Sonderzeichen).', ['key' => $key, 'n' => $min, 'len' => $max]));
            }
            $v = implode(', ', $items);
        }
        if ($v !== setting($key)) {
            $changes[] = $key . ' = ' . $v;
        }
        q('INSERT INTO settings (key, value, updated_at) VALUES (?, ?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at',
            [$key, (string) $v, time()]);
    }
    settings_stored(true);
    if ($changes) {
        admin_log($admin, 'settings.update', 'Einstellungen', implode(', ', $changes));
    }
    h_admin_settings();
}

/* ================================================================== handlers: account */

function h_me(): never
{
    $u = current_user();
    if ($u !== null && ($u['lang'] ?? 'de') !== lang()) {
        q('UPDATE users SET lang = ? WHERE id = ?', [lang(), $u['id']]);   // language of e-mails sent without a request (digest)
    }
    maybe_send_digests();
    json_out([
        'user' => $u ? user_self($u) : null,
        'maps' => map_labels(),
        'lang' => lang(),
        'registration_open' => (bool) config()['registration_open'],
        'collab_url' => collab_enabled() ? config()['collab_url'] : null,
        'collab_max_clients' => setting('collab_max_clients'),
        'tags' => tag_labels(),
        'game_versions' => setting_list('game_versions'),
        'feed_unread' => $u ? feed_unread($u) : 0,
        'notifications_unread' => $u ? notifications_unread($u) : 0,
        'turnstile_sitekey' => turnstile_enabled() ? config()['turnstile_sitekey'] : null,
        'announcement' => active_announcement(),
    ]);
}

/* ================================================================== handlers: collaboration */

function collab_enabled(): bool
{
    $cfg = config();
    return ($cfg['collab_url'] ?? '') !== '' && strlen((string) ($cfg['collab_secret'] ?? '')) >= 32;
}

function b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

/**
 * Short-lived access token for the collaboration server (Node.js, collab/src/main.ts verifies it):
 * base64url(JSON payload) "." base64url(HMAC-SHA256(payload part, collab_secret)). Logged-in users only.
 */
function h_collab_token(): never
{
    $u = require_user();
    if (!collab_enabled()) {
        fail(503, 'Die Zusammenarbeit ist auf diesem Server nicht eingerichtet.');
    }
    rate_limit('collab-token:' . $u['id'], 60, 3600);
    $exp = time() + 2 * 3600;
    // l = language for the server's messages (room full, limits)
    $payload = b64url(json_encode(['u' => (int) $u['id'], 'n' => $u['username'], 'l' => lang(), 'exp' => $exp], JSON_UNESCAPED_UNICODE));
    $sig = b64url(hash_hmac('sha256', $payload, (string) config()['collab_secret'], true));
    json_out(['token' => $payload . '.' . $sig, 'url' => config()['collab_url'], 'expires_at' => $exp]);
}

/** allowed autosave intervals in seconds (0 = off) */
const AUTOSAVE_CHOICES = [0, 30, 60, 120, 300, 600];

function validate_password(string $pw): void
{
    if (mb_strlen($pw) < 8) {
        fail(422, 'Das Passwort muss mindestens 8 Zeichen lang sein.');
    }
    if (strlen($pw) > 200) {
        fail(422, 'Das Passwort ist zu lang.');
    }
}

function h_register(): never
{
    if (!config()['registration_open']) {
        fail(403, 'Die Registrierung ist derzeit geschlossen.');
    }
    $b = body();
    $username = str_in($b, 'username', 24, true, 'Benutzername');
    $email = str_in($b, 'email', 190, true, 'E-Mail');
    $password = is_string($b['password'] ?? null) ? $b['password'] : '';
    if (!preg_match('/^[A-Za-z0-9_\-]{3,24}$/', $username)) {
        fail(422, 'Der Benutzername darf nur Buchstaben, Zahlen, _ und - enthalten (3–24 Zeichen).');
    }
    if (in_array(mb_strtolower($username), ['admin', 'administrator', 'root', 'system', 'moderator', 'support'], true)) {
        fail(422, 'Dieser Benutzername ist nicht verfügbar.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail(422, 'Bitte gib eine gültige E-Mail-Adresse ein.');
    }
    validate_password($password);
    if (($b['accept_privacy'] ?? false) !== true) {
        fail(422, 'Bitte bestätige die Datenschutzhinweise.');
    }
    turnstile_check('signup');
    rate_limit('register:' . client_ip(), 5, 3600);
    if (row('SELECT 1 FROM users WHERE username = ?', [$username])) {
        fail(409, 'Dieser Benutzername ist bereits vergeben.');
    }
    if (row('SELECT 1 FROM users WHERE email = ?', [$email])) {
        fail(409, 'Zu dieser E-Mail-Adresse gibt es bereits ein Konto.');
    }
    q('INSERT INTO users (username, email, password_hash, created_at) VALUES (?, ?, ?, ?)',
        [$username, $email, password_hash($password, PASSWORD_DEFAULT), time()]);
    $id = (int) db()->lastInsertId();
    $u = row('SELECT * FROM users WHERE id = ?', [$id]);
    send_verification_mail($u);
    start_session($id);
    json_out(['user' => user_self($u)], 201);
}

function h_login(): never
{
    $b = body();
    $login = str_in($b, 'login', 190, true, 'Benutzername oder E-Mail');
    $password = is_string($b['password'] ?? null) ? $b['password'] : '';
    rate_limit('login:' . client_ip(), 10, 900);
    rate_limit('login-user:' . mb_strtolower($login), 10, 900);
    $u = row('SELECT * FROM users WHERE username = ? OR email = ?', [$login, $login]);
    if ($u === null) {
        password_verify($password, '$2y$12$g9wPszD5/e5AhCNXpSlYTe4lI2gXLGNirJBjlI6gXK6EE/o92l7HS');   // same time as a real check
    }
    if ($u === null || !password_verify($password, $u['password_hash'])) {
        fail(401, 'Benutzername/E-Mail oder Passwort ist falsch.');
    }
    if ($u['banned_at'] !== null) {
        fail(403, ban_message($u));
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    if (!empty($u['totp_enabled_at'])) {
        // two-factor login: a short-lived ticket for the second step (/auth/2fa)
        json_out(['two_factor' => true, 'ticket' => create_token((int) $u['id'], '2fa', 300)]);
    }
    start_session((int) $u['id']);
    json_out(['user' => user_self($u)]);
}

function h_logout(): never
{
    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    if (is_string($token) && $token !== '') {
        q('DELETE FROM sessions WHERE token_hash = ?', [hash('sha256', $token)]);
    }
    set_session_cookie('', 0);
    json_out(['ok' => true]);
}

function h_verify(): never
{
    $token = str_in(body(), 'token', 200, true, 'Token');
    rate_limit('verify:' . client_ip(), 20, 3600);
    $uid = consume_token($token, 'verify');
    if ($uid === null) {
        fail(400, 'Der Bestätigungslink ist ungültig oder abgelaufen.');
    }
    q('UPDATE users SET email_verified_at = ? WHERE id = ? AND email_verified_at IS NULL', [time(), $uid]);
    json_out(['ok' => true]);
}

function h_resend(): never
{
    $u = require_user();
    if ($u['email_verified_at'] !== null) {
        json_out(['ok' => true, 'already' => true]);
    }
    rate_limit('resend:' . $u['id'], 3, 3600);
    send_verification_mail($u);
    json_out(['ok' => true]);
}

function h_forgot(): never
{
    $email = str_in(body(), 'email', 190, true, 'E-Mail');
    turnstile_check('forgot');
    rate_limit('forgot:' . client_ip(), 5, 3600);
    $u = row('SELECT * FROM users WHERE email = ? AND banned_at IS NULL', [$email]);
    if ($u !== null && rate_allow('forgot-user:' . $u['id'], 3, 3600)) {
        $token = create_token((int) $u['id'], 'reset', 3600);
        $url = config()['site_url'] . '/konto/passwort-zuruecksetzen?token=' . urlencode($token);
        if (lang() === 'en') {
            send_mail($u['email'], 'Reset your password', <<<TXT
                Hello {$u['username']},

                a new password was requested for your Satisfactory Architect account:

                $url

                The link is valid for 1 hour. If this was not you, you can ignore this e-mail.
                TXT);
        } else {
            send_mail($u['email'], 'Passwort zurücksetzen', <<<TXT
                Hallo {$u['username']},

                für dein Konto bei Satisfactory Architect wurde ein neues Passwort angefordert:

                $url

                Der Link ist 1 Stunde gültig. Wenn du das nicht warst, kannst du diese E-Mail ignorieren.
                TXT);
        }
    }
    // same answer whether or not the address exists
    json_out(['ok' => true]);
}

function h_reset(): never
{
    $b = body();
    $token = str_in($b, 'token', 200, true, 'Token');
    $password = is_string($b['password'] ?? null) ? $b['password'] : '';
    validate_password($password);
    rate_limit('reset:' . client_ip(), 10, 3600);
    $uid = consume_token($token, 'reset');
    if ($uid === null) {
        fail(400, 'Der Link ist ungültig oder abgelaufen. Bitte fordere einen neuen an.');
    }
    // the reset link proves access to the mailbox. An account whose address was not confirmed yet may have been set up by
    // someone else with this address (pre-hijacking): their Steam link and two-factor setup are removed.
    $before = row('SELECT email_verified_at FROM users WHERE id = ?', [$uid]);
    if ($before !== null && $before['email_verified_at'] === null) {
        q("UPDATE users SET steam_id = NULL, totp_secret = NULL, totp_enabled_at = NULL, totp_recovery_json = '[]', totp_last_step = 0 WHERE id = ?", [$uid]);
    }
    q('UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?',
        [password_hash($password, PASSWORD_DEFAULT), time(), $uid]);
    q("DELETE FROM tokens WHERE user_id = ? AND purpose IN ('reset', 'verify')", [$uid]);
    q('DELETE FROM sessions WHERE user_id = ?', [$uid]);
    security_mail(row('SELECT * FROM users WHERE id = ?', [$uid]), 'password');
    if (!empty(row('SELECT totp_enabled_at FROM users WHERE id = ?', [$uid])['totp_enabled_at'])) {
        json_out(['ok' => true, 'login_required' => true]);   // two-factor: log in normally with the new password
    }
    start_session($uid);
    json_out(['ok' => true]);
}

function h_account_update(): never
{
    $u = require_user();
    $b = body();
    if (array_key_exists('bio', $b)) {
        q('UPDATE users SET bio = ? WHERE id = ?', [str_in($b, 'bio', 1000, false, 'Profiltext'), $u['id']]);
    }
    if (array_key_exists('autosave_seconds', $b)) {
        $secs = $b['autosave_seconds'];
        if (!is_int($secs) || !in_array($secs, AUTOSAVE_CHOICES, true)) {
            fail(422, 'Ungültiges Intervall für automatisches Speichern.');
        }
        q('UPDATE users SET autosave_seconds = ? WHERE id = ?', [$secs, $u['id']]);
    }
    if (array_key_exists('digest_weekly', $b)) {
        if (!is_bool($b['digest_weekly'])) {
            fail(422, 'Ungültige Einstellung.');
        }
        if ($b['digest_weekly'] && $u['email_verified_at'] === null) {
            fail(403, 'Bitte bestätige zuerst deine E-Mail-Adresse.', ['code' => 'email_unverified']);
        }
        // start counting from now: the first summary does not repeat older notifications
        q('UPDATE users SET digest_weekly = ?, digest_sent_at = ? WHERE id = ?', [$b['digest_weekly'] ? 1 : 0, $b['digest_weekly'] ? time() - 6 * 86400 : 0, $u['id']]);
    }
    json_out(['user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}

function h_account_email(): never
{
    $u = require_user();
    $b = body();
    $email = str_in($b, 'email', 190, true, 'E-Mail');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail(422, 'Bitte gib eine gültige E-Mail-Adresse ein.');
    }
    if (!password_verify((string) ($b['password'] ?? ''), $u['password_hash'])) {
        fail(403, 'Das Passwort ist falsch.');
    }
    rate_limit('email-change:' . $u['id'], 5, 3600);
    if (row('SELECT 1 FROM users WHERE email = ? AND id != ?', [$email, $u['id']])) {
        fail(409, 'Diese E-Mail-Adresse wird bereits verwendet.');
    }
    q('UPDATE users SET email = ?, email_verified_at = NULL WHERE id = ?', [$email, $u['id']]);
    // a reset link for the old address must not confirm the new one
    q("DELETE FROM tokens WHERE user_id = ? AND purpose IN ('reset', 'verify')", [$u['id']]);
    if ($u['email_verified_at'] !== null && mb_strtolower($u['email']) !== mb_strtolower($email)) {
        security_mail($u, 'email', ['email' => mask_email($email)], $u['email']);   // to the old address
    }
    $u = row('SELECT * FROM users WHERE id = ?', [$u['id']]);
    send_verification_mail($u);
    json_out(['user' => user_self($u)]);
}

function h_account_password(): never
{
    $u = require_user();
    $b = body();
    if (!password_verify((string) ($b['current'] ?? ''), $u['password_hash'])) {
        fail(403, 'Das aktuelle Passwort ist falsch.');
    }
    $password = is_string($b['password'] ?? null) ? $b['password'] : '';
    validate_password($password);
    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    q('DELETE FROM sessions WHERE user_id = ?', [$u['id']]);
    q("DELETE FROM tokens WHERE user_id = ? AND purpose = 'reset'", [$u['id']]);
    security_mail($u, 'password');
    start_session((int) $u['id']);
    json_out(['ok' => true]);
}

function h_account_delete(): never
{
    $u = require_user();
    if (!password_verify((string) (body()['password'] ?? ''), $u['password_hash'])) {
        fail(403, 'Das Passwort ist falsch.');
    }
    foreach (q('SELECT public_id FROM factories WHERE user_id = ?', [$u['id']])->fetchAll() as $r) {
        delete_thumbnail($r['public_id']);
    }
    q('DELETE FROM users WHERE id = ?', [$u['id']]);   // cascades to sessions, tokens, factories
    set_session_cookie('', 0);
    json_out(['ok' => true]);
}

/* ================================================================== handlers: factories */

const LIST_COLUMNS = 'f.id, f.public_id, f.user_id, f.title, f.description, f.map, f.map_custom, f.mods_json, f.data_size, f.page_count, f.node_count,
    f.building_count, f.visibility, f.rating_count, f.rating_sum, f.views, f.copies, f.created_at, f.updated_at, f.shared_at, f.removed_at, f.removed_reason,
    f.thumb_version, f.products_json, f.game_version, f.tags_json, f.comment_count, f.bookmark_count, f.based_on_id, f.stats_json, f.featured_at, f.featured_note, f.is_template, u.username';

function h_my_factories(): never
{
    $u = require_user();
    $rows = q('SELECT ' . LIST_COLUMNS . ' FROM factories f JOIN users u ON u.id = f.user_id WHERE f.user_id = ? AND f.deleted_at IS NULL ORDER BY f.updated_at DESC', [$u['id']])->fetchAll();
    $shared = q('SELECT ' . LIST_COLUMNS . ' FROM factory_coauthors c JOIN factories f ON f.id = c.factory_id JOIN users u ON u.id = f.user_id
        WHERE c.user_id = ? AND f.deleted_at IS NULL AND u.banned_at IS NULL ORDER BY f.updated_at DESC', [$u['id']])->fetchAll();
    json_out(['factories' => array_map(fn ($f) => factory_meta($f, $u), $rows),
        'coauthored' => array_map(fn ($f) => factory_meta($f, $u) + ['can_edit' => true], $shared)]);
}

function h_factory_create(): never
{
    $u = require_user();
    $b = body();
    rate_limit('create:' . $u['id'], 30, 3600);
    // the trash counts too (it is kept 30 days and would otherwise allow any number of saves)
    $count = (int) q('SELECT COUNT(*) FROM factories WHERE user_id = ?', [$u['id']])->fetchColumn();
    if ($count >= MAX_FACTORIES_PER_USER) {
        fail(403, t('Du hast das Maximum von {max} Factories erreicht (der Papierkorb zählt mit).', ['max' => MAX_FACTORIES_PER_USER]));
    }
    $title = str_in($b, 'title', 100, true, 'Titel');
    $description = str_in($b, 'description', 5000, false, 'Beschreibung');
    [$map, $mapCustom] = validate_map($b);
    $mods = validate_mods($b['mods'] ?? []);
    [$json, $stats] = validate_factory_data($b['data'] ?? null);
    $visibility = visibility_in($b) ?? 'private';
    if ($visibility !== 'private') {
        require_publish_allowed($u);
    }
    $gameVersion = validate_game_version($b['game_version'] ?? '');
    $tags = validate_tags($b['tags'] ?? []);
    $basedOn = validate_based_on($b['based_on'] ?? null, $u);
    $public = $visibility === 'public';
    $now = time();
    do {
        $pid = public_id();
    } while (row('SELECT 1 FROM factories WHERE public_id = ?', [$pid]));
    db()->beginTransaction();
    q('INSERT INTO factories (public_id, user_id, title, description, map, map_custom, mods_json, data, data_size, page_count, node_count, building_count,
            is_public, visibility, created_at, updated_at, shared_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $pid, $u['id'], $title, $description, $map, $mapCustom, json_encode($mods, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        gzencode($json, 6), strlen($json), $stats['page_count'], $stats['node_count'], $stats['building_count'],
        $public ? 1 : 0, $visibility, $now, $now, $public ? $now : null,
    ]);
    $id = (int) db()->lastInsertId();
    sync_factory_mods($id, $mods);
    q('UPDATE factories SET game_version = ?, tags_json = ?, based_on_id = ? WHERE id = ?', [$gameVersion, json_encode($tags), $basedOn, $id]);
    sync_factory_tags($id, $tags);
    if (array_key_exists('stats', $b)) {
        store_stats($id, validate_stats($b['stats']));
    }
    if ($basedOn !== null && $public) {
        notify_derivative($id, $basedOn, $u);
    }
    if (array_key_exists('products', $b)) {
        $products = validate_products($b['products']);
        q('UPDATE factories SET products_json = ? WHERE id = ?', [json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
        sync_factory_products($id, $products);
    }
    if (!empty($b['thumbnail'])) {
        q('UPDATE factories SET thumb_version = ? WHERE id = ?', [save_thumbnail($pid, $b['thumbnail']), $id]);
    }
    db()->commit();
    json_out(['factory' => factory_meta(find_factory($pid), $u)], 201);
}

function h_factory_get(string $pid): never
{
    $u = current_user();
    $f = find_factory($pid);
    if (!can_view($f, $u)) {
        fail(404, 'Factory nicht gefunden.');
    }
    $isOwner = $u !== null && (int) $u['id'] === (int) $f['user_id'];
    if (!$isOwner && rate_allow('view:' . $pid . ':' . client_ip(), 1, 86400)) {
        q('UPDATE factories SET views = views + 1 WHERE id = ?', [$f['id']]);
        count_daily((int) $f['id'], 'views');
        $f['views']++;
    }
    $meta = factory_meta($f, $u);
    if ($u !== null) {
        $mine = row('SELECT stars FROM ratings WHERE factory_id = ? AND user_id = ?', [$f['id'], $u['id']]);
        $meta['my_rating'] = $mine ? (int) $mine['stars'] : null;
        $meta['bookmarked'] = row('SELECT 1 FROM bookmarks WHERE user_id = ? AND factory_id = ?', [$u['id'], $f['id']]) !== null;
        $meta['subscribed'] = row('SELECT 1 FROM factory_subscriptions WHERE user_id = ? AND factory_id = ?', [$u['id'], $f['id']]) !== null;
        $meta['author_followed'] = row('SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = ?', [$u['id'], $f['user_id']]) !== null;
    }
    // "based on": only while the original is public
    $meta['based_on'] = null;
    if ($f['based_on_id'] !== null) {
        $src = row("SELECT f.public_id, f.title, u.username FROM factories f JOIN users u ON u.id = f.user_id
            WHERE f.id = ? AND f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL", [$f['based_on_id']]);
        if ($src !== null) {
            $meta['based_on'] = ['id' => $src['public_id'], 'title' => $src['title'], 'author' => $src['username']];
        }
    }
    $derived = q('SELECT ' . LIST_COLUMNS . " FROM factories f JOIN users u ON u.id = f.user_id
        WHERE f.based_on_id = ? AND f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL ORDER BY f.shared_at DESC LIMIT 12", [$f['id']])->fetchAll();
    $meta['derivatives'] = array_map(fn ($d) => factory_meta($d, $u), $derived);
    $meta['can_edit'] = can_edit($f, $u);
    $meta['coauthors'] = coauthor_names((int) $f['id']);
    $meta['changes'] = factory_changes((int) $f['id']);
    $meta['updated_by'] = $f['updated_by'] !== null ? (row('SELECT username FROM users WHERE id = ?', [$f['updated_by']])['username'] ?? null) : null;
    json_out(['factory' => $meta]);
}

function h_factory_data(string $pid): never
{
    $u = current_user();
    $f = find_factory($pid);
    if (!can_view($f, $u)) {
        fail(404, 'Factory nicht gefunden.');
    }
    $isOwner = $u !== null && (int) $u['id'] === (int) $f['user_id'];
    if (!$isOwner && isset($_GET['open']) && rate_allow('copy:' . $pid . ':' . client_ip(), 1, 86400)) {
        q('UPDATE factories SET copies = copies + 1 WHERE id = ?', [$f['id']]);
        count_daily((int) $f['id'], 'copies');
    }
    $json = gzdecode($f['data']);
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo $json;
    exit;
}

function h_factory_update(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_edit($f, $u)) {
        fail(403, 'Das ist nicht deine Factory.');
    }
    $isOwner = (int) $f['user_id'] === (int) $u['id'];
    $b = body();
    $now = time();
    $note = array_key_exists('note', $b) ? trim(str_in($b, 'note', 300, false, 'Änderungsnotiz')) : '';
    $sets = [];
    $params = [];
    if (array_key_exists('title', $b)) {
        $sets[] = 'title = ?';
        $params[] = str_in($b, 'title', 100, true, 'Titel');
    }
    if (array_key_exists('description', $b)) {
        $sets[] = 'description = ?';
        $params[] = str_in($b, 'description', 5000, false, 'Beschreibung');
    }
    if (array_key_exists('map', $b)) {
        [$map, $mapCustom] = validate_map($b);
        $sets[] = 'map = ?';
        $params[] = $map;
        $sets[] = 'map_custom = ?';
        $params[] = $mapCustom;
    }
    $mods = null;
    if (array_key_exists('mods', $b)) {
        $mods = validate_mods($b['mods']);
        $sets[] = 'mods_json = ?';
        $params[] = json_encode($mods, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $tags = null;
    if (array_key_exists('tags', $b)) {
        $tags = validate_tags($b['tags']);
        $sets[] = 'tags_json = ?';
        $params[] = json_encode($tags);
    }
    if (array_key_exists('game_version', $b)) {
        $sets[] = 'game_version = ?';
        $params[] = validate_game_version($b['game_version'], (string) $f['game_version']);
    }
    $newData = false;
    if (array_key_exists('data', $b)) {
        rate_limit('save:' . $u['id'], 300, 3600);
        [$json, $stats] = validate_factory_data($b['data']);
        $newData = true;
        array_push($sets, 'data = ?', 'data_size = ?', 'page_count = ?', 'node_count = ?', 'building_count = ?');
        array_push($params, gzencode($json, 6), strlen($json), $stats['page_count'], $stats['node_count'], $stats['building_count']);
    }
    $products = null;
    if (array_key_exists('products', $b)) {
        $products = validate_products($b['products']);
        $sets[] = 'products_json = ?';
        $params[] = json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if (!empty($b['thumbnail'])) {
        $sets[] = 'thumb_version = ?';
        $params[] = save_thumbnail($pid, $b['thumbnail']);
    }
    $visibility = visibility_in($b);
    if ($visibility !== null && $visibility !== $f['visibility'] && !$isOwner) {
        fail(403, 'Die Sichtbarkeit kann nur der Ersteller ändern.');
    }
    if ($visibility !== null && $visibility !== $f['visibility']) {
        if ($visibility !== 'private') {
            require_publish_allowed($u);
            if ($f['removed_at'] !== null) {
                fail(403, 'Diese Factory wurde von der Moderation entfernt und kann nicht erneut geteilt werden.');
            }
        }
        if ($visibility === 'public') {
            $sets[] = 'shared_at = ?';
            $params[] = time();
        }
        array_push($sets, 'visibility = ?', 'is_public = ?');
        array_push($params, $visibility, $visibility === 'public' ? 1 : 0);
    }
    if (!$sets && !array_key_exists('stats', $b)) {
        fail(422, 'Keine Änderungen übergeben.');
    }
    $sets[] = 'updated_at = ?';
    $params[] = $now;
    $sets[] = 'updated_by = ?';
    $params[] = $u['id'];
    $params[] = $f['id'];
    db()->beginTransaction();
    if ($newData) {
        // the state that gets overwritten goes into the version history (restore: always)
        snapshot_revision($f, ($b['restore'] ?? false) === true);
    }
    q('UPDATE factories SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    if ($mods !== null) {
        sync_factory_mods((int) $f['id'], $mods);
    }
    if ($tags !== null) {
        sync_factory_tags((int) $f['id'], $tags);
    }
    if ($newData) {
        after_content_save($f, $u, $note, $now);
    }
    if (array_key_exists('stats', $b)) {
        store_stats((int) $f['id'], validate_stats($b['stats']));
    }
    if ($visibility === 'public' && $f['visibility'] !== 'public' && $f['based_on_id'] !== null) {
        notify_derivative((int) $f['id'], (int) $f['based_on_id'], $u);
    }
    if ($products !== null) {
        sync_factory_products((int) $f['id'], $products);
    }
    db()->commit();
    json_out(['factory' => factory_meta(find_factory($pid), $u)]);
}

function h_factory_delete(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if ((int) $f['user_id'] !== (int) $u['id']) {
        fail(403, 'Das ist nicht deine Factory.');
    }
    trash_factory($f);   // stays in the trash for TRASH_DAYS days
    json_out(['ok' => true, 'trash_days' => TRASH_DAYS]);
}

function h_factory_report(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_view($f, $u) || $f['visibility'] === 'private') {
        fail(404, 'Factory nicht gefunden.');
    }
    $reason = str_in(body(), 'reason', 1000, true, 'Grund');
    rate_limit('report:' . $u['id'], 10, 3600);
    if (row('SELECT 1 FROM reports WHERE factory_id = ? AND reporter_id = ? AND resolved_at IS NULL', [$f['id'], $u['id']])) {
        fail(409, 'Du hast diese Factory bereits gemeldet.');
    }
    q('INSERT INTO reports (factory_id, reporter_id, reason, created_at, category) VALUES (?, ?, ?, ?, ?)', [$f['id'], $u['id'], $reason, time(), report_category()]);
    json_out(['ok' => true]);
}

/* ================================================================== handlers: ratings */

function refresh_rating(int $factoryId): void
{
    q('UPDATE factories SET rating_count = (SELECT COUNT(*) FROM ratings WHERE factory_id = ?),
        rating_sum = (SELECT COALESCE(SUM(stars), 0) FROM ratings WHERE factory_id = ?) WHERE id = ?', [$factoryId, $factoryId, $factoryId]);
}

function rating_summary(string $pid, ?int $mine): array
{
    $f = find_factory($pid);
    return [
        'rating_count' => (int) $f['rating_count'],
        'rating_avg' => (int) $f['rating_count'] > 0 ? round((int) $f['rating_sum'] / (int) $f['rating_count'], 2) : null,
        'my_rating' => $mine,
    ];
}

/** Only public factories can be rated, not your own, and only with a confirmed e-mail address. */
function h_rating_set(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_view($f, $u) || $f['visibility'] !== 'public' || $f['removed_at'] !== null) {
        fail(404, 'Nur öffentliche Factories können bewertet werden.');
    }
    if (can_edit($f, $u)) {   // owner and co-authors
        fail(403, 'Du kannst deine eigene Factory nicht bewerten.');
    }
    if ($u['email_verified_at'] === null) {
        fail(403, 'Bitte bestätige zuerst deine E-Mail-Adresse, um zu bewerten.', ['code' => 'email_unverified']);
    }
    $stars = body()['stars'] ?? null;
    if (!is_int($stars) || $stars < 1 || $stars > 5) {
        fail(422, 'Bitte 1 bis 5 Sterne vergeben.');
    }
    rate_limit('rate:' . $u['id'], 60, 3600);
    $before = row('SELECT stars FROM ratings WHERE factory_id = ? AND user_id = ?', [$f['id'], $u['id']]);
    $now = time();
    q('INSERT INTO ratings (factory_id, user_id, stars, created_at, updated_at) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(factory_id, user_id) DO UPDATE SET stars = excluded.stars, updated_at = excluded.updated_at',
        [$f['id'], $u['id'], $stars, $now, $now]);
    refresh_rating((int) $f['id']);
    if ($before === null || (int) $before['stars'] !== $stars) {
        notify((int) $f['user_id'], 'rating', (int) $u['id'], (int) $f['id'], ['stars' => $stars]);
    }
    json_out(rating_summary($pid, $stars));
}

function h_rating_delete(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    q('DELETE FROM ratings WHERE factory_id = ? AND user_id = ?', [$f['id'], $u['id']]);
    refresh_rating((int) $f['id']);
    json_out(rating_summary($pid, null));
}

function h_ratings_list(string $pid): never
{
    require_perm('ratings.manage');
    $f = find_factory($pid);
    $rows = q('SELECT r.user_id, r.stars, r.updated_at, u.username FROM ratings r JOIN users u ON u.id = r.user_id
        WHERE r.factory_id = ? ORDER BY r.updated_at DESC', [$f['id']])->fetchAll();
    json_out(['ratings' => array_map(fn ($r) => ['user_id' => (int) $r['user_id'], 'username' => $r['username'],
        'stars' => (int) $r['stars'], 'updated_at' => (int) $r['updated_at']], $rows)]);
}

function h_admin_rating_delete(string $pid, string $userId): never
{
    $admin = require_perm('ratings.manage');
    $f = find_factory($pid);
    $r = row('SELECT r.stars, u.username FROM ratings r JOIN users u ON u.id = r.user_id WHERE r.factory_id = ? AND r.user_id = ?', [$f['id'], (int) $userId]);
    if ($r === null) {
        fail(404, 'Bewertung nicht gefunden.');
    }
    q('DELETE FROM ratings WHERE factory_id = ? AND user_id = ?', [$f['id'], (int) $userId]);
    refresh_rating((int) $f['id']);
    admin_log($admin, 'rating.delete', $pid . ' „' . $f['title'] . '“', $r['username'] . ': ' . str_repeat('★', (int) $r['stars']));
    json_out(rating_summary($pid, null));
}

/* ================================================================== handlers: public lists */

function h_shared(): never
{
    $viewer = current_user();
    $where = ["f.visibility = 'public'", 'f.removed_at IS NULL', 'u.banned_at IS NULL'];
    $params = [];
    $search = trim((string) ($_GET['q'] ?? ''));
    if ($search !== '') {
        $where[] = "(f.title LIKE ? ESCAPE '\\' OR f.description LIKE ? ESCAPE '\\' OR u.username LIKE ? ESCAPE '\\')";
        array_push($params, like($search), like($search), like($search));
    }
    $map = (string) ($_GET['map'] ?? '');
    if ($map !== '' && array_key_exists($map, MAP_LABELS)) {
        $where[] = 'f.map = ?';
        $params[] = $map;
    }
    $mod = (string) ($_GET['mod'] ?? '');
    if ($mod === 'vanilla') {
        $where[] = "f.mods_json = '[]'";
    } elseif ($mod !== '' && preg_match('/^[A-Za-z0-9]{4,32}$/', $mod)) {
        $where[] = 'EXISTS (SELECT 1 FROM factory_mods fm WHERE fm.factory_id = f.id AND fm.mod_id = ?)';
        $params[] = $mod;
    }
    $item = (string) ($_GET['item'] ?? '');
    if ($item !== '' && preg_match('/^[A-Za-z0-9_]{1,80}$/', $item)) {
        $where[] = 'EXISTS (SELECT 1 FROM factory_products fp WHERE fp.factory_id = f.id AND fp.item_class = ?)';
        $params[] = $item;
    }
    if (($_GET['buildable'] ?? '') === '1' && $viewer !== null) {
        [$cond, $param] = buildable_condition($viewer);
        $where[] = $cond;
        $params[] = $param;
    }
    $resource = (string) ($_GET['resource'] ?? '');
    if ($resource !== '' && preg_match('/^[A-Za-z0-9_]{1,80}$/', $resource)) {
        $where[] = 'EXISTS (SELECT 1 FROM factory_resources fr WHERE fr.factory_id = f.id AND fr.item_class = ?)';
        $params[] = $resource;
    }
    $tag = (string) ($_GET['tag'] ?? '');
    if ($tag !== '' && array_key_exists($tag, TAGS)) {
        $where[] = 'EXISTS (SELECT 1 FROM factory_tags ft WHERE ft.factory_id = f.id AND ft.tag = ?)';
        $params[] = $tag;
    }
    $version = (string) ($_GET['version'] ?? '');
    if ($version !== '' && mb_strlen($version) <= 20) {
        $where[] = 'f.game_version = ?';
        $params[] = $version;
    }
    $user = (string) ($_GET['user'] ?? '');
    if ($user !== '') {
        $where[] = 'u.username = ?';
        $params[] = $user;
    }
    $order = match ($_GET['sort'] ?? 'new') {
        'popular' => 'f.views + 3 * f.copies DESC, f.shared_at DESC',
        // Bayesian average: few ratings are pulled towards 3 stars
        'rating' => '(f.rating_sum + 9.0) / (f.rating_count + 3) DESC, f.rating_count DESC, f.shared_at DESC',
        'bookmarks' => 'f.bookmark_count DESC, f.shared_at DESC',
        'power_low' => "(f.stats_json = '{}') ASC, f.power_use ASC, f.shared_at DESC",
        'power_high' => 'f.power_use DESC, f.shared_at DESC',
        'comments' => 'f.comment_count DESC, f.shared_at DESC',
        'updated' => 'f.updated_at DESC',
        'buildings' => 'f.building_count DESC',
        default => 'f.shared_at DESC',
    };
    $perPage = 24;
    $page = page_param();
    $sqlWhere = implode(' AND ', $where);
    $total = (int) q("SELECT COUNT(*) FROM factories f JOIN users u ON u.id = f.user_id WHERE $sqlWhere", $params)->fetchColumn();
    $rows = q('SELECT ' . LIST_COLUMNS . " FROM factories f JOIN users u ON u.id = f.user_id WHERE $sqlWhere ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params)->fetchAll();
    json_out([
        'factories' => array_map(fn ($f) => factory_meta($f, $viewer), $rows),
        'total' => $total,
        'page' => $page,
        'pages' => max(1, (int) ceil($total / $perPage)),
    ]);
}

function h_shared_items(): never
{
    $rows = q("SELECT fp.item_class AS c, MAX(fp.name) AS n, MAX(fp.icon) AS i, COUNT(*) AS count
        FROM factory_products fp JOIN factories f ON f.id = fp.factory_id JOIN users u ON u.id = f.user_id
        WHERE f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL
        GROUP BY fp.item_class ORDER BY count DESC, n LIMIT 60")->fetchAll();
    json_out(['items' => array_map(fn ($r) => ['c' => $r['c'], 'n' => $r['n'], 'i' => $r['i'], 'count' => (int) $r['count']], $rows)]);
}

function h_factory_thumb(string $pid): never
{
    $f = find_factory($pid);
    if (!can_view($f, current_user()) || empty($f['thumb_version']) || !is_file(thumb_path($pid))) {
        http_response_code(404);
        exit;
    }
    $etag = '"' . $pid . '-' . $f['thumb_version'] . '"';
    $shared = $f['visibility'] !== 'private' && $f['removed_at'] === null;
    header('Cache-Control: ' . ($shared ? 'public, max-age=86400' : 'private, no-store'));
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize(thumb_path($pid)));
    readfile(thumb_path($pid));
    exit;
}

/**
 * /f/<id> for link previews (Discord, messengers): the SPA's index.html with Open Graph tags.
 * Only public and link-shared factories get details; everything else gets the plain page.
 */
function h_og_factory(string $pid): never
{
    $index = (string) @file_get_contents(APP_ROOT . '/public/index.html');
    $meta = '';
    try {
        $f = row('SELECT f.*, u.username, u.banned_at AS owner_banned FROM factories f JOIN users u ON u.id = f.user_id WHERE f.public_id = ?', [$pid]);
        if ($f !== null && $f['visibility'] !== 'private' && $f['removed_at'] === null && $f['owner_banned'] === null) {
            $site = rtrim((string) config()['site_url'], '/');
            $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $parts = [t('von {author}', ['author' => $f['username']])];
            $map = $f['map'] === 'custom' ? $f['map_custom'] : map_label($f['map']);
            if ($map) {
                $parts[] = $map;
            }
            $parts[] = t('{n} Gebäude', ['n' => (int) $f['building_count']]);
            $mods = json_decode($f['mods_json'], true) ?: [];
            $parts[] = $mods ? t('Mods: {list}', ['list' => implode(', ', array_slice(array_column($mods, 'name'), 0, 4)) . (count($mods) > 4 ? ' …' : '')]) : t('Vanilla');
            if ((int) $f['rating_count'] > 0 && $f['visibility'] === 'public') {
                $parts[] = sprintf('%.1f ★ (%d)', $f['rating_sum'] / $f['rating_count'], $f['rating_count']);
            }
            $products = json_decode($f['products_json'] ?? '[]', true) ?: [];
            $desc = implode(' · ', $parts);
            if ($products) {
                $desc .= ' · ' . t('Produziert: {list}', ['list' => implode(', ', array_slice(array_column($products, 'n'), 0, 6))]);
            }
            if (trim($f['description']) !== '') {
                $desc .= ' — ' . mb_substr((string) preg_replace('/\s+/u', ' ', trim($f['description'])), 0, 200);
            }
            $title = $f['title'] . ' – Satisfactory Architect';
            $url = $site . '/f/' . $pid;
            $tags = [
                '<title>' . $e($title) . '</title>',
                // only public factories are listed; "by link" ones stay out of search engines
                $f['visibility'] === 'public' ? '<link rel="canonical" href="' . $e($url) . '" />' : '<meta name="robots" content="noindex, nofollow" />',
                '<meta name="description" content="' . $e($desc) . '" />',
                '<meta property="og:type" content="website" />',
                '<meta property="og:site_name" content="Satisfactory Architect" />',
                '<meta property="og:title" content="' . $e($f['title']) . '" />',
                '<meta property="og:description" content="' . $e($desc) . '" />',
                '<meta property="og:url" content="' . $e($url) . '" />',
                '<meta name="theme-color" content="#d86931" />',
            ];
            if (!empty($f['thumb_version']) && is_file(thumb_path($pid))) {
                $img = $site . '/api/factories/' . $pid . '/thumb?v=' . $f['thumb_version'];
                array_push($tags,
                    '<meta property="og:image" content="' . $e($img) . '" />',
                    '<meta property="og:image:type" content="image/jpeg" />',
                    '<meta property="og:image:width" content="1200" />',
                    '<meta property="og:image:height" content="630" />',
                    '<meta name="twitter:card" content="summary_large_image" />',
                );
            } else {
                $tags[] = '<meta name="twitter:card" content="summary" />';
            }
            $meta = implode("\n\t\t", $tags);
        }
    } catch (Throwable $ex) {
        app_error('og: ' . $ex->getMessage());
    }
    if ($meta !== '') {
        // the default tags of index.html (between the seo markers) are replaced by the factory's own
        $replaced = preg_replace_callback('#<!-- seo:start.*?<!-- seo:end -->#s', fn () => $meta, $index, 1, $count);
        if ($count === 1 && is_string($replaced)) {
            $index = $replaced;
        } else {
            $index = preg_replace('#<title>.*?</title>#s', '', $index, 1);
            $index = str_replace('</head>', "\t" . $meta . "\n\t</head>", $index);
        }
    }
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    echo $index;
    exit;
}

function h_shared_mods(): never
{
    $rows = q("SELECT fm.mod_id AS id, MAX(fm.ref) AS ref, MAX(fm.name) AS name, MAX(fm.logo) AS logo, COUNT(*) AS count
        FROM factory_mods fm JOIN factories f ON f.id = fm.factory_id JOIN users u ON u.id = f.user_id
        WHERE f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL
        GROUP BY fm.mod_id ORDER BY count DESC, name LIMIT 40")->fetchAll();
    json_out(['mods' => array_map(fn ($r) => $r + ['count' => (int) $r['count']], $rows)]);
}

function h_user_profile(string $username): never
{
    $viewer = current_user();
    $u = row('SELECT * FROM users WHERE username = ? AND banned_at IS NULL', [$username]);
    if ($u === null) {
        fail(404, 'Profil nicht gefunden.');
    }
    $rows = q('SELECT ' . LIST_COLUMNS . " FROM factories f JOIN users u ON u.id = f.user_id
        WHERE f.user_id = ? AND f.visibility = 'public' AND f.removed_at IS NULL ORDER BY f.shared_at DESC", [$u['id']])->fetchAll();
    json_out(['user' => user_public($u) + follow_info($u, $viewer) + profile_stats($u), 'factories' => array_map(fn ($f) => factory_meta($f, $viewer), $rows),
        'collections' => public_collections($u, $viewer)]);
}

function h_mod_search(): never
{
    $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $offset = max(0, min(2000, (int) ($_GET['offset'] ?? 0)));
    rate_limit('modsearch:' . client_ip(), 120, 600);
    json_out(ficsit_search($search, $offset));
}

/* ================================================================== handlers: admin / moderation */

function h_admin_overview(): never
{
    require_perm('log.view');
    $c = fn (string $sql) => (int) q($sql)->fetchColumn();
    json_out([
        'stats' => [
            'users' => $c('SELECT COUNT(*) FROM users'),
            'users_banned' => $c('SELECT COUNT(*) FROM users WHERE banned_at IS NOT NULL'),
            'factories' => $c('SELECT COUNT(*) FROM factories WHERE deleted_at IS NULL'),
            'trash' => $c('SELECT COUNT(*) FROM factories WHERE deleted_at IS NOT NULL'),
            'public' => $c("SELECT COUNT(*) FROM factories WHERE visibility = 'public' AND removed_at IS NULL"),
            'link' => $c("SELECT COUNT(*) FROM factories WHERE visibility = 'link' AND removed_at IS NULL"),
            'removed' => $c('SELECT COUNT(*) FROM factories WHERE removed_at IS NOT NULL'),
            'open_reports' => $c('SELECT COUNT(*) FROM reports WHERE resolved_at IS NULL'),
            'ratings' => $c('SELECT COUNT(*) FROM ratings'),
            'comments' => $c('SELECT COUNT(*) FROM comments WHERE removed_at IS NULL'),
            'bookmarks' => $c('SELECT COUNT(*) FROM bookmarks'),
            'follows' => $c('SELECT COUNT(*) FROM follows'),
        ],
        'log' => q('SELECT l.action, l.target, l.detail, l.created_at, u.username AS admin FROM admin_log l
            LEFT JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC LIMIT 50')->fetchAll(),
    ]);
}

function h_admin_factories(): never
{
    $admin = require_perm('factories.remove', 'factories.delete', 'factories.view_private');
    $where = ['f.deleted_at IS NULL'];
    $params = [];
    $status = (string) ($_GET['status'] ?? 'public');
    $seePrivate = can($admin, 'factories.view_private');
    switch ($status) {
        case 'public': $where[] = "f.visibility = 'public' AND f.removed_at IS NULL"; break;
        case 'link': $where[] = "f.visibility = 'link' AND f.removed_at IS NULL"; break;
        case 'private': $where[] = "f.visibility = 'private' AND f.removed_at IS NULL"; break;
        case 'removed': $where[] = 'f.removed_at IS NOT NULL'; break;
        case 'reported': $where[] = 'EXISTS (SELECT 1 FROM reports r WHERE r.factory_id = f.id AND r.resolved_at IS NULL)'; break;
    }
    if (!$seePrivate) {
        if ($status === 'private') {
            fail(403, t('Dafür fehlt dir die Berechtigung „{perm}“.', ['perm' => t(PERMISSIONS['factories.view_private'])]));
        }
        $where[] = "f.visibility != 'private'";
    }
    $search = trim((string) ($_GET['q'] ?? ''));
    if ($search !== '') {
        $where[] = "(f.title LIKE ? ESCAPE '\\' OR u.username LIKE ? ESCAPE '\\' OR f.public_id = ?)";
        array_push($params, like($search), like($search), $search);
    }
    $perPage = 50;
    $page = page_param();
    $sqlWhere = implode(' AND ', $where);
    $total = (int) q("SELECT COUNT(*) FROM factories f JOIN users u ON u.id = f.user_id WHERE $sqlWhere", $params)->fetchColumn();
    $rows = q('SELECT ' . LIST_COLUMNS . ", (SELECT COUNT(*) FROM reports r WHERE r.factory_id = f.id AND r.resolved_at IS NULL) AS open_reports
        FROM factories f JOIN users u ON u.id = f.user_id WHERE $sqlWhere ORDER BY f.updated_at DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params)->fetchAll();
    json_out([
        'factories' => array_map(fn ($f) => factory_meta($f, $admin) + ['open_reports' => (int) $f['open_reports']], $rows),
        'total' => $total,
        'page' => $page,
        'pages' => max(1, (int) ceil($total / $perPage)),
    ]);
}

function h_admin_factory_remove(string $pid): never
{
    $admin = require_perm('factories.remove');
    $f = find_factory($pid);
    $reason = str_in(body(), 'reason', 500, true, 'Grund');
    q('UPDATE factories SET removed_at = ?, removed_by = ?, removed_reason = ? WHERE id = ?', [time(), $admin['id'], $reason, $f['id']]);
    q('UPDATE reports SET resolved_at = ?, resolved_by = ? WHERE factory_id = ? AND resolved_at IS NULL', [time(), $admin['id'], $f['id']]);
    admin_log($admin, 'factory.remove', $pid . ' „' . $f['title'] . '“ von ' . $f['username'], $reason);
    json_out(['ok' => true]);
}

function h_admin_factory_restore(string $pid): never
{
    $admin = require_perm('factories.remove');
    $f = find_factory($pid);
    q('UPDATE factories SET removed_at = NULL, removed_by = NULL, removed_reason = NULL WHERE id = ?', [$f['id']]);
    admin_log($admin, 'factory.restore', $pid . ' „' . $f['title'] . '“ von ' . $f['username']);
    json_out(['ok' => true]);
}

function h_admin_factory_delete(string $pid): never
{
    $admin = require_perm('factories.delete');
    $f = find_factory($pid);
    q('DELETE FROM factories WHERE id = ?', [$f['id']]);
    delete_thumbnail($pid);
    admin_log($admin, 'factory.delete', $pid . ' „' . $f['title'] . '“ von ' . $f['username']);
    json_out(['ok' => true]);
}

function h_admin_reports(): never
{
    require_perm('reports.manage', 'comments.manage');
    $open = ($_GET['status'] ?? 'open') === 'open';
    $category = (string) ($_GET['category'] ?? '');
    $catWhere = in_array($category, REPORT_CATEGORIES, true) ? ' AND r.category = ' . db()->quote($category) : '';
    $rows = q('SELECT r.id, r.reason, r.created_at, r.resolved_at, f.public_id AS factory_id, f.title AS factory_title,
            f.removed_at IS NOT NULL AS factory_removed, owner.username AS owner, rep.username AS reporter,
            r.comment_id, r.category, c.body AS comment_body, c.removed_at IS NOT NULL AS comment_removed, cu.username AS comment_author
        FROM reports r JOIN factories f ON f.id = r.factory_id JOIN users owner ON owner.id = f.user_id
        LEFT JOIN users rep ON rep.id = r.reporter_id
        LEFT JOIN comments c ON c.id = r.comment_id LEFT JOIN users cu ON cu.id = c.user_id WHERE ' . ($open ? 'r.resolved_at IS NULL' : '1 = 1') . $catWhere . ' ORDER BY r.id DESC LIMIT 200')->fetchAll();
    json_out(['reports' => array_map(fn ($r) => ['id' => (int) $r['id'], 'factory_removed' => (bool) $r['factory_removed'],
        'comment_id' => $r['comment_id'] !== null ? (int) $r['comment_id'] : null, 'comment_removed' => (bool) $r['comment_removed']] + $r, $rows)]);
}

function h_admin_report_resolve(string $id): never
{
    $admin = require_perm('reports.manage', 'comments.manage');
    q('UPDATE reports SET resolved_at = ?, resolved_by = ? WHERE id = ? AND resolved_at IS NULL', [time(), $admin['id'], (int) $id]);
    admin_log($admin, 'report.dismiss', 'Meldung #' . $id);
    json_out(['ok' => true]);
}

function h_admin_users(): never
{
    $admin = require_perm('users.view', 'users.ban', 'roles.manage', 'users.edit');
    $showEmail = can($admin, 'users.view') || can($admin, 'users.edit');
    $showNote = can($admin, 'users.edit') || can($admin, 'users.ban');
    $params = [];
    $where = '1 = 1';
    $search = trim((string) ($_GET['q'] ?? ''));
    if ($search !== '') {
        $where = $showEmail ? "(u.username LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\')" : "u.username LIKE ? ESCAPE '\\'";
        $params = $showEmail ? [like($search), like($search)] : [like($search)];
    }
    $rows = q("SELECT u.*, r.name AS role_name,
            (SELECT COUNT(*) FROM factories f WHERE f.user_id = u.id) AS factories,
            (SELECT COUNT(*) FROM factories f WHERE f.user_id = u.id AND f.visibility = 'public') AS public_factories,
            (SELECT COUNT(*) FROM user_warnings w WHERE w.user_id = u.id) AS warnings
        FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE $where ORDER BY u.id DESC LIMIT 200", $params)->fetchAll();
    json_out(['users' => array_map(fn ($r) => [
        'id' => (int) $r['id'], 'username' => $r['username'], 'email' => $showEmail ? $r['email'] : null,
        'email_verified' => $r['email_verified_at'] !== null,
        'is_superadmin' => is_superadmin($r),
        'role_id' => $r['role_id'] !== null ? (int) $r['role_id'] : null, 'role' => $r['role_name'],
        'banned' => $r['banned_at'] !== null, 'ban_reason' => $r['ban_reason'],
        'banned_until' => $r['banned_until'] !== null ? (int) $r['banned_until'] : null,
        'warnings' => (int) $r['warnings'],
        'admin_note' => $showNote ? $r['admin_note'] : null,
        'created_at' => (int) $r['created_at'], 'last_login_at' => $r['last_login_at'] !== null ? (int) $r['last_login_at'] : null,
        'factories' => (int) $r['factories'], 'public_factories' => (int) $r['public_factories'],
    ], $rows)]);
}

function find_user(string $id): array
{
    $u = row('SELECT * FROM users WHERE id = ?', [(int) $id]);
    if ($u === null) {
        fail(404, 'Nutzer nicht gefunden.');
    }
    return $u;
}

/** Superadmins are untouchable; other staff can only be banned by someone who manages roles. */
function guard_staff_target(array $admin, array $target): void
{
    if ((int) $admin['id'] === (int) $target['id']) {
        fail(403, 'Das geht nicht bei deinem eigenen Konto.');
    }
    if (is_superadmin($target)) {
        fail(403, 'Hauptadministratoren (config.php) können hier nicht geändert werden.');
    }
    if (!empty($target['role_id']) && !can($admin, 'roles.manage')) {
        fail(403, 'Teammitglieder kann nur jemand mit dem Recht „Rollen verwalten“ ändern.');
    }
}

function h_admin_user_ban(string $id): never
{
    $admin = require_perm('users.ban');
    $u = find_user($id);
    guard_staff_target($admin, $u);
    $b = body();
    $reason = str_in($b, 'reason', 500, true, 'Grund');
    $days = $b['days'] ?? 0;   // 0 = until lifted by hand
    if (!is_int($days) || !in_array($days, BAN_DAYS, true)) {
        fail(422, 'Ungültige Dauer.');
    }
    q('UPDATE users SET banned_at = ?, ban_reason = ?, banned_until = ? WHERE id = ?', [time(), $reason, $days > 0 ? time() + $days * 86400 : null, $u['id']]);
    q('DELETE FROM sessions WHERE user_id = ?', [$u['id']]);
    admin_log($admin, 'user.ban', $u['username'], $reason . ($days > 0 ? " ($days " . ($days === 1 ? 'Tag' : 'Tage') . ')' : ''));
    json_out(['ok' => true]);
}

function h_admin_user_unban(string $id): never
{
    $admin = require_perm('users.ban');
    $u = find_user($id);
    guard_staff_target($admin, $u);
    q('UPDATE users SET banned_at = NULL, ban_reason = NULL, banned_until = NULL WHERE id = ?', [$u['id']]);
    admin_log($admin, 'user.unban', $u['username']);
    json_out(['ok' => true]);
}

function h_admin_user_role(string $id): never
{
    $admin = require_perm('roles.manage');
    $u = find_user($id);
    guard_staff_target($admin, $u);
    $roleId = body()['role_id'] ?? null;
    $roleName = '–';
    if ($roleId !== null) {
        $role = is_int($roleId) ? row('SELECT * FROM roles WHERE id = ?', [$roleId]) : null;
        if ($role === null) {
            fail(422, 'Unbekannte Rolle.');
        }
        $roleName = $role['name'];
    }
    q('UPDATE users SET role_id = ? WHERE id = ?', [$roleId, $u['id']]);
    admin_log($admin, 'user.role', $u['username'], $roleName);
    json_out(['ok' => true]);
}

function role_out(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'name' => $r['name'],
        'permissions' => json_decode($r['permissions'], true) ?: [],
        'members' => (int) ($r['members'] ?? 0),
    ];
}

function h_admin_roles(): never
{
    require_perm('roles.manage', 'users.view', 'users.ban');
    $rows = q('SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS members FROM roles r ORDER BY r.name')->fetchAll();
    json_out(['roles' => array_map('role_out', $rows), 'permissions' => permission_labels()]);
}

function role_input(): array
{
    $b = body();
    $name = str_in($b, 'name', 40, true, 'Name');
    $perms = $b['permissions'] ?? [];
    if (!is_array($perms) || array_diff($perms, array_keys(PERMISSIONS))) {
        fail(422, 'Unbekannte Berechtigung.');
    }
    return [$name, json_encode(array_values(array_unique($perms)))];
}

function h_admin_role_create(): never
{
    $admin = require_perm('roles.manage');
    [$name, $perms] = role_input();
    if (row('SELECT 1 FROM roles WHERE name = ?', [$name])) {
        fail(409, 'Eine Rolle mit diesem Namen gibt es schon.');
    }
    q('INSERT INTO roles (name, permissions, created_at) VALUES (?, ?, ?)', [$name, $perms, time()]);
    $id = (int) db()->lastInsertId();
    admin_log($admin, 'role.create', $name, implode(', ', json_decode($perms, true)));
    json_out(['role' => role_out(row('SELECT * FROM roles WHERE id = ?', [$id]))], 201);
}

function h_admin_role_update(string $id): never
{
    $admin = require_perm('roles.manage');
    $role = row('SELECT * FROM roles WHERE id = ?', [(int) $id]) ?? fail(404, 'Rolle nicht gefunden.');
    [$name, $perms] = role_input();
    if (row('SELECT 1 FROM roles WHERE name = ? AND id != ?', [$name, $role['id']])) {
        fail(409, 'Eine Rolle mit diesem Namen gibt es schon.');
    }
    // nobody (except a superadmin) may lock themselves out of role management through their own role
    if (!is_superadmin($admin) && (int) ($admin['role_id'] ?? 0) === (int) $role['id'] && !in_array('roles.manage', json_decode($perms, true), true)) {
        fail(403, 'Du kannst deiner eigenen Rolle nicht das Recht „Rollen verwalten“ entziehen.');
    }
    q('UPDATE roles SET name = ?, permissions = ? WHERE id = ?', [$name, $perms, $role['id']]);
    admin_log($admin, 'role.update', $name, implode(', ', json_decode($perms, true)));
    json_out(['role' => role_out(row('SELECT * FROM roles WHERE id = ?', [$role['id']]))]);
}

function h_admin_role_delete(string $id): never
{
    $admin = require_perm('roles.manage');
    $role = row('SELECT * FROM roles WHERE id = ?', [(int) $id]) ?? fail(404, 'Rolle nicht gefunden.');
    if (!is_superadmin($admin) && (int) ($admin['role_id'] ?? 0) === (int) $role['id']) {
        fail(403, 'Du kannst deine eigene Rolle nicht löschen.');
    }
    q('UPDATE users SET role_id = NULL WHERE role_id = ?', [$role['id']]);
    q('DELETE FROM roles WHERE id = ?', [$role['id']]);
    admin_log($admin, 'role.delete', $role['name']);
    json_out(['ok' => true]);
}

/* ================================================================== router */

function dispatch(): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = '/' . trim(preg_replace('#^/api#', '', parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/');

    // CSRF: state-changing requests must carry the custom header (cross-site forms cannot set it, CORS is not allowed)
    if ($method !== 'GET' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'satisfactory') {
        json_out(['error' => t('Ungültige Anfrage.')], 400);
    }
    try {
        lift_expired_bans();
    } catch (Throwable $e) {
        app_error('lift bans: ' . $e->getMessage());
    }

    $routes = [
        ['GET', '/me', 'h_me'],
        ['POST', '/auth/register', 'h_register'],
        ['POST', '/auth/login', 'h_login'],
        ['POST', '/auth/logout', 'h_logout'],
        ['POST', '/auth/verify', 'h_verify'],
        ['POST', '/auth/resend-verification', 'h_resend'],
        ['POST', '/auth/forgot', 'h_forgot'],
        ['POST', '/auth/reset', 'h_reset'],
        ['PATCH', '/account', 'h_account_update'],
        ['POST', '/account/email', 'h_account_email'],
        ['POST', '/account/password', 'h_account_password'],
        ['POST', '/account/delete', 'h_account_delete'],
        ['GET', '/account/export', 'h_account_export'],
        ['GET', '/account/bookmarks', 'h_my_bookmarks'],
        ['GET', '/account/following', 'h_my_following'],
        ['GET', '/feed', 'h_feed'],
        ['GET', '/notifications', 'h_notifications'],
        ['GET', '/factories/trash', 'h_trash'],
        ['POST', '/factories/([A-Za-z0-9]{10})/restore', 'h_trash_restore'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})/purge', 'h_trash_purge'],
        ['GET', '/factories/([A-Za-z0-9]{10})/coauthors', 'h_coauthors'],
        ['POST', '/factories/([A-Za-z0-9]{10})/coauthors', 'h_coauthor_add'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})/coauthors/([A-Za-z0-9_\-]{3,24})', 'h_coauthor_remove'],
        ['PUT', '/factories/([A-Za-z0-9]{10})/subscribe', 'h_subscribe'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})/subscribe', 'h_unsubscribe'],
        ['GET', '/leaderboard', 'h_leaderboard'],
        ['GET', '/auth/steam', 'h_steam_start'],
        ['GET', '/auth/steam/callback', 'h_steam_callback'],
        ['POST', '/auth/steam/register', 'h_steam_register'],
        ['POST', '/auth/steam/pending', 'h_steam_pending'],
        ['POST', '/account/steam/unlink', 'h_steam_unlink'],
        ['PUT', '/account/alt-recipes', 'h_account_alt_recipes'],
        ['PUT', '/account/notify-prefs', 'h_account_notify_prefs'],
        ['POST', '/account/2fa/setup', 'h_2fa_setup'],
        ['POST', '/account/2fa/enable', 'h_2fa_enable'],
        ['POST', '/account/2fa/disable', 'h_2fa_disable'],
        ['POST', '/auth/2fa', 'h_2fa_login'],
        ['GET', '/factories/([A-Za-z0-9]{10})/similar', 'h_similar'],
        ['GET', '/challenges', 'h_challenges'],
        ['GET', '/challenges/(\d+)', 'h_challenge_get'],
        ['POST', '/challenges/(\d+)/entry', 'h_challenge_enter'],
        ['DELETE', '/challenges/(\d+)/entry', 'h_challenge_withdraw'],
        ['PUT', '/challenges/(\d+)/vote', 'h_challenge_vote'],
        ['POST', '/admin/challenges', 'h_admin_challenge_create'],
        ['PUT', '/admin/challenges/(\d+)', 'h_admin_challenge_update'],
        ['DELETE', '/admin/challenges/(\d+)', 'h_admin_challenge_delete'],
        ['POST', '/admin/challenges/(\d+)/close', 'h_admin_challenge_close'],
        ['GET', '/admin/stats', 'h_admin_stats'],
        ['POST', '/notifications/read', 'h_notifications_read'],
        ['GET', '/account/contacts', 'h_my_contacts'],
        ['POST', '/collab/invite', 'h_collab_invite'],
        ['GET', '/shared/highlights', 'h_highlights'],
        ['GET', '/shared/resources', 'h_shared_resources'],
        ['POST', '/admin/factories/([A-Za-z0-9]{10})/feature', 'h_admin_feature'],
        ['DELETE', '/admin/factories/([A-Za-z0-9]{10})/feature', 'h_admin_unfeature'],
        ['GET', '/collections/mine', 'h_my_collections'],
        ['POST', '/collections', 'h_collection_create'],
        ['GET', '/collections/([A-Za-z0-9]{10})', 'h_collection_get'],
        ['PUT', '/collections/([A-Za-z0-9]{10})', 'h_collection_update'],
        ['DELETE', '/collections/([A-Za-z0-9]{10})', 'h_collection_delete'],
        ['POST', '/collections/([A-Za-z0-9]{10})/items', 'h_collection_add'],
        ['DELETE', '/collections/([A-Za-z0-9]{10})/items/([A-Za-z0-9]{10})', 'h_collection_remove'],
        ['PUT', '/collections/([A-Za-z0-9]{10})/order', 'h_collection_order'],
        ['GET', '/factories/([A-Za-z0-9]{10})/revisions', 'h_revisions'],
        ['GET', '/factories/([A-Za-z0-9]{10})/revisions/(\d+)/data', 'h_revision_data'],
        ['GET', '/factories/([A-Za-z0-9]{10})/comments', 'h_comments'],
        ['POST', '/factories/([A-Za-z0-9]{10})/comments', 'h_comment_create'],
        ['PUT', '/comments/(\d+)', 'h_comment_update'],
        ['DELETE', '/comments/(\d+)', 'h_comment_delete'],
        ['POST', '/comments/(\d+)/report', 'h_comment_report'],
        ['PUT', '/factories/([A-Za-z0-9]{10})/bookmark', 'h_bookmark_set'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})/bookmark', 'h_bookmark_delete'],
        ['PUT', '/users/([A-Za-z0-9_\-]{3,24})/follow', 'h_follow'],
        ['DELETE', '/users/([A-Za-z0-9_\-]{3,24})/follow', 'h_unfollow'],
        ['GET', '/admin/sessions', 'h_admin_sessions'],
        ['POST', '/admin/sessions/([A-Za-z0-9_\-]{4,64})/close', 'h_admin_session_close'],
        ['GET', '/factories/mine', 'h_my_factories'],
        ['POST', '/factories', 'h_factory_create'],
        ['GET', '/factories/([A-Za-z0-9]{10})', 'h_factory_get'],
        ['GET', '/factories/([A-Za-z0-9]{10})/data', 'h_factory_data'],
        ['PUT', '/factories/([A-Za-z0-9]{10})', 'h_factory_update'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})', 'h_factory_delete'],
        ['POST', '/factories/([A-Za-z0-9]{10})/report', 'h_factory_report'],
        ['PUT', '/factories/([A-Za-z0-9]{10})/rating', 'h_rating_set'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})/rating', 'h_rating_delete'],
        ['GET', '/factories/([A-Za-z0-9]{10})/ratings', 'h_ratings_list'],
        ['DELETE', '/admin/factories/([A-Za-z0-9]{10})/ratings/(\d+)', 'h_admin_rating_delete'],
        ['GET', '/shared', 'h_shared'],
        ['GET', '/shared/mods', 'h_shared_mods'],
        ['GET', '/shared/items', 'h_shared_items'],
        ['GET', '/factories/([A-Za-z0-9]{10})/thumb', 'h_factory_thumb'],
        ['GET', '/f/([A-Za-z0-9]{10})', 'h_og_factory'],
        ['GET', '/users/([A-Za-z0-9_\-]{3,24})', 'h_user_profile'],
        ['GET', '/mods/search', 'h_mod_search'],
        ['GET', '/collab/token', 'h_collab_token'],
        ['GET', '/collab/limits', 'h_collab_limits'],
        ['GET', '/admin/settings', 'h_admin_settings'],
        ['PUT', '/admin/settings', 'h_admin_settings_update'],
        ['GET', '/admin/overview', 'h_admin_overview'],
        ['GET', '/admin/factories', 'h_admin_factories'],
        ['POST', '/admin/factories/([A-Za-z0-9]{10})/remove', 'h_admin_factory_remove'],
        ['POST', '/admin/factories/([A-Za-z0-9]{10})/restore', 'h_admin_factory_restore'],
        ['DELETE', '/admin/factories/([A-Za-z0-9]{10})', 'h_admin_factory_delete'],
        ['GET', '/admin/reports', 'h_admin_reports'],
        ['POST', '/admin/reports/(\d+)/resolve', 'h_admin_report_resolve'],
        ['GET', '/admin/users', 'h_admin_users'],
        ['POST', '/admin/users/(\d+)/ban', 'h_admin_user_ban'],
        ['GET', '/admin/users/(\d+)', 'h_admin_user_get'],
        ['PUT', '/admin/users/(\d+)', 'h_admin_user_update'],
        ['DELETE', '/admin/users/(\d+)', 'h_admin_user_delete'],
        ['POST', '/admin/users/(\d+)/reset-mail', 'h_admin_user_reset_mail'],
        ['POST', '/admin/users/(\d+)/disable-2fa', 'h_admin_user_disable_2fa'],
        ['POST', '/admin/users/(\d+)/unlink-steam', 'h_admin_user_unlink_steam'],
        ['POST', '/admin/users/(\d+)/logout', 'h_admin_user_logout'],
        ['POST', '/admin/users/(\d+)/warn', 'h_admin_user_warn'],
        ['DELETE', '/admin/warnings/(\d+)', 'h_admin_warning_delete'],
        ['GET', '/account/sessions', 'h_account_sessions'],
        ['POST', '/account/sessions/others', 'h_account_sessions_others'],
        ['DELETE', '/account/sessions/([a-f0-9]{16})', 'h_account_session_delete'],
        ['GET', '/admin/announcements', 'h_admin_announcements'],
        ['POST', '/admin/announcements', 'h_admin_announcement_create'],
        ['PUT', '/admin/announcements/(\d+)', 'h_admin_announcement_update'],
        ['POST', '/admin/announcements/(\d+)/end', 'h_admin_announcement_end'],
        ['DELETE', '/admin/announcements/(\d+)', 'h_admin_announcement_delete'],
        ['GET', '/admin/system', 'h_admin_system'],
        ['POST', '/admin/system/test-mail', 'h_admin_system_test_mail'],
        ['POST', '/admin/system/clear-errors', 'h_admin_system_clear_errors'],
        ['GET', '/factories/([A-Za-z0-9]{10})/stats', 'h_factory_stats'],
        ['GET', '/templates', 'h_templates'],
        ['POST', '/admin/factories/([A-Za-z0-9]{10})/template', 'h_admin_template'],
        ['DELETE', '/admin/factories/([A-Za-z0-9]{10})/template', 'h_admin_untemplate'],
        ['GET', '/factories/([A-Za-z0-9]{10})/screens', 'h_screens'],
        ['POST', '/factories/([A-Za-z0-9]{10})/screens', 'h_screen_upload'],
        ['GET', '/factories/([A-Za-z0-9]{10})/screens/(\d+)', 'h_screen_get'],
        ['PUT', '/factories/([A-Za-z0-9]{10})/screens/(\d+)', 'h_screen_update'],
        ['DELETE', '/factories/([A-Za-z0-9]{10})/screens/(\d+)', 'h_screen_delete'],
        ['GET', '/push/key', 'h_push_key'],
        ['GET', '/push/latest', 'h_push_latest'],
        ['POST', '/account/push', 'h_push_subscribe'],
        ['DELETE', '/account/push', 'h_push_unsubscribe'],
        ['POST', '/admin/users/(\d+)/unban', 'h_admin_user_unban'],
        ['POST', '/admin/users/(\d+)/role', 'h_admin_user_role'],
        ['GET', '/admin/roles', 'h_admin_roles'],
        ['POST', '/admin/roles', 'h_admin_role_create'],
        ['PUT', '/admin/roles/(\d+)', 'h_admin_role_update'],
        ['DELETE', '/admin/roles/(\d+)', 'h_admin_role_delete'],
    ];

    try {
        $allowed = [];
        foreach ($routes as [$m, $pattern, $handler]) {
            if (preg_match('#^' . $pattern . '$#', $path, $args)) {
                if ($m !== $method) {
                    $allowed[] = $m;
                    continue;
                }
                array_shift($args);
                $handler(...$args);
            }
        }
        if ($allowed) {
            header('Allow: ' . implode(', ', $allowed));
            fail(405, 'Methode nicht erlaubt.');
        }
        fail(404, 'Unbekannter Endpunkt.');
    } catch (HttpError $e) {
        json_out(['error' => $e->getMessage()] + $e->extra, $e->status);
    } catch (Throwable $e) {
        app_error($e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . ' (' . $method . ' ' . $path . ')');
        json_out(['error' => t('Interner Fehler. Bitte versuche es später erneut.')], 500);
    }
}

dispatch();
