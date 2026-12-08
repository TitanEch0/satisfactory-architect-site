<?php
declare(strict_types=1);

/*
 * Schema v12: signed-in devices, security e-mails, timed bans, warnings, internal notes,
 * announcement banner, system status and daily view counts per factory.
 * Loaded by api.php; the routes are in dispatch() there.
 */

/* ================================================================== helpers */

/** runs $fn after the response went out (e-mails should not slow down the request) */
function after_response(callable $fn): void
{
    register_shutdown_function(function () use ($fn): void {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            $fn();
        } catch (Throwable $e) {
            app_error('deferred task failed: ' . $e->getMessage());
        }
    });
}

/** "Firefox · Windows" from a user agent; empty when unknown */
function device_label(string $ua): string
{
    $browser = match (true) {
        str_contains($ua, 'Edg/') => 'Edge',
        str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
        str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
        str_contains($ua, 'Safari/') => 'Safari',
        default => '',
    };
    $os = match (true) {
        str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
        str_contains($ua, 'CrOS') => 'ChromeOS',
        str_contains($ua, 'Linux') => 'Linux',
        default => '',
    };
    return implode(' · ', array_filter([$browser, $os]));
}

/** shortened IP address stored with a session: 203.0.113.x / 2001:db8:1:2::x */
function short_ip(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return implode('.', array_slice(explode('.', $ip), 0, 3)) . '.x';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $full = inet_ntop(inet_pton($ip));
        $groups = explode(':', (string) $full);
        return implode(':', array_slice($groups, 0, 4)) . '::x';
    }
    return '';
}

/** a.b***@example.com */
function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, min(2, mb_strlen($local))) . '***@' . $domain;
}

/* ================================================================== security e-mails */

const SECURITY_EVENTS = [
    'password' => ['das Passwort deines Kontos wurde geändert.', 'the password of your account was changed.'],
    'email' => ['die E-Mail-Adresse deines Kontos wurde auf {email} geändert. Diese Adresse bekommt ab jetzt keine Nachrichten mehr.',
        'the e-mail address of your account was changed to {email}. This address will not receive messages any more.'],
    '2fa_on' => ['die Zwei-Faktor-Anmeldung für dein Konto wurde eingeschaltet.', 'two-factor login was turned on for your account.'],
    '2fa_off' => ['die Zwei-Faktor-Anmeldung für dein Konto wurde ausgeschaltet. Ab jetzt reicht das Passwort zum Anmelden.',
        'two-factor login was turned off for your account. From now on the password alone is enough to log in.'],
    'steam_on' => ['dein Konto wurde mit einem Steam-Konto verknüpft. Damit kann man sich jetzt auch über Steam anmelden.',
        'your account was linked to a Steam account, which can now be used to log in.'],
    'steam_off' => ['die Verknüpfung deines Kontos mit Steam wurde gelöst.', 'your account is no longer linked to Steam.'],
    'admin' => ['ein Administrator hat dein Konto geändert: {what}.', 'an administrator changed your account: {what}.'],
];

/**
 * Tells the account owner about a security-relevant change (only to confirmed addresses).
 * $to overrides the address (e-mail change: the old one); $what = [German, English] for 'admin'.
 */
function security_mail(array $u, string $event, array $params = [], ?string $to = null): void
{
    if (!isset(SECURITY_EVENTS[$event]) || ($to === null && $u['email_verified_at'] === null)) {
        return;
    }
    $en = ($u['lang'] ?? 'de') === 'en';
    [$de, $enText] = SECURITY_EVENTS[$event];
    $text = $en ? $enText : $de;
    $what = $params['what'] ?? ['', ''];
    $text = strtr($text, ['{email}' => (string) ($params['email'] ?? ''), '{what}' => $en ? $what[1] : $what[0]]);
    $site = rtrim((string) config()['site_url'], '/');
    $when = $en ? gmdate('Y-m-d H:i') . ' UTC' : date('d.m.Y, H:i') . ' Uhr';
    $body = $en
        ? "Hello {$u['username']},\n\n$text\n\nTime: $when\n\nWas this you? Then there is nothing to do.\nIf not, reset your password right away (\"Forgot password\" on $site/anmelden) and check the signed-in devices under My factories → Settings.\n"
        : "Hallo {$u['username']},\n\n$text\n\nZeitpunkt: $when\n\nWarst du das? Dann ist nichts weiter zu tun.\nFalls nicht, setze sofort dein Passwort zurück („Passwort vergessen“ auf $site/anmelden) und prüfe unter Meine Factories → Einstellungen die angemeldeten Geräte.\n";
    $subject = $en ? 'Security notice for your account' : 'Sicherheitshinweis zu deinem Konto';
    $address = $to ?? $u['email'];
    after_response(fn () => send_mail($address, $subject, $body));
}

/* ================================================================== signed-in devices */

function session_out(array $s, string $currentHash): array
{
    return [
        'id' => substr($s['token_hash'], 0, 16),
        'current' => hash_equals($s['token_hash'], $currentHash),
        'device' => device_label((string) ($s['user_agent'] ?? '')),
        'ip' => (string) ($s['ip'] ?? ''),
        'created_at' => (int) $s['created_at'],
        'last_seen_at' => (int) $s['last_seen_at'],
    ];
}

function current_session_hash(): string
{
    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    return is_string($token) ? hash('sha256', $token) : '';
}

function h_account_sessions(): never
{
    $u = require_user();
    $rows = q('SELECT * FROM sessions WHERE user_id = ? AND expires_at > ? ORDER BY last_seen_at DESC', [$u['id'], time()])->fetchAll();
    $current = current_session_hash();
    json_out(['sessions' => array_map(fn ($s) => session_out($s, $current), $rows)]);
}

function h_account_session_delete(string $id): never
{
    $u = require_user();
    $s = row('SELECT token_hash FROM sessions WHERE user_id = ? AND substr(token_hash, 1, 16) = ?', [$u['id'], $id]);
    if ($s === null) {
        fail(404, 'Diese Anmeldung gibt es nicht mehr.');
    }
    q('DELETE FROM sessions WHERE token_hash = ?', [$s['token_hash']]);
    if (hash_equals($s['token_hash'], current_session_hash())) {
        set_session_cookie('', 0);
    }
    json_out(['ok' => true]);
}

/** logs out every other device, keeps this one */
function h_account_sessions_others(): never
{
    $u = require_user();
    q('DELETE FROM sessions WHERE user_id = ? AND token_hash != ?', [$u['id'], current_session_hash()]);
    json_out(['ok' => true]);
}

/* ================================================================== timed bans, warnings */

const BAN_DAYS = [0, 1, 3, 7, 14, 30, 90, 365];

/** lifts bans whose time is up (checked on every API request; the query uses an index) */
function lift_expired_bans(): void
{
    $now = time();
    $rows = q('SELECT id, username FROM users WHERE banned_until IS NOT NULL AND banned_until <= ?', [$now])->fetchAll();
    foreach ($rows as $r) {
        q('UPDATE users SET banned_at = NULL, ban_reason = NULL, banned_until = NULL WHERE id = ?', [$r['id']]);
        q('INSERT INTO admin_log (admin_id, action, target, detail, created_at) VALUES (NULL, ?, ?, ?, ?)', ['user.unban', $r['username'], 'Sperre abgelaufen', $now]);
    }
}

/** login message for a banned account */
function ban_message(array $u): string
{
    if (!empty($u['banned_until'])) {
        $date = lang() === 'en' ? gmdate('Y-m-d H:i', (int) $u['banned_until']) . ' UTC' : date('d.m.Y, H:i', (int) $u['banned_until']) . ' Uhr';
        return $u['ban_reason']
            ? t('Dieses Konto ist bis {date} gesperrt. Grund: {reason}', ['date' => $date, 'reason' => $u['ban_reason']])
            : t('Dieses Konto ist bis {date} gesperrt.', ['date' => $date]);
    }
    return $u['ban_reason'] ? t('Dieses Konto wurde gesperrt. Grund: {reason}', ['reason' => $u['ban_reason']]) : t('Dieses Konto wurde gesperrt.');
}

/** body {reason} – shows up as a notification and an e-mail */
function h_admin_user_warn(string $id): never
{
    $admin = require_perm('users.ban');
    $u = find_user($id);
    guard_staff_target($admin, $u);
    $reason = str_in(body(), 'reason', 500, true, 'Grund');
    q('INSERT INTO user_warnings (user_id, admin_id, reason, created_at) VALUES (?, ?, ?, ?)', [$u['id'], $admin['id'], $reason, time()]);
    notify((int) $u['id'], 'warning', null, null, ['reason' => $reason]);
    if ($u['email_verified_at'] !== null) {
        $en = ($u['lang'] ?? 'de') === 'en';
        $site = rtrim((string) config()['site_url'], '/');
        $subject = $en ? 'Warning from the Satisfactory Architect team' : 'Verwarnung vom Team von Satisfactory Architect';
        $body = $en
            ? "Hello {$u['username']},\n\nthe team of Satisfactory Architect has warned you:\n\n$reason\n\nPlease keep to the rules of the community. Repeated violations can lead to your account being suspended.\n\n$site\n"
            : "Hallo {$u['username']},\n\ndas Team von Satisfactory Architect hat dich verwarnt:\n\n$reason\n\nBitte halte dich an die Regeln der Community. Bei wiederholten Verstößen kann dein Konto gesperrt werden.\n\n$site\n";
        $to = $u['email'];
        after_response(fn () => send_mail($to, $subject, $body));
    }
    admin_log($admin, 'user.warn', $u['username'], $reason);
    json_out(['ok' => true, 'warnings' => (int) q('SELECT COUNT(*) FROM user_warnings WHERE user_id = ?', [$u['id']])->fetchColumn()]);
}

function h_admin_warning_delete(string $id): never
{
    $admin = require_perm('users.ban');
    $w = row('SELECT w.*, u.username FROM user_warnings w JOIN users u ON u.id = w.user_id WHERE w.id = ?', [(int) $id]);
    if ($w === null) {
        fail(404, 'Verwarnung nicht gefunden.');
    }
    guard_staff_target($admin, find_user((string) $w['user_id']));
    q('DELETE FROM user_warnings WHERE id = ?', [$w['id']]);
    admin_log($admin, 'user.warning_delete', $w['username'], $w['reason']);
    json_out(['ok' => true]);
}

function user_warnings(int $userId): array
{
    return array_map(fn ($w) => [
        'id' => (int) $w['id'], 'reason' => $w['reason'], 'created_at' => (int) $w['created_at'], 'admin' => $w['admin'],
    ], q('SELECT w.*, a.username AS admin FROM user_warnings w LEFT JOIN users a ON a.id = w.admin_id WHERE w.user_id = ? ORDER BY w.id DESC', [$userId])->fetchAll());
}

/* ================================================================== announcement banner */

const ANNOUNCEMENT_LEVELS = ['info', 'warning'];

function announcement_out(array $a): array
{
    return [
        'id' => (int) $a['id'],
        'text_de' => $a['text_de'],
        'text_en' => $a['text_en'],
        'link_url' => $a['link_url'],
        'level' => $a['level'],
        'starts_at' => (int) $a['starts_at'],
        'ends_at' => $a['ends_at'] !== null ? (int) $a['ends_at'] : null,
        'created_at' => (int) $a['created_at'],
        'author' => $a['author'] ?? null,
    ];
}

/** the banner for /api/me: newest announcement that is running now, in the visitor's language */
function active_announcement(): ?array
{
    $now = time();
    $a = row('SELECT * FROM announcements WHERE starts_at <= ? AND (ends_at IS NULL OR ends_at > ?) ORDER BY starts_at DESC, id DESC LIMIT 1', [$now, $now]);
    if ($a === null) {
        return null;
    }
    $text = lang() === 'en' && $a['text_en'] !== '' ? $a['text_en'] : $a['text_de'];
    return ['id' => (int) $a['id'], 'text' => $text, 'link_url' => $a['link_url'], 'level' => $a['level']];
}

function announcement_input(): array
{
    $b = body();
    $level = $b['level'] ?? 'info';
    if (!in_array($level, ANNOUNCEMENT_LEVELS, true)) {
        fail(422, 'Ungültige Art.');
    }
    $link = trim(str_in($b, 'link_url', 300, false, 'Link'));
    if ($link !== '' && !preg_match('#^(/[^/\\\\]|/$|https://)#', $link)) {
        fail(422, 'Der Link muss mit / (eigene Seite) oder https:// beginnen.');
    }
    $starts = $b['starts_at'] ?? null;
    $ends = $b['ends_at'] ?? null;
    if ($starts !== null && !is_int($starts) || $ends !== null && !is_int($ends)) {
        fail(422, 'Ungültiger Zeitraum.');
    }
    $starts ??= time();
    if ($ends !== null && $ends <= $starts) {
        fail(422, 'Das Ende muss nach dem Start liegen.');
    }
    return [
        'text_de' => str_in($b, 'text_de', 300, true, 'Text (Deutsch)'),
        'text_en' => str_in($b, 'text_en', 300, true, 'Text (Englisch)'),
        'link_url' => $link !== '' ? $link : null,
        'level' => $level,
        'starts_at' => $starts,
        'ends_at' => $ends,
    ];
}

function h_admin_announcements(): never
{
    require_perm('settings.manage');
    $rows = q('SELECT a.*, u.username AS author FROM announcements a LEFT JOIN users u ON u.id = a.created_by ORDER BY a.id DESC LIMIT 20')->fetchAll();
    json_out(['announcements' => array_map('announcement_out', $rows), 'now' => time()]);
}

function h_admin_announcement_create(): never
{
    $admin = require_perm('settings.manage');
    $a = announcement_input();
    q('INSERT INTO announcements (text_de, text_en, link_url, level, starts_at, ends_at, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$a['text_de'], $a['text_en'], $a['link_url'], $a['level'], $a['starts_at'], $a['ends_at'], $admin['id'], time()]);
    admin_log($admin, 'announcement.create', mb_substr($a['text_de'], 0, 80));
    json_out(['ok' => true], 201);
}

function h_admin_announcement_update(string $id): never
{
    $admin = require_perm('settings.manage');
    if (!row('SELECT 1 FROM announcements WHERE id = ?', [(int) $id])) {
        fail(404, 'Ankündigung nicht gefunden.');
    }
    $a = announcement_input();
    q('UPDATE announcements SET text_de = ?, text_en = ?, link_url = ?, level = ?, starts_at = ?, ends_at = ? WHERE id = ?',
        [$a['text_de'], $a['text_en'], $a['link_url'], $a['level'], $a['starts_at'], $a['ends_at'], (int) $id]);
    admin_log($admin, 'announcement.update', mb_substr($a['text_de'], 0, 80));
    json_out(['ok' => true]);
}

/** ends a running announcement now (it stays in the list) */
function h_admin_announcement_end(string $id): never
{
    $admin = require_perm('settings.manage');
    $a = row('SELECT * FROM announcements WHERE id = ?', [(int) $id]);
    if ($a === null) {
        fail(404, 'Ankündigung nicht gefunden.');
    }
    q('UPDATE announcements SET ends_at = ? WHERE id = ?', [time(), $a['id']]);
    admin_log($admin, 'announcement.end', mb_substr($a['text_de'], 0, 80));
    json_out(['ok' => true]);
}

function h_admin_announcement_delete(string $id): never
{
    $admin = require_perm('settings.manage');
    $a = row('SELECT * FROM announcements WHERE id = ?', [(int) $id]);
    if ($a === null) {
        fail(404, 'Ankündigung nicht gefunden.');
    }
    q('DELETE FROM announcements WHERE id = ?', [$a['id']]);
    admin_log($admin, 'announcement.delete', mb_substr($a['text_de'], 0, 80));
    json_out(['ok' => true]);
}

/* ================================================================== system status */

function stored_value(string $key): ?string
{
    $r = row('SELECT value FROM settings WHERE key = ?', [$key]);
    return $r['value'] ?? null;
}

/** @return list<array{at: string, message: string}> newest first */
function recent_errors(int $limit): array
{
    $file = APP_ROOT . '/data/errors.log';
    if (!is_file($file)) {
        return [];
    }
    $lines = array_slice(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -$limit);
    return array_reverse(array_map(function (string $l) {
        [$at, $msg] = array_pad(explode("\t", $l, 2), 2, '');
        return ['at' => $at, 'message' => $msg];
    }, $lines));
}

function h_admin_system(): never
{
    require_perm('settings.manage');
    $dataDir = APP_ROOT . '/data';
    $dbSize = 0;
    foreach (['community.sqlite', 'community.sqlite-wal'] as $f) {
        $dbSize += is_file("$dataDir/$f") ? (int) filesize("$dataDir/$f") : 0;
    }
    $backups = glob(APP_ROOT . '/deploy/community-*.sqlite') ?: [];
    rsort($backups);
    $collab = ['enabled' => collab_enabled(), 'ok' => false, 'ms' => null, 'rooms' => null, 'error' => null];
    if ($collab['enabled']) {
        $t0 = microtime(true);
        try {
            $rooms = collab_internal('GET', '/internal/rooms');
            $collab['ok'] = true;
            $collab['rooms'] = count($rooms['rooms'] ?? []);
        } catch (HttpError $e) {
            $collab['error'] = $e->getMessage();
        }
        $collab['ms'] = (int) round((microtime(true) - $t0) * 1000);
    }
    $free = @disk_free_space(APP_ROOT);
    $version = is_file(APP_ROOT . '/VERSION') ? trim((string) file_get_contents(APP_ROOT . '/VERSION')) : null;
    $num = fn (?string $v) => $v !== null && $v !== '' ? (int) $v : null;
    json_out([
        'version' => $version,
        'php' => PHP_VERSION,
        'sqlite' => (string) db()->query('SELECT sqlite_version()')->fetchColumn(),
        'schema' => (int) db()->query('PRAGMA user_version')->fetchColumn(),
        'db_bytes' => $dbSize,
        'disk_free_bytes' => $free !== false ? (int) $free : null,
        'backups' => array_map(fn ($f) => ['name' => basename($f), 'bytes' => (int) filesize($f), 'created_at' => (int) filemtime($f)], array_slice($backups, 0, 5)),
        'collab' => $collab,
        'mail' => [
            'smtp' => (config()['smtp_password'] ?? '') !== '',
            'last_ok' => $num(stored_value('mail_last_ok')),
            'last_fail' => $num(stored_value('mail_last_fail')),
            'last_error' => stored_value('mail_last_error'),
        ],
        'jobs' => ['digest_last_run' => $num(stored_value('digest_last_run'))],
        'counts' => [
            'sessions' => (int) q('SELECT COUNT(*) FROM sessions WHERE expires_at > ?', [time()])->fetchColumn(),
            'users' => (int) q('SELECT COUNT(*) FROM users')->fetchColumn(),
            'factories' => (int) q('SELECT COUNT(*) FROM factories')->fetchColumn(),
        ],
        'errors' => recent_errors(40),
    ]);
}

/** sends a test e-mail to the admin's own address */
function h_admin_system_test_mail(): never
{
    $admin = require_perm('settings.manage');
    rate_limit('test-mail:' . $admin['id'], 5, 3600);
    $ok = send_mail($admin['email'], 'Test-Mail / test e-mail', "Diese Test-Mail kommt aus dem Admin-Bereich von Satisfactory Architect (System).\n\nThis test e-mail was sent from the admin area of Satisfactory Architect (System).\n");
    json_out(['ok' => $ok]);
}

function h_admin_system_clear_errors(): never
{
    $admin = require_perm('settings.manage');
    foreach (['errors.log', 'errors.log.1'] as $f) {
        @unlink(APP_ROOT . '/data/' . $f);
    }
    admin_log($admin, 'system.clear_errors', 'errors.log');
    json_out(['ok' => true]);
}

/* ================================================================== views per day */

function today_number(): int
{
    return intdiv(time(), 86400);
}

/** counts a view or a copy for the creator's chart */
function count_daily(int $factoryId, string $kind): void
{
    $col = $kind === 'copies' ? 'copies' : 'views';
    q("INSERT INTO factory_daily (factory_id, day, $col) VALUES (?, ?, 1)
        ON CONFLICT(factory_id, day) DO UPDATE SET $col = $col + 1", [$factoryId, today_number()]);
}

function prune_daily_counts(): void
{
    q('DELETE FROM factory_daily WHERE day < ?', [today_number() - 400]);
}

/** weekly views and copies of the last 12 weeks (owner and co-authors) */
function h_factory_stats(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_edit($f, $u)) {
        fail(404, 'Factory nicht gefunden.');
    }
    $weeks = 12;
    $monday = strtotime('monday this week 00:00 UTC');
    $start = $monday - ($weeks - 1) * 604800;
    $views = array_fill(0, $weeks, 0);
    $copies = array_fill(0, $weeks, 0);
    $rows = q('SELECT day, views, copies FROM factory_daily WHERE factory_id = ? AND day >= ?', [$f['id'], intdiv($start, 86400)])->fetchAll();
    foreach ($rows as $r) {
        $i = intdiv((int) $r['day'] * 86400 - $start, 604800);
        if ($i >= 0 && $i < $weeks) {
            $views[$i] += (int) $r['views'];
            $copies[$i] += (int) $r['copies'];
        }
    }
    $first = q('SELECT MIN(day) FROM factory_daily WHERE factory_id = ?', [$f['id']])->fetchColumn();
    json_out([
        'week_starts' => array_map(fn ($i) => $start + $i * 604800, range(0, $weeks - 1)),
        'views' => $views,
        'copies' => $copies,
        'total_views' => (int) $f['views'],
        'total_copies' => (int) $f['copies'],
        'tracked_since' => $first !== null && $first !== false ? (int) $first * 86400 : null,
    ]);
}
