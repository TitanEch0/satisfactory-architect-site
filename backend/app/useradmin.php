<?php
declare(strict_types=1);

/*
 * Admin: edit user accounts (permission users.edit, schema v11) – name, e-mail, confirmation, profile text,
 * password-reset link, reset two-factor login, unlink Steam, log out everywhere, delete the account.
 * Superadmins (config.php) cannot be changed here; team members only by someone who manages roles
 * (guard_staff_target in api.php). Every change goes into the admin log.
 * Loaded by api.php; the routes are in dispatch() there.
 */

/** details for the edit dialog */
function admin_user_out(array $u): array
{
    $id = (int) $u['id'];
    $count = fn (string $sql) => (int) q($sql, [$id])->fetchColumn();
    return [
        'id' => $id,
        'username' => $u['username'],
        'email' => $u['email'],
        'email_verified' => $u['email_verified_at'] !== null,
        'bio' => $u['bio'],
        'created_at' => (int) $u['created_at'],
        'last_login_at' => $u['last_login_at'] !== null ? (int) $u['last_login_at'] : null,
        'is_superadmin' => is_superadmin($u),
        'role_id' => $u['role_id'] !== null ? (int) $u['role_id'] : null,
        'banned' => $u['banned_at'] !== null,
        'ban_reason' => $u['ban_reason'],
        'banned_until' => !empty($u['banned_until']) ? (int) $u['banned_until'] : null,
        'admin_note' => (string) ($u['admin_note'] ?? ''),
        'warnings' => user_warnings($id),
        'two_factor' => !empty($u['totp_enabled_at']),
        'steam_linked' => !empty($u['steam_id']),
        'lang' => $u['lang'] ?? 'de',
        'sessions' => $count('SELECT COUNT(*) FROM sessions WHERE user_id = ? AND expires_at > ' . time()),
        'factories' => $count('SELECT COUNT(*) FROM factories WHERE user_id = ? AND deleted_at IS NULL'),
        'comments' => $count('SELECT COUNT(*) FROM comments WHERE user_id = ? AND removed_at IS NULL'),
        'ratings' => $count('SELECT COUNT(*) FROM ratings WHERE user_id = ?'),
    ];
}

/** the target account, checked against the rules for staff accounts */
function editable_user(string $id): array
{
    $admin = require_perm('users.edit');
    $u = find_user($id);
    guard_staff_target($admin, $u);
    return [$admin, $u];
}

function h_admin_user_get(string $id): never
{
    require_perm('users.edit');
    json_out(['user' => admin_user_out(find_user($id))]);
}

/** body {username?, email?, email_verified?, bio?, admin_note?} – the account owner gets a security e-mail (not for the note) */
function h_admin_user_update(string $id): never
{
    [$admin, $u] = editable_user($id);
    $b = body();
    $sets = [];
    $params = [];
    $changes = [];
    $told = [];   // [German, English] for the security e-mail
    if (array_key_exists('username', $b)) {
        $name = str_in($b, 'username', 24, true, 'Benutzername');
        if (!preg_match('/^[A-Za-z0-9_\-]{3,24}$/', $name)) {
            fail(422, 'Der Benutzername darf nur Buchstaben, Zahlen, _ und - enthalten (3–24 Zeichen).');
        }
        if ($name !== $u['username']) {
            if (row('SELECT 1 FROM users WHERE username = ? AND id != ?', [$name, $u['id']])) {
                fail(409, 'Dieser Benutzername ist bereits vergeben.');
            }
            $sets[] = 'username = ?';
            $params[] = $name;
            $changes[] = 'Name: ' . $u['username'] . ' → ' . $name;
            $told[] = ['Benutzername in „' . $name . '“', 'user name to "' . $name . '"'];
        }
    }
    $emailChanged = false;
    if (array_key_exists('email', $b)) {
        $email = str_in($b, 'email', 190, true, 'E-Mail');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fail(422, 'Bitte gib eine gültige E-Mail-Adresse ein.');
        }
        if ($email !== $u['email']) {
            if (row('SELECT 1 FROM users WHERE email = ? AND id != ?', [$email, $u['id']])) {
                fail(409, 'Diese E-Mail-Adresse wird bereits verwendet.');
            }
            // the addresses in config admin_emails make an account superadmin: only a superadmin may hand them out
            if (in_array(mb_strtolower($email), array_map('mb_strtolower', config()['admin_emails'] ?? []), true) && !is_superadmin($admin)) {
                fail(403, 'Diese E-Mail-Adresse ist für Administratoren reserviert.');
            }
            $sets[] = 'email = ?';
            $params[] = $email;
            $emailChanged = true;
            $changes[] = 'E-Mail geändert';
            $told[] = ['E-Mail-Adresse in ' . mask_email($email), 'e-mail address to ' . mask_email($email)];
        }
    }
    if (array_key_exists('email_verified', $b)) {
        if (!is_bool($b['email_verified'])) {
            fail(422, 'Ungültige Einstellung.');
        }
        $verified = $b['email_verified'];
        $targetEmail = $emailChanged ? $email : (string) $u['email'];
        if ($verified && in_array(mb_strtolower($targetEmail), array_map('mb_strtolower', config()['admin_emails'] ?? []), true) && !is_superadmin($admin)) {
            fail(403, 'Diese E-Mail-Adresse ist für Administratoren reserviert.');
        }
        if ($verified !== ($u['email_verified_at'] !== null) || $emailChanged) {
            $sets[] = 'email_verified_at = ?';
            $params[] = $verified ? time() : null;
            $changes[] = $verified ? 'E-Mail als bestätigt markiert' : 'E-Mail-Bestätigung zurückgesetzt';
        }
    } elseif ($emailChanged) {
        // a new address has to be confirmed again unless the admin says otherwise
        $sets[] = 'email_verified_at = NULL';
    }
    if (array_key_exists('bio', $b)) {
        $bio = str_in($b, 'bio', 1000, false, 'Profiltext');
        if ($bio !== (string) $u['bio']) {
            $sets[] = 'bio = ?';
            $params[] = $bio;
            $changes[] = 'Profiltext geändert';
            $told[] = ['Profiltext', 'profile text'];
        }
    }
    if (array_key_exists('admin_note', $b)) {
        $note = str_in($b, 'admin_note', 2000, false, 'Interne Notiz');
        if ($note !== (string) $u['admin_note']) {
            $sets[] = 'admin_note = ?';
            $params[] = $note;
            $changes[] = 'Interne Notiz geändert';
        }
    }
    if ($sets) {
        $params[] = $u['id'];
        q('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
        if ($emailChanged) {
            q("DELETE FROM tokens WHERE user_id = ? AND purpose IN ('reset', 'verify')", [$u['id']]);
        }
        admin_log($admin, 'user.edit', $u['username'], implode(', ', $changes));
        if ($told) {
            $what = [implode(', ', array_column($told, 0)), implode(', ', array_column($told, 1))];
            // an e-mail change goes to the old address, which was the confirmed one
            security_mail($u, 'admin', ['what' => $what], $emailChanged && $u['email_verified_at'] !== null ? $u['email'] : null);
        }
    }
    json_out(['user' => admin_user_out(find_user($id))]);
}

/** e-mail with a link to set a new password (in the user's language), valid 1 hour */
function h_admin_user_reset_mail(string $id): never
{
    [$admin, $u] = editable_user($id);
    rate_limit('admin-reset:' . $u['id'], 5, 3600);
    $token = create_token((int) $u['id'], 'reset', 3600);
    $url = rtrim((string) config()['site_url'], '/') . '/konto/passwort-zuruecksetzen?token=' . urlencode($token);
    if (($u['lang'] ?? 'de') === 'en') {
        $ok = send_mail($u['email'], 'Set a new password', "Hello {$u['username']},\n\nan administrator of Satisfactory Architect sent you a link to set a new password for your account:\n\n$url\n\nThe link is valid for 1 hour.\n");
    } else {
        $ok = send_mail($u['email'], 'Neues Passwort festlegen', "Hallo {$u['username']},\n\nein Administrator von Satisfactory Architect hat dir einen Link geschickt, mit dem du ein neues Passwort für dein Konto festlegen kannst:\n\n$url\n\nDer Link ist 1 Stunde gültig.\n");
    }
    admin_log($admin, 'user.reset_mail', $u['username']);
    json_out(['ok' => $ok]);
}

function h_admin_user_disable_2fa(string $id): never
{
    [$admin, $u] = editable_user($id);
    q('UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_recovery_json = ?, totp_last_step = 0 WHERE id = ?', ['[]', $u['id']]);
    admin_log($admin, 'user.disable_2fa', $u['username']);
    security_mail($u, 'admin', ['what' => ['Zwei-Faktor-Anmeldung ausgeschaltet', 'two-factor login turned off']]);
    json_out(['user' => admin_user_out(find_user($id))]);
}

function h_admin_user_unlink_steam(string $id): never
{
    [$admin, $u] = editable_user($id);
    q('UPDATE users SET steam_id = NULL WHERE id = ?', [$u['id']]);
    admin_log($admin, 'user.unlink_steam', $u['username']);
    security_mail($u, 'admin', ['what' => ['Steam-Verknüpfung gelöst', 'Steam account unlinked']]);
    json_out(['user' => admin_user_out(find_user($id))]);
}

function h_admin_user_logout(string $id): never
{
    [$admin, $u] = editable_user($id);
    q('DELETE FROM sessions WHERE user_id = ?', [$u['id']]);
    admin_log($admin, 'user.logout', $u['username']);
    security_mail($u, 'admin', ['what' => ['auf allen Geräten abgemeldet', 'logged out on all devices']]);
    json_out(['user' => admin_user_out(find_user($id))]);
}

/** deletes the account with all its factories, comments, ratings … (cannot be undone); body {confirm: username} */
function h_admin_user_delete(string $id): never
{
    [$admin, $u] = editable_user($id);
    if ((body()['confirm'] ?? null) !== $u['username']) {
        fail(422, 'Zur Bestätigung bitte den Benutzernamen eingeben.');
    }
    foreach (q('SELECT public_id FROM factories WHERE user_id = ?', [$u['id']])->fetchAll() as $r) {
        delete_thumbnail($r['public_id']);
    }
    // other people's factories this account rated, commented on or bookmarked: recount after the cascade
    $touched = q('SELECT factory_id FROM ratings WHERE user_id = ? UNION SELECT factory_id FROM comments WHERE user_id = ?
        UNION SELECT factory_id FROM bookmarks WHERE user_id = ?', [$u['id'], $u['id'], $u['id']])->fetchAll(PDO::FETCH_COLUMN);
    q('DELETE FROM users WHERE id = ?', [$u['id']]);
    foreach ($touched as $fid) {
        refresh_rating((int) $fid);
        refresh_comment_count((int) $fid);
        refresh_bookmark_count((int) $fid);
    }
    admin_log($admin, 'user.delete', $u['username']);
    json_out(['ok' => true]);
}
