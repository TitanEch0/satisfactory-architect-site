<?php
declare(strict_types=1);

/*
 * Extras (schema v8): unlocked alternate recipes, similar factories, comment replies + @mentions,
 * notification settings, challenges, two-factor login (TOTP), admin statistics.
 * Loaded by api.php; the routes are in dispatch() there.
 */

/* ================================================================== alternate recipes */

const MAX_ALT_RECIPES = 400;

function validate_recipe_list(mixed $list): array
{
    if (!is_array($list) || count($list) > MAX_ALT_RECIPES) {
        fail(422, 'Die Rezeptliste ist ungültig.');
    }
    foreach ($list as $r) {
        if (!is_string($r) || !preg_match('/^Recipe_[A-Za-z0-9_]{1,100}$/', $r)) {
            fail(422, 'Die Rezeptliste ist ungültig.');
        }
    }
    return array_values(array_unique($list));
}

function sync_alt_recipes(int $factoryId, array $alts): void
{
    q('DELETE FROM factory_alt_recipes WHERE factory_id = ?', [$factoryId]);
    foreach ($alts as $r) {
        q('INSERT INTO factory_alt_recipes (factory_id, recipe_class) VALUES (?, ?)', [$factoryId, $r]);
    }
}

/** body {recipes: [...]} – the alternate recipes the user has unlocked in the game */
function h_account_alt_recipes(): never
{
    $u = require_user();
    $list = validate_recipe_list(body()['recipes'] ?? null);
    q('UPDATE users SET alt_recipes_json = ? WHERE id = ?', [json_encode($list), $u['id']]);
    json_out(['user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}

/** SQL condition: the factory uses no alternate recipe the user lacks (only factories whose recipes are known, stats v2) */
function buildable_condition(array $u): array
{
    return ["json_extract(f.stats_json, '$.v') >= 2 AND NOT EXISTS (SELECT 1 FROM factory_alt_recipes far WHERE far.factory_id = f.id
        AND far.recipe_class NOT IN (SELECT value FROM json_each(?)))", $u['alt_recipes_json'] ?? '[]'];
}

/* ================================================================== similar factories */

function h_similar(string $pid): never
{
    $viewer = current_user();
    $f = find_factory($pid);
    if (!can_view($f, $viewer)) {
        fail(404, 'Factory nicht gefunden.');
    }
    // shared end products weigh most, then tags and raw resources, the same map a little
    $rows = q('SELECT ' . LIST_COLUMNS . ',
            (3 * (SELECT COUNT(*) FROM factory_products a JOIN factory_products b ON b.item_class = a.item_class WHERE a.factory_id = :id AND b.factory_id = f.id)
             + 2 * (SELECT COUNT(*) FROM factory_tags a JOIN factory_tags b ON b.tag = a.tag WHERE a.factory_id = :id AND b.factory_id = f.id)
             + (SELECT COUNT(*) FROM factory_resources a JOIN factory_resources b ON b.item_class = a.item_class WHERE a.factory_id = :id AND b.factory_id = f.id)
             + (CASE WHEN f.map IS NOT NULL AND f.map = :map THEN 1 ELSE 0 END)) AS score
        FROM factories f JOIN users u ON u.id = f.user_id
        WHERE ' . PUBLIC_FACTORY_WHERE . ' AND f.id != :id AND (f.based_on_id IS NULL OR f.based_on_id != :id)
        ORDER BY score DESC, f.rating_count DESC, f.shared_at DESC LIMIT 6', ['id' => $f['id'], 'map' => $f['map']])->fetchAll();
    $rows = array_values(array_filter($rows, fn ($r) => (int) $r['score'] >= 3));
    json_out(['factories' => array_map(fn ($r) => factory_meta($r, $viewer), $rows)]);
}

/* ================================================================== comment replies + mentions */

/** usernames mentioned as @name (existing, not banned), without the author */
function mentioned_users(string $body, int $authorId): array
{
    preg_match_all('/(?<![A-Za-z0-9_])@([A-Za-z0-9_\-]{3,24})/', $body, $m);
    $out = [];
    foreach (array_unique($m[1] ?? []) as $name) {
        $u = row('SELECT id FROM users WHERE username = ? AND banned_at IS NULL', [$name]);
        if ($u !== null && (int) $u['id'] !== $authorId) {
            $out[] = (int) $u['id'];
        }
        if (count($out) >= 10) {
            break;
        }
    }
    return $out;
}

/** notifications for a new comment: factory owner, the replied-to author, mentioned users – each once */
function notify_comment(array $f, array $u, int $commentId, string $body, ?array $parent): void
{
    $data = ['comment_id' => $commentId, 'excerpt' => mb_substr($body, 0, 140)];
    $done = [];
    if ($parent !== null && (int) $parent['user_id'] !== (int) $u['id']) {
        notify((int) $parent['user_id'], 'reply', (int) $u['id'], (int) $f['id'], $data);
        $done[(int) $parent['user_id']] = true;
    }
    if (!isset($done[(int) $f['user_id']])) {
        notify((int) $f['user_id'], 'comment', (int) $u['id'], (int) $f['id'], $data);
        $done[(int) $f['user_id']] = true;
    }
    foreach (mentioned_users($body, (int) $u['id']) as $id) {
        if (!isset($done[$id])) {
            notify($id, 'mention', (int) $u['id'], (int) $f['id'], $data);
            $done[$id] = true;
        }
    }
}

/* ================================================================== notification settings */

const NOTIFY_TYPES = ['comment', 'reply', 'mention', 'rating', 'follow', 'derivative', 'invite', 'featured', 'challenge', 'coauthor', 'update'];

function notify_prefs(int $userId): array
{
    $r = row('SELECT notify_prefs_json FROM users WHERE id = ?', [$userId]);
    return json_decode($r['notify_prefs_json'] ?? '{}', true) ?: [];
}

/** body {prefs: {type: {bell: bool, mail: bool}}} */
function h_account_notify_prefs(): never
{
    $u = require_user();
    $in = body()['prefs'] ?? null;
    if (!is_array($in)) {
        fail(422, 'Ungültige Einstellung.');
    }
    $out = [];
    foreach (NOTIFY_TYPES as $type) {
        $p = $in[$type] ?? [];
        if (!is_array($p)) {
            fail(422, 'Ungültige Einstellung.');
        }
        $bell = ($p['bell'] ?? true) !== false;
        $mail = $bell && ($p['mail'] ?? true) !== false;
        $push = $bell && ($p['push'] ?? true) !== false;
        if (!$bell || !$mail || !$push) {
            $out[$type] = ['bell' => $bell, 'mail' => $mail, 'push' => $push];
        }
    }
    q('UPDATE users SET notify_prefs_json = ? WHERE id = ?', [json_encode((object) $out), $u['id']]);
    json_out(['user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}

/* ================================================================== challenges */

function challenge_phase(array $c): string
{
    $now = time();
    if ($c['closed_at'] !== null) {
        return 'closed';
    }
    if ($now < (int) $c['starts_at']) {
        return 'upcoming';
    }
    if ($now < (int) $c['submit_until']) {
        return 'submission';
    }
    if ($now < (int) $c['vote_until']) {
        return 'voting';
    }
    return 'ended';   // waiting for the team to announce the winner
}

function find_challenge(string $id): array
{
    $c = row('SELECT * FROM challenges WHERE id = ?', [(int) $id]);
    if ($c === null) {
        fail(404, 'Challenge nicht gefunden.');
    }
    return $c;
}

function challenge_out(array $c, ?array $viewer): array
{
    $winner = $c['winner_factory_id'] !== null ? row('SELECT f.public_id, f.title, u.username FROM factories f JOIN users u ON u.id = f.user_id WHERE f.id = ?', [$c['winner_factory_id']]) : null;
    $en = lang() === 'en';
    $out = [
        'id' => (int) $c['id'],
        // in the visitor's language (English falls back to German while it is missing)
        'title' => $en && ($c['title_en'] ?? '') !== '' ? $c['title_en'] : $c['title'],
        'description' => $en && ($c['description_en'] ?? '') !== '' ? $c['description_en'] : $c['description'],
        'starts_at' => (int) $c['starts_at'],
        'submit_until' => (int) $c['submit_until'],
        'vote_until' => (int) $c['vote_until'],
        'phase' => challenge_phase($c),
        'entries' => (int) q('SELECT COUNT(*) FROM challenge_entries WHERE challenge_id = ?', [$c['id']])->fetchColumn(),
        'winner' => $winner ? ['id' => $winner['public_id'], 'title' => $winner['title'], 'author' => $winner['username']] : null,
        'can_manage' => can($viewer, 'challenges.manage'),
    ];
    if ($out['can_manage']) {
        // both languages for the admin form
        $out += ['title_de' => $c['title'], 'title_en' => $c['title_en'] ?? '', 'description_de' => $c['description'], 'description_en' => $c['description_en'] ?? ''];
    }
    return $out;
}

/** the challenge shown on the community start page: open for entries or votes */
function current_challenge(?array $viewer): ?array
{
    $now = time();
    $c = row('SELECT * FROM challenges WHERE closed_at IS NULL AND starts_at <= ? AND vote_until > ? ORDER BY vote_until ASC LIMIT 1', [$now, $now]);
    return $c ? challenge_out($c, $viewer) : null;
}

function h_challenges(): never
{
    $viewer = current_user();
    $rows = q('SELECT * FROM challenges ORDER BY starts_at DESC LIMIT 100')->fetchAll();
    if (!can($viewer, 'challenges.manage')) {
        $rows = array_filter($rows, fn ($c) => challenge_phase($c) !== 'upcoming');
    }
    json_out(['challenges' => array_values(array_map(fn ($c) => challenge_out($c, $viewer), $rows))]);
}

function h_challenge_get(string $id): never
{
    $viewer = current_user();
    $c = find_challenge($id);
    $phase = challenge_phase($c);
    if ($phase === 'upcoming' && !can($viewer, 'challenges.manage')) {
        fail(404, 'Challenge nicht gefunden.');
    }
    // votes are shown once voting is over (or to the team)
    $showVotes = in_array($phase, ['ended', 'closed'], true) || can($viewer, 'challenges.manage');
    $rows = q('SELECT ' . LIST_COLUMNS . ', u.banned_at AS owner_banned, e.submitted_at,
            (SELECT COUNT(*) FROM challenge_votes v WHERE v.challenge_id = e.challenge_id AND v.factory_id = f.id) AS votes
        FROM challenge_entries e JOIN factories f ON f.id = e.factory_id JOIN users u ON u.id = f.user_id
        WHERE e.challenge_id = ? ORDER BY ' . ($showVotes ? 'votes DESC, ' : '') . 'e.submitted_at ASC', [$c['id']])->fetchAll();
    $rows = array_values(array_filter($rows, fn ($f) => $f['visibility'] === 'public' && $f['removed_at'] === null && $f['owner_banned'] === null));
    $myVote = $viewer ? row('SELECT f.public_id FROM challenge_votes v JOIN factories f ON f.id = v.factory_id WHERE v.challenge_id = ? AND v.user_id = ?', [$c['id'], $viewer['id']]) : null;
    $myEntry = $viewer ? row('SELECT f.public_id FROM challenge_entries e JOIN factories f ON f.id = e.factory_id WHERE e.challenge_id = ? AND e.user_id = ?', [$c['id'], $viewer['id']]) : null;
    json_out([
        'challenge' => challenge_out($c, $viewer),
        'entries' => array_map(fn ($f) => factory_meta($f, $viewer) + ['votes' => $showVotes ? (int) $f['votes'] : null], $rows),
        'my_vote' => $myVote['public_id'] ?? null,
        'my_entry' => $myEntry['public_id'] ?? null,
    ]);
}

function h_challenge_enter(string $id): never
{
    $u = require_user();
    $c = find_challenge($id);
    if (challenge_phase($c) !== 'submission') {
        fail(403, 'Einreichen ist gerade nicht möglich.');
    }
    if ($u['email_verified_at'] === null) {
        fail(403, 'Bitte bestätige zuerst deine E-Mail-Adresse.', ['code' => 'email_unverified']);
    }
    $f = find_factory(str_in(body(), 'factory_id', 10, true, 'Factory'));
    if ((int) $f['user_id'] !== (int) $u['id'] || $f['visibility'] !== 'public' || $f['removed_at'] !== null) {
        fail(422, 'Einreichen kannst du nur eigene, öffentliche Factories.');
    }
    q('INSERT INTO challenge_entries (challenge_id, user_id, factory_id, submitted_at) VALUES (?, ?, ?, ?)
        ON CONFLICT(challenge_id, user_id) DO UPDATE SET factory_id = excluded.factory_id, submitted_at = excluded.submitted_at',
        [$c['id'], $u['id'], $f['id'], time()]);
    json_out(['ok' => true]);
}

function h_challenge_withdraw(string $id): never
{
    $u = require_user();
    $c = find_challenge($id);
    if (challenge_phase($c) !== 'submission') {
        fail(403, 'Zurückziehen geht nur, solange eingereicht werden kann.');
    }
    q('DELETE FROM challenge_entries WHERE challenge_id = ? AND user_id = ?', [$c['id'], $u['id']]);
    json_out(['ok' => true]);
}

function h_challenge_vote(string $id): never
{
    $u = require_user();
    $c = find_challenge($id);
    if (challenge_phase($c) !== 'voting') {
        fail(403, 'Abstimmen ist gerade nicht möglich.');
    }
    if ($u['email_verified_at'] === null) {
        fail(403, 'Bitte bestätige zuerst deine E-Mail-Adresse.', ['code' => 'email_unverified']);
    }
    $f = find_factory(str_in(body(), 'factory_id', 10, true, 'Factory'));
    $entry = row('SELECT user_id FROM challenge_entries WHERE challenge_id = ? AND factory_id = ?', [$c['id'], $f['id']]);
    if ($entry === null) {
        fail(404, 'Diese Factory nimmt nicht teil.');
    }
    if ((int) $entry['user_id'] === (int) $u['id'] || can_edit($f, $u)) {
        fail(403, 'Für die eigene Einreichung kannst du nicht stimmen.');
    }
    rate_limit('vote:' . $u['id'], 60, 3600);
    q('INSERT INTO challenge_votes (challenge_id, user_id, factory_id, voted_at) VALUES (?, ?, ?, ?)
        ON CONFLICT(challenge_id, user_id) DO UPDATE SET factory_id = excluded.factory_id, voted_at = excluded.voted_at', [$c['id'], $u['id'], $f['id'], time()]);
    json_out(['my_vote' => $f['public_id']]);
}

function challenge_input(bool $partial): array
{
    $b = body();
    $out = [];
    // German and English are both required, so the page looks right in either language
    if (!$partial || array_key_exists('title', $b)) {
        $out['title'] = str_in($b, 'title', 120, true, 'Titel (Deutsch)');
    }
    if (!$partial || array_key_exists('title_en', $b)) {
        $out['title_en'] = str_in($b, 'title_en', 120, true, 'Titel (Englisch)');
    }
    if (!$partial || array_key_exists('description', $b)) {
        $out['description'] = str_in($b, 'description', 5000, true, 'Beschreibung (Deutsch)');
    }
    if (!$partial || array_key_exists('description_en', $b)) {
        $out['description_en'] = str_in($b, 'description_en', 5000, true, 'Beschreibung (Englisch)');
    }
    foreach (['starts_at', 'submit_until', 'vote_until'] as $k) {
        if (!$partial || array_key_exists($k, $b)) {
            if (!is_int($b[$k] ?? null) || $b[$k] < 1_600_000_000 || $b[$k] > 4_000_000_000) {
                fail(422, 'Bitte gültige Zeitpunkte angeben.');
            }
            $out[$k] = $b[$k];
        }
    }
    return $out;
}

function check_challenge_times(array $c): void
{
    if (!((int) $c['starts_at'] < (int) $c['submit_until'] && (int) $c['submit_until'] < (int) $c['vote_until'])) {
        fail(422, 'Die Zeitpunkte müssen aufeinander folgen: Start, Ende der Einreichung, Ende der Abstimmung.');
    }
}

function h_admin_challenge_create(): never
{
    $admin = require_perm('challenges.manage');
    $in = challenge_input(false);
    check_challenge_times($in);
    q('INSERT INTO challenges (title, title_en, description, description_en, starts_at, submit_until, vote_until, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$in['title'], $in['title_en'], $in['description'], $in['description_en'], $in['starts_at'], $in['submit_until'], $in['vote_until'], $admin['id'], time()]);
    $id = (int) db()->lastInsertId();
    admin_log($admin, 'challenge.create', $in['title']);
    json_out(['challenge' => challenge_out(find_challenge((string) $id), $admin)], 201);
}

function h_admin_challenge_update(string $id): never
{
    $admin = require_perm('challenges.manage');
    $c = find_challenge($id);
    $in = challenge_input(true);
    check_challenge_times($in + $c);
    if ($in) {
        $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($in)));
        q("UPDATE challenges SET $sets WHERE id = ?", array_merge(array_values($in), [$c['id']]));
    }
    admin_log($admin, 'challenge.update', $in['title'] ?? $c['title']);
    json_out(['challenge' => challenge_out(find_challenge($id), $admin)]);
}

function h_admin_challenge_delete(string $id): never
{
    $admin = require_perm('challenges.manage');
    $c = find_challenge($id);
    q('DELETE FROM challenges WHERE id = ?', [$c['id']]);
    admin_log($admin, 'challenge.delete', $c['title']);
    json_out(['ok' => true]);
}

/** after the vote: the entry with most votes wins (tie: submitted first), gets recommended, all entrants are told */
function h_admin_challenge_close(string $id): never
{
    $admin = require_perm('challenges.manage');
    $c = find_challenge($id);
    if (challenge_phase($c) !== 'ended') {
        fail(403, 'Entscheiden kannst du erst, wenn die Abstimmung vorbei ist.');
    }
    $win = row("SELECT e.factory_id, e.user_id, f.public_id, f.title, (SELECT COUNT(*) FROM challenge_votes v WHERE v.challenge_id = e.challenge_id AND v.factory_id = e.factory_id) AS votes
        FROM challenge_entries e JOIN factories f ON f.id = e.factory_id JOIN users u ON u.id = f.user_id
        WHERE e.challenge_id = ? AND f.visibility = 'public' AND f.removed_at IS NULL AND u.banned_at IS NULL
        ORDER BY votes DESC, e.submitted_at ASC LIMIT 1", [$c['id']]);
    q('UPDATE challenges SET closed_at = ?, winner_factory_id = ? WHERE id = ?', [time(), $win['factory_id'] ?? null, $c['id']]);
    if ($win !== null) {
        q('UPDATE factories SET featured_at = ?, featured_by = ?, featured_note = ? WHERE id = ?',
            [time(), $admin['id'], mb_substr('🏁 „' . $c['title'] . '“' . (($c['title_en'] ?? '') !== '' && $c['title_en'] !== $c['title'] ? ' / “' . $c['title_en'] . '”' : ''), 0, 300), $win['factory_id']]);
        foreach (q('SELECT user_id, factory_id FROM challenge_entries WHERE challenge_id = ?', [$c['id']])->fetchAll() as $e) {
            notify((int) $e['user_id'], 'challenge', null, (int) $win['factory_id'], ['challenge_id' => (int) $c['id'], 'challenge' => $c['title'], 'challenge_en' => ($c['title_en'] ?? '') ?: $c['title'], 'won' => (int) $e['user_id'] === (int) $win['user_id']]);
        }
    }
    admin_log($admin, 'challenge.close', $c['title'], $win ? 'Gewinner: ' . $win['title'] . ' (' . $win['votes'] . ' Stimmen)' : 'keine Einreichungen');
    json_out(['challenge' => challenge_out(find_challenge($id), $admin)]);
}

/* ================================================================== two-factor login (TOTP, RFC 6238) */

function base32_encode(string $raw): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($raw) as $ch) {
        $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(rtrim($b32, '='))) as $ch) {
        $i = strpos($alphabet, $ch);
        if ($i === false) {
            return '';
        }
        $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_code(string $key, int $step): string
{
    $hash = hash_hmac('sha1', pack('N2', 0, $step), $key, true);
    $o = ord($hash[19]) & 0xf;
    $num = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string) ($num % 1000000), 6, '0', STR_PAD_LEFT);
}

/** step of the matching code (±30 s), null when wrong or already used */
function totp_match(string $key, string $code, int $lastStep): ?int
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $now = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) {
        $step = $now + $d;
        if ($step > $lastStep && hash_equals(totp_code($key, $step), $code)) {
            return $step;
        }
    }
    return null;
}

/** the TOTP secret is stored encrypted (AES-256-GCM) with a key file outside the web root (data/app.key) */
function app_key(): string
{
    $file = APP_ROOT . '/data/app.key';
    if (!is_file($file)) {
        file_put_contents($file, base64_encode(random_bytes(32)));
        @chmod($file, 0600);
    }
    return base64_decode(trim((string) file_get_contents($file)));
}

function seal(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) {
        fail(500, 'Verschlüsselung nicht verfügbar.');
    }
    return base64_encode($iv . $tag . $ct);
}

function unseal(string $sealed): ?string
{
    $raw = base64_decode($sealed, true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/** step 1: a new secret (not active yet) – shown as QR code / text in the browser */
function h_2fa_setup(): never
{
    $u = require_user();
    if (!empty($u['totp_enabled_at'])) {
        fail(409, 'Die Zwei-Faktor-Anmeldung ist schon eingeschaltet.');
    }
    rate_limit('2fa-setup:' . $u['id'], 10, 3600);
    $key = random_bytes(20);
    q('UPDATE users SET totp_secret = ? WHERE id = ?', [seal($key), $u['id']]);
    $secret = base32_encode($key);
    $issuer = 'Satisfactory Architect';
    $uri = 'otpauth://totp/' . rawurlencode($issuer . ':' . $u['username']) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    json_out(['secret' => $secret, 'uri' => $uri]);
}

function recovery_codes(): array
{
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $raw = strtolower(base32_encode(random_bytes(5)));
        $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
    }
    return $codes;
}

/** step 2: the first code from the app switches it on; returns the recovery codes once */
function h_2fa_enable(): never
{
    $u = require_user();
    if (!empty($u['totp_enabled_at']) || empty($u['totp_secret'])) {
        fail(409, 'Bitte richte die Zwei-Faktor-Anmeldung zuerst neu ein.');
    }
    rate_limit('2fa-enable:' . $u['id'], 10, 900);
    $key = unseal((string) $u['totp_secret']);
    $step = $key !== null ? totp_match($key, (string) (body()['code'] ?? ''), 0) : null;
    if ($step === null) {
        fail(422, 'Der Code stimmt nicht. Achte auf die richtige Uhrzeit am Handy.');
    }
    $codes = recovery_codes();
    q('UPDATE users SET totp_enabled_at = ?, totp_last_step = ?, totp_recovery_json = ? WHERE id = ?',
        [time(), $step, json_encode(array_map(fn ($c) => hash('sha256', $c), $codes)), $u['id']]);
    security_mail($u, '2fa_on');
    json_out(['recovery_codes' => $codes, 'user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}

function h_2fa_disable(): never
{
    $u = require_user();
    if (!password_verify((string) (body()['password'] ?? ''), $u['password_hash'])) {
        fail(403, 'Das Passwort ist falsch.');
    }
    q('UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_recovery_json = ?, totp_last_step = 0 WHERE id = ?', ['[]', $u['id']]);
    security_mail($u, '2fa_off');
    json_out(['user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}

/** checks an app code or a recovery code (which is used up); true when accepted */
function second_factor_ok(array $u, string $code): bool
{
    $code = trim(strtolower($code));
    if (preg_match('/^[a-z2-7]{4}-[a-z2-7]{4}$/', $code)) {
        $hashes = json_decode($u['totp_recovery_json'] ?? '[]', true) ?: [];
        $h = hash('sha256', $code);
        $i = array_search($h, $hashes, true);
        if ($i === false) {
            return false;
        }
        unset($hashes[$i]);
        q('UPDATE users SET totp_recovery_json = ? WHERE id = ?', [json_encode(array_values($hashes)), $u['id']]);
        return true;
    }
    $key = unseal((string) ($u['totp_secret'] ?? ''));
    $step = $key !== null ? totp_match($key, $code, (int) $u['totp_last_step']) : null;
    if ($step === null) {
        return false;
    }
    q('UPDATE users SET totp_last_step = ? WHERE id = ?', [$step, $u['id']]);
    return true;
}

/** second login step: {ticket (from /auth/login), code} */
function h_2fa_login(): never
{
    $b = body();
    $ticket = str_in($b, 'ticket', 200, true, 'Ticket');
    rate_limit('2fa-login:' . client_ip(), 20, 900);
    $t = row("SELECT user_id FROM tokens WHERE token_hash = ? AND purpose = '2fa' AND expires_at > ?", [hash('sha256', $ticket), time()]);
    if ($t === null) {
        fail(400, 'Die Anmeldung ist abgelaufen. Bitte melde dich erneut an.');
    }
    rate_limit('2fa-user:' . $t['user_id'], 10, 900);
    rate_limit('2fa-user-day:' . $t['user_id'], 40, 86400);
    $u = row('SELECT * FROM users WHERE id = ?', [$t['user_id']]);
    if ($u === null || !second_factor_ok($u, (string) ($b['code'] ?? ''))) {
        fail(401, 'Der Code stimmt nicht.');
    }
    q('DELETE FROM tokens WHERE token_hash = ?', [hash('sha256', $ticket)]);
    start_session((int) $u['id']);
    json_out(['user' => user_self(row('SELECT * FROM users WHERE id = ?', [$u['id']]))]);
}

/* ================================================================== admin statistics */

/** weekly counts of the last 12 weeks (Monday 00:00 UTC) */
function h_admin_stats(): never
{
    require_perm('log.view');
    $weeks = 12;
    $monday = strtotime('monday this week 00:00 UTC');
    $start = $monday - ($weeks - 1) * 604800;
    $series = function (string $sql) use ($start, $weeks): array {
        $out = array_fill(0, $weeks, 0);
        foreach (q($sql, [$start, $start])->fetchAll() as $r) {
            $i = (int) $r['w'];
            if ($i >= 0 && $i < $weeks) {
                $out[$i] = (int) $r['n'];
            }
        }
        return $out;
    };
    $stats = [
        'users' => $series('SELECT (created_at - ?) / 604800 AS w, COUNT(*) AS n FROM users WHERE created_at >= ? GROUP BY w'),
        'factories' => $series('SELECT (created_at - ?) / 604800 AS w, COUNT(*) AS n FROM factories WHERE created_at >= ? GROUP BY w'),
        'shared' => $series("SELECT (shared_at - ?) / 604800 AS w, COUNT(*) AS n FROM factories WHERE shared_at >= ? AND visibility = 'public' GROUP BY w"),
        'comments' => $series('SELECT (created_at - ?) / 604800 AS w, COUNT(*) AS n FROM comments WHERE created_at >= ? GROUP BY w'),
        'ratings' => $series('SELECT (created_at - ?) / 604800 AS w, COUNT(*) AS n FROM ratings WHERE created_at >= ? GROUP BY w'),
    ];
    $sessions = null;
    if (collab_enabled()) {
        try {
            $data = collab_internal('POST', '/internal/stats', ['start' => $start, 'weeks' => $weeks]);
            $sessions = array_map('intval', $data['rooms'] ?? []);
        } catch (HttpError) {
            $sessions = null;   // collaboration server not reachable: chart without sessions
        }
    }
    $stats['sessions'] = $sessions;
    json_out(['week_starts' => array_map(fn ($i) => $start + $i * 604800, range(0, $weeks - 1)), 'series' => $stats]);
}
