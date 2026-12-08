<?php
declare(strict_types=1);

/*
 * Community extras (schema v7): notifications + weekly e-mail digest, resource/power stats, collections,
 * featured/trending factories, profile statistics + badges, direct invitations to shared sessions.
 * Loaded by api.php; the routes are in dispatch() there.
 */

/* ================================================================== notifications */

const NOTIFICATION_TYPES = ['comment', 'reply', 'mention', 'rating', 'follow', 'derivative', 'invite', 'featured', 'challenge', 'coauthor', 'update', 'warning'];
const MAX_NOTIFICATIONS_PER_USER = 200;

/**
 * Adds a notification (never to yourself). A repeated rating by the same person replaces the unread one,
 * so changing stars does not pile up messages.
 */
function notify(int $userId, string $type, ?int $actorId, ?int $factoryId, array $data = []): void
{
    if ($actorId !== null && $actorId === $userId) {
        return;
    }
    // the user switched this kind off ("Benachrichtigungen" in the settings)
    if ((notify_prefs($userId)[$type]['bell'] ?? true) === false) {
        return;
    }
    if ($type === 'rating' || $type === 'follow') {
        q('DELETE FROM notifications WHERE user_id = ? AND type = ? AND actor_id IS ? AND factory_id IS ? AND read_at IS NULL',
            [$userId, $type, $actorId, $factoryId]);
    }
    q('INSERT INTO notifications (user_id, type, actor_id, factory_id, data_json, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$userId, $type, $actorId, $factoryId, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), time()]);
    q('DELETE FROM notifications WHERE user_id = ? AND id NOT IN (SELECT id FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ?)',
        [$userId, $userId, MAX_NOTIFICATIONS_PER_USER]);
    push_for_notification($userId, $type);
}

function notifications_unread(array $u): int
{
    return (int) q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']])->fetchColumn();
}

function notification_rows(int $userId, int $limit, int $since = 0): array
{
    return q('SELECT n.*, a.username AS actor, f.public_id AS factory_pid, f.title AS factory_title
        FROM notifications n LEFT JOIN users a ON a.id = n.actor_id LEFT JOIN factories f ON f.id = n.factory_id
        WHERE n.user_id = ? AND n.created_at > ? ORDER BY n.id DESC LIMIT ' . $limit, [$userId, $since])->fetchAll();
}

function notification_out(array $n): array
{
    return [
        'id' => (int) $n['id'],
        'type' => $n['type'],
        'actor' => $n['actor'],
        'factory' => $n['factory_pid'] !== null ? ['id' => $n['factory_pid'], 'title' => $n['factory_title']] : null,
        'data' => json_decode($n['data_json'], true) ?: (object) [],
        'created_at' => (int) $n['created_at'],
        'read' => $n['read_at'] !== null,
    ];
}

function h_notifications(): never
{
    $u = require_user();
    json_out(['notifications' => array_map('notification_out', notification_rows((int) $u['id'], 60)), 'unread' => notifications_unread($u)]);
}

/** body {ids: [..]} marks those, without ids everything */
function h_notifications_read(): never
{
    $u = require_user();
    $ids = body()['ids'] ?? null;
    if (is_array($ids) && $ids) {
        $ids = array_values(array_filter($ids, 'is_int'));
        if ($ids) {
            q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                array_merge([time(), $u['id']], $ids));
        }
    } else {
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [time(), $u['id']]);
    }
    json_out(['unread' => notifications_unread($u)]);
}

/** one line of text per notification (e-mail digest) */
function notification_text(array $n, string $lang): string
{
    $actor = $n['actor'] ?? '?';
    $title = $n['factory_title'] ?? '';
    $data = json_decode($n['data_json'], true) ?: [];
    $en = $lang === 'en';
    return match ($n['type']) {
        'comment' => $en ? "$actor commented on \"$title\"" : "$actor hat „{$title}“ kommentiert",
        'rating' => $en ? "$actor rated \"$title\" with " . (int) ($data['stars'] ?? 0) . ' stars' : "$actor hat „{$title}“ mit " . (int) ($data['stars'] ?? 0) . ' Sternen bewertet',
        'follow' => $en ? "$actor follows you now" : "$actor folgt dir jetzt",
        'derivative' => $en ? "$actor shared \"$title\", based on your factory" : "$actor hat „{$title}“ geteilt – basiert auf deiner Factory",
        'invite' => $en ? "$actor invited you to a shared session" : "$actor hat dich zu einer gemeinsamen Sitzung eingeladen",
        'featured' => $en ? "\"$title\" is now recommended by the team" : "„{$title}“ wird jetzt vom Team empfohlen",
        'coauthor' => $en ? "$actor made you a co-author of \"$title\"" : "$actor hat dich zum Co-Autor von „{$title}“ gemacht",
        'update' => ($en ? "$actor updated \"$title\"" : "$actor hat „{$title}“ aktualisiert") . (!empty($data['note']) ? ': ' . $data['note'] : ''),
        'reply' => $en ? "$actor replied to your comment on \"$title\"" : "$actor hat auf deinen Kommentar zu „{$title}“ geantwortet",
        'mention' => $en ? "$actor mentioned you on \"$title\"" : "$actor hat dich bei „{$title}“ erwähnt",
        'warning' => ($en ? 'Warning from the team: ' : 'Verwarnung vom Team: ') . ($data['reason'] ?? ''),
        'challenge' => (fn ($data) => !empty($data['won'])
            ? ($en ? "Your factory \"$title\" won the challenge \"" . ($data['challenge'] ?? '') . '"' : "Deine Factory „{$title}“ hat die Challenge „" . ($data['challenge'] ?? '') . '“ gewonnen')
            : ($en ? 'The challenge "' . ($data['challenge'] ?? '') . "\" was decided: \"$title\" won" : 'Die Challenge „' . ($data['challenge'] ?? '') . "“ ist entschieden: „{$title}“ hat gewonnen"))(
                $en && !empty($data['challenge_en']) ? ['challenge' => $data['challenge_en']] + $data : $data),
        default => $n['type'],
    };
}

/**
 * Weekly e-mail digest (opt-in under "Meine Factories → Einstellungen"). There is no cron on this server: page loads
 * trigger a run at most once an hour, after the response was sent (fastcgi_finish_request), for up to 10 users each.
 */
function maybe_send_digests(): void
{
    $last = (int) (settings_stored()['digest_last_run'] ?? 0);
    if (time() - $last < 3600) {
        return;
    }
    q("INSERT INTO settings (key, value, updated_at) VALUES ('digest_last_run', ?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at",
        [(string) time(), time()]);
    register_shutdown_function(function (): void {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            purge_old_trash();
            prune_daily_counts();
            q('DELETE FROM steam_pending WHERE expires_at < ?', [time()]);   // unfinished Steam registrations (with the Steam name)
            prune_orphan_screens();
        } catch (Throwable $e) {
            app_error('trash purge failed: ' . $e->getMessage());
        }
        $week = time() - 7 * 86400;
        $users = q('SELECT * FROM users u WHERE digest_weekly = 1 AND email_verified_at IS NOT NULL AND banned_at IS NULL AND digest_sent_at < ?
            AND EXISTS (SELECT 1 FROM notifications n WHERE n.user_id = u.id AND n.read_at IS NULL AND n.created_at > u.digest_sent_at) LIMIT 10', [$week])->fetchAll();
        foreach ($users as $u) {
            try {
                send_digest($u);
            } catch (Throwable $e) {
                app_error('digest for #' . $u['id'] . ' failed: ' . $e->getMessage());
            }
        }
    });
}

function send_digest(array $u): void
{
    $prefs = json_decode($u['notify_prefs_json'] ?? '{}', true) ?: [];
    $rows = array_filter(notification_rows((int) $u['id'], 50, (int) $u['digest_sent_at']),
        fn ($n) => $n['read_at'] === null && ($prefs[$n['type']]['mail'] ?? true) !== false);
    q('UPDATE users SET digest_sent_at = ? WHERE id = ?', [time(), $u['id']]);
    if (!$rows) {
        return;
    }
    $en = ($u['lang'] ?? 'de') === 'en';
    $site = rtrim((string) config()['site_url'], '/');
    $lines = implode("\n", array_map(fn ($n) => '- ' . notification_text($n, $en ? 'en' : 'de'), array_slice($rows, 0, 15)));
    $more = count($rows) > 15 ? ($en ? "\n… and " . (count($rows) - 15) . ' more' : "\n… und " . (count($rows) - 15) . ' weitere') : '';
    if ($en) {
        send_mail($u['email'], 'Your week on Satisfactory Architect', "Hello {$u['username']},\n\nwhat happened since your last summary:\n\n$lines$more\n\nAll notifications: $site/benachrichtigungen\n\nYou get this e-mail because you turned on the weekly summary. Turn it off under My factories → Settings: $site/konto?tab=settings\n");
    } else {
        send_mail($u['email'], 'Deine Woche bei Satisfactory Architect', "Hallo {$u['username']},\n\nseit deiner letzten Zusammenfassung ist passiert:\n\n$lines$more\n\nAlle Benachrichtigungen: $site/benachrichtigungen\n\nDu bekommst diese E-Mail, weil du die wöchentliche Zusammenfassung eingeschaltet hast. Abschalten unter Meine Factories → Einstellungen: $site/konto?tab=settings\n");
    }
}

/* ================================================================== resource and power stats (computed in the browser) */

/** {v, power_use, power_prod, resources: [{c, n, i, r}]} – r = items per minute */
function validate_stats(mixed $stats): array
{
    if (!is_array($stats)) {
        fail(422, 'Die Bilanz ist ungültig.');
    }
    $num = fn ($v) => (is_int($v) || is_float($v)) && is_finite((float) $v) && $v >= 0 && $v < 1e9;
    $use = $stats['power_use'] ?? 0;
    $prod = $stats['power_prod'] ?? 0;
    $resources = $stats['resources'] ?? [];
    if (!$num($use) || !$num($prod) || !is_array($resources) || count($resources) > 40) {
        fail(422, 'Die Bilanz ist ungültig.');
    }
    $out = [];
    foreach ($resources as $r) {
        $c = is_array($r) ? ($r['c'] ?? '') : '';
        $n = is_array($r) ? ($r['n'] ?? '') : '';
        $i = is_array($r) ? ($r['i'] ?? '') : '';
        $rate = is_array($r) ? ($r['r'] ?? null) : null;
        if (!is_string($c) || !preg_match('/^[A-Za-z0-9_]{1,80}$/', $c) || !is_string($n) || mb_strlen($n) > 80 || !$num($rate)
            || !is_string($i) || ($i !== '' && !preg_match('#^/img/FactoryGame/[A-Za-z0-9_]+\.webp$#', $i))) {
            fail(422, 'Die Bilanz ist ungültig.');
        }
        $out[$c] = ['c' => $c, 'n' => $n, 'i' => $i, 'r' => round((float) $rate, 2)];
    }
    $alts = array_key_exists('alts', $stats) ? validate_recipe_list($stats['alts']) : null;
    $result = ['v' => $alts !== null ? 2 : 1, 'power_use' => round((float) $use, 1), 'power_prod' => round((float) $prod, 1), 'resources' => array_values($out)];
    if ($alts !== null) {
        $result['alts'] = $alts;
    }
    return $result;
}

function store_stats(int $factoryId, array $stats): void
{
    q('UPDATE factories SET stats_json = ?, power_use = ? WHERE id = ?', [json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $stats['power_use'], $factoryId]);
    q('DELETE FROM factory_resources WHERE factory_id = ?', [$factoryId]);
    foreach ($stats['resources'] as $r) {
        q('INSERT INTO factory_resources (factory_id, item_class, name, icon, rate) VALUES (?, ?, ?, ?, ?)', [$factoryId, $r['c'], $r['n'], $r['i'], $r['r']]);
    }
    if (isset($stats['alts'])) {
        sync_alt_recipes($factoryId, $stats['alts']);
    }
}

function h_shared_resources(): never
{
    $rows = q("SELECT fr.item_class AS c, MAX(fr.name) AS n, MAX(fr.icon) AS i, COUNT(*) AS count
        FROM factory_resources fr JOIN factories f ON f.id = fr.factory_id JOIN users u ON u.id = f.user_id
        WHERE f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL
        GROUP BY fr.item_class ORDER BY count DESC, n LIMIT 60")->fetchAll();
    json_out(['resources' => array_map(fn ($r) => ['c' => $r['c'], 'n' => $r['n'], 'i' => $r['i'], 'count' => (int) $r['count']], $rows)]);
}

/* ================================================================== featured + trending */

const PUBLIC_FACTORY_WHERE = "f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL";

function h_highlights(): never
{
    $viewer = current_user();
    $featured = q('SELECT ' . LIST_COLUMNS . ' FROM factories f JOIN users u ON u.id = f.user_id
        WHERE ' . PUBLIC_FACTORY_WHERE . ' AND f.featured_at IS NOT NULL ORDER BY f.featured_at DESC LIMIT 7')->fetchAll();
    // activity of the last 7 days: ratings, comments and bookmarks (new shares get a small bonus)
    $week = time() - 7 * 86400;
    $trending = q('SELECT ' . LIST_COLUMNS . ',
            (3 * (SELECT COUNT(*) FROM ratings r WHERE r.factory_id = f.id AND r.updated_at > :w)
             + 2 * (SELECT COUNT(*) FROM comments c WHERE c.factory_id = f.id AND c.created_at > :w AND c.removed_at IS NULL)
             + 2 * (SELECT COUNT(*) FROM bookmarks b WHERE b.factory_id = f.id AND b.created_at > :w)
             + (CASE WHEN f.shared_at > :w THEN 2 ELSE 0 END)) AS score
        FROM factories f JOIN users u ON u.id = f.user_id WHERE ' . PUBLIC_FACTORY_WHERE . '
        ORDER BY score DESC, f.shared_at DESC LIMIT 6', ['w' => $week])->fetchAll();
    $trending = array_values(array_filter($trending, fn ($f) => (int) $f['score'] > 0));
    json_out([
        'featured' => array_map(fn ($f) => factory_meta($f, $viewer), $featured),
        'trending' => array_map(fn ($f) => factory_meta($f, $viewer), $trending),
        'challenge' => current_challenge($viewer),
    ]);
}

function h_admin_feature(string $pid): never
{
    $admin = require_perm('factories.feature');
    $f = find_factory($pid);
    if ($f['visibility'] !== 'public' || $f['removed_at'] !== null) {
        fail(422, 'Nur öffentliche Factories können empfohlen werden.');
    }
    $note = str_in(body(), 'note', 300, false, 'Begründung');
    q('UPDATE factories SET featured_at = ?, featured_by = ?, featured_note = ? WHERE id = ?', [time(), $admin['id'], $note, $f['id']]);
    admin_log($admin, 'factory.feature', $pid . ' „' . $f['title'] . '“ von ' . $f['username'], $note);
    notify((int) $f['user_id'], 'featured', null, (int) $f['id'], ['note' => $note]);
    json_out(['factory' => factory_meta(find_factory($pid), $admin)]);
}

function h_admin_unfeature(string $pid): never
{
    $admin = require_perm('factories.feature');
    $f = find_factory($pid);
    q('UPDATE factories SET featured_at = NULL, featured_by = NULL, featured_note = ? WHERE id = ?', ['', $f['id']]);
    admin_log($admin, 'factory.unfeature', $pid . ' „' . $f['title'] . '“ von ' . $f['username']);
    json_out(['factory' => factory_meta(find_factory($pid), $admin)]);
}

/* ================================================================== profile statistics + badges */

function profile_stats(array $u): array
{
    $id = (int) $u['id'];
    $agg = row("SELECT COUNT(*) AS shared, COALESCE(SUM(views), 0) AS views, COALESCE(SUM(copies), 0) AS copies,
            COALESCE(SUM(rating_count), 0) AS ratings, COALESCE(SUM(rating_sum), 0) AS rating_sum,
            COALESCE(SUM(CASE WHEN featured_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS featured
        FROM factories WHERE user_id = ? AND visibility = 'public' AND removed_at IS NULL", [$id]);
    $comments = (int) q('SELECT COUNT(*) FROM comments WHERE user_id = ? AND removed_at IS NULL', [$id])->fetchColumn();
    $remixed = (int) q("SELECT COUNT(*) FROM factories d JOIN factories o ON o.id = d.based_on_id
        WHERE o.user_id = ? AND d.user_id != ? AND d.visibility = 'public' AND d.removed_at IS NULL", [$id, $id])->fetchColumn();
    $ratings = (int) $agg['ratings'];
    $avg = $ratings > 0 ? round((int) $agg['rating_sum'] / $ratings, 2) : null;
    $stats = [
        'shared' => (int) $agg['shared'],
        'views' => (int) $agg['views'],
        'copies' => (int) $agg['copies'],
        'ratings_received' => $ratings,
        'rating_avg' => $avg,
        'featured' => (int) $agg['featured'],
        'comments' => $comments,
        'remixed' => $remixed,
    ];
    $badges = [];
    $rules = [
        'first_share' => $stats['shared'] >= 1,
        'five_shares' => $stats['shared'] >= 5,
        'copied_10' => $stats['copies'] >= 10,
        'copied_100' => $stats['copies'] >= 100,
        'well_rated' => $ratings >= 5 && $avg !== null && $avg >= 4.5,
        'featured' => $stats['featured'] >= 1,
        'remixed' => $remixed >= 1,
        'commenter' => $comments >= 10,
        'veteran' => time() - (int) $u['created_at'] >= 365 * 86400,
    ];
    foreach ($rules as $key => $ok) {
        if ($ok) {
            $badges[] = $key;
        }
    }
    return ['stats' => $stats, 'badges' => $badges];
}

/* ================================================================== collections */

const MAX_COLLECTIONS_PER_USER = 50;
const MAX_COLLECTION_ITEMS = 100;

function find_collection(string $pid): array
{
    $c = row('SELECT c.*, u.username, u.banned_at AS owner_banned FROM collections c JOIN users u ON u.id = c.user_id WHERE c.public_id = ?', [$pid]);
    if ($c === null) {
        fail(404, 'Sammlung nicht gefunden.');
    }
    return $c;
}

function can_view_collection(array $c, ?array $u): bool
{
    if ($u !== null && (int) $u['id'] === (int) $c['user_id']) {
        return true;
    }
    return $c['visibility'] !== 'private' && $c['owner_banned'] === null;
}

function own_collection(string $pid): array
{
    $u = require_user();
    $c = find_collection($pid);
    if ((int) $c['user_id'] !== (int) $u['id']) {
        fail(403, 'Das ist nicht deine Sammlung.');
    }
    return $c;
}

function collection_out(array $c, ?array $viewer): array
{
    $count = (int) q('SELECT COUNT(*) FROM collection_items WHERE collection_id = ?', [$c['id']])->fetchColumn();
    $cover = row("SELECT f.public_id, f.thumb_version FROM collection_items ci JOIN factories f ON f.id = ci.factory_id
        WHERE ci.collection_id = ? AND f.thumb_version IS NOT NULL AND f.removed_at IS NULL
            AND (f.visibility = 'public' OR (f.visibility = 'link' AND f.user_id = ?))
        ORDER BY ci.position, ci.added_at LIMIT 1", [$c['id'], $c['user_id']]);
    return [
        'id' => $c['public_id'],
        'title' => $c['title'],
        'description' => $c['description'],
        'visibility' => $c['visibility'],
        'author' => $c['username'] ?? null,
        'is_owner' => $viewer !== null && (int) $viewer['id'] === (int) $c['user_id'],
        'count' => $count,
        'cover_url' => $cover ? '/api/factories/' . $cover['public_id'] . '/thumb?v=' . $cover['thumb_version'] : null,
        'created_at' => (int) $c['created_at'],
        'updated_at' => (int) $c['updated_at'],
    ];
}

function collection_input(array $b, bool $partial): array
{
    $out = [];
    if (!$partial || array_key_exists('title', $b)) {
        $out['title'] = str_in($b, 'title', 100, true, 'Titel');
    }
    if (!$partial || array_key_exists('description', $b)) {
        $out['description'] = str_in($b, 'description', 2000, false, 'Beschreibung');
    }
    if (array_key_exists('visibility', $b)) {
        if (!is_string($b['visibility']) || !in_array($b['visibility'], VISIBILITIES, true)) {
            fail(422, 'Ungültige Sichtbarkeit.');
        }
        $out['visibility'] = $b['visibility'];
    }
    return $out;
}

/** own collections; ?factory=<id> adds whether that factory is in each of them */
function h_my_collections(): never
{
    $u = require_user();
    $rows = q('SELECT c.*, u.username, u.banned_at AS owner_banned FROM collections c JOIN users u ON u.id = c.user_id WHERE c.user_id = ? ORDER BY c.updated_at DESC', [$u['id']])->fetchAll();
    $fpid = (string) ($_GET['factory'] ?? '');
    $fid = $fpid !== '' ? (int) (row('SELECT id FROM factories WHERE public_id = ?', [$fpid])['id'] ?? 0) : 0;
    json_out(['collections' => array_map(function ($c) use ($u, $fid) {
        $out = collection_out($c, $u);
        if ($fid) {
            $out['contains'] = row('SELECT 1 FROM collection_items WHERE collection_id = ? AND factory_id = ?', [$c['id'], $fid]) !== null;
        }
        return $out;
    }, $rows)]);
}

function h_collection_create(): never
{
    $u = require_user();
    rate_limit('collection:' . $u['id'], 30, 3600);
    if ((int) q('SELECT COUNT(*) FROM collections WHERE user_id = ?', [$u['id']])->fetchColumn() >= MAX_COLLECTIONS_PER_USER) {
        fail(403, t('Du hast das Maximum von {max} Sammlungen erreicht.', ['max' => MAX_COLLECTIONS_PER_USER]));
    }
    $in = collection_input(body(), false);
    $visibility = $in['visibility'] ?? 'private';
    if ($visibility !== 'private') {
        require_publish_allowed($u);
    }
    do {
        $pid = public_id();
    } while (row('SELECT 1 FROM collections WHERE public_id = ?', [$pid]));
    q('INSERT INTO collections (public_id, user_id, title, description, visibility, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pid, $u['id'], $in['title'], $in['description'], $visibility, time(), time()]);
    json_out(['collection' => collection_out(find_collection($pid), $u)], 201);
}

function h_collection_get(string $pid): never
{
    $u = current_user();
    $c = find_collection($pid);
    if (!can_view_collection($c, $u)) {
        fail(404, 'Sammlung nicht gefunden.');
    }
    $rows = q('SELECT ' . LIST_COLUMNS . ', u.banned_at AS owner_banned FROM collection_items ci JOIN factories f ON f.id = ci.factory_id JOIN users u ON u.id = f.user_id
        WHERE ci.collection_id = ? ORDER BY ci.position, ci.added_at', [$c['id']])->fetchAll();
    // every viewer only sees the factories they may open (a private factory in someone's list stays hidden)
    // other people's factories that are only shared by link stay unlisted (shown to whoever may edit them)
    $items = array_values(array_filter($rows, fn ($f) => can_view($f, $u)
        && ($f['visibility'] === 'public' || (int) $f['user_id'] === (int) $c['user_id'] || can_edit($f, $u))));
    json_out(['collection' => collection_out($c, $u), 'factories' => array_map(fn ($f) => factory_meta($f, $u), $items), 'hidden' => count($rows) - count($items)]);
}

function h_collection_update(string $pid): never
{
    $c = own_collection($pid);
    $u = current_user();
    $in = collection_input(body(), true);
    if (($in['visibility'] ?? 'private') !== 'private') {
        require_publish_allowed($u);
    }
    if (!$in) {
        fail(422, 'Keine Änderungen übergeben.');
    }
    $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($in)));
    q("UPDATE collections SET $sets, updated_at = ? WHERE id = ?", array_merge(array_values($in), [time(), $c['id']]));
    json_out(['collection' => collection_out(find_collection($pid), $u)]);
}

function h_collection_delete(string $pid): never
{
    $c = own_collection($pid);
    q('DELETE FROM collections WHERE id = ?', [$c['id']]);
    json_out(['ok' => true]);
}

function h_collection_add(string $pid): never
{
    $c = own_collection($pid);
    $u = current_user();
    $f = find_factory(str_in(body(), 'factory_id', 10, true, 'Factory'));
    $own = (int) $f['user_id'] === (int) $u['id'];
    if (!$own && ($f['visibility'] !== 'public' || !can_view($f, $u))) {
        fail(404, 'Nur öffentliche Factories anderer können in eine Sammlung.');
    }
    if ((int) q('SELECT COUNT(*) FROM collection_items WHERE collection_id = ?', [$c['id']])->fetchColumn() >= MAX_COLLECTION_ITEMS) {
        fail(403, t('Eine Sammlung kann höchstens {max} Factories enthalten.', ['max' => MAX_COLLECTION_ITEMS]));
    }
    $pos = (int) q('SELECT COALESCE(MAX(position), 0) + 1 FROM collection_items WHERE collection_id = ?', [$c['id']])->fetchColumn();
    q('INSERT OR IGNORE INTO collection_items (collection_id, factory_id, position, added_at) VALUES (?, ?, ?, ?)', [$c['id'], $f['id'], $pos, time()]);
    q('UPDATE collections SET updated_at = ? WHERE id = ?', [time(), $c['id']]);
    json_out(['collection' => collection_out(find_collection($pid), $u)]);
}

function h_collection_remove(string $pid, string $fpid): never
{
    $c = own_collection($pid);
    $f = row('SELECT id FROM factories WHERE public_id = ?', [$fpid]);
    if ($f !== null) {
        q('DELETE FROM collection_items WHERE collection_id = ? AND factory_id = ?', [$c['id'], $f['id']]);
        q('UPDATE collections SET updated_at = ? WHERE id = ?', [time(), $c['id']]);
    }
    json_out(['collection' => collection_out(find_collection($pid), current_user())]);
}

/** body {ids: [factory public ids in the new order]} */
function h_collection_order(string $pid): never
{
    $c = own_collection($pid);
    $ids = body()['ids'] ?? null;
    if (!is_array($ids) || count($ids) > MAX_COLLECTION_ITEMS) {
        fail(422, 'Ungültige Reihenfolge.');
    }
    foreach (array_values($ids) as $i => $fpid) {
        if (is_string($fpid)) {
            q('UPDATE collection_items SET position = ? WHERE collection_id = ? AND factory_id = (SELECT id FROM factories WHERE public_id = ?)', [$i + 1, $c['id'], $fpid]);
        }
    }
    json_out(['ok' => true]);
}

/** public collections of a profile */
function public_collections(array $owner, ?array $viewer): array
{
    $rows = q("SELECT c.*, u.username, u.banned_at AS owner_banned FROM collections c JOIN users u ON u.id = c.user_id
        WHERE c.user_id = ? AND c.visibility = 'public' ORDER BY c.updated_at DESC", [$owner['id']])->fetchAll();
    return array_map(fn ($c) => collection_out($c, $viewer), $rows);
}

/* ================================================================== direct invitations to a shared session */

/** people you follow or who follow you (for "Einladen") */
function h_my_contacts(): never
{
    $u = require_user();
    $rows = q('SELECT u.username,
            EXISTS (SELECT 1 FROM follows f WHERE f.follower_id = :me AND f.followee_id = u.id) AS following,
            EXISTS (SELECT 1 FROM follows f WHERE f.follower_id = u.id AND f.followee_id = :me) AS follower
        FROM users u WHERE u.banned_at IS NULL AND u.id != :me AND u.id IN (
            SELECT followee_id FROM follows WHERE follower_id = :me UNION SELECT follower_id FROM follows WHERE followee_id = :me)
        ORDER BY u.username', ['me' => $u['id']])->fetchAll();
    json_out(['contacts' => array_map(fn ($r) => ['username' => $r['username'], 'following' => (bool) $r['following'], 'follower' => (bool) $r['follower']], $rows)]);
}

/**
 * body {room_id, usernames: [...]}: only people you follow or who follow you, only while you are in that room
 * (checked with the collaboration server). The room id goes into the invitees' notifications only.
 */
function h_collab_invite(): never
{
    $u = require_user();
    $b = body();
    $roomId = str_in($b, 'room_id', 64, true, 'Sitzung');
    $names = $b['usernames'] ?? null;
    if (!preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $roomId) || !is_array($names) || !$names || count($names) > 10) {
        fail(422, 'Ungültige Einladung.');
    }
    rate_limit('invite:' . $u['id'], 30, 3600);
    $room = collab_internal('POST', '/internal/rooms/members', ['room_id' => $roomId]);
    if (!in_array((int) $u['id'], array_map('intval', $room['members'] ?? []), true)) {
        fail(403, 'Du bist nicht in dieser Sitzung.');
    }
    $sent = 0;
    foreach (array_unique(array_filter($names, 'is_string')) as $name) {
        $t = row('SELECT id FROM users WHERE username = ? AND banned_at IS NULL', [$name]);
        if ($t === null || (int) $t['id'] === (int) $u['id']) {
            continue;
        }
        $related = row('SELECT 1 FROM follows WHERE (follower_id = ? AND followee_id = ?) OR (follower_id = ? AND followee_id = ?)', [$u['id'], $t['id'], $t['id'], $u['id']]);
        if ($related === null || in_array((int) $t['id'], array_map('intval', $room['kicked'] ?? []), true)) {
            continue;
        }
        notify((int) $t['id'], 'invite', (int) $u['id'], null, ['room_id' => $roomId, 'factory_title' => $room['factory_title'] ?? null, 'expires_at' => time() + 86400]);
        $sent++;
    }
    json_out(['sent' => $sent]);
}
