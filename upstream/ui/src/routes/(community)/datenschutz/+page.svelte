<script lang="ts">
	import { i18n } from "$lib/community/i18n.svelte";
	import { IMPRINT_URL, OPERATOR_HOST, hostOf, siteHost } from "$lib/community/site";
	import { session } from "$lib/community/session.svelte";
	const site = siteHost();
	const collab = $derived(hostOf(session.collabUrl));
</script>

<svelte:head>
	<title>{i18n.lang === "en" ? "Privacy" : "Datenschutz"} · Satisfactory Architect</title>
</svelte:head>

{#if i18n.lang === "en"}
<article class="text">
	<h1>Privacy notice</h1>
	<p class="c-muted">The German version of this notice is the legally binding one.</p>
	<p>
		This notice supplements the <a href={IMPRINT_URL} target="_blank" rel="noopener">privacy policy in the legal notice of {OPERATOR_HOST}</a>,
		where you also find the controller and your rights (access, rectification, erasure, restriction, objection, data portability, complaint to a supervisory authority).
		It applies to {site}.
	</p>

	<h2>Editor without an account</h2>
	<p>
		The editor stores your workspace and settings (e.g. light/dark theme, language) only locally in your browser (localStorage).
		This data is not sent to us unless you save it to your profile yourself.
	</p>

	<h2>Account</h2>
	<p>
		When you create an account we store your username, e-mail address, a hashed password (we never know the password itself),
		an optional profile text and the times of registration, e-mail confirmation and last login.
		The legal basis is the performance of the user agreement (Art. 6(1)(b) GDPR).
		Your username and profile text are public, your e-mail address is not. It is only used for confirmation, password resets and notices about your account.
	</p>
	<p>
		For logging in we set a technically necessary cookie (<code>sa_session</code>, valid for 30 days) that contains only a random session ID.
		There are no tracking or advertising cookies and no analytics services. With each sign-in we store the browser identifier and a shortened IP address
		(last part removed, e.g. 203.0.113.x) so that you can see your signed-in devices under "My factories → Settings" and log them out; this data is deleted
		when you log out or the sign-in expires (after 30 days without use at the latest). We e-mail you when the password, e-mail address, two-factor login or
		Steam link of your account changes. For the creator's statistics we count views and editor openings of a factory per day, without any data about the visitors.
	</p>

	<h2>Factories</h2>
	<p>
		Saved factories (planning data, title, description, map, mod list) are stored on our server. Only you can see private factories
		(and administrators as part of moderation). Factories shared by link can be opened by anyone who has the link. Public factories are visible to everyone,
		including your username, can be downloaded, copied and rated. Ratings are stored with your account; other users only see the average.
		Logged-in users can report factories; reports are only visible to the moderation team.
	</p>
	<p>
		When you save a factory again, the previous state is kept as a version (at most one every 10 minutes, a limited number per factory) so you
		can restore it; versions are only visible to you. If you copy someone else's public factory and share your copy, it shows a link to the
		original ("Based on …"), and the original lists the public copies.
	</p>

	<h2>Comments, bookmarks and following</h2>
	<p>
		Comments under public factories are visible to everyone together with your username and the time; you can edit and delete your own
		comments, the factory's creator and the moderators can delete them, and logged-in users can report them. Bookmarks ("Bookmark") are only
		visible to you; a factory only shows how often it was bookmarked in total. When you follow someone, that person's profile shows the number
		of followers, not who they are; your feed shows the new public factories of the people you follow.
	</p>

	<h2>Multi-user collaboration</h2>
	<p>
		Shared sessions run on our own server{collab ? ` (${collab})` : ""} and are only available to logged-in users. For a session we process the
		workspace data of the room, your username, a random session ID and your cursor position, which the other participants see live.
		The room state is stored so that participants can rejoin; inactive rooms can be deleted after some time. The room ID works like a
		password: anyone logged in who has it (e.g. via an invite link) can join the room. We also store who created a room, which of their
		factories it belongs to and whom the creator removed from it. Participants see the usernames of everyone in the room; administrators with
		the matching permission see active rooms with creator and participants (not the room ID) and can end them.
	</p>

	<h2>Server logs and abuse protection</h2>
	<p>
		When you visit the site, the web server processes technically necessary data (including IP address, time, requested address, browser identifier)
		in server logs, see the privacy policy of {OPERATOR_HOST}. To prevent abuse (e.g. too many login attempts) we briefly store the IP address
		for logins, registrations and similar actions and delete it after 24 hours at the latest (Art. 6(1)(f) GDPR).
	</p>

	<h2>Mods from ficsit.app</h2>
	<p>
		The mod search queries the public interface of <a href="https://ficsit.app" target="_blank" rel="noopener noreferrer">ficsit.app</a> through our server;
		your IP address is not sent to ficsit.app. Mod logos, however, are loaded directly from <code>storage.ficsit.app</code>,
		which therefore receives your IP address. Links to mod pages lead to ficsit.app.
	</p>

	<h2>Fonts</h2>
	<p>The font is served from this server; no fonts are loaded from third parties.</p>

	<h2>Deletion</h2>
	<p>
		You can delete single factories at any time and delete your account yourself under "My factories → Settings". Your account
		and all your factories, versions, ratings, comments, bookmarks and follows are removed immediately; they may remain in server backups until those expire.
	</p>

	<h2>Notifications, collections, chat</h2>
	<p>
		We store notifications for you (who commented on, rated, followed, built on or recommended something of yours, and session invitations
		with the room) until you have more than 200; they are deleted with your account. If you turn on the weekly e-mail summary, we send
		at most one e-mail a week to your address, only when there is something new; you can turn it off in your settings at any time.
		Collections (title, description, the factories in them) are stored with your account; public ones are visible on your profile.
		Chat messages in shared sessions only go to the participants of the room and are only kept in memory while the room is active
		(at most the last 100), not stored permanently. Invitations can only be sent to people you follow or who follow you.
	</p>

	<h2>Recipes, challenges, two-factor login</h2>
	<p>
		The alternate recipes you mark as unlocked are stored with your account and only used for your own filters. Challenge entries are
		public with your username; votes are stored with your account, only the totals are shown after the vote. If you turn on two-factor
		login, we store the secret key of your authenticator app encrypted, plus hashed one-time recovery codes; you can turn it off at any time.
	</p>

	<h2>Steam login</h2>
	<p>
		If you log in with Steam, Steam tells us only your public SteamID; we store it with your account to recognise you. Steam's own
		privacy policy applies on Steam's login page. You can remove the link in your settings at any time. If you create a new account
		with Steam, we read the name from your public Steam profile once (steamcommunity.com) to suggest a user name; it is only stored for
		the registration form (valid for 30 minutes) and deleted with it. Steam never passes on your e-mail address.
	</p>

	<h2>Bot check (Cloudflare Turnstile)</h2>
	<p>
		The registration and "Forgot password" forms use Cloudflare Turnstile to tell people from bots. For this, your browser loads a
		script from Cloudflare (challenges.cloudflare.com), which processes technical data such as your IP address and browser properties.
		Turnstile sets no tracking cookies. Legal basis: our legitimate interest in protecting the site from abuse (Art. 6(1)(f) GDPR).
		See Cloudflare's privacy policy at cloudflare.com/privacypolicy.
	</p>

	<h2>Trash, co-authors, subscriptions</h2>
	<p>
		Deleted factories stay in your trash for 30 days and are then removed for good. Co-authors you add can open and change your factory;
		their username is shown on the factory page. If you subscribe to a factory, we store that to notify you about new versions.
	</p>

	<h2>App and offline use</h2>
	<p>
		If you install the site as an app, your browser keeps the program files and the item icons in its cache so the editor also works
		offline. No data is sent to third parties for this; you can remove it by uninstalling the app or clearing the site data.
	</p>

	<h2>Your data</h2>
	<p>
		Under "My factories → Settings → My data" you can download everything stored about your account as a ZIP file (account data, ratings,
		comments, bookmarks, follows and every factory as a file for the editor).
	</p>
</article>
{:else}
<article class="text">
	<h1>Datenschutzhinweise</h1>
	<p>
		Diese Hinweise ergänzen die <a href={IMPRINT_URL} target="_blank" rel="noopener">Datenschutzerklärung im Impressum von {OPERATOR_HOST}</a>,
		dort findest du auch den Verantwortlichen und deine Rechte (Auskunft, Berichtigung, Löschung, Einschränkung, Widerspruch, Datenübertragbarkeit, Beschwerde bei einer Aufsichtsbehörde).
		Sie gelten für {site}.
	</p>

	<h2>Editor ohne Konto</h2>
	<p>
		Der Editor speichert deinen Arbeitsbereich und Einstellungen (z. B. Hell/Dunkel, Sprache) nur lokal im Speicher deines Browsers (localStorage).
		Diese Daten werden nicht an uns übertragen, solange du sie nicht selbst in deinem Profil speicherst.
	</p>

	<h2>Konto</h2>
	<p>
		Wenn du ein Konto erstellst, speichern wir Benutzername, E-Mail-Adresse, ein gehashtes Passwort (das Passwort selbst kennen wir nicht),
		einen optionalen Profiltext sowie Zeitpunkte von Registrierung, E-Mail-Bestätigung und letzter Anmeldung.
		Rechtsgrundlage ist die Erfüllung des Nutzungsverhältnisses (Art. 6 Abs. 1 lit. b DSGVO).
		Benutzername und Profiltext sind öffentlich sichtbar, die E-Mail-Adresse nicht. Sie wird nur für die Bestätigung, das Zurücksetzen des Passworts und
		Hinweise zu deinem Konto verwendet.
	</p>
	<p>
		Für die Anmeldung setzen wir ein technisch notwendiges Cookie (<code>sa_session</code>, 30 Tage gültig), das nur eine zufällige Sitzungskennung enthält.
		Es gibt keine Tracking- oder Werbe-Cookies und keine Analyse-Dienste. Zu jeder Anmeldung speichern wir die Browser-Kennung und eine gekürzte IP-Adresse
		(letzter Teil entfernt, z. B. 203.0.113.x), damit du unter „Meine Factories → Einstellungen“ deine angemeldeten Geräte sehen und abmelden kannst; diese Daten
		werden mit dem Abmelden oder dem Ablauf der Anmeldung gelöscht (spätestens nach 30 Tagen ohne Nutzung). Ändern sich Passwort, E-Mail-Adresse,
		Zwei-Faktor-Anmeldung oder Steam-Verknüpfung deines Kontos, schicken wir dir eine E-Mail. Für die Statistik der Ersteller zählen wir Aufrufe und
		Öffnungen einer Factory im Editor pro Tag, ohne Daten über die Besucher.
	</p>

	<h2>Factories</h2>
	<p>
		Gespeicherte Factories (Planungsdaten, Titel, Beschreibung, Karte, Mod-Liste) liegen auf unserem Server. Private Factories sieht nur du
		(und Administratoren im Rahmen der Moderation). Per Link geteilte Factories kann jeder öffnen, der den Link hat. Öffentliche Factories sind für alle sichtbar, inklusive deines Benutzernamens, und können
		heruntergeladen, kopiert und bewertet werden. Bewertungen werden mit deinem Konto gespeichert; andere sehen nur den Durchschnitt. Zur Moderation können angemeldete Nutzer Factories melden; Meldungen sind nur für Administratoren sichtbar.
	</p>
	<p>
		Speicherst du eine Factory erneut, bleibt der vorherige Stand als Version erhalten (höchstens einer alle 10 Minuten, eine begrenzte Anzahl je
		Factory), damit du ihn wiederherstellen kannst; Versionen siehst nur du. Kopierst du eine öffentliche Factory eines anderen Nutzers und teilst
		deine Kopie, verweist sie auf das Original („Basiert auf …“), und das Original listet die öffentlichen Weiterentwicklungen.
	</p>

	<h2>Kommentare, Merkliste und Folgen</h2>
	<p>
		Kommentare unter öffentlichen Factories sind mit deinem Benutzernamen und dem Zeitpunkt für alle sichtbar; eigene Kommentare kannst du bearbeiten
		und löschen, der Ersteller der Factory und die Moderation können sie löschen, angemeldete Nutzer können sie melden. Die Merkliste („Merken“)
		siehst nur du; bei einer Factory wird nur angezeigt, wie oft sie insgesamt gemerkt wurde. Folgst du jemandem, zeigt dessen Profil die Zahl der
		Follower, nicht wer sie sind; dein Feed zeigt die neuen öffentlichen Factories der Leute, denen du folgst.
	</p>

	<h2>Gemeinsam bearbeiten (Multi-User)</h2>
	<p>
		Gemeinsame Sitzungen laufen über unseren eigenen Server{collab ? ` (${collab})` : ""} und stehen nur angemeldeten Nutzern zur Verfügung. Dabei
		verarbeiten wir die Arbeitsbereich-Daten des Raums, deinen Benutzernamen, eine zufällige Sitzungskennung und deine Mausposition, die die
		anderen Teilnehmer live sehen. Der Raumzustand wird gespeichert, damit Teilnehmer wieder beitreten können; inaktive Räume können nach
		einiger Zeit gelöscht werden. Die Raum-ID wirkt wie ein Passwort: Wer sie hat (z. B. über einen Einladungslink) und angemeldet ist, kann beitreten.
		Außerdem speichern wir, wer einen Raum erstellt hat, zu welcher seiner Factories er gehört und wen der Ersteller entfernt hat. Teilnehmer sehen
		die Benutzernamen aller im Raum; Administratoren mit dem passenden Recht sehen aktive Räume mit Ersteller und Teilnehmern (nicht die Raum-ID)
		und können sie beenden.
	</p>

	<h2>Server-Logs und Schutz vor Missbrauch</h2>
	<p>
		Beim Aufruf der Seite verarbeitet der Webserver technisch notwendige Daten (u. a. IP-Adresse, Zeitpunkt, abgerufene Adresse, Browser-Kennung)
		in Server-Logs, siehe Datenschutzerklärung von {OPERATOR_HOST}. Zum Schutz vor Missbrauch (z. B. zu viele Anmeldeversuche) speichern wir die IP-Adresse
		bei Anmeldung, Registrierung und ähnlichen Aktionen kurzzeitig und löschen sie spätestens nach 24 Stunden (Art. 6 Abs. 1 lit. f DSGVO).
	</p>

	<h2>Mods von ficsit.app</h2>
	<p>
		Die Mod-Suche fragt die öffentliche Schnittstelle von <a href="https://ficsit.app" target="_blank" rel="noopener noreferrer">ficsit.app</a> über unseren Server ab;
		dabei wird deine IP-Adresse nicht an ficsit.app übermittelt. Die Mod-Logos werden jedoch direkt von <code>storage.ficsit.app</code> geladen,
		wodurch dieser Dienst deine IP-Adresse erhält. Links zu Mod-Seiten führen zu ficsit.app.
	</p>

	<h2>Schriftarten</h2>
	<p>Die verwendete Schriftart wird von diesem Server ausgeliefert, es werden keine Schriftarten von Drittanbietern geladen.</p>

	<h2>Löschung</h2>
	<p>
		Du kannst einzelne Factories jederzeit löschen und dein Konto unter „Meine Factories → Einstellungen“ selbst löschen. Dabei werden dein Konto
		und alle deine Factories, Versionen, Bewertungen, Kommentare, Merkliste und Folgen sofort entfernt; in Server-Backups können sie noch bis zu deren Ablauf enthalten sein.
	</p>

	<h2>Benachrichtigungen, Sammlungen, Chat</h2>
	<p>
		Wir speichern Benachrichtigungen für dich (wer deine Factories kommentiert, bewertet, weiterentwickelt oder empfohlen hat, wer dir folgt,
		Einladungen zu Sitzungen samt Raum), höchstens die letzten 200; sie werden mit deinem Konto gelöscht. Schaltest du die wöchentliche
		E-Mail-Zusammenfassung ein, senden wir höchstens eine E-Mail pro Woche an deine Adresse und nur, wenn es Neues gibt; abschalten kannst du sie
		jederzeit in den Einstellungen. Sammlungen (Titel, Beschreibung, enthaltene Factories) werden mit deinem Konto gespeichert; öffentliche sind auf
		deinem Profil sichtbar. Chat-Nachrichten in gemeinsamen Sitzungen gehen nur an die Teilnehmer des Raums und werden nur im Arbeitsspeicher gehalten,
		solange der Raum aktiv ist (höchstens die letzten 100), nicht dauerhaft gespeichert. Einladungen kannst du nur an Leute schicken, denen du folgst
		oder die dir folgen.
	</p>

	<h2>Rezepte, Challenges, Zwei-Faktor-Anmeldung</h2>
	<p>
		Die Alternativrezepte, die du als freigeschaltet markierst, werden mit deinem Konto gespeichert und nur für deine eigenen Filter genutzt.
		Einreichungen zu Challenges sind öffentlich mit deinem Benutzernamen; Stimmen werden mit deinem Konto gespeichert, angezeigt werden nach der
		Abstimmung nur die Summen. Schaltest du die Zwei-Faktor-Anmeldung ein, speichern wir den geheimen Schlüssel deiner Authenticator-App
		verschlüsselt sowie gehashte Einmal-Wiederherstellungscodes; ausschalten kannst du sie jederzeit.
	</p>

	<h2>Anmeldung mit Steam</h2>
	<p>
		Meldest du dich mit Steam an, teilt Steam uns nur deine öffentliche SteamID mit; wir speichern sie mit deinem Konto, um dich
		wiederzuerkennen. Auf der Anmeldeseite von Steam gilt die Datenschutzerklärung von Valve. Die Verknüpfung kannst du jederzeit in den
		Einstellungen lösen. Legst du mit Steam ein neues Konto an, lesen wir einmalig den Namen aus deinem öffentlichen Steam-Profil
		(steamcommunity.com), um daraus einen Benutzernamen vorzuschlagen; er wird nur für das Registrierungsformular zwischengespeichert
		(30 Minuten gültig) und mit ihm gelöscht. Deine E-Mail-Adresse gibt Steam nie weiter.
	</p>

	<h2>Bot-Prüfung (Cloudflare Turnstile)</h2>
	<p>
		Die Formulare zur Registrierung und „Passwort vergessen“ nutzen Cloudflare Turnstile, um Menschen von Bots zu unterscheiden. Dabei lädt
		dein Browser ein Skript von Cloudflare (challenges.cloudflare.com), das technische Daten wie IP-Adresse und Browsermerkmale verarbeitet.
		Turnstile setzt keine Tracking-Cookies. Rechtsgrundlage ist unser berechtigtes Interesse, die Seite vor Missbrauch zu schützen
		(Art. 6 Abs. 1 lit. f DSGVO). Siehe die Datenschutzerklärung von Cloudflare unter cloudflare.com/privacypolicy.
	</p>

	<h2>Papierkorb, Co-Autoren, Abos</h2>
	<p>
		Gelöschte Factories bleiben 30 Tage im Papierkorb und werden danach endgültig entfernt. Co-Autoren, die du hinzufügst, können deine
		Factory öffnen und ändern; ihr Benutzername steht auf der Factory-Seite. Abonnierst du eine Factory, speichern wir das, um dich über neue
		Versionen zu informieren.
	</p>

	<h2>App und Offline-Nutzung</h2>
	<p>
		Installierst du die Seite als App, legt dein Browser die Programmdateien und die Item-Symbole in seinem Cache ab, damit der Editor auch offline
		funktioniert. Dabei werden keine Daten an Dritte übertragen; entfernen kannst du sie, indem du die App deinstallierst oder die Website-Daten löschst.
	</p>

	<h2>Deine Daten</h2>
	<p>
		Unter „Meine Factories → Einstellungen → Meine Daten“ kannst du alles, was zu deinem Konto gespeichert ist, als ZIP-Datei herunterladen
		(Kontodaten, Bewertungen, Kommentare, Merkliste, Folgen und jede Factory als Datei für den Editor).
	</p>
</article>
{/if}

<style>
	.text {
		max-width: 780px;
		line-height: 1.65;
	}
	h2 {
		margin-top: 22px;
		font-size: 1.15em !important;
	}
	p {
		margin-bottom: 10px;
	}
	code {
		font-family: monospace;
		font-size: 0.95em;
	}
</style>
