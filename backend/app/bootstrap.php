<?php
declare(strict_types=1);

/*
 * Satisfactory Architect – Community backend (accounts, saved/shared factories, admin).
 * Plain PHP 8.3 + SQLite. Server layout:
 *   <root>/public      web root (frontend build + api/index.php)
 *   <root>/app         this code (not web accessible)
 *   <root>/data        SQLite database (not web accessible)
 *   <root>/config.php  site config (admins, mail sender) – created on first deploy, never overwritten
 */

const APP_ROOT = __DIR__ . '/..';

require_once __DIR__ . '/i18n.php';
const SESSION_COOKIE = 'sa_session';
const SESSION_DAYS = 30;
const MAX_FACTORY_BYTES = 6 * 1024 * 1024;   // uncompressed JSON
const MAX_FACTORIES_PER_USER = 200;
const MAX_MODS = 150;

const VISIBILITIES = ['private', 'link', 'public'];

/** Staff permissions. Superadmins (config admin_emails, confirmed) have all of them. */
const PERMISSIONS = [
    'log.view'              => 'Übersicht und Moderations-Protokoll sehen',
    'factories.remove'      => 'Factories entfernen und wiederherstellen',
    'factories.delete'      => 'Factories endgültig löschen',
    'factories.view_private'=> 'Private Factories einsehen',
    'reports.manage'        => 'Meldungen bearbeiten',
    'ratings.manage'        => 'Bewertungen löschen',
    'users.view'            => 'Nutzerliste mit E-Mail-Adressen sehen',
    'users.ban'             => 'Nutzer sperren und entsperren',
    'roles.manage'          => 'Rollen verwalten und Nutzern zuweisen',
    'settings.manage'       => 'Seiten-Einstellungen ändern (z. B. Grenzen für gemeinsame Sitzungen)',
    'comments.manage'       => 'Kommentare entfernen',
    'sessions.manage'       => 'Gemeinsame Sitzungen einsehen und beenden',
    'factories.feature'     => 'Factories empfehlen (Startseite, „Factory der Woche“)',
    'challenges.manage'     => 'Challenges anlegen, bearbeiten und entscheiden',
    'users.edit'            => 'Nutzerkonten bearbeiten (Name, E-Mail, Zwei-Faktor, Löschen)',
];

/** stored factory versions per factory (older ones are deleted) and the minimum time between two of them */
const REVISION_MIN_INTERVAL = 600;
const MAX_TAGS = 5;


function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = APP_ROOT . '/config.php';
        // optional config.collab.php (collab_url, collab_secret): kept apart so config.php with the mail password stays untouched
        $collab = APP_ROOT . '/config.collab.php';
        // optional config.turnstile.php (turnstile_sitekey, turnstile_secret, turnstile_hostnames): bot check on registration
        $turnstile = APP_ROOT . '/config.turnstile.php';
        $cfg = (is_file($turnstile) ? require $turnstile : []) + (is_file($collab) ? require $collab : []) + (is_file($file) ? require $file : []) + [
            'site_url' => 'https://satisfactory.example.com',
            'site_name' => 'Satisfactory Architect',
            'mail_from' => 'noreply@example.com',
            'admin_emails' => [],
            'registration_open' => true,
        ];
    }
    return $cfg;
}

/* ------------------------------------------------------------------ database */

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $dir = APP_ROOT . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $pdo = new PDO('sqlite:' . $dir . '/community.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 10000; PRAGMA synchronous = NORMAL;');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    $steps = [
        1 => <<<SQL
            CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                username TEXT NOT NULL UNIQUE COLLATE NOCASE,
                email TEXT NOT NULL UNIQUE COLLATE NOCASE,
                password_hash TEXT NOT NULL,
                email_verified_at INTEGER,
                is_admin INTEGER NOT NULL DEFAULT 0,
                banned_at INTEGER,
                ban_reason TEXT,
                bio TEXT NOT NULL DEFAULT '',
                created_at INTEGER NOT NULL,
                last_login_at INTEGER
            );
            CREATE TABLE sessions (
                token_hash TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                created_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL,
                last_seen_at INTEGER NOT NULL
            );
            CREATE INDEX sessions_user ON sessions(user_id);
            CREATE TABLE tokens (
                token_hash TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                purpose TEXT NOT NULL,
                expires_at INTEGER NOT NULL
            );
            CREATE TABLE factories (
                id INTEGER PRIMARY KEY,
                public_id TEXT NOT NULL UNIQUE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                title TEXT NOT NULL,
                description TEXT NOT NULL DEFAULT '',
                map TEXT,
                map_custom TEXT NOT NULL DEFAULT '',
                mods_json TEXT NOT NULL DEFAULT '[]',
                data BLOB NOT NULL,
                data_size INTEGER NOT NULL,
                page_count INTEGER NOT NULL DEFAULT 0,
                node_count INTEGER NOT NULL DEFAULT 0,
                building_count INTEGER NOT NULL DEFAULT 0,
                is_public INTEGER NOT NULL DEFAULT 0,
                views INTEGER NOT NULL DEFAULT 0,
                copies INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL,
                shared_at INTEGER,
                removed_at INTEGER,
                removed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
                removed_reason TEXT
            );
            CREATE INDEX factories_user ON factories(user_id, updated_at);
            CREATE INDEX factories_public ON factories(is_public, removed_at, shared_at);
            CREATE TABLE factory_mods (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                mod_id TEXT NOT NULL,
                ref TEXT NOT NULL DEFAULT '',
                name TEXT NOT NULL DEFAULT '',
                logo TEXT NOT NULL DEFAULT '',
                PRIMARY KEY (factory_id, mod_id)
            );
            CREATE INDEX factory_mods_mod ON factory_mods(mod_id);
            CREATE TABLE reports (
                id INTEGER PRIMARY KEY,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                reporter_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                reason TEXT NOT NULL,
                created_at INTEGER NOT NULL,
                resolved_at INTEGER,
                resolved_by INTEGER REFERENCES users(id) ON DELETE SET NULL
            );
            CREATE INDEX reports_open ON reports(resolved_at, created_at);
            CREATE TABLE admin_log (
                id INTEGER PRIMARY KEY,
                admin_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                action TEXT NOT NULL,
                target TEXT NOT NULL,
                detail TEXT NOT NULL DEFAULT '',
                created_at INTEGER NOT NULL
            );
            CREATE TABLE rate_limits (
                key TEXT NOT NULL,
                ts INTEGER NOT NULL
            );
            CREATE INDEX rate_limits_key ON rate_limits(key, ts);
            CREATE TABLE mod_cache (
                key TEXT PRIMARY KEY,
                json TEXT NOT NULL,
                fetched_at INTEGER NOT NULL
            );
        SQL,
        2 => <<<SQL
            ALTER TABLE factories ADD COLUMN visibility TEXT NOT NULL DEFAULT 'private';
            UPDATE factories SET visibility = 'public' WHERE is_public = 1;
            CREATE INDEX factories_visibility ON factories(visibility, removed_at, shared_at);
            ALTER TABLE factories ADD COLUMN rating_count INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE factories ADD COLUMN rating_sum INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE ratings (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                stars INTEGER NOT NULL CHECK (stars BETWEEN 1 AND 5),
                created_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL,
                PRIMARY KEY (factory_id, user_id)
            );
            CREATE INDEX ratings_user ON ratings(user_id);
            CREATE TABLE roles (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL UNIQUE COLLATE NOCASE,
                permissions TEXT NOT NULL DEFAULT '[]',
                created_at INTEGER NOT NULL
            );
            ALTER TABLE users ADD COLUMN role_id INTEGER REFERENCES roles(id) ON DELETE SET NULL;
            INSERT INTO roles (name, permissions, created_at) VALUES
                ('Administrator', '["log.view","factories.remove","factories.delete","factories.view_private","reports.manage","ratings.manage","users.view","users.ban","roles.manage"]', strftime('%s','now')),
                ('Moderator', '["log.view","factories.remove","reports.manage","ratings.manage","users.ban"]', strftime('%s','now'));
        SQL,
        3 => <<<SQL
            ALTER TABLE factories ADD COLUMN thumb_version INTEGER;
            ALTER TABLE factories ADD COLUMN products_json TEXT NOT NULL DEFAULT '[]';
            CREATE TABLE factory_products (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                item_class TEXT NOT NULL,
                name TEXT NOT NULL DEFAULT '',
                icon TEXT NOT NULL DEFAULT '',
                PRIMARY KEY (factory_id, item_class)
            );
            CREATE INDEX factory_products_item ON factory_products(item_class);
        SQL,
        4 => <<<SQL
            ALTER TABLE users ADD COLUMN autosave_seconds INTEGER NOT NULL DEFAULT 0;
        SQL,
        5 => <<<SQL
            CREATE TABLE settings (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            );
            UPDATE roles SET permissions = replace(permissions, ']', ',"settings.manage"]')
                WHERE name = 'Administrator' AND permissions NOT LIKE '%settings.manage%';
        SQL,
        // version history, game version + tags, "based on", comments, bookmarks, follows
        6 => <<<SQL
            ALTER TABLE factories ADD COLUMN game_version TEXT NOT NULL DEFAULT '';
            ALTER TABLE factories ADD COLUMN tags_json TEXT NOT NULL DEFAULT '[]';
            ALTER TABLE factories ADD COLUMN based_on_id INTEGER REFERENCES factories(id) ON DELETE SET NULL;
            ALTER TABLE factories ADD COLUMN comment_count INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE factories ADD COLUMN bookmark_count INTEGER NOT NULL DEFAULT 0;
            CREATE INDEX factories_based_on ON factories(based_on_id);
            CREATE TABLE factory_tags (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                tag TEXT NOT NULL,
                PRIMARY KEY (factory_id, tag)
            );
            CREATE INDEX factory_tags_tag ON factory_tags(tag);
            CREATE TABLE factory_revisions (
                id INTEGER PRIMARY KEY,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                data BLOB NOT NULL,
                data_size INTEGER NOT NULL,
                page_count INTEGER NOT NULL DEFAULT 0,
                building_count INTEGER NOT NULL DEFAULT 0,
                saved_at INTEGER NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE INDEX factory_revisions_factory ON factory_revisions(factory_id, created_at);
            CREATE TABLE comments (
                id INTEGER PRIMARY KEY,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                body TEXT NOT NULL,
                created_at INTEGER NOT NULL,
                edited_at INTEGER,
                removed_at INTEGER,
                removed_by INTEGER REFERENCES users(id) ON DELETE SET NULL
            );
            CREATE INDEX comments_factory ON comments(factory_id, created_at);
            CREATE INDEX comments_user ON comments(user_id);
            ALTER TABLE reports ADD COLUMN comment_id INTEGER REFERENCES comments(id) ON DELETE CASCADE;
            CREATE TABLE bookmarks (
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                created_at INTEGER NOT NULL,
                PRIMARY KEY (user_id, factory_id)
            );
            CREATE INDEX bookmarks_factory ON bookmarks(factory_id);
            CREATE TABLE follows (
                follower_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                followee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                created_at INTEGER NOT NULL,
                PRIMARY KEY (follower_id, followee_id)
            );
            CREATE INDEX follows_followee ON follows(followee_id);
            ALTER TABLE users ADD COLUMN feed_seen_at INTEGER NOT NULL DEFAULT 0;
            UPDATE roles SET permissions = json_insert(json_insert(permissions, '$[#]', 'comments.manage'), '$[#]', 'sessions.manage')
                WHERE name = 'Administrator' AND json_valid(permissions);
            UPDATE roles SET permissions = json_insert(permissions, '$[#]', 'comments.manage')
                WHERE name = 'Moderator' AND json_valid(permissions);
        SQL,
        // notifications + weekly digest, resource/power stats, featured factories, collections
        7 => <<<SQL
            CREATE TABLE notifications (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                type TEXT NOT NULL,
                actor_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
                factory_id INTEGER REFERENCES factories(id) ON DELETE CASCADE,
                data_json TEXT NOT NULL DEFAULT '{}',
                created_at INTEGER NOT NULL,
                read_at INTEGER
            );
            CREATE INDEX notifications_user ON notifications(user_id, id);
            ALTER TABLE users ADD COLUMN digest_weekly INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE users ADD COLUMN digest_sent_at INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE users ADD COLUMN lang TEXT NOT NULL DEFAULT 'de';
            ALTER TABLE factories ADD COLUMN stats_json TEXT NOT NULL DEFAULT '{}';
            ALTER TABLE factories ADD COLUMN power_use REAL NOT NULL DEFAULT 0;
            CREATE TABLE factory_resources (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                item_class TEXT NOT NULL,
                name TEXT NOT NULL DEFAULT '',
                icon TEXT NOT NULL DEFAULT '',
                rate REAL NOT NULL DEFAULT 0,
                PRIMARY KEY (factory_id, item_class)
            );
            CREATE INDEX factory_resources_item ON factory_resources(item_class);
            ALTER TABLE factories ADD COLUMN featured_at INTEGER;
            ALTER TABLE factories ADD COLUMN featured_by INTEGER REFERENCES users(id) ON DELETE SET NULL;
            ALTER TABLE factories ADD COLUMN featured_note TEXT NOT NULL DEFAULT '';
            CREATE INDEX factories_featured ON factories(featured_at);
            CREATE TABLE collections (
                id INTEGER PRIMARY KEY,
                public_id TEXT NOT NULL UNIQUE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                title TEXT NOT NULL,
                description TEXT NOT NULL DEFAULT '',
                visibility TEXT NOT NULL DEFAULT 'private',
                created_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL
            );
            CREATE INDEX collections_user ON collections(user_id, updated_at);
            CREATE TABLE collection_items (
                collection_id INTEGER NOT NULL REFERENCES collections(id) ON DELETE CASCADE,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                position INTEGER NOT NULL DEFAULT 0,
                added_at INTEGER NOT NULL,
                PRIMARY KEY (collection_id, factory_id)
            );
            CREATE INDEX collection_items_factory ON collection_items(factory_id);
            UPDATE roles SET permissions = json_insert(permissions, '$[#]', 'factories.feature')
                WHERE name = 'Administrator' AND json_valid(permissions);
        SQL,
        // alternate recipes, comment replies, notification settings, challenges, two-factor login
        8 => <<<SQL
            ALTER TABLE users ADD COLUMN alt_recipes_json TEXT NOT NULL DEFAULT '[]';
            CREATE TABLE factory_alt_recipes (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                recipe_class TEXT NOT NULL,
                PRIMARY KEY (factory_id, recipe_class)
            );
            CREATE INDEX factory_alt_recipes_recipe ON factory_alt_recipes(recipe_class);
            ALTER TABLE comments ADD COLUMN parent_id INTEGER REFERENCES comments(id) ON DELETE CASCADE;
            CREATE INDEX comments_parent ON comments(parent_id);
            ALTER TABLE users ADD COLUMN notify_prefs_json TEXT NOT NULL DEFAULT '{}';
            CREATE TABLE challenges (
                id INTEGER PRIMARY KEY,
                title TEXT NOT NULL,
                description TEXT NOT NULL DEFAULT '',
                starts_at INTEGER NOT NULL,
                submit_until INTEGER NOT NULL,
                vote_until INTEGER NOT NULL,
                created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
                created_at INTEGER NOT NULL,
                closed_at INTEGER,
                winner_factory_id INTEGER REFERENCES factories(id) ON DELETE SET NULL
            );
            CREATE TABLE challenge_entries (
                challenge_id INTEGER NOT NULL REFERENCES challenges(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                submitted_at INTEGER NOT NULL,
                PRIMARY KEY (challenge_id, user_id)
            );
            CREATE TABLE challenge_votes (
                challenge_id INTEGER NOT NULL REFERENCES challenges(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                voted_at INTEGER NOT NULL,
                PRIMARY KEY (challenge_id, user_id)
            );
            ALTER TABLE users ADD COLUMN totp_secret TEXT;
            ALTER TABLE users ADD COLUMN totp_enabled_at INTEGER;
            ALTER TABLE users ADD COLUMN totp_recovery_json TEXT NOT NULL DEFAULT '[]';
            ALTER TABLE users ADD COLUMN totp_last_step INTEGER NOT NULL DEFAULT 0;
            UPDATE roles SET permissions = json_insert(permissions, '$[#]', 'challenges.manage')
                WHERE name = 'Administrator' AND json_valid(permissions);
        SQL,
        // trash, co-authors, update subscriptions, change notes, Steam login, report categories
        9 => <<<SQL
            ALTER TABLE factories ADD COLUMN deleted_at INTEGER;
            ALTER TABLE factories ADD COLUMN deleted_visibility TEXT;
            ALTER TABLE factories ADD COLUMN updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL;
            CREATE INDEX factories_deleted ON factories(deleted_at);
            CREATE TABLE factory_coauthors (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                added_at INTEGER NOT NULL,
                PRIMARY KEY (factory_id, user_id)
            );
            CREATE INDEX factory_coauthors_user ON factory_coauthors(user_id);
            CREATE TABLE factory_subscriptions (
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                created_at INTEGER NOT NULL,
                PRIMARY KEY (user_id, factory_id)
            );
            CREATE INDEX factory_subscriptions_factory ON factory_subscriptions(factory_id);
            CREATE TABLE factory_changes (
                id INTEGER PRIMARY KEY,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                note TEXT NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE INDEX factory_changes_factory ON factory_changes(factory_id, created_at);
            ALTER TABLE users ADD COLUMN steam_id TEXT;
            CREATE UNIQUE INDEX users_steam ON users(steam_id);
            CREATE TABLE steam_pending (
                token_hash TEXT PRIMARY KEY,
                steam_id TEXT NOT NULL,
                expires_at INTEGER NOT NULL
            );
            ALTER TABLE reports ADD COLUMN category TEXT NOT NULL DEFAULT 'other';
        SQL,
        // challenges in German and English (title/description = German)
        10 => <<<SQL
            ALTER TABLE challenges ADD COLUMN title_en TEXT NOT NULL DEFAULT '';
            ALTER TABLE challenges ADD COLUMN description_en TEXT NOT NULL DEFAULT '';
        SQL,
        // admins edit user accounts
        11 => <<<SQL
            UPDATE roles SET permissions = json_insert(permissions, '$[#]', 'users.edit')
                WHERE name = 'Administrator' AND json_valid(permissions);
        SQL,
        // devices, timed bans, warnings, internal notes, announcements, daily view counts
        12 => <<<SQL
            ALTER TABLE sessions ADD COLUMN user_agent TEXT NOT NULL DEFAULT '';
            ALTER TABLE sessions ADD COLUMN ip TEXT NOT NULL DEFAULT '';
            ALTER TABLE users ADD COLUMN banned_until INTEGER;
            CREATE INDEX users_banned_until ON users(banned_until) WHERE banned_until IS NOT NULL;
            ALTER TABLE users ADD COLUMN admin_note TEXT NOT NULL DEFAULT '';
            CREATE TABLE user_warnings (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                admin_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                reason TEXT NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE INDEX user_warnings_user ON user_warnings(user_id);
            CREATE TABLE announcements (
                id INTEGER PRIMARY KEY,
                text_de TEXT NOT NULL,
                text_en TEXT NOT NULL,
                link_url TEXT,
                level TEXT NOT NULL DEFAULT 'info',
                starts_at INTEGER NOT NULL,
                ends_at INTEGER,
                created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE factory_daily (
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                day INTEGER NOT NULL,
                views INTEGER NOT NULL DEFAULT 0,
                copies INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (factory_id, day)
            ) WITHOUT ROWID;
        SQL,
        // Steam registration suggests the user name from the public Steam profile
        13 => <<<SQL
            ALTER TABLE steam_pending ADD COLUMN persona TEXT NOT NULL DEFAULT '';
        SQL,
        // templates, screenshots, web push
        14 => <<<SQL
            ALTER TABLE factories ADD COLUMN is_template INTEGER NOT NULL DEFAULT 0;
            CREATE INDEX factories_template ON factories(is_template) WHERE is_template = 1;
            CREATE TABLE factory_screens (
                id INTEGER PRIMARY KEY,
                factory_id INTEGER NOT NULL REFERENCES factories(id) ON DELETE CASCADE,
                user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                file TEXT NOT NULL,
                width INTEGER NOT NULL,
                height INTEGER NOT NULL,
                bytes INTEGER NOT NULL,
                caption TEXT NOT NULL DEFAULT '',
                sort INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL
            );
            CREATE INDEX factory_screens_factory ON factory_screens(factory_id);
            CREATE TABLE push_subscriptions (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                endpoint TEXT NOT NULL UNIQUE,
                p256dh TEXT NOT NULL DEFAULT '',
                auth TEXT NOT NULL DEFAULT '',
                created_at INTEGER NOT NULL,
                last_ok_at INTEGER,
                fails INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX push_subscriptions_user ON push_subscriptions(user_id);
        SQL,
    ];
    foreach ($steps as $v => $sql) {
        if ($version < $v) {
            $pdo->beginTransaction();
            $pdo->exec($sql);
            $pdo->exec('PRAGMA user_version = ' . $v);
            $pdo->commit();
        }
    }
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

/* ------------------------------------------------------------------ site settings (admin panel) */

/**
 * editable settings (admin panel → Einstellungen):
 *   int:  key => ['int', default, min, max]
 *   list: key => ['list', default (comma separated), max entries, max length of one entry]
 */
const SETTINGS = [
    'collab_max_clients'        => ['int', 4, 1, 20],
    'collab_max_rooms'          => ['int', 20, 1, 500],
    'collab_max_rooms_per_user' => ['int', 3, 1, 50],
    'revisions_keep'            => ['int', 20, 1, 100],
    'game_versions'             => ['list', '1.1, 1.0', 20, 20],
    'comment_blocklist'         => ['list', '', 300, 40],
    'new_account_comments'      => ['int', 5, 1, 100],
];

function setting(string $key): int|string
{
    $def = SETTINGS[$key];
    $v = settings_stored()[$key] ?? null;
    if ($def[0] === 'int') {
        return $v === null ? $def[1] : (int) $v;
    }
    return $v ?? $def[1];
}

/** a list setting as array (trimmed, without empty entries) */
function setting_list(string $key): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) setting($key))), fn ($x) => $x !== ''));
}

/** stored values, read once per request ($reload after a change) */
function settings_stored(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (q('SELECT key, value FROM settings')->fetchAll() as $r) {
            $cache[$r['key']] = $r['value'];
        }
    }
    return $cache;
}

/* ------------------------------------------------------------------ http */

final class HttpError extends Exception
{
    public function __construct(public int $status, string $message, public array $extra = [])
    {
        parent::__construct($message);
    }
}

function fail(int $status, string $message, array $extra = []): never
{
    throw new HttpError($status, t($message), $extra);
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array
{
    static $b = null;
    if ($b === null) {
        $raw = file_get_contents('php://input') ?: '';
        if (strlen($raw) > MAX_FACTORY_BYTES + 200_000) {
            fail(413, 'Die Daten sind zu groß.');
        }
        $b = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($b)) {
            fail(400, 'Ungültige Anfrage.');
        }
    }
    return $b;
}

function str_in(array $src, string $key, int $max, bool $required = false, string $label = ''): string
{
    $v = $src[$key] ?? '';
    if (!is_string($v)) {
        fail(422, t('{label} ist ungültig.', ['label' => t($label ?: $key)]));
    }
    $v = trim(str_replace("\r\n", "\n", $v));
    // strip control chars except newline/tab
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    if ($required && $v === '') {
        fail(422, t('{label} fehlt.', ['label' => t($label ?: $key)]));
    }
    if (mb_strlen($v) > $max) {
        fail(422, t('{label} ist zu lang (max. {max} Zeichen).', ['label' => t($label ?: $key), 'max' => $max]));
    }
    return $v;
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** Allows $max hits per $window seconds for $key; throws 429 otherwise. */
function rate_limit(string $key, int $max, int $window): void
{
    if (!rate_allow($key, $max, $window)) {
        fail(429, 'Zu viele Versuche. Bitte warte ein paar Minuten.');
    }
}

/** Records a hit and returns whether it was within the limit. */
function rate_allow(string $key, int $max, int $window): bool
{
    $now = time();
    if (random_int(1, 50) === 1) {
        q('DELETE FROM rate_limits WHERE ts < ?', [$now - 86400]);
    }
    $count = (int) q('SELECT COUNT(*) FROM rate_limits WHERE key = ? AND ts > ?', [$key, $now - $window])->fetchColumn();
    if ($count >= $max) {
        return false;
    }
    q('INSERT INTO rate_limits (key, ts) VALUES (?, ?)', [$key, $now]);
    return true;
}

function random_token(int $bytes = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function public_id(): string
{
    $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $id = '';
    for ($i = 0; $i < 10; $i++) {
        $id .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $id;
}

/* ------------------------------------------------------------------ auth */

function current_user(): ?array
{
    static $loaded = false, $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    if (!is_string($token) || strlen($token) < 20) {
        return null;
    }
    $hash = hash('sha256', $token);
    $now = time();
    $u = row(
        'SELECT u.*, s.last_seen_at AS session_seen FROM sessions s JOIN users u ON u.id = s.user_id
         WHERE s.token_hash = ? AND s.expires_at > ?',
        [$hash, $now]
    );
    if ($u === null || $u['banned_at'] !== null) {
        return null;
    }
    if ($now - (int) $u['session_seen'] > 3600) {
        q('UPDATE sessions SET last_seen_at = ?, expires_at = ? WHERE token_hash = ?', [$now, $now + SESSION_DAYS * 86400, $hash]);
        set_session_cookie($token);
    }
    $user = $u;
    return $user;
}

/** Superadmins come from config admin_emails, and only with a confirmed e-mail address. They hold every permission. */
function is_superadmin(array $u): bool
{
    $admins = array_map('mb_strtolower', config()['admin_emails'] ?? []);
    return $u['email_verified_at'] !== null && in_array(mb_strtolower($u['email']), $admins, true);
}

/** @return list<string> permissions of the user (staff rights need a confirmed e-mail address) */
function permissions_of(array $u): array
{
    static $cache = [];
    $key = (int) $u['id'] . ':' . ($u['role_id'] ?? '');
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    if (is_superadmin($u)) {
        return $cache[$key] = array_keys(PERMISSIONS);
    }
    if ($u['email_verified_at'] === null || empty($u['role_id'])) {
        return $cache[$key] = [];
    }
    $role = row('SELECT permissions FROM roles WHERE id = ?', [$u['role_id']]);
    $perms = $role ? (json_decode($role['permissions'], true) ?: []) : [];
    return $cache[$key] = array_values(array_intersect(array_keys(PERMISSIONS), $perms));
}

function can(?array $u, string $permission): bool
{
    return $u !== null && in_array($permission, permissions_of($u), true);
}

function require_user(): array
{
    $u = current_user();
    if ($u === null) {
        fail(401, 'Bitte melde dich an.');
    }
    return $u;
}

function require_perm(string ...$anyOf): array
{
    $u = require_user();
    foreach ($anyOf as $p) {
        if (can($u, $p)) {
            return $u;
        }
    }
    fail(403, 'Dafür fehlt dir die Berechtigung.');
}

function set_session_cookie(string $token, int $days = SESSION_DAYS): void
{
    setcookie(SESSION_COOKIE, $token, [
        'expires' => $days > 0 ? time() + $days * 86400 : time() - 3600,
        'path' => '/',
        // from the configured address, not the request: a TLS proxy in front must not drop the flag
        'secure' => !str_starts_with((string) config()['site_url'], 'http://'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function start_session(int $userId): void
{
    $token = random_token();
    $now = time();
    // browser and shortened IP address: shown to the user under "Angemeldete Geräte"
    q('INSERT INTO sessions (token_hash, user_id, created_at, expires_at, last_seen_at, user_agent, ip) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [hash('sha256', $token), $userId, $now, $now + SESSION_DAYS * 86400, $now,
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300), function_exists('short_ip') ? short_ip(client_ip()) : '']);
    q('DELETE FROM sessions WHERE expires_at < ?', [$now]);
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [$now, $userId]);
    set_session_cookie($token);
}

function user_public(array $u): array
{
    return [
        'id' => (int) $u['id'],
        'username' => $u['username'],
        'bio' => $u['bio'],
        'created_at' => (int) $u['created_at'],
    ];
}

function user_self(array $u): array
{
    return user_public($u) + [
        'email' => $u['email'],
        'email_verified' => $u['email_verified_at'] !== null,
        'is_superadmin' => is_superadmin($u),
        'role' => !empty($u['role_id']) ? (row('SELECT name FROM roles WHERE id = ?', [$u['role_id']])['name'] ?? null) : null,
        'permissions' => permissions_of($u),
        'is_admin' => permissions_of($u) !== [],   // shows the staff area
        'autosave_seconds' => (int) ($u['autosave_seconds'] ?? 0),
        'digest_weekly' => (bool) ($u['digest_weekly'] ?? false),
        'alt_recipes' => json_decode($u['alt_recipes_json'] ?? '[]', true) ?: [],
        'notify_prefs' => (object) (json_decode($u['notify_prefs_json'] ?? '{}', true) ?: []),
        'two_factor' => !empty($u['totp_enabled_at']),
        'steam_linked' => !empty($u['steam_id']),
    ];
}

/* ------------------------------------------------------------------ mail */

function send_mail(string $to, string $subject, string $text): bool
{
    $cfg = config();
    $from = $cfg['mail_from'];
    if (preg_match('/[\r\n]/', $to . $from) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $fromHeader = '=?UTF-8?B?' . base64_encode($cfg['site_name']) . '?= <' . $from . '>';
    $body = quoted_printable_encode(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $text));

    // Plesk blocks sendmail for PHP scripts on this server: send through the authenticated mailbox when configured
    if (($cfg['smtp_password'] ?? '') !== '') {
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
        $message = implode("\r\n", [
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'From: ' . $fromHeader,
            'To: <' . $to . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            'Auto-Submitted: auto-generated',
            '',
            $body,
        ]);
        try {
            smtp_send($cfg, $from, $to, $message);
            mail_status(true);
            return true;
        } catch (Throwable $e) {
            mail_status(false, 'SMTP: ' . $e->getMessage());
            return false;
        }
    }

    $headers = [
        'From' => $fromHeader,
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'quoted-printable',
        'MIME-Version' => '1.0',
        'Auto-Submitted' => 'auto-generated',
    ];
    $ok = mail($to, $encodedSubject, $body, $headers, '-f' . $from);
    mail_status($ok, $ok ? '' : 'mail() refused (no smtp_password in config.php): ' . $subject);
    return $ok;
}

/** last successful / failed e-mail for the system status (never with the recipient) */
function mail_status(bool $ok, string $error = ''): void
{
    try {
        $set = fn (string $k, string $v) => q('INSERT INTO settings (key, value, updated_at) VALUES (?, ?, ?)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at', [$k, $v, time()]);
        if ($ok) {
            $set('mail_last_ok', (string) time());
        } else {
            $set('mail_last_fail', (string) time());
            $set('mail_last_error', mb_substr($error, 0, 300));
            app_error('mail: ' . $error);
        }
    } catch (Throwable) {
        // status only
    }
}

/** PHP error log + data/errors.log (shown in the admin "System" tab, rotated at 256 KB) */
function app_error(string $message): void
{
    error_log('[satisfactory] ' . $message);
    $file = APP_ROOT . '/data/errors.log';
    if (is_file($file) && filesize($file) > 262144) {
        @rename($file, $file . '.1');
    }
    $line = date('c') . "\t" . str_replace(["\r", "\n", "\t"], ' ', mb_substr($message, 0, 1000)) . "\n";
    $new = !is_file($file);
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    if ($new) {
        @chmod($file, 0600);
    }
}

/** Minimal SMTP client: STARTTLS (or implicit TLS) + AUTH LOGIN. Error messages never contain the credentials. */
function smtp_send(array $cfg, string $from, string $to, string $message): void
{
    $host = (string) ($cfg['smtp_host'] ?? 'localhost');
    $port = (int) ($cfg['smtp_port'] ?? 587);
    $secure = (string) ($cfg['smtp_secure'] ?? 'tls');   // tls = STARTTLS, ssl = implicit TLS, none
    $user = (string) ($cfg['smtp_user'] ?? $from);
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    // on localhost the certificate is issued for the mail host name, not "localhost"
    $ctx = stream_context_create(['ssl' => ['verify_peer' => !$local, 'verify_peer_name' => !$local, 'allow_self_signed' => $local]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("connect $host:$port: $errstr");
    }
    stream_set_timeout($fp, 20);
    $step = function (?string $line, array $expect, string $label) use ($fp): string {
        if ($line !== null) {
            fwrite($fp, $line . "\r\n");
        }
        $resp = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        if (!in_array((int) substr($resp, 0, 3), $expect, true)) {
            throw new RuntimeException("$label: " . trim($resp ?: 'no answer'));
        }
        return $resp;
    };
    try {
        $helo = parse_url((string) config()['site_url'], PHP_URL_HOST) ?: 'localhost';
        $step(null, [220], 'greeting');
        $step("EHLO $helo", [250], 'EHLO');
        if ($secure === 'tls') {
            $step('STARTTLS', [220], 'STARTTLS');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('TLS handshake failed');
            }
            $step("EHLO $helo", [250], 'EHLO after STARTTLS');
        }
        $step('AUTH LOGIN', [334], 'AUTH');
        $step(base64_encode($user), [334], 'AUTH user');
        $step(base64_encode((string) $cfg['smtp_password']), [235], 'AUTH password');
        $step("MAIL FROM:<$from>", [250], 'MAIL FROM');
        $step("RCPT TO:<$to>", [250, 251], 'RCPT TO');
        $step('DATA', [354], 'DATA');
        $data = preg_replace('/^\./m', '..', $message);   // dot-stuffing
        $step($data . "\r\n.", [250], 'message');
        fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

function create_token(int $userId, string $purpose, int $ttl): string
{
    $token = random_token();
    q('DELETE FROM tokens WHERE user_id = ? AND purpose = ?', [$userId, $purpose]);
    q('INSERT INTO tokens (token_hash, user_id, purpose, expires_at) VALUES (?, ?, ?, ?)',
        [hash('sha256', $token), $userId, $purpose, time() + $ttl]);
    return $token;
}

function consume_token(string $token, string $purpose): ?int
{
    $hash = hash('sha256', $token);
    $r = row('SELECT user_id FROM tokens WHERE token_hash = ? AND purpose = ? AND expires_at > ?', [$hash, $purpose, time()]);
    if ($r === null) {
        return null;
    }
    q('DELETE FROM tokens WHERE token_hash = ?', [$hash]);
    return (int) $r['user_id'];
}

function send_verification_mail(array $u): void
{
    $token = create_token((int) $u['id'], 'verify', 7 * 86400);
    $url = config()['site_url'] . '/konto/bestaetigen?token=' . urlencode($token);
    if (lang() === 'en') {
        send_mail($u['email'], 'Please confirm your e-mail address', <<<TXT
            Hello {$u['username']},

            please confirm your e-mail address for Satisfactory Architect:

            $url

            The link is valid for 7 days. If you did not sign up, you can ignore this e-mail.
            TXT);
        return;
    }
    send_mail($u['email'], 'Bitte bestätige deine E-Mail-Adresse', <<<TXT
        Hallo {$u['username']},

        bitte bestätige deine E-Mail-Adresse für Satisfactory Architect:

        $url

        Der Link ist 7 Tage gültig. Wenn du dich nicht registriert hast, kannst du diese E-Mail ignorieren.
        TXT);
}

/* ------------------------------------------------------------------ admin log */

function admin_log(array $admin, string $action, string $target, string $detail = ''): void
{
    q('INSERT INTO admin_log (admin_id, action, target, detail, created_at) VALUES (?, ?, ?, ?, ?)',
        [$admin['id'], $action, $target, $detail, time()]);
}
