<?php
declare(strict_types=1);

/*
 * Extras (schema v9): trash, co-authors, update subscriptions, change notes, leaderboard, Steam login,
 * report categories, spam protection (Cloudflare Turnstile, word filter, limits for new accounts).
 * Loaded by api.php; the routes are in dispatch() there.
 */

/* ================================================================== trash (30 days) */

const TRASH_DAYS = 30;

/**
 * Deleting moves a factory to the trash: it becomes private (the old visibility is kept for a restore),
 * so it drops out of every public list, and it is only visible in its owner's trash.
 */
function trash_factory(array $f): void
{
    q('UPDATE factories SET deleted_at = ?, deleted_visibility = visibility, visibility = ?, is_public = 0 WHERE id = ?', [time(), 'private', $f['id']]);
}

function purge_factory(array $f): void
{
    q('DELETE FROM factories WHERE id = ?', [$f['id']]);
    delete_thumbnail($f['public_id']);
}

/** finally removes trashed factories older than TRASH_DAYS (run with the hourly job in maybe_send_digests) */
function purge_old_trash(): void
{
    foreach (q('SELECT id, public_id FROM factories WHERE deleted_at IS NOT NULL AND deleted_at < ?', [time() - TRASH_DAYS * 86400])->fetchAll() as $f) {
        purge_factory($f);
    }
}

function trashed_factory(string $pid): array
{
    $u = require_user();
    $f = row('SELECT f.*, u.username, u.banned_at AS owner_banned FROM factories f JOIN users u ON u.id = f.user_id WHERE f.public_id = ? AND f.deleted_at IS NOT NULL', [$pid]);
    if ($f === null || (int) $f['user_id'] !== (int) $u['id']) {
        fail(404, 'Factory nicht im Papierkorb.');
    }
    return $f;
}

function h_trash(): never
{
    $u = require_user();
    $rows = q('SELECT ' . LIST_COLUMNS . ', f.deleted_at FROM factories f JOIN users u ON u.id = f.user_id WHERE f.user_id = ? AND f.deleted_at IS NOT NULL ORDER BY f.deleted_at DESC', [$u['id']])->fetchAll();
    json_out(['factories' => array_map(fn ($f) => factory_meta($f, $u) + ['deleted_at' => (int) $f['deleted_at'], 'purge_at' => (int) $f['deleted_at'] + TRASH_DAYS * 86400], $rows), 'days' => TRASH_DAYS]);
}

function h_trash_restore(string $pid): never
{
    $f = trashed_factory($pid);
    $vis = $f['deleted_visibility'] ?: 'private';
    if ($f['removed_at'] !== null) {
        $vis = 'private';
    }
    q('UPDATE factories SET deleted_at = NULL, deleted_visibility = NULL, visibility = ?, is_public = ? WHERE id = ?', [$vis, $vis === 'public' ? 1 : 0, $f['id']]);
    json_out(['factory' => factory_meta(find_factory($pid), current_user())]);
}

function h_trash_purge(string $pid): never
{
    purge_factory(trashed_factory($pid));
    json_out(['ok' => true]);
}

/* ================================================================== co-authors */

const MAX_COAUTHORS = 10;

function is_coauthor(array $f, ?array $u): bool
{
    return $u !== null && row('SELECT 1 FROM factory_coauthors WHERE factory_id = ? AND user_id = ?', [$f['id'], $u['id']]) !== null;
}

/** owner or co-author: may open and save the factory (only the owner shares, deletes and manages co-authors) */
function can_edit(array $f, ?array $u): bool
{
    return $u !== null && ((int) $u['id'] === (int) $f['user_id'] || is_coauthor($f, $u));
}

function coauthor_names(int $factoryId): array
{
    return array_column(q('SELECT u.username FROM factory_coauthors c JOIN users u ON u.id = c.user_id WHERE c.factory_id = ? AND u.banned_at IS NULL ORDER BY c.added_at', [$factoryId])->fetchAll(), 'username');
}

function h_coauthors(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_edit($f, $u)) {
        fail(403, 'Das ist nicht deine Factory.');
    }
    json_out(['coauthors' => coauthor_names((int) $f['id']), 'owner' => $f['username']]);
}

/** body {username}: only people you follow or who follow you */
function h_coauthor_add(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if ((int) $f['user_id'] !== (int) $u['id']) {
        fail(403, 'Co-Autoren kann nur der Ersteller verwalten.');
    }
    $t = row('SELECT * FROM users WHERE username = ? AND banned_at IS NULL', [str_in(body(), 'username', 24, true, 'Benutzername')]);
    if ($t === null || (int) $t['id'] === (int) $u['id']) {
        fail(404, 'Nutzer nicht gefunden.');
    }
    // only people who follow you: they chose to be connected with you (your following them alone is not consent)
    if (!row('SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = ?', [$t['id'], $u['id']])) {
        fail(403, 'Co-Autoren können nur Leute werden, die dir folgen.');
    }
    if ((int) q('SELECT COUNT(*) FROM factory_coauthors WHERE factory_id = ?', [$f['id']])->fetchColumn() >= MAX_COAUTHORS) {
        fail(403, t('Höchstens {n} Co-Autoren.', ['n' => MAX_COAUTHORS]));
    }
    rate_limit('coauthor:' . $u['id'], 30, 3600);
    if (q('INSERT OR IGNORE INTO factory_coauthors (factory_id, user_id, added_at) VALUES (?, ?, ?)', [$f['id'], $t['id'], time()])->rowCount() > 0) {
        notify((int) $t['id'], 'coauthor', (int) $u['id'], (int) $f['id']);
    }
    json_out(['coauthors' => coauthor_names((int) $f['id'])]);
}

/** the owner removes someone, or a co-author leaves */
function h_coauthor_remove(string $pid, string $username): never
{
    $u = require_user();
    $f = find_factory($pid);
    $t = row('SELECT id FROM users WHERE username = ?', [$username]);
    if ($t === null) {
        fail(404, 'Nutzer nicht gefunden.');
    }
    if ((int) $f['user_id'] !== (int) $u['id'] && (int) $t['id'] !== (int) $u['id']) {
        fail(403, 'Co-Autoren kann nur der Ersteller verwalten.');
    }
    q('DELETE FROM factory_coauthors WHERE factory_id = ? AND user_id = ?', [$f['id'], $t['id']]);
    json_out(['coauthors' => coauthor_names((int) $f['id'])]);
}

/* ================================================================== update subscriptions + change notes */

function h_subscribe(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_view($f, $u) || $f['visibility'] === 'private' || (int) $f['user_id'] === (int) $u['id']) {
        fail(404, 'Factory nicht gefunden.');
    }
    rate_limit('subscribe:' . $u['id'], 120, 3600);
    q('INSERT OR IGNORE INTO factory_subscriptions (user_id, factory_id, created_at) VALUES (?, ?, ?)', [$u['id'], $f['id'], time()]);
    json_out(['subscribed' => true]);
}

function h_unsubscribe(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    q('DELETE FROM factory_subscriptions WHERE user_id = ? AND factory_id = ?', [$u['id'], $f['id']]);
    json_out(['subscribed' => false]);
}

/**
 * After a content save: remember the change note and tell subscribers (only while the factory is shared)
 * and the other authors. Several saves in a row replace the unread "update" notification.
 */
function after_content_save(array $f, array $u, string $note, int $now): void
{
    if ($note !== '') {
        q('INSERT INTO factory_changes (factory_id, user_id, note, created_at) VALUES (?, ?, ?, ?)', [$f['id'], $u['id'], $note, $now]);
        q('DELETE FROM factory_changes WHERE factory_id = ? AND id NOT IN (SELECT id FROM factory_changes WHERE factory_id = ? ORDER BY id DESC LIMIT 100)', [$f['id'], $f['id']]);
    }
    $data = $note !== '' ? ['note' => mb_substr($note, 0, 300)] : [];
    $recipients = [];
    if ($f['visibility'] !== 'private') {
        foreach (q('SELECT user_id FROM factory_subscriptions WHERE factory_id = ?', [$f['id']])->fetchAll() as $r) {
            $recipients[(int) $r['user_id']] = true;
        }
    }
    foreach (q('SELECT user_id FROM factory_coauthors WHERE factory_id = ?', [$f['id']])->fetchAll() as $r) {
        $recipients[(int) $r['user_id']] = true;
    }
    $recipients[(int) $f['user_id']] = true;
    unset($recipients[(int) $u['id']]);
    foreach (array_keys($recipients) as $id) {
        q("DELETE FROM notifications WHERE user_id = ? AND type = 'update' AND factory_id = ? AND read_at IS NULL", [$id, $f['id']]);
        notify($id, 'update', (int) $u['id'], (int) $f['id'], $data);
    }
}

/** the latest change notes for the factory page */
function factory_changes(int $factoryId, int $limit = 10): array
{
    return array_map(fn ($r) => ['note' => $r['note'], 'author' => $r['username'], 'created_at' => (int) $r['created_at']],
        q('SELECT c.note, c.created_at, u.username FROM factory_changes c LEFT JOIN users u ON u.id = c.user_id WHERE c.factory_id = ? ORDER BY c.id DESC LIMIT ' . $limit, [$factoryId])->fetchAll());
}

/* ================================================================== leaderboard */

/** ?month=YYYY-MM (default: current month, UTC) */
function h_leaderboard(): never
{
    $viewer = current_user();
    $month = (string) ($_GET['month'] ?? gmdate('Y-m'));
    if (!preg_match('/^(\d{4})-(\d{2})$/', $month, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
        fail(422, 'Ungültiger Monat.');
    }
    $from = gmmktime(0, 0, 0, (int) $m[2], 1, (int) $m[1]);
    $to = gmmktime(0, 0, 0, (int) $m[2] + 1, 1, (int) $m[1]);
    $pub = PUBLIC_FACTORY_WHERE;
    // activity on public factories within the month
    $activity = "(3 * (SELECT COUNT(*) FROM ratings r WHERE r.factory_id = f.id AND r.created_at >= :from AND r.created_at < :to)
        + (SELECT COALESCE(SUM(r.stars), 0) FROM ratings r WHERE r.factory_id = f.id AND r.created_at >= :from AND r.created_at < :to) / 5.0
        + 2 * (SELECT COUNT(*) FROM bookmarks b WHERE b.factory_id = f.id AND b.created_at >= :from AND b.created_at < :to)
        + (SELECT COUNT(*) FROM comments c WHERE c.factory_id = f.id AND c.created_at >= :from AND c.created_at < :to AND c.removed_at IS NULL AND c.user_id != f.user_id))";
    $factories = q('SELECT ' . LIST_COLUMNS . ", $activity AS score FROM factories f JOIN users u ON u.id = f.user_id
        WHERE $pub ORDER BY score DESC, f.rating_count DESC LIMIT 10", ['from' => $from, 'to' => $to])->fetchAll();
    $factories = array_values(array_filter($factories, fn ($f) => (float) $f['score'] > 0));
    $creators = q("SELECT u.username, SUM($activity) AS activity,
            (SELECT COUNT(*) FROM factories s WHERE s.user_id = u.id AND s.visibility = 'public' AND s.removed_at IS NULL AND s.shared_at >= :from AND s.shared_at < :to) AS shared,
            (SELECT COUNT(*) FROM challenges ch JOIN factories w ON w.id = ch.winner_factory_id WHERE w.user_id = u.id AND ch.closed_at >= :from AND ch.closed_at < :to) AS wins
        FROM factories f JOIN users u ON u.id = f.user_id WHERE $pub GROUP BY u.id", ['from' => $from, 'to' => $to])->fetchAll();
    $creators = array_map(fn ($r) => [
        'username' => $r['username'],
        'score' => round((float) $r['activity'] + 2 * (int) $r['shared'] + 10 * (int) $r['wins'], 1),
        'shared' => (int) $r['shared'],
        'wins' => (int) $r['wins'],
    ], $creators);
    $creators = array_values(array_filter($creators, fn ($c) => $c['score'] > 0));
    usort($creators, fn ($a, $b) => $b['score'] <=> $a['score']);
    json_out([
        'month' => $month,
        'factories' => array_map(fn ($f) => factory_meta($f, $viewer) + ['score' => round((float) $f['score'], 1)], $factories),
        'creators' => array_slice($creators, 0, 10),
    ]);
}

/* ================================================================== report categories */

const REPORT_CATEGORIES = ['spam', 'abuse', 'copyright', 'other'];

function report_category(): string
{
    $c = body()['category'] ?? 'other';
    if (!is_string($c) || !in_array($c, REPORT_CATEGORIES, true)) {
        fail(422, 'Unbekannter Meldegrund.');
    }
    return $c;
}

/* ================================================================== spam protection */

/**
 * Cloudflare Turnstile (only when config.turnstile.php is set up): the browser solves the widget, the token
 * comes in the request body as "turnstile" and is checked once at siteverify (action + hostname must match).
 */
function turnstile_enabled(): bool
{
    $cfg = config();
    return ($cfg['turnstile_sitekey'] ?? '') !== '' && ($cfg['turnstile_secret'] ?? '') !== '';
}

function turnstile_check(string $action): void
{
    if (!turnstile_enabled()) {
        return;
    }
    $token = body()['turnstile'] ?? null;
    $hosts = array_values(array_filter(array_map('trim', (array) (config()['turnstile_hostnames'] ?? [parse_url((string) config()['site_url'], PHP_URL_HOST)]))));
    if (!is_string($token) || $token === '' || strlen($token) > 2048 || !$hosts) {
        fail(403, 'Bitte bestätige zuerst, dass du kein Bot bist.', ['code' => 'turnstile']);
    }
    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => (string) config()['turnstile_secret'], 'response' => $token, 'remoteip' => client_ip()]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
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
    $res = $status === 200 && is_string($raw) ? json_decode($raw, true) : null;
    // fail closed: network errors, wrong action or hostname are rejected
    if (!is_array($res) || ($res['success'] ?? false) !== true || ($res['action'] ?? '') !== $action || !in_array($res['hostname'] ?? '', $hosts, true)) {
        fail(403, 'Die Bot-Prüfung ist fehlgeschlagen. Bitte versuche es noch einmal.', ['code' => 'turnstile']);
    }
}

/** word filter (admin setting comment_blocklist) and a lower comment limit during the first 24 hours of an account */
function comment_spam_check(array $u, string $body): void
{
    $lower = mb_strtolower($body);
    foreach (setting_list('comment_blocklist') as $word) {
        $w = mb_strtolower($word);
        if ($w !== '' && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/u', $lower)) {
            fail(422, 'Der Kommentar enthält ein gesperrtes Wort.');
        }
    }
    if (time() - (int) $u['created_at'] < 86400) {
        rate_limit('comment-new:' . $u['id'], (int) setting('new_account_comments'), 3600);
    }
}

/* ================================================================== Steam login (OpenID 2.0) */

const STEAM_OPENID = 'https://steamcommunity.com/openid/login';

function steam_return_url(): string
{
    return rtrim((string) config()['site_url'], '/') . '/api/auth/steam/callback';
}

function steam_redirect(string $path, array $query = []): never
{
    $url = rtrim((string) config()['site_url'], '/') . $path . ($query ? (str_contains($path, '?') ? '&' : '?') . http_build_query($query) : '');
    header('Location: ' . $url, true, 302);
    header('Cache-Control: no-store');
    exit;
}

/** ?mode=login|link&next=/path – sends the browser to Steam; a state cookie ties the answer to this browser */
function h_steam_start(): never
{
    rate_limit('steam:' . client_ip(), 30, 3600);
    $mode = ($_GET['mode'] ?? 'login') === 'link' ? 'link' : 'login';
    if ($mode === 'link') {
        require_user();
    }
    $next = (string) ($_GET['next'] ?? '/');
    if (!preg_match('#^/(?![/\\\\])[^\\\\\x00-\x1f\x7f]*$#', $next)) {
        $next = '/';
    }
    $state = random_token(16);
    setcookie('sa_steam', $state . '|' . $mode . '|' . $next, [
        'expires' => time() + 600, 'path' => '/api/auth/steam', 'secure' => !str_starts_with((string) config()['site_url'], 'http://'),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    $return = steam_return_url() . '?state=' . $state;
    $params = [
        'openid.ns' => 'http://specs.openid.net/auth/2.0',
        'openid.mode' => 'checkid_setup',
        'openid.return_to' => $return,
        'openid.realm' => rtrim((string) config()['site_url'], '/'),
        'openid.identity' => 'http://specs.openid.net/auth/2.0/identifier_select',
        'openid.claimed_id' => 'http://specs.openid.net/auth/2.0/identifier_select',
    ];
    header('Location: ' . STEAM_OPENID . '?' . http_build_query($params), true, 302);
    header('Cache-Control: no-store');
    exit;
}

/** checks the OpenID answer directly with Steam (check_authentication); returns the SteamID64 */
function steam_verify(): ?string
{
    $q = [];
    foreach ($_GET as $k => $v) {
        // PHP turns "." in parameter names into "_": rebuild the openid.* names
        if (is_string($v) && str_starts_with($k, 'openid_')) {
            $q['openid.' . substr($k, 7)] = $v;
        }
    }
    if (($q['openid.mode'] ?? '') !== 'id_res' || ($q['openid.op_endpoint'] ?? '') !== STEAM_OPENID
        || !str_starts_with($q['openid.return_to'] ?? '', steam_return_url() . '?state=')) {
        return null;
    }
    if (!preg_match('#^https://steamcommunity\.com/openid/id/(\d{17})$#', $q['openid.claimed_id'] ?? '', $m)
        || ($q['openid.identity'] ?? '') !== $q['openid.claimed_id']) {
        return null;
    }
    // the signature must cover everything we rely on
    $signed = explode(',', (string) ($q['openid.signed'] ?? ''));
    foreach (['op_endpoint', 'claimed_id', 'identity', 'return_to', 'response_nonce'] as $field) {
        if (!in_array($field, $signed, true)) {
            return null;
        }
    }
    // the answer belongs to this request (the state in return_to is the one checked against the cookie)
    if (($q['openid.return_to'] ?? '') !== steam_return_url() . '?state=' . (string) ($_GET['state'] ?? '')) {
        return null;
    }
    $q['openid.mode'] = 'check_authentication';
    $ch = curl_init(STEAM_OPENID);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($q),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    if (PHP_OS_FAMILY === 'Windows') {
        curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $raw = curl_exec($ch);
    curl_close($ch);
    if (!is_string($raw)) {
        return null;
    }
    // key:value lines; exactly one is_valid, and it must be true
    $answer = [];
    foreach (preg_split('/?
/', trim($raw)) as $line) {
        [$k, $v] = array_pad(explode(':', $line, 2), 2, null);
        if ($v !== null) {
            $answer[trim($k)][] = trim($v);
        }
    }
    return ($answer['is_valid'] ?? []) === ['true'] ? $m[1] : null;
}

function h_steam_callback(): never
{
    $cookie = (string) ($_COOKIE['sa_steam'] ?? '');
    setcookie('sa_steam', '', ['expires' => 1, 'path' => '/api/auth/steam']);
    [$state, $mode, $next] = array_pad(explode('|', $cookie, 3), 3, '');
    if ($state === '' || !hash_equals($state, (string) ($_GET['state'] ?? ''))) {
        steam_redirect('/anmelden', ['steam' => 'error']);
    }
    $steamId = steam_verify();
    if ($steamId === null) {
        steam_redirect('/anmelden', ['steam' => 'error']);
    }
    $owner = row('SELECT * FROM users WHERE steam_id = ?', [$steamId]);
    if ($mode === 'link') {
        $u = current_user();
        if ($u === null) {
            steam_redirect('/anmelden', ['steam' => 'error']);
        }
        if ($owner !== null && (int) $owner['id'] !== (int) $u['id']) {
            steam_redirect('/konto', ['tab' => 'settings', 'steam' => 'taken']);
        }
        q('UPDATE users SET steam_id = ? WHERE id = ?', [$steamId, $u['id']]);
        security_mail($u, 'steam_on');
        steam_redirect('/konto', ['tab' => 'settings', 'steam' => 'linked']);
    }
    if ($owner !== null) {
        if ($owner['banned_at'] !== null) {
            steam_redirect('/anmelden', ['steam' => 'banned']);
        }
        if (!empty($owner['totp_enabled_at'])) {
            steam_redirect('/anmelden', ['twofa' => create_token((int) $owner['id'], '2fa', 300), 'next' => $next]);
        }
        start_session((int) $owner['id']);
        steam_redirect($next ?: '/');
    }
    // unknown Steam account: create one (user name suggested from the Steam profile, e-mail and password entered by the user)
    $ticket = random_token();
    q('DELETE FROM steam_pending WHERE expires_at < ?', [time()]);
    q('INSERT INTO steam_pending (token_hash, steam_id, expires_at, persona) VALUES (?, ?, ?, ?)',
        [hash('sha256', $ticket), $steamId, time() + 1800, steam_persona($steamId)]);
    steam_redirect('/anmelden', ['steam_ticket' => $ticket, 'next' => $next]);
}

/**
 * Public Steam profile name ("persona") of a Steam ID; "" when the profile cannot be read.
 * Steam's OpenID login only returns the ID – the name comes from the public profile XML (no API key), the e-mail address never.
 */
function steam_persona(string $steamId): string
{
    if (!preg_match('/^\d{17}$/', $steamId)) {
        return '';
    }
    $ch = curl_init('https://steamcommunity.com/profiles/' . $steamId . '/?xml=1');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/xml'],
    ]);
    if (PHP_OS_FAMILY === 'Windows') {
        curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $raw = curl_exec($ch);
    curl_close($ch);
    if (!is_string($raw) || !preg_match('#<steamID><!\[CDATA\[(.*?)\]\]></steamID>#s', $raw, $m)) {
        return '';
    }
    return mb_substr(trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8')), 0, 64);
}

/** a free user name (3–24 characters: letters, digits, _ and -) made from a Steam name; "" when nothing usable is left */
function username_from_persona(string $persona): string
{
    $s = strtr($persona, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($t)) {
            $s = $t;
        }
    }
    $s = preg_replace('/[\s.]+/', '_', $s);
    $s = preg_replace('/[^A-Za-z0-9_\-]/', '', $s);
    $s = trim(preg_replace('/_{2,}/', '_', $s), '_-');
    $base = substr($s, 0, 24);
    if (strlen($base) < 3) {
        return '';
    }
    $reserved = ['admin', 'administrator', 'root', 'system', 'moderator', 'support'];
    $free = fn (string $n) => !in_array(strtolower($n), $reserved, true) && !row('SELECT 1 FROM users WHERE username = ?', [$n]);
    if ($free($base)) {
        return $base;
    }
    for ($i = 2; $i <= 99; $i++) {
        $n = substr($base, 0, 24 - strlen((string) $i) - 1) . '_' . $i;
        if ($free($n)) {
            return $n;
        }
    }
    return '';
}

/** body {ticket}: Steam name and suggested user name for the registration form */
function h_steam_pending(): never
{
    rate_limit('steam-pending:' . client_ip(), 30, 600);
    $ticket = str_in(body(), 'ticket', 200, true, 'Ticket');
    $p = row('SELECT persona FROM steam_pending WHERE token_hash = ? AND expires_at > ?', [hash('sha256', $ticket), time()]);
    if ($p === null) {
        fail(400, 'Die Steam-Anmeldung ist abgelaufen. Bitte versuche es erneut.');
    }
    json_out(['persona' => $p['persona'], 'username' => username_from_persona((string) $p['persona'])]);
}

/** body {ticket, username, email, password, accept_privacy, turnstile?}: new account linked to the Steam ID */
function h_steam_register(): never
{
    if (!config()['registration_open']) {
        fail(403, 'Die Registrierung ist derzeit geschlossen.');
    }
    $b = body();
    $ticket = str_in($b, 'ticket', 200, true, 'Ticket');
    $p = row('SELECT steam_id FROM steam_pending WHERE token_hash = ? AND expires_at > ?', [hash('sha256', $ticket), time()]);
    if ($p === null) {
        fail(400, 'Die Steam-Anmeldung ist abgelaufen. Bitte versuche es erneut.');
    }
    turnstile_check('signup');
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
    rate_limit('register:' . client_ip(), 5, 3600);
    if (row('SELECT 1 FROM users WHERE username = ?', [$username])) {
        fail(409, 'Dieser Benutzername ist bereits vergeben.');
    }
    if (row('SELECT 1 FROM users WHERE email = ?', [$email])) {
        fail(409, 'Zu dieser E-Mail-Adresse gibt es bereits ein Konto.');
    }
    if (row('SELECT 1 FROM users WHERE steam_id = ?', [$p['steam_id']])) {
        fail(409, 'Dieses Steam-Konto ist schon mit einem Konto verknüpft.');
    }
    q('INSERT INTO users (username, email, password_hash, created_at, steam_id) VALUES (?, ?, ?, ?, ?)',
        [$username, $email, password_hash($password, PASSWORD_DEFAULT), time(), $p['steam_id']]);
    $id = (int) db()->lastInsertId();
    q('DELETE FROM steam_pending WHERE token_hash = ?', [hash('sha256', $ticket)]);
    $u = row('SELECT * FROM users WHERE id = ?', [$id]);
    send_verification_mail($u);
    start_session($id);
    json_out(['user' => user_self($u)], 201);
}

function h_steam_unlink(): never
{
    $u = require_user();
    q('UPDATE users SET steam_id = NULL WHERE id = ?', [$u['id']]);
    if (!empty($u['steam_id'])) {
        security_mail($u, 'steam_off');
    }
    json_out(['user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}
