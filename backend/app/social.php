<?php
declare(strict_types=1);

/*
 * Community extras (schema v6): version history, comments, bookmarks ("Merkliste"), following + feed,
 * data export, and the admin view of the collaboration server's sessions.
 * Loaded by api.php; the routes are in dispatch() there.
 */

/* ================================================================== version history */

/**
 * Keeps the state that is about to be overwritten as a version: at most one every REVISION_MIN_INTERVAL seconds
 * (autosave would otherwise fill the history within minutes), always when $force (restoring an older version).
 */
function snapshot_revision(array $f, bool $force = false): void
{
    $last = row('SELECT data, created_at FROM factory_revisions WHERE factory_id = ? ORDER BY id DESC LIMIT 1', [$f['id']]);
    if ($last !== null && $last['data'] === $f['data']) {
        return;   // unchanged since the last version
    }
    if (!$force && $last !== null && time() - (int) $last['created_at'] < REVISION_MIN_INTERVAL) {
        return;
    }
    q('INSERT INTO factory_revisions (factory_id, data, data_size, page_count, building_count, saved_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$f['id'], $f['data'], $f['data_size'], $f['page_count'], $f['building_count'], $f['updated_at'], time()]);
    $keep = (int) setting('revisions_keep');
    q('DELETE FROM factory_revisions WHERE factory_id = ? AND id NOT IN (SELECT id FROM factory_revisions WHERE factory_id = ? ORDER BY id DESC LIMIT ?)',
        [$f['id'], $f['id'], $keep]);
}

function own_factory(string $pid): array
{
    $u = require_user();
    $f = find_factory($pid);
    if (!can_edit($f, $u)) {
        fail(403, 'Das ist nicht deine Factory.');
    }
    return $f;
}

function h_revisions(string $pid): never
{
    $f = own_factory($pid);
    $rows = q('SELECT r.id, r.data_size, r.page_count, r.building_count, r.saved_at, r.created_at,
            (SELECT c.note FROM factory_changes c WHERE c.factory_id = r.factory_id AND c.created_at = r.saved_at ORDER BY c.id DESC LIMIT 1) AS note
        FROM factory_revisions r WHERE r.factory_id = ? ORDER BY r.id DESC', [$f['id']])->fetchAll();
    json_out(['revisions' => array_map(fn ($r) => ['id' => (int) $r['id'], 'data_size' => (int) $r['data_size'], 'page_count' => (int) $r['page_count'],
        'building_count' => (int) $r['building_count'], 'saved_at' => (int) $r['saved_at'], 'created_at' => (int) $r['created_at'], 'note' => $r['note']], $rows),
        'keep' => (int) setting('revisions_keep')]);
}

function h_revision_data(string $pid, string $rid): never
{
    $f = own_factory($pid);
    $r = row('SELECT data FROM factory_revisions WHERE id = ? AND factory_id = ?', [(int) $rid, $f['id']]);
    if ($r === null) {
        fail(404, 'Version nicht gefunden.');
    }
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo gzdecode($r['data']);
    exit;
}

/* ================================================================== comments */

const MAX_COMMENT_CHARS = 2000;

/** comments exist only under public factories */
function commentable_factory(string $pid, ?array $u): array
{
    $f = find_factory($pid);
    if ($f['visibility'] !== 'public' || $f['removed_at'] !== null || $f['owner_banned'] !== null) {
        if (!can_view($f, $u)) {
            fail(404, 'Factory nicht gefunden.');
        }
        fail(403, 'Kommentare gibt es nur bei öffentlichen Factories.');
    }
    return $f;
}

function comment_out(array $c, ?array $viewer, array $f): array
{
    $mine = $viewer !== null && (int) $viewer['id'] === (int) $c['user_id'];
    $factoryOwner = $viewer !== null && (int) $viewer['id'] === (int) $f['user_id'];
    if ($c['removed_at'] !== null) {
        // a removed comment that still has replies: only a placeholder
        return ['id' => (int) $c['id'], 'parent_id' => null, 'removed' => true, 'author' => null, 'is_factory_owner' => false, 'body' => '',
            'created_at' => (int) $c['created_at'], 'edited_at' => null, 'can_edit' => false, 'can_delete' => false];
    }
    return [
        'id' => (int) $c['id'],
        'parent_id' => $c['parent_id'] !== null ? (int) $c['parent_id'] : null,
        'removed' => false,
        'author' => $c['username'],
        'is_factory_owner' => (int) $c['user_id'] === (int) $f['user_id'],
        'body' => $c['body'],
        'created_at' => (int) $c['created_at'],
        'edited_at' => $c['edited_at'] !== null ? (int) $c['edited_at'] : null,
        'can_edit' => $mine,
        'can_delete' => $mine || $factoryOwner || can($viewer, 'comments.manage'),
    ];
}

function refresh_comment_count(int $factoryId): void
{
    q('UPDATE factories SET comment_count = (SELECT COUNT(*) FROM comments WHERE factory_id = ? AND removed_at IS NULL) WHERE id = ?', [$factoryId, $factoryId]);
}

function h_comments(string $pid): never
{
    $u = current_user();
    $f = commentable_factory($pid, $u);
    $rows = q('SELECT c.*, u.username FROM comments c JOIN users u ON u.id = c.user_id
        WHERE c.factory_id = ? AND u.banned_at IS NULL AND (c.removed_at IS NULL
            OR EXISTS (SELECT 1 FROM comments r WHERE r.parent_id = c.id AND r.removed_at IS NULL))
        ORDER BY c.created_at ASC LIMIT 500', [$f['id']])->fetchAll();
    json_out(['comments' => array_map(fn ($c) => comment_out($c, $u, $f), $rows)]);
}

function comment_body(): string
{
    $body = trim(str_in(body(), 'body', MAX_COMMENT_CHARS, true, 'Kommentar'));
    if ($body === '') {
        fail(422, 'Bitte schreib einen Kommentar.');
    }
    return $body;
}

function h_comment_create(string $pid): never
{
    $u = require_user();
    $f = commentable_factory($pid, $u);
    if ($u['email_verified_at'] === null) {
        fail(403, 'Bitte bestätige zuerst deine E-Mail-Adresse, um zu kommentieren.', ['code' => 'email_unverified']);
    }
    $body = comment_body();
    comment_spam_check($u, $body);
    rate_limit('comment:' . $u['id'], 20, 3600);
    // replies: one level, always to a top-level comment of the same factory
    $parent = null;
    $parentId = body()['parent_id'] ?? null;
    if ($parentId !== null) {
        $parent = is_int($parentId) ? row('SELECT * FROM comments WHERE id = ? AND factory_id = ? AND removed_at IS NULL', [$parentId, $f['id']]) : null;
        if ($parent === null) {
            fail(404, 'Kommentar nicht gefunden.');
        }
        if ($parent['parent_id'] !== null) {
            $parent = row('SELECT * FROM comments WHERE id = ?', [$parent['parent_id']]) ?? $parent;
        }
    }
    q('INSERT INTO comments (factory_id, user_id, body, created_at, parent_id) VALUES (?, ?, ?, ?, ?)', [$f['id'], $u['id'], $body, time(), $parent['id'] ?? null]);
    $id = (int) db()->lastInsertId();
    refresh_comment_count((int) $f['id']);
    notify_comment($f, $u, $id, $body, $parent);
    $c = row('SELECT c.*, u.username FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?', [$id]);
    json_out(['comment' => comment_out($c, $u, $f)], 201);
}

function find_comment(string $id): array
{
    $c = row('SELECT c.*, u.username FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ? AND c.removed_at IS NULL', [(int) $id]);
    if ($c === null) {
        fail(404, 'Kommentar nicht gefunden.');
    }
    return $c;
}

function h_comment_update(string $id): never
{
    $u = require_user();
    $c = find_comment($id);
    if ((int) $c['user_id'] !== (int) $u['id']) {
        fail(403, 'Das ist nicht dein Kommentar.');
    }
    $body = comment_body();
    rate_limit('comment-edit:' . $u['id'], 60, 3600);
    q('UPDATE comments SET body = ?, edited_at = ? WHERE id = ?', [$body, time(), $c['id']]);
    $f = row('SELECT * FROM factories WHERE id = ?', [$c['factory_id']]);
    json_out(['comment' => comment_out(find_comment($id), $u, $f)]);
}

/** the author, the factory's owner, and staff with comments.manage (logged) */
function h_comment_delete(string $id): never
{
    $u = require_user();
    $c = find_comment($id);
    $f = row('SELECT f.*, u.username FROM factories f JOIN users u ON u.id = f.user_id WHERE f.id = ?', [$c['factory_id']]);
    $isAuthor = (int) $c['user_id'] === (int) $u['id'];
    $isOwner = (int) $f['user_id'] === (int) $u['id'];
    if (!$isAuthor && !$isOwner && !can($u, 'comments.manage')) {
        fail(403, 'Dafür fehlt dir die Berechtigung.');
    }
    q('UPDATE comments SET removed_at = ?, removed_by = ? WHERE id = ?', [time(), $u['id'], $c['id']]);
    q('UPDATE reports SET resolved_at = ?, resolved_by = ? WHERE comment_id = ? AND resolved_at IS NULL', [time(), $u['id'], $c['id']]);
    refresh_comment_count((int) $c['factory_id']);
    if (!$isAuthor && !$isOwner) {
        admin_log($u, 'comment.remove', $f['public_id'] . ' „' . $f['title'] . '“', $c['username'] . ': ' . mb_substr($c['body'], 0, 200));
    }
    json_out(['ok' => true]);
}

function h_comment_report(string $id): never
{
    $u = require_user();
    $c = find_comment($id);
    $reason = str_in(body(), 'reason', 1000, true, 'Grund');
    rate_limit('report:' . $u['id'], 10, 3600);
    if (row('SELECT 1 FROM reports WHERE comment_id = ? AND reporter_id = ? AND resolved_at IS NULL', [$c['id'], $u['id']])) {
        fail(409, 'Du hast diesen Kommentar bereits gemeldet.');
    }
    q('INSERT INTO reports (factory_id, comment_id, reporter_id, reason, created_at, category) VALUES (?, ?, ?, ?, ?, ?)', [$c['factory_id'], $c['id'], $u['id'], $reason, time(), report_category()]);
    json_out(['ok' => true]);
}

/* ================================================================== bookmarks ("Merkliste") */

function bookmarkable_factory(string $pid, array $u): array
{
    $f = find_factory($pid);
    if (!can_view($f, $u) || $f['visibility'] === 'private' || $f['removed_at'] !== null) {
        fail(404, 'Factory nicht gefunden.');
    }
    return $f;
}

function refresh_bookmark_count(int $factoryId): void
{
    q('UPDATE factories SET bookmark_count = (SELECT COUNT(*) FROM bookmarks WHERE factory_id = ?) WHERE id = ?', [$factoryId, $factoryId]);
}

function h_bookmark_set(string $pid): never
{
    $u = require_user();
    $f = bookmarkable_factory($pid, $u);
    rate_limit('bookmark:' . $u['id'], 120, 3600);
    q('INSERT OR IGNORE INTO bookmarks (user_id, factory_id, created_at) VALUES (?, ?, ?)', [$u['id'], $f['id'], time()]);
    refresh_bookmark_count((int) $f['id']);
    json_out(['bookmarked' => true]);
}

function h_bookmark_delete(string $pid): never
{
    $u = require_user();
    $f = find_factory($pid);
    q('DELETE FROM bookmarks WHERE user_id = ? AND factory_id = ?', [$u['id'], $f['id']]);
    refresh_bookmark_count((int) $f['id']);
    json_out(['bookmarked' => false]);
}

/** own bookmarks; factories that became private, were removed or whose owner is banned are left out */
function h_my_bookmarks(): never
{
    $u = require_user();
    $rows = q('SELECT ' . LIST_COLUMNS . " FROM bookmarks b JOIN factories f ON f.id = b.factory_id JOIN users u ON u.id = f.user_id
        WHERE b.user_id = ? AND f.visibility != 'private' AND f.removed_at IS NULL AND u.banned_at IS NULL ORDER BY b.created_at DESC", [$u['id']])->fetchAll();
    json_out(['factories' => array_map(fn ($f) => factory_meta($f, $u), $rows)]);
}

/* ================================================================== following + feed */

function find_profile_user(string $username): array
{
    $t = row('SELECT * FROM users WHERE username = ? AND banned_at IS NULL', [$username]);
    if ($t === null) {
        fail(404, 'Profil nicht gefunden.');
    }
    return $t;
}

function h_follow(string $username): never
{
    $u = require_user();
    $t = find_profile_user($username);
    if ((int) $t['id'] === (int) $u['id']) {
        fail(422, 'Du kannst dir nicht selbst folgen.');
    }
    rate_limit('follow:' . $u['id'], 60, 3600);
    if (q('INSERT OR IGNORE INTO follows (follower_id, followee_id, created_at) VALUES (?, ?, ?)', [$u['id'], $t['id'], time()])->rowCount() > 0) {
        notify((int) $t['id'], 'follow', (int) $u['id'], null);
    }
    json_out(follow_info($t, $u));
}

function h_unfollow(string $username): never
{
    $u = require_user();
    $t = find_profile_user($username);
    q('DELETE FROM follows WHERE follower_id = ? AND followee_id = ?', [$u['id'], $t['id']]);
    json_out(follow_info($t, $u));
}

function follow_info(array $t, ?array $viewer): array
{
    return [
        'followers' => (int) q('SELECT COUNT(*) FROM follows f JOIN users u ON u.id = f.follower_id WHERE f.followee_id = ? AND u.banned_at IS NULL', [$t['id']])->fetchColumn(),
        'following_count' => (int) q('SELECT COUNT(*) FROM follows WHERE follower_id = ?', [$t['id']])->fetchColumn(),
        'followed' => $viewer !== null && row('SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = ?', [$viewer['id'], $t['id']]) !== null,
    ];
}

function h_my_following(): never
{
    $u = require_user();
    $rows = q("SELECT u.username, f.created_at,
            (SELECT COUNT(*) FROM factories x WHERE x.user_id = u.id AND x.visibility = 'public' AND x.removed_at IS NULL) AS public_factories
        FROM follows f JOIN users u ON u.id = f.followee_id WHERE f.follower_id = ? AND u.banned_at IS NULL ORDER BY u.username", [$u['id']])->fetchAll();
    json_out(['users' => array_map(fn ($r) => ['username' => $r['username'], 'since' => (int) $r['created_at'], 'public_factories' => (int) $r['public_factories']], $rows)]);
}

const FEED_WHERE = "f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL
    AND f.user_id IN (SELECT followee_id FROM follows WHERE follower_id = ?)";

/** number of factories shared by followed users since the feed was last opened (badge in the menu) */
function feed_unread(array $u): int
{
    return (int) q('SELECT COUNT(*) FROM factories f JOIN users u ON u.id = f.user_id WHERE ' . FEED_WHERE . ' AND f.shared_at > ?',
        [$u['id'], (int) ($u['feed_seen_at'] ?? 0)])->fetchColumn();
}

function h_feed(): never
{
    $u = require_user();
    $perPage = 24;
    $page = page_param();
    $seenBefore = (int) ($u['feed_seen_at'] ?? 0);
    $total = (int) q('SELECT COUNT(*) FROM factories f JOIN users u ON u.id = f.user_id WHERE ' . FEED_WHERE, [$u['id']])->fetchColumn();
    $rows = q('SELECT ' . LIST_COLUMNS . ' FROM factories f JOIN users u ON u.id = f.user_id WHERE ' . FEED_WHERE
        . " ORDER BY f.shared_at DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), [$u['id']])->fetchAll();
    if ($page === 1) {
        q('UPDATE users SET feed_seen_at = ? WHERE id = ?', [time(), $u['id']]);
    }
    json_out([
        'factories' => array_map(fn ($f) => factory_meta($f, $u) + ['is_new' => (int) $f['shared_at'] > $seenBefore], $rows),
        'total' => $total,
        'page' => $page,
        'pages' => max(1, (int) ceil($total / $perPage)),
        'following' => (int) q('SELECT COUNT(*) FROM follows WHERE follower_id = ?', [$u['id']])->fetchColumn(),
    ]);
}

/* ================================================================== data export (GDPR art. 15/20) */

function safe_filename(string $s): string
{
    $s = preg_replace('/[^A-Za-z0-9 _\-.]+/', '_', $s) ?? 'factory';
    return trim(mb_substr($s, 0, 60)) ?: 'factory';
}

/** Everything stored about the account: ZIP with account.json + one editor file per factory (JSON when ZipArchive is missing). */
function h_account_export(): never
{
    $u = require_user();
    rate_limit('export:' . $u['id'], 5, 3600);
    $factories = q('SELECT * FROM factories WHERE user_id = ? ORDER BY created_at', [$u['id']])->fetchAll();
    $account = [
        'exported_at' => gmdate('c'),
        'site' => config()['site_url'],
        'account' => [
            'username' => $u['username'],
            'email' => $u['email'],
            'email_verified' => $u['email_verified_at'] !== null,
            'created_at' => gmdate('c', (int) $u['created_at']),
            'last_login_at' => $u['last_login_at'] !== null ? gmdate('c', (int) $u['last_login_at']) : null,
            'bio' => $u['bio'],
            'autosave_seconds' => (int) $u['autosave_seconds'],
            'role' => user_self($u)['role'],
        ],
        'factories' => array_map(fn ($f) => [
            'id' => $f['public_id'], 'title' => $f['title'], 'description' => $f['description'], 'visibility' => $f['visibility'],
            'map' => $f['map'], 'map_custom' => $f['map_custom'], 'game_version' => $f['game_version'],
            'tags' => json_decode($f['tags_json'], true) ?: [], 'mods' => json_decode($f['mods_json'], true) ?: [],
            'created_at' => gmdate('c', (int) $f['created_at']), 'updated_at' => gmdate('c', (int) $f['updated_at']),
            'views' => (int) $f['views'], 'copies' => (int) $f['copies'],
            'removed_reason' => $f['removed_reason'],
        ], $factories),
        'ratings_given' => q('SELECT f.public_id AS factory, f.title, r.stars, r.updated_at FROM ratings r JOIN factories f ON f.id = r.factory_id WHERE r.user_id = ?', [$u['id']])->fetchAll(),
        'comments' => q('SELECT f.public_id AS factory, f.title, c.body, c.created_at, c.edited_at, c.removed_at FROM comments c JOIN factories f ON f.id = c.factory_id WHERE c.user_id = ?', [$u['id']])->fetchAll(),
        'bookmarks' => q('SELECT f.public_id AS factory, f.title, b.created_at FROM bookmarks b JOIN factories f ON f.id = b.factory_id WHERE b.user_id = ?', [$u['id']])->fetchAll(),
        'following' => q('SELECT u.username, f.created_at FROM follows f JOIN users u ON u.id = f.followee_id WHERE f.follower_id = ?', [$u['id']])->fetchAll(),
        'followers' => q('SELECT u.username, f.created_at FROM follows f JOIN users u ON u.id = f.follower_id WHERE f.followee_id = ?', [$u['id']])->fetchAll(),
        'reports_sent' => q('SELECT f.public_id AS factory, r.reason, r.created_at FROM reports r JOIN factories f ON f.id = r.factory_id WHERE r.reporter_id = ?', [$u['id']])->fetchAll(),
    ];
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
    $name = 'satisfactory-architect-' . $u['username'] . '-' . gmdate('Y-m-d');
    header('Cache-Control: no-store');
    if (class_exists('ZipArchive')) {
        $dir = APP_ROOT . '/data/tmp';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $tmp = $dir . '/export-' . bin2hex(random_bytes(8)) . '.zip';
        register_shutdown_function(fn () => @unlink($tmp));
        ignore_user_abort(true);
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE);
        $zip->addFromString('account.json', json_encode($account, $flags));
        $zip->addFromString('LIESMICH.txt', t("Deine Daten von {site}.\n\naccount.json: Konto, Bewertungen, Kommentare, Merkliste, Folgen.\nfactories/: jede Factory als Datei, die du im Editor über „Öffnen“ laden kannst.\n", ['site' => config()['site_url']]));
        foreach ($factories as $f) {
            $zip->addFromString('factories/' . safe_filename($f['title']) . '-' . $f['public_id'] . '.json', (string) gzdecode($f['data']));
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '.zip"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }
    foreach ($factories as $i => $f) {
        $account['factories'][$i]['data'] = json_decode((string) gzdecode($f['data']), true);
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.json"');
    echo json_encode($account, $flags);
    exit;
}

/* ================================================================== shared sessions (collaboration server) */

/**
 * Calls the collaboration server's internal API (satisfactory-architect-collab, src/main.ts):
 * header X-Internal-Auth = HMAC-SHA256("internal-api", collab_secret).
 */
function collab_internal(string $method, string $path, ?array $body = null): array
{
    if (!collab_enabled()) {
        fail(503, 'Die Zusammenarbeit ist auf diesem Server nicht eingerichtet.');
    }
    $base = rtrim((string) (config()['collab_internal_url'] ?? 'http://127.0.0.1:38471'), '/');
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['X-Internal-Auth: ' . hash_hmac('sha256', 'internal-api', (string) config()['collab_secret']), 'Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 3,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if ($status === 404) {
        fail(404, 'Sitzung nicht gefunden.');
    }
    if ($status !== 200 || !is_array($data)) {
        fail(502, 'Der Server für gemeinsame Sitzungen ist gerade nicht erreichbar.');
    }
    return $data;
}

function h_admin_sessions(): never
{
    require_perm('sessions.manage');
    $data = collab_internal('GET', '/internal/rooms');
    json_out(['rooms' => $data['rooms'] ?? [], 'limits' => [
        'max_clients' => setting('collab_max_clients'),
        'max_rooms' => setting('collab_max_rooms'),
    ]]);
}

function h_admin_session_close(string $roomId): never
{
    $admin = require_perm('sessions.manage');
    $data = collab_internal('POST', '/internal/rooms/' . rawurlencode($roomId) . '/close');
    admin_log($admin, 'session.close', 'Sitzung von ' . ($data['owner'] ?? '?'), (int) ($data['disconnected'] ?? 0) . ' Teilnehmer getrennt');
    json_out(['ok' => true]);
}
