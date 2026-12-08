// What this site (satisfactory.example.com) adds to the original Satisfactory Architect, newest first.
// Shown on /changelog; the buttons in the editor bar and the community menu get a dot until the newest entry was seen.
// Texts are kept here in both languages (not in en.json) because they are long and only used on that page.
import { LocalStorageState } from "$lib/localStorageState.svelte";

export interface Text {
	de: string;
	en: string;
}

export interface ChangelogEntry {
	/** increasing number; the newest entry has the highest */
	id: number;
	/** ISO date */
	date: string;
	title: Text;
	items: Text[];
}

/** the original this site is based on */
export const BASE = {
	name: "Satisfactory Architect",
	author: "Arthur Heitmann",
	url: "https://github.com/ArthurHeitmann/satisfactory-architect",
	commit: "c008042",
	date: "2026-03-03",
};

export const CHANGELOG: ChangelogEntry[] = [
	{
		id: 17,
		date: "2026-12-08",
		title: { de: "Takt der Maschinen (Übertakten bis 250 %)", en: "Clock speed of machines (overclocking up to 250 %)" },
		items: [
			{ de: "Die Zahl an einer Maschine ist die Anzahl der Maschinen. Neu ist der Takt (1–250 %, Standard 100 %): in der Leiste oben unter „Takt“, auch für mehrere ausgewählte Maschinen.", en: "The number on a machine is the number of machines. New is the clock speed (1–250 %, default 100 %): in the bar at the top under \"Clock\", also for several selected machines." },
			{ de: "Die Menge pro Minute bleibt gleich – bei höherem Takt braucht man weniger Maschinen, die aber mehr Strom ziehen (Formel aus Version 1.0). Ein Abzeichen am Knoten zeigt den Takt.", en: "The rate per minute stays the same – a higher clock needs fewer machines that draw more power (formula of version 1.0). A badge on the node shows the clock speed." },
			{ de: "Rechtsklick: „Ganze Maschinen (Takt anpassen)“ macht aus z. B. 2,4 Maschinen 3 Maschinen mit 80 %.", en: "Right-click: \"Whole machines (adjust clock)\" turns e.g. 2.4 machines into 3 machines at 80 %." },
		],
	},
	{
		id: 16,
		date: "2026-12-08",
		title: { de: "Standard-Vorlagen für den Einstieg", en: "Standard templates for an easy start" },
		items: [
			{ de: "„Vorlage einfügen“ bietet jetzt ein Standard-Portfolio: Produktionsketten von Eisenplatten bis Computer, die Weltraumaufzug-Teile und Kraftwerke (Biomasse, Kohle, Treibstoff) – mit den Standard-Rezepten, die Menge ist anpassbar.", en: "\"Insert template\" now offers a standard portfolio: production chains from iron plates to computers, the space elevator parts and power plants (biomass, coal, fuel) – with the standard recipes, the rate can be adjusted." },
			{ de: "Auf einer leeren Seite schlägt der Editor vor, mit einer Vorlage oder dem Planer zu starten.", en: "On an empty page the editor suggests starting with a template or the planner." },
			{ de: "Die Vorlagen vom Team gibt es weiterhin im zweiten Reiter.", en: "The templates from the team are still there in the second tab." },
		],
	},
	{
		id: 15,
		date: "2026-12-08",
		title: { de: "Strom-Eingänge an Gebäuden", en: "Power inputs on buildings" },
		items: [
			{ de: "Gebäude, die Strom brauchen, haben einen Strom-Eingang. Linien zieht man zu einem Kraftwerk oder zum Strom-Export einer eingebundenen Factory – in beide Richtungen, auch für mehrere ausgewählte Gebäude.", en: "Buildings that use power have a power input. Lines are dragged to a power plant or to the power export of a used factory – both ways, also for several selected buildings." },
			{ de: "Ein Strom-Ausgang ist ein gemeinsamer Vorrat: Kraftwerk, Strom-Ausgang und jeder Export zeigen den Strom, der nach dem Verbrauch aller Seiten noch frei ist. Der Tooltip zeigt, wer wie viel nutzt.", en: "A power output is a shared pool: power plant, power output and every export show the power left after all pages took their share. The tooltip shows who uses how much." },
			{ de: "Einzelne Strom-Linien lassen sich per Klick oder Rechtsklick entfernen.", en: "Single power lines can be removed with a click or right-click." },
		],
	},
	{
		id: 14,
		date: "2026-12-08",
		title: { de: "Strom als Ausgang einer Factory", en: "Power as an output of a factory" },
		items: [
			{ de: "Strom-Ausgang: Rechtsklick auf ein Kraftwerk → „Neuer Strom-Ausgang“ – gibt den Strom genau dieser Kraftwerke unter einem eigenen Namen weiter. Mehrere Netze pro Seite sind möglich.", en: "Power output: right-click a generator → \"New power output\" – offers the power of exactly these generators under its own name. Several grids per page are possible." },
			{ de: "Wird die Seite in einer anderen als Factory eingebunden, zeigt der Factory-Knoten den Strom mit Namen und die Strom-Übersicht rechnet ihn mit.", en: "When the page is used as a factory in another page, the factory node shows the power with its name and the power overview counts it." },
		],
	},
	{
		id: 13,
		date: "2026-12-08",
		title: { de: "Produktionsketten planen, Vorlagen, Bilder, Vergleich und Push", en: "Production chain planner, templates, pictures, comparison and push" },
		items: [
			{ de: "Produktionskette planen: Ziel und Menge eingeben, Rezepte pro Schritt wählen – der Editor legt eine Seite mit allen Maschinen und Verbindungen an.", en: "Plan a production chain: enter a goal and rate, pick recipes per step – the editor creates a page with all machines and connections." },
			{ de: "Der Editor ist komplett auf Deutsch – inklusive Item-, Gebäude- und Rezeptnamen aus dem Spiel.", en: "The editor is fully German – including item, building and recipe names from the game." },
			{ de: "Strom pro Seite: Verbrauch, Erzeugung und welche Generatoren fehlen (unten links im Editor).", en: "Power per page: consumption, production and which generators are missing (bottom left in the editor)." },
			{ de: "Vorlagen: fertige Standard-Fabriken vom Team mit einem Klick als neue Seite einfügen.", en: "Templates: insert ready-made standard factories from the team as a new page with one click." },
			{ de: "Gemeinsame Sitzungen: Namen an den Cursorn und „Folgen“, um Seite und Ansicht einer Person zu übernehmen.", en: "Shared sessions: names at the cursors and \"follow\" to show another person's page and view." },
			{ de: "Bilder aus dem Spiel auf der Factory-Seite, zwei Factories vergleichen und Push-Benachrichtigungen.", en: "Pictures from the game on the factory page, compare two factories, and push notifications." },
		],
	},
	{
		id: 12,
		date: "2026-12-08",
		title: { de: "Angemeldete Geräte, Sicherheits-Mails und Aufrufe-Statistik", en: "Signed-in devices, security e-mails and view statistics" },
		items: [
			{ de: "Angemeldete Geräte: In den Einstellungen siehst du, wo du angemeldet bist, und kannst einzelne Geräte oder alle anderen abmelden.", en: "Signed-in devices: the settings show where you are signed in, and you can log out single devices or all others." },
			{ de: "Sicherheits-Mails: Ändern sich Passwort, E-Mail-Adresse, Zwei-Faktor-Anmeldung oder Steam-Verknüpfung, bekommst du eine E-Mail (bei einer neuen Adresse an die alte).", en: "Security e-mails: you get an e-mail when your password, e-mail address, two-factor login or Steam link changes (to the old address for a new one)." },
			{ de: "Aufrufe pro Woche: Auf der Seite deiner Factory siehst du, wie oft sie angesehen und im Editor geöffnet wurde.", en: "Views per week: your factory's page shows how often it was viewed and opened in the editor." },
			{ de: "Ankündigungen vom Team erscheinen als Hinweis oben auf der Seite und lassen sich wegklicken.", en: "Announcements from the team appear as a notice at the top of the page and can be closed." },
			{ de: "Für das Team: Konten bearbeiten, befristete Sperren, Verwarnungen, interne Notizen, Sammelaktionen und ein System-Status.", en: "For the team: edit accounts, timed bans, warnings, internal notes, bulk actions and a system status." },
		],
	},
	{
		id: 11,
		date: "2026-12-08",
		title: { de: "Papierkorb, Co-Autoren, Bauliste, Bestenliste und Steam-Login", en: "Trash, co-authors, building list, leaderboard and Steam login" },
		items: [
			{ de: "Papierkorb: Gelöschte Factories lassen sich 30 Tage lang wiederherstellen.", en: "Trash: deleted factories can be restored for 30 days." },
			{ de: "Co-Autoren: Leute, denen du folgst oder die dir folgen, können deine Factory öffnen und speichern – auch ohne gemeinsame Sitzung.", en: "Co-authors: people you follow or who follow you can open and save your factory – even without a shared session." },
			{ de: "Factories abonnieren: Benachrichtigung, wenn der Ersteller eine neue Version speichert.", en: "Subscribe to factories: get notified when the creator saves a new version." },
			{ de: "Änderungsnotizen beim Speichern – sichtbar im Versionsverlauf, auf der Factory-Seite und bei Abonnenten.", en: "Change notes when saving – shown in the version history, on the factory page and to subscribers." },
			{ de: "Bauliste: alle Gebäude mit Anzahl zum Abhaken, auch zum Drucken oder als PDF.", en: "Building list: all buildings with counts to tick off, also for printing or as a PDF." },
			{ de: "Einführungstour im Editor (jederzeit über „?“ unten rechts).", en: "Introduction tour in the editor (any time with \"?\" bottom right)." },
			{ de: "Bestenliste: Top-Ersteller und beliebteste Factories des Monats.", en: "Leaderboard: top creators and most popular factories of the month." },
			{ de: "Mit Steam anmelden oder registrieren; bestehende Konten verknüpfen Steam in den Einstellungen.", en: "Log in or sign up with Steam; existing accounts link Steam in the settings." },
			{ de: "Spam-Schutz: Bot-Prüfung bei Registrierung und „Passwort vergessen“, gesperrte Wörter in Kommentaren, Limit für neue Konten.", en: "Spam protection: bot check on sign-up and \"Forgot password\", blocked words in comments, a limit for new accounts." },
			{ de: "Meldungen mit Grund (Spam, beleidigend, kopiert, Sonstiges); die Moderation filtert danach.", en: "Reports with a reason (spam, abusive, copied, other); the moderators can filter by it." },
		],
	},
	{
		id: 10,
		date: "2026-12-08",
		title: { de: "Alternativrezepte, Challenges, Zwei-Faktor-Anmeldung und mehr", en: "Alternate recipes, challenges, two-factor login and more" },
		items: [
			{ de: "Freigeschaltete Alternativrezepte im Profil festhalten: Die Community-Liste zeigt auf Wunsch nur Factories, die du nachbauen kannst, und jede Factory-Seite, welche Rezepte dir fehlen.", en: "Keep track of your unlocked alternate recipes: the community list can show only factories you can rebuild, and every factory page shows which recipes you lack." },
			{ de: "Ähnliche Factories auf der Detailseite – mit gleichen Produkten, Tags oder Rohstoffen.", en: "Similar factories on the detail page – with the same products, tags or resources." },
			{ de: "Eine Seite der Factory in hoher Auflösung als Bild speichern (Nur-Lesen-Ansicht → „Als Bild speichern“).", en: "Save a page of a factory as a high-resolution image (read-only view → \"Save as image\")." },
			{ de: "Auf Kommentare antworten und Leute mit @Name erwähnen – beides gibt eine Benachrichtigung.", en: "Reply to comments and mention people with @name – both send a notification." },
			{ de: "Benachrichtigungen einzeln einstellen: pro Art für 🔔 und für die Wochen-Mail.", en: "Notification settings per kind: for 🔔 and for the weekly e-mail." },
			{ de: "Challenges: Das Team stellt eine Aufgabe, ihr reicht Factories ein und stimmt ab; der Gewinner wird „Factory der Woche“.", en: "Challenges: the team sets a task, you enter factories and vote; the winner becomes \"Factory of the week\"." },
			{ de: "Zwei-Faktor-Anmeldung mit einer Authenticator-App, inklusive Wiederherstellungscodes.", en: "Two-factor login with an authenticator app, including recovery codes." },
			{ de: "Admin: Statistik der letzten 12 Wochen (neue Nutzer, Factories, Kommentare, Bewertungen, Sitzungen).", en: "Admin: statistics of the last 12 weeks (new users, factories, comments, ratings, sessions)." },
		],
	},
	{
		id: 9,
		date: "2026-12-08",
		title: { de: "Benachrichtigungen, Bilanz, Sammlungen, Chat und App", en: "Notifications, balance, collections, chat and app" },
		items: [
			{ de: "Benachrichtigungen (🔔) bei Kommentaren, Bewertungen, neuen Followern, Weiterentwicklungen deiner Factories, Einladungen und Empfehlungen – auf Wunsch als wöchentliche E-Mail-Zusammenfassung.", en: "Notifications (🔔) for comments, ratings, new followers, factories built on yours, invitations and recommendations – optionally as a weekly e-mail summary." },
			{ de: "Strom- und Rohstoffbilanz jeder Factory (Verbrauch, Erzeugung, benötigte Rohstoffe pro Minute); die Community-Liste filtert nach Rohstoff und sortiert nach Stromverbrauch.", en: "Power and resource balance of every factory (consumption, production, raw resources per minute); the community list filters by resource and sorts by power use." },
			{ de: "Versionen vergleichen: was sich zwischen zwei Ständen geändert hat – Seiten, Gebäude, Strom, Produkte, Rohstoffe.", en: "Compare versions: what changed between two states – pages, buildings, power, products, resources." },
			{ de: "Sammlungen: mehrere Factories bündeln, z. B. alle Abschnitte einer Megabase – privat, per Link oder öffentlich auf dem Profil.", en: "Collections: bundle several factories, e.g. all sections of a megabase – private, by link or public on your profile." },
			{ de: "Community-Startseite mit „Factory der Woche“, Empfehlungen des Teams und „Im Trend“ (letzte 7 Tage).", en: "Community start page with \"Factory of the week\", team recommendations and \"Trending\" (last 7 days)." },
			{ de: "Profile mit Statistiken (geteilt, Bewertungen, Aufrufe, Kopien) und automatischen Abzeichen.", en: "Profiles with statistics (shared, ratings, views, copies) and automatic badges." },
			{ de: "Nur-Lesen-Ansicht: geteilte Factories direkt im Browser ansehen, verschieben und zoomen – ohne Editor-Tab.", en: "Read-only view: look at shared factories right in the browser, pan and zoom – without an editor tab." },
			{ de: "Chat in gemeinsamen Sitzungen.", en: "Chat in shared sessions." },
			{ de: "Leute, denen du folgst oder die dir folgen, direkt in eine Sitzung einladen.", en: "Invite people you follow or who follow you straight into a session." },
			{ de: "Als App installierbar („App installieren“): startet schneller, der Editor funktioniert auch offline.", en: "Installable as an app (\"Install app\"): starts faster, the editor also works offline." },
		],
	},
	{
		id: 8,
		date: "2026-12-08",
		title: { de: "Versionen, Kommentare, Merkliste, Folgen und mehr", en: "Versions, comments, bookmarks, following and more" },
		items: [
			{ de: "Versionsverlauf: Beim Speichern bleibt der vorherige Stand erhalten (höchstens einer alle 10 Minuten). Ältere Stände lassen sich unter „Versionen“ herunterladen oder wiederherstellen.", en: "Version history: saving keeps the previous state (at most one every 10 minutes). Older states can be downloaded or restored under \"Versions\"." },
			{ de: "Spielversion und Tags (z. B. „Early Game“, „Kompakt“, „Züge“) beim Speichern; die Community-Liste lässt sich danach filtern.", en: "Game version and tags (e.g. \"Early game\", \"Compact\", \"Trains\") when saving; the community list can be filtered by them." },
			{ de: "„Basiert auf …“: Eine gespeicherte Kopie einer öffentlichen Factory verlinkt das Original, das Original zeigt seine Weiterentwicklungen.", en: "\"Based on …\": a saved copy of a public factory links the original, and the original shows the factories built on it." },
			{ de: "Kommentare unter öffentlichen Factories – bearbeiten, löschen und melden.", en: "Comments under public factories – edit, delete and report them." },
			{ de: "Merkliste: Factories mit „🔖 Merken“ speichern, zu finden unter „Meine Factories“ → „Gemerkt“.", en: "Bookmarks: keep factories with \"🔖 Bookmark\", found under \"My factories\" → \"Bookmarked\"." },
			{ de: "Erstellern folgen: Neue Factories erscheinen im Feed, mit Hinweiszahl im Menü.", en: "Follow creators: their new factories show up in the feed, with a counter in the menu." },
			{ de: "Gemeinsame Sitzung: Teilnehmerliste; der Ersteller kann jemanden entfernen.", en: "Shared session: list of participants; the creator can remove someone." },
			{ de: "Gemeinsame Sitzung: Der Raum gehört zur Factory des Erstellers (Speichern schreibt den gemeinsamen Stand dorthin); andere speichern eine eigene Kopie. Beim Beitreten öffnet sich ein neuer Tab, damit keine offene Factory überschrieben wird.", en: "Shared session: the room belongs to the creator's factory (saving writes the shared state there); others save their own copy. Joining opens a new tab so no open factory gets overwritten." },
			{ de: "Datenexport: Alle Kontodaten und jede Factory als ZIP herunterladen („Meine Factories“ → „Einstellungen“ → „Meine Daten“).", en: "Data export: download all account data and every factory as a ZIP (\"My factories\" → \"Settings\" → \"My data\")." },
			{ de: "Admin: Übersicht der aktiven Sitzungen (beenden möglich), Meldungen zu Kommentaren, Einstellungen für Spielversionen und gespeicherte Versionen.", en: "Admin: overview of active sessions (they can be ended), comment reports, settings for game versions and kept versions." },
		],
	},
	{
		id: 7,
		date: "2026-12-08",
		title: { de: "Grenzen für gemeinsame Sitzungen", en: "Limits for shared sessions" },
		items: [
			{ de: "Höchstens 4 Personen gleichzeitig pro Sitzung – im Admin-Panel änderbar, ebenso die Zahl der Sitzungen insgesamt und pro Nutzer.", en: "At most 4 people at the same time per session – adjustable in the admin panel, as is the number of sessions in total and per user." },
			{ de: "Ist ein Raum voll, erscheint eine verständliche Meldung, und die Verbindung bleibt bestehen.", en: "When a room is full, a clear message appears and the connection stays open." },
			{ de: "Der Verbindungsdialog hat keine Server-Einstellungen mehr; es wird immer der Server dieser Seite verwendet.", en: "The connection dialog no longer has server settings; this site's server is always used." },
		],
	},
	{
		id: 6,
		date: "2026-12-08",
		title: { de: "Tabs und automatisches Speichern", en: "Tabs and autosave" },
		items: [
			{ de: "Mehrere Factories gleichzeitig in Tabs über dem Editor öffnen und zwischen ihnen wechseln.", en: "Open several factories at once in tabs above the editor and switch between them." },
			{ de: "Ungespeicherte Änderungen sind am Tab markiert; beim Schließen wird nachgefragt.", en: "Unsaved changes are marked on the tab; closing asks first." },
			{ de: "Factories aus der Community oder dem Profil öffnen sich in einem neuen Tab.", en: "Factories from the community or your profile open in a new tab." },
			{ de: "Automatisches Speichern nach einstellbarer Zeit (30 Sekunden bis 10 Minuten) – im Profil unter „Einstellungen“.", en: "Autosave after an adjustable time (30 seconds to 10 minutes) – in your profile under \"Settings\"." },
			{ de: "Speicherstatus neben den Tabs („Gespeichert …“, „Ungespeicherte Änderungen“, „Speichert…“).", en: "Save status next to the tabs (\"Saved …\", \"Unsaved changes\", \"Saving…\")." },
		],
	},
	{
		id: 5,
		date: "2026-12-08",
		title: { de: "Vorschaubilder, Linkvorschau und Produkte", en: "Preview images, link previews and products" },
		items: [
			{ de: "Jede Factory bekommt automatisch ein Vorschaubild für Listen und Detailseite.", en: "Every factory automatically gets a preview image for lists and its detail page." },
			{ de: "Geteilte Links zeigen in Discord, Messengern und sozialen Netzwerken eine Vorschau mit Bild und Beschreibung.", en: "Shared links show a preview with image and description in Discord, messengers and social networks." },
			{ de: "„Was wird produziert?“: Die Endprodukte einer Factory werden erkannt und angezeigt.", en: "\"What does it produce?\": a factory's end products are detected and shown." },
			{ de: "Community-Liste nach produziertem Item filtern.", en: "Filter the community list by the item produced." },
		],
	},
	{
		id: 4,
		date: "2026-12-08",
		title: { de: "Gemeinsam bearbeiten (Multi-User)", en: "Edit together (multi-user)" },
		items: [
			{ de: "Mehrere Personen bearbeiten eine Factory gleichzeitig – über einen eigenen Server dieser Seite.", en: "Several people edit one factory at the same time – through this site's own server." },
			{ de: "Nur für angemeldete Nutzer; eine Sitzung startet man im Editor-Menü unter „Gemeinsam bearbeiten (Multi-User)“.", en: "Only for logged-in users; start a session in the editor menu under \"Multi-User Collaboration\"." },
			{ de: "Einladungslinks zum Teilen; Raum-IDs werden niemandem aufgelistet.", en: "Invite links for sharing; room IDs are never listed to anyone." },
			{ de: "Sitzungs- und Verbindungsdialoge auf Deutsch und Englisch.", en: "Session and connection dialogs in German and English." },
		],
	},
	{
		id: 3,
		date: "2026-12-08",
		title: { de: "Deutsch und Englisch", en: "German and English" },
		items: [
			{ de: "Sprachumschalter (DE/EN) im Editor und auf allen Community-Seiten.", en: "Language switch (DE/EN) in the editor and on all community pages." },
			{ de: "Alle neuen Funktionen, Meldungen und E-Mails gibt es in beiden Sprachen.", en: "All new features, messages and e-mails are available in both languages." },
		],
	},
	{
		id: 2,
		date: "2026-12-08",
		title: { de: "Teilen, Bewertungen und Moderation", en: "Sharing, ratings and moderation" },
		items: [
			{ de: "Sichtbarkeit pro Factory: privat, per Link oder öffentlich.", en: "Visibility per factory: private, by link or public." },
			{ de: "Öffentliche Factories mit 1–5 Sternen bewerten; Liste nach Bewertung sortieren.", en: "Rate public factories with 1–5 stars; sort the list by rating." },
			{ de: "Rollen und Rechte für Administratoren und Moderatoren.", en: "Roles and permissions for administrators and moderators." },
		],
	},
	{
		id: 1,
		date: "2026-12-08",
		title: { de: "Konto, Profil und Community", en: "Account, profile and community" },
		items: [
			{ de: "Registrieren und anmelden – mit E-Mail-Bestätigung und „Passwort vergessen“.", en: "Register and log in – with e-mail confirmation and \"Forgot password\"." },
			{ de: "Factories im eigenen Profil speichern (Editor-Menü oder Strg+S) und von überall wieder öffnen.", en: "Save factories in your profile (editor menu or Ctrl+S) and open them again from anywhere." },
			{ de: "Beim Teilen Karte/Startgebiet und verwendete Mods angeben – die Mods kommen direkt von ficsit.app.", en: "When sharing, state the map/start area and the mods used – the mods come straight from ficsit.app." },
			{ de: "Community-Liste geteilter Factories mit Suche und Filtern (Karte, Mods, Sortierung) sowie öffentliche Profile.", en: "Community list of shared factories with search and filters (map, mods, sorting) and public profiles." },
			{ de: "Factories im Editor öffnen, einzelne Seiten in den eigenen Arbeitsbereich importieren oder als Datei herunterladen.", en: "Open factories in the editor, import single pages into your own workspace or download them as a file." },
			{ de: "Factories melden; Admin-Übersicht zum Entfernen von Factories und Sperren von Nutzern.", en: "Report factories; admin overview for removing factories and banning users." },
			{ de: "Konto selbst löschen, Datenschutzerklärung; die Schriftart wird von dieser Seite geladen statt von einem fremden Dienst.", en: "Delete your account yourself, privacy policy; the font is loaded from this site instead of a third-party service." },
		],
	},
];

export const latestChangelogId = Math.max(...CHANGELOG.map((e) => e.id));

/** id of the newest entry the visitor has seen (0 = never opened the changelog) */
export const changelogSeen = new LocalStorageState<number>("changelog-seen", 0);
