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
/** factory tags: key => [German, English] (filter in the community list, max. MAX_TAGS per factory) */
const TAGS = [
    'early'      => ['Early Game', 'Early game'],
    'mid'        => ['Mid Game', 'Mid game'],
    'late'       => ['Late Game', 'Late game'],
    'project'    => ['Weltraumaufzug / Projektteile', 'Space elevator / project parts'],
    'beginner'   => ['Einsteigerfreundlich', 'Beginner-friendly'],
    'compact'    => ['Kompakt', 'Compact'],
    'modular'    => ['Modular', 'Modular'],
    'efficient'  => ['Ressourcen-effizient', 'Resource-efficient'],
    'alternate'  => ['Alternative Rezepte', 'Alternate recipes'],
    'power'      => ['Strom', 'Power'],
    'nuclear'    => ['Nuklear', 'Nuclear'],
    'oil'        => ['Öl & Kunststoff', 'Oil & plastics'],
    'fluids'     => ['Flüssigkeiten & Gase', 'Fluids & gases'],
    'trains'     => ['Züge', 'Trains'],
    'drones'     => ['Drohnen', 'Drones'],
    'vehicles'   => ['Fahrzeuge', 'Vehicles'],
    'sink'       => ['AWESOME-Sink', 'AWESOME Sink'],
    'megabase'   => ['Megabase', 'Megabase'],
];

function tag_labels(): array
{
    $out = [];
    foreach (TAGS as $k => [$de, $en]) {
        $out[$k] = lang() === 'en' ? $en : $de;
    }
    return $out;
}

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
    'Kommentare entfernen' => 'Remove comments',
    'Gemeinsame Sitzungen einsehen und beenden' => 'View and end shared sessions',
    'Bitte höchstens {n} Tags wählen.' => 'Please choose at most {n} tags.',
    'Unbekannter Tag.' => 'Unknown tag.',
    'Unbekannte Spielversion.' => 'Unknown game version.',
    'Ungültige Angabe zum Original.' => 'Invalid original factory.',
    'Ungültige Liste für {key} (höchstens {n} Einträge, je bis {len} Zeichen, ohne Sonderzeichen).' => 'Invalid list for {key} (at most {n} entries, each up to {len} characters, no special characters).',
    'Version nicht gefunden.' => 'Version not found.',
    'Kommentare gibt es nur bei öffentlichen Factories.' => 'Only public factories have comments.',
    'Bitte schreib einen Kommentar.' => 'Please write a comment.',
    'Kommentar' => 'Comment',
    'Bitte bestätige zuerst deine E-Mail-Adresse, um zu kommentieren.' => 'Please confirm your e-mail address first to comment.',
    'Kommentar nicht gefunden.' => 'Comment not found.',
    'Das ist nicht dein Kommentar.' => 'This is not your comment.',
    'Du hast diesen Kommentar bereits gemeldet.' => 'You have already reported this comment.',
    'Du kannst dir nicht selbst folgen.' => 'You cannot follow yourself.',
    'Sitzung nicht gefunden.' => 'Session not found.',
    'Der Server für gemeinsame Sitzungen ist gerade nicht erreichbar.' => 'The shared session server cannot be reached right now.',
    "Deine Daten von {site}.\n\naccount.json: Konto, Bewertungen, Kommentare, Merkliste, Folgen.\nfactories/: jede Factory als Datei, die du im Editor über „Öffnen“ laden kannst.\n" => "Your data from {site}.\n\naccount.json: account, ratings, comments, bookmarks, follows.\nfactories/: every factory as a file you can load in the editor with \"Open\".\n",
    'Factories empfehlen (Startseite, „Factory der Woche“)' => 'Recommend factories (start page, "Factory of the week")',
    'Ungültige Einstellung.' => 'Invalid setting.',
    'Bitte bestätige zuerst deine E-Mail-Adresse.' => 'Please confirm your e-mail address first.',
    'Die Bilanz ist ungültig.' => 'The resource balance is invalid.',
    'Nur öffentliche Factories können empfohlen werden.' => 'Only public factories can be recommended.',
    'Begründung' => 'Reason',
    'Sammlung nicht gefunden.' => 'Collection not found.',
    'Das ist nicht deine Sammlung.' => 'This is not your collection.',
    'Du hast das Maximum von {max} Sammlungen erreicht.' => 'You have reached the maximum of {max} collections.',
    'Eine Sammlung kann höchstens {max} Factories enthalten.' => 'A collection can contain at most {max} factories.',
    'Ungültige Reihenfolge.' => 'Invalid order.',
    'Ungültige Einladung.' => 'Invalid invitation.',
    'Du bist nicht in dieser Sitzung.' => 'You are not in this session.',
    'Sitzung' => 'Session',
    'Factory' => 'Factory',
    'Challenges anlegen, bearbeiten und entscheiden' => 'Create, edit and decide challenges',
    'Die Rezeptliste ist ungültig.' => 'The recipe list is invalid.',
    'Challenge nicht gefunden.' => 'Challenge not found.',
    'Einreichen ist gerade nicht möglich.' => 'Entries are not possible right now.',
    'Einreichen kannst du nur eigene, öffentliche Factories.' => 'You can only enter your own public factories.',
    'Zurückziehen geht nur, solange eingereicht werden kann.' => 'You can only withdraw while entries are open.',
    'Abstimmen ist gerade nicht möglich.' => 'Voting is not possible right now.',
    'Diese Factory nimmt nicht teil.' => 'This factory is not taking part.',
    'Für die eigene Einreichung kannst du nicht stimmen.' => 'You cannot vote for your own entry.',
    'Bitte gültige Zeitpunkte angeben.' => 'Please enter valid dates.',
    'Die Zeitpunkte müssen aufeinander folgen: Start, Ende der Einreichung, Ende der Abstimmung.' => 'The dates must follow each other: start, end of entries, end of voting.',
    'Entscheiden kannst du erst, wenn die Abstimmung vorbei ist.' => 'You can only decide once voting is over.',
    'Verschlüsselung nicht verfügbar.' => 'Encryption is not available.',
    'Die Zwei-Faktor-Anmeldung ist schon eingeschaltet.' => 'Two-factor login is already on.',
    'Bitte richte die Zwei-Faktor-Anmeldung zuerst neu ein.' => 'Please set up two-factor login first.',
    'Der Code stimmt nicht. Achte auf die richtige Uhrzeit am Handy.' => 'The code is wrong. Check that the time on your phone is correct.',
    'Die Anmeldung ist abgelaufen. Bitte melde dich erneut an.' => 'The login has expired. Please log in again.',
    'Der Code stimmt nicht.' => 'The code is wrong.',
    'Ticket' => 'Ticket',
    'Factory nicht im Papierkorb.' => 'Factory not in the trash.',
    'Co-Autoren kann nur der Ersteller verwalten.' => 'Only the creator can manage co-authors.',
    'Nur öffentliche Factories anderer können in eine Sammlung.' => 'Only public factories of others can be added to a collection.',
    'Co-Autoren können nur Leute werden, die dir folgen.' => 'Only people who follow you can become co-authors.',
    'Du hast das Maximum von {max} Factories erreicht (der Papierkorb zählt mit).' => 'You have reached the maximum of {max} factories (the trash counts too).',
    'Höchstens {n} Co-Autoren.' => 'At most {n} co-authors.',
    'Ungültiger Monat.' => 'Invalid month.',
    'Unbekannter Meldegrund.' => 'Unknown report reason.',
    'Bitte bestätige zuerst, dass du kein Bot bist.' => 'Please confirm first that you are not a bot.',
    'Die Bot-Prüfung ist fehlgeschlagen. Bitte versuche es noch einmal.' => 'The bot check failed. Please try again.',
    'Der Kommentar enthält ein gesperrtes Wort.' => 'The comment contains a blocked word.',
    'Die Steam-Anmeldung ist abgelaufen. Bitte versuche es erneut.' => 'The Steam login has expired. Please try again.',
    'Dieses Steam-Konto ist schon mit einem Konto verknüpft.' => 'This Steam account is already linked to an account.',
    'Die Sichtbarkeit kann nur der Ersteller ändern.' => 'Only the creator can change the visibility.',
    'Änderungsnotiz' => 'Change note',
    'Titel (Deutsch)' => 'Title (German)',
    'Titel (Englisch)' => 'Title (English)',
    'Beschreibung (Deutsch)' => 'Description (German)',
    'Beschreibung (Englisch)' => 'Description (English)',
    'Nutzerkonten bearbeiten (Name, E-Mail, Zwei-Faktor, Löschen)' => 'Edit user accounts (name, e-mail, two-factor, delete)',
    'Zur Bestätigung bitte den Benutzernamen eingeben.' => 'Please enter the user name to confirm.',
    'Diese Anmeldung gibt es nicht mehr.' => 'This sign-in no longer exists.',
    'Dieses Konto ist bis {date} gesperrt. Grund: {reason}' => 'This account is banned until {date}. Reason: {reason}',
    'Dieses Konto ist bis {date} gesperrt.' => 'This account is banned until {date}.',
    'Verwarnung nicht gefunden.' => 'Warning not found.',
    'Ungültige Art.' => 'Invalid type.',
    'Der Link muss mit / (eigene Seite) oder https:// beginnen.' => 'The link must start with / (a page of this site) or https://.',
    'Ungültiger Zeitraum.' => 'Invalid period.',
    'Das Ende muss nach dem Start liegen.' => 'The end must be after the start.',
    'Ankündigung nicht gefunden.' => 'Announcement not found.',
    'Ungültige Dauer.' => 'Invalid duration.',
    'Text (Deutsch)' => 'Text (German)',
    'Text (Englisch)' => 'Text (English)',
    'Link' => 'Link',
    'Interne Notiz' => 'Internal note',
    'Nur öffentliche Factories können Vorlagen sein.' => 'Only public factories can be templates.',
    'Nur Ersteller und Co-Autoren können Bilder hinzufügen.' => 'Only the creator and co-authors can add pictures.',
    'Die Bildverarbeitung ist auf dem Server nicht verfügbar.' => 'Image processing is not available on the server.',
    'Höchstens {n} Bilder pro Factory.' => 'At most {n} pictures per factory.',
    'Bitte wähle ein Bild aus.' => 'Please choose a picture.',
    'Das Bild ist zu groß (höchstens 8 MB).' => 'The picture is too large (at most 8 MB).',
    'Bitte lade ein JPEG-, PNG- oder WebP-Bild hoch.' => 'Please upload a JPEG, PNG or WebP picture.',
    'Das Bild konnte nicht gelesen werden.' => 'The picture could not be read.',
    'Bild nicht gefunden.' => 'Picture not found.',
    'Push-Benachrichtigungen sind auf dem Server nicht verfügbar.' => 'Push notifications are not available on the server.',
    'Ungültiges Push-Abonnement.' => 'Invalid push subscription.',
    'Endpoint' => 'Endpoint',
];
