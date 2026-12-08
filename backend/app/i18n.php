<?php
declare(strict_types=1);

/*
 * German/English for API messages, labels and e-mails.
 * Messages are written in German in the code; t() looks up the English text when the request is English.
 * The language comes from the X-Lang header the site sends (the user's choice), else from Accept-Language.
 */

function lang(): string
{
    static $lang = null;
    if ($lang === null) {
        $h = strtolower((string) ($_SERVER['HTTP_X_LANG'] ?? ''));
        if ($h === 'de' || $h === 'en') {
            $lang = $h;
        } else {
            $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
            $lang = ($accept === '' || str_starts_with($accept, 'de')) ? 'de' : 'en';
        }
    }
    return $lang;
}

/** Translates a German message (with {placeholders}) into the request language. Unknown texts are returned as they are. */
function t(string $de, array $params = []): string
{
    $text = lang() === 'en' ? (I18N_EN[$de] ?? $de) : $de;
    foreach ($params as $k => $v) {
        $text = str_replace('{' . $k . '}', (string) $v, $text);
    }
    return $text;
}

function map_label(?string $key): ?string
{
    if ($key === null) {
        return null;
    }
    $m = MAP_LABELS[$key] ?? null;
    return $m === null ? $key : $m[lang() === 'en' ? 1 : 0];
}

/** @return array<string,string> */
function map_labels(): array
{
    $out = [];
    foreach (array_keys(MAP_LABELS) as $k) {
        $out[$k] = map_label($k);
    }
    return $out;
}

/** @return array<string,string> */
function permission_labels(): array
{
    $out = [];
    foreach (PERMISSIONS as $k => $de) {
        $out[$k] = t($de);
    }
    return $out;
}

const MAP_LABELS = [
    'grass_fields'    => ['Grasfelder (Grass Fields)', 'Grass Fields'],
    'rocky_desert'    => ['Felsige Wüste (Rocky Desert)', 'Rocky Desert'],
    'northern_forest' => ['Nördlicher Wald (Northern Forest)', 'Northern Forest'],
    'dune_desert'     => ['Dünenwüste (Dune Desert)', 'Dune Desert'],
    'mixed'           => ['Mehrere Gebiete', 'Several areas'],
    'custom'          => ['Andere / Mod-Karte', 'Other / modded map'],
];

const I18N_EN = [
    // generic
    'Ungültige Anfrage.' => 'Invalid request.',
    'Interner Fehler. Bitte versuche es später erneut.' => 'Internal error. Please try again later.',
    'Die Daten sind zu groß.' => 'The data is too large.',
    '{label} ist ungültig.' => '{label} is invalid.',
    '{label} fehlt.' => '{label} is missing.',
    '{label} ist zu lang (max. {max} Zeichen).' => '{label} is too long (max. {max} characters).',
    'Zu viele Versuche. Bitte warte ein paar Minuten.' => 'Too many attempts. Please wait a few minutes.',
    'Bitte melde dich an.' => 'Please log in.',
    'Dafür fehlt dir die Berechtigung.' => 'You do not have permission to do that.',
    'Dafür fehlt dir die Berechtigung „{perm}“.' => 'You need the permission "{perm}" for that.',
    'Methode nicht erlaubt.' => 'Method not allowed.',
    'Unbekannter Endpunkt.' => 'Unknown endpoint.',
    'Die Zusammenarbeit ist auf diesem Server nicht eingerichtet.' => 'Collaboration is not set up on this server.',
    // field labels
    'Titel' => 'Title',
    'Beschreibung' => 'Description',
    'Name der Karte' => 'Map name',
    'Benutzername' => 'Username',
    'E-Mail' => 'E-mail',
    'Benutzername oder E-Mail' => 'Username or e-mail',
    'Token' => 'Token',
    'Grund' => 'Reason',
    'Profiltext' => 'Profile text',
    'Name' => 'Name',
    // factories
    'Die Factory-Daten sind ungültig.' => 'The factory data is invalid.',
    'Die Factory hat keine Seiten.' => 'The factory has no pages.',
    'Die Factory-Daten sind ungültig (Seite).' => 'The factory data is invalid (page).',
    'Die Factory ist zu groß (max. {mb} MB).' => 'The factory is too large (max. {mb} MB).',
    'Die Mod-Liste ist ungültig (max. {max} Mods).' => 'The mod list is invalid (max. {max} mods).',
    'Ein Mod-Eintrag ist ungültig.' => 'A mod entry is invalid.',
    'Unbekannte Karte.' => 'Unknown map.',
    'Factory nicht gefunden.' => 'Factory not found.',
    'Ungültige Sichtbarkeit.' => 'Invalid visibility.',
    'Bitte bestätige zuerst deine E-Mail-Adresse, um Factories zu teilen.' => 'Please confirm your e-mail address first to share factories.',
    'ficsit.app ist gerade nicht erreichbar.' => 'ficsit.app cannot be reached right now.',
    'Du hast das Maximum von {max} Factories erreicht.' => 'You have reached the maximum of {max} factories.',
    'Das ist nicht deine Factory.' => 'This is not your factory.',
    'Diese Factory wurde von der Moderation entfernt und kann nicht erneut geteilt werden.' => 'This factory was removed by the moderators and cannot be shared again.',
    'Keine Änderungen übergeben.' => 'No changes given.',
    'Du hast diese Factory bereits gemeldet.' => 'You have already reported this factory.',
    'Profil nicht gefunden.' => 'Profile not found.',
    'Die Produktliste ist ungültig.' => 'The product list is invalid.',
    'Das Vorschaubild ist ungültig.' => 'The preview image is invalid.',
    'von {author}' => 'by {author}',
    '{n} Gebäude' => '{n} buildings',
    'Mods: {list}' => 'Mods: {list}',
    'Vanilla' => 'Vanilla',
    'Produziert: {list}' => 'Produces: {list}',
    // ratings
    'Nur öffentliche Factories können bewertet werden.' => 'Only public factories can be rated.',
    'Du kannst deine eigene Factory nicht bewerten.' => 'You cannot rate your own factory.',
    'Bitte bestätige zuerst deine E-Mail-Adresse, um zu bewerten.' => 'Please confirm your e-mail address first to rate.',
    'Bitte 1 bis 5 Sterne vergeben.' => 'Please give 1 to 5 stars.',
    'Bewertung nicht gefunden.' => 'Rating not found.',
    // account
    'Das Passwort muss mindestens 8 Zeichen lang sein.' => 'The password must be at least 8 characters long.',
    'Das Passwort ist zu lang.' => 'The password is too long.',
    'Die Registrierung ist derzeit geschlossen.' => 'Registration is currently closed.',
    'Der Benutzername darf nur Buchstaben, Zahlen, _ und - enthalten (3–24 Zeichen).' => 'The username may only contain letters, digits, _ and - (3–24 characters).',
    'Dieser Benutzername ist nicht verfügbar.' => 'This username is not available.',
    'Bitte gib eine gültige E-Mail-Adresse ein.' => 'Please enter a valid e-mail address.',
    'Bitte bestätige die Datenschutzhinweise.' => 'Please confirm the privacy notice.',
    'Dieser Benutzername ist bereits vergeben.' => 'This username is already taken.',
    'Zu dieser E-Mail-Adresse gibt es bereits ein Konto.' => 'There is already an account with this e-mail address.',
    'Benutzername/E-Mail oder Passwort ist falsch.' => 'Username/e-mail or password is wrong.',
    'Dieses Konto wurde gesperrt.' => 'This account has been banned.',
    'Dieses Konto wurde gesperrt. Grund: {reason}' => 'This account has been banned. Reason: {reason}',
    'Der Bestätigungslink ist ungültig oder abgelaufen.' => 'The confirmation link is invalid or has expired.',
    'Der Link ist ungültig oder abgelaufen. Bitte fordere einen neuen an.' => 'The link is invalid or has expired. Please request a new one.',
    'Das Passwort ist falsch.' => 'The password is wrong.',
    'Diese E-Mail-Adresse wird bereits verwendet.' => 'This e-mail address is already in use.',
    'Das aktuelle Passwort ist falsch.' => 'The current password is wrong.',
    'Ungültiges Intervall für automatisches Speichern.' => 'Invalid autosave interval.',
    // admin
    'Nutzer nicht gefunden.' => 'User not found.',
    'Das geht nicht bei deinem eigenen Konto.' => 'You cannot do that to your own account.',
    'Hauptadministratoren (config.php) können hier nicht geändert werden.' => 'Main administrators (config.php) cannot be changed here.',
    'Teammitglieder kann nur jemand mit dem Recht „Rollen verwalten“ ändern.' => 'Only someone with the "manage roles" permission can change team members.',
    'Unbekannte Rolle.' => 'Unknown role.',
    'Unbekannte Berechtigung.' => 'Unknown permission.',
    'Eine Rolle mit diesem Namen gibt es schon.' => 'A role with this name already exists.',
    'Rolle nicht gefunden.' => 'Role not found.',
    'Du kannst deiner eigenen Rolle nicht das Recht „Rollen verwalten“ entziehen.' => 'You cannot remove the "manage roles" permission from your own role.',
    'Du kannst deine eigene Rolle nicht löschen.' => 'You cannot delete your own role.',
    // permission labels
    'Übersicht und Moderations-Protokoll sehen' => 'See overview and moderation log',
    'Factories entfernen und wiederherstellen' => 'Remove and restore factories',
    'Factories endgültig löschen' => 'Delete factories permanently',
    'Private Factories einsehen' => 'View private factories',
    'Meldungen bearbeiten' => 'Handle reports',
    'Bewertungen löschen' => 'Delete ratings',
    'Nutzerliste mit E-Mail-Adressen sehen' => 'See user list with e-mail addresses',
    'Nutzer sperren und entsperren' => 'Ban and unban users',
    'Rollen verwalten und Nutzern zuweisen' => 'Manage roles and assign them to users',
    'Seiten-Einstellungen ändern (z. B. Grenzen für gemeinsame Sitzungen)' => 'Change site settings (e.g. limits for shared sessions)',
    'Ungültiger Wert für {key} (erlaubt: {min}–{max}).' => 'Invalid value for {key} (allowed: {min}–{max}).',
];
