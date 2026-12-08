<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { goto } from "$app/navigation";
	import { api, formatDate, visibilities, visibilityLabel, type FactoryMeta, type Visibility } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { linkedFactory, session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t, tn } from "$lib/community/i18n.svelte";
	import RevisionList from "$lib/community/RevisionList.svelte";
	import FollowButton from "$lib/community/FollowButton.svelte";
	import { page } from "$app/state";
	import CollectionCard from "$lib/community/CollectionCard.svelte";
	import AltRecipePicker from "$lib/community/AltRecipePicker.svelte";
	import TwoFactorSettings from "$lib/community/TwoFactorSettings.svelte";
	import NotifySettings from "$lib/community/NotifySettings.svelte";
	import DeviceSessions from "$lib/community/DeviceSessions.svelte";
	import PushSettings from "$lib/community/PushSettings.svelte";
	import type { Collection } from "$lib/community/api";

	let factories: FactoryMeta[] = $state([]);
	let loading = $state(true);
	let error = $state("");
	let notice = $state("");
	type Tab = "factories" | "collections" | "bookmarks" | "following" | "recipes" | "trash" | "settings";
	const tabFromUrl = page.url.searchParams.get("tab");
	let tab: Tab = $state((["factories", "collections", "bookmarks", "following", "recipes", "trash", "settings"] as const).find((x) => x === tabFromUrl) ?? "factories");
	let bookmarks: FactoryMeta[] | null = $state(null);
	let followingUsers: { username: string; since: number; public_factories: number; followed: boolean }[] | null = $state(null);
	let versionsFor: FactoryMeta | null = $state(null);

	function openTab(next: Tab) {
		tab = next;
		const url = new URL(location.href);
		if (next === "factories") url.searchParams.delete("tab");
		else url.searchParams.set("tab", next);
		history.replaceState(history.state, "", url.pathname + url.search);
		if (next === "bookmarks") loadBookmarks();
		if (next === "following") loadFollowing();
		if (next === "collections") loadCollections();
		if (next === "trash") loadTrash();
	}

	let coauthored: FactoryMeta[] = $state([]);
	let trash: FactoryMeta[] | null = $state(null);
	let trashDays = $state(30);
	async function loadTrash() {
		try {
			const res = await api.trash();
			trash = res.factories;
			trashDays = res.days;
		} catch (e: any) {
			error = e.message;
		}
	}
	const restoreFactory = (f: FactoryMeta) => run(async () => {
		const restored = (await api.restoreFactory(f.id)).factory;
		trash = (trash ?? []).filter((x) => x.id !== f.id);
		factories = [restored, ...factories];
		flash(t("„{title}“ ist wiederhergestellt.", { title: f.title }));
	});
	const purgeFactory = (f: FactoryMeta) => run(async () => {
		if (!confirm(t("„{title}“ endgültig löschen? Das kann nicht rückgängig gemacht werden.", { title: f.title }))) return;
		await api.purgeFactory(f.id);
		trash = (trash ?? []).filter((x) => x.id !== f.id);
		flash(t("„{title}“ wurde endgültig gelöscht.", { title: f.title }));
	});

	let collections: Collection[] | null = $state(null);
	let newCollection = $state("");
	async function loadCollections() {
		try {
			collections = (await api.myCollections()).collections;
		} catch (e: any) {
			error = e.message;
		}
	}
	const createCollection = () => run(async () => {
		const title = newCollection.trim();
		if (!title) return;
		const c = (await api.createCollection({ title })).collection;
		collections = [c, ...(collections ?? [])];
		newCollection = "";
		location.href = `/sammlung/${c.id}`;
	});

	let digest = $state(false);
	const unlinkSteam = () => run(async () => {
		session.user = (await api.steamUnlink()).user;
		flash(t("Steam-Verknüpfung gelöst."));
	});
	const saveDigest = () => run(async () => {
		session.user = (await api.updateProfileSettings({ digest_weekly: digest })).user;
		flash(digest ? t("Wöchentliche Zusammenfassung ist an.") : t("Wöchentliche Zusammenfassung ist aus."));
	});

	async function loadBookmarks() {
		try {
			bookmarks = (await api.myBookmarks()).factories;
		} catch (e: any) {
			error = e.message;
		}
	}

	async function loadFollowing() {
		try {
			followingUsers = (await api.myFollowing()).users.map((u) => ({ ...u, followed: true }));
		} catch (e: any) {
			error = e.message;
		}
	}

	const unbookmark = (f: FactoryMeta) => run(async () => {
		await api.unbookmark(f.id);
		bookmarks = (bookmarks ?? []).filter((x) => x.id !== f.id);
	});

	let bio = $state("");
	let autosave = $state(0);
	let newEmail = $state("");
	let emailPassword = $state("");
	let currentPassword = $state("");
	let newPassword = $state("");
	let newPassword2 = $state("");
	let deletePassword = $state("");
	let busy = $state(false);

	onMount(async () => {
		await session.load();
		if (!session.user) {
			goto("/anmelden?next=%2Fkonto", { replaceState: true });
			return;
		}
		bio = session.user.bio;
		autosave = session.user.autosave_seconds ?? 0;
		newEmail = session.user.email ?? "";
		if (tab === "bookmarks") loadBookmarks();
		if (tab === "following") loadFollowing();
		if (tab === "collections") loadCollections();
		if (tab === "trash") loadTrash();
		digest = session.user.digest_weekly ?? false;
		const steam = page.url.searchParams.get("steam");
		if (steam === "linked") flash(t("Steam ist jetzt verknüpft."));
		if (steam === "taken") error = t("Dieses Steam-Konto ist schon mit einem anderen Konto verknüpft.");
		await loadFactories();
	});

	async function loadFactories() {
		loading = true;
		try {
			const res = await api.myFactories();
			factories = res.factories;
			coauthored = res.coauthored ?? [];
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}

	function flash(text: string) {
		notice = text;
		error = "";
		window.scrollTo({ top: 0, behavior: "smooth" });
	}

	async function run(action: () => Promise<void>) {
		busy = true;
		error = "";
		notice = "";
		try {
			await action();
		} catch (e: any) {
			error = e.message;
			window.scrollTo({ top: 0, behavior: "smooth" });
		} finally {
			busy = false;
		}
	}

	const setVisibility = (f: FactoryMeta, visibility: Visibility) => run(async () => {
		const updated = (await api.updateFactory(f.id, { visibility })).factory;
		factories = factories.map((x) => (x.id === f.id ? updated : x));
		const texts: Record<Visibility, string> = {
			private: "„{title}“ ist jetzt privat.",
			link: "„{title}“ kann jetzt per Link geöffnet werden (Link unter „Details“).",
			public: "„{title}“ ist jetzt öffentlich in der Community.",
		};
		flash(t(texts[updated.visibility], { title: f.title }));
	});

	const deleteFactory = (f: FactoryMeta) => run(async () => {
		if (!confirm(t("„{title}“ in den Papierkorb verschieben? Du kannst sie dort 30 Tage lang wiederherstellen.", { title: f.title }))) return;
		await api.deleteFactory(f.id);
		if (linkedFactory.value?.id === f.id) linkedFactory.value = null;
		factories = factories.filter((x) => x.id !== f.id);
		trash = null;
		flash(t("„{title}“ liegt jetzt im Papierkorb.", { title: f.title }));
	});

	const resend = () => run(async () => {
		await api.resendVerification();
		flash(t("Bestätigungs-Mail wurde erneut gesendet. Schau auch im Spam-Ordner nach."));
	});

	const autosaveChoices = [0, 30, 60, 120, 300, 600];
	function autosaveLabel(s: number): string {
		if (s === 0) return t("Aus");
		return s < 60 ? t("alle {n} Sekunden", { n: s }) : s === 60 ? t("jede Minute") : t("alle {n} Minuten", { n: s / 60 });
	}

	const saveAutosave = () => run(async () => {
		session.user = (await api.updateProfile({ autosave_seconds: autosave })).user;
		flash(autosave ? t("Automatisches Speichern: {label}.", { label: autosaveLabel(autosave) }) : t("Automatisches Speichern ist aus."));
	});

	const saveBio = () => run(async () => {
		session.user = (await api.updateProfile({ bio })).user;
		flash(t("Profiltext gespeichert."));
	});

	const saveEmail = () => run(async () => {
		session.user = (await api.changeEmail(newEmail.trim(), emailPassword)).user;
		emailPassword = "";
		flash(t("E-Mail-Adresse geändert. Bitte bestätige die neue Adresse über den Link in der E-Mail."));
	});

	const savePassword = () => run(async () => {
		if (newPassword !== newPassword2) throw new Error(t("Die neuen Passwörter stimmen nicht überein."));
		await api.changePassword(currentPassword, newPassword);
		currentPassword = newPassword = newPassword2 = "";
		flash(t("Passwort geändert. Andere Geräte wurden abgemeldet."));
	});

	const deleteAccount = () => run(async () => {
		if (!confirm(t("Konto und ALLE deine Factories endgültig löschen? Das kann nicht rückgängig gemacht werden."))) return;
		await api.deleteAccount(deletePassword);
		session.user = null;
		linkedFactory.value = null;
		location.href = "/factories";
	});
</script>

<svelte:head>
	<title>{t("Meine Factories")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

{#if session.user}
	{@const user = session.user}
	<div class="head">
		<div>
			<h1>{t("Hallo {name}", { name: user.username })}</h1>
			<p class="c-muted">
				{t("Mitglied seit {date}", { date: formatDate(user.created_at) })} ·
				<a href={`/u/${encodeURIComponent(user.username)}`}>{t("Öffentliches Profil ansehen")}</a>
			</p>
		</div>
		<a class="c-btn primary" href="/" data-sveltekit-reload>{t("Zum Editor")}</a>
	</div>

	{#if !user.email_verified}
		<div class="c-notice">
			{t("Bitte bestätige deine E-Mail-Adresse ({email}) über den Link in der Mail, um Factories teilen und bewerten zu können.", { email: user.email ?? "" })}
			<button class="c-btn link" disabled={busy} onclick={resend}>{t("Mail erneut senden")}</button>
		</div>
	{/if}
	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if error}<div class="c-error">{error}</div>{/if}

	<div class="tabs">
		<button class:active={tab === "factories"} onclick={() => openTab("factories")}>{t("Meine Factories")} ({factories.length})</button>
		<button class:active={tab === "collections"} onclick={() => openTab("collections")}>📚 {t("Sammlungen")}{collections ? ` (${collections.length})` : ""}</button>
		<button class:active={tab === "bookmarks"} onclick={() => openTab("bookmarks")}>🔖 {t("Gemerkt")}{bookmarks ? ` (${bookmarks.length})` : ""}</button>
		<button class:active={tab === "following"} onclick={() => openTab("following")}>{t("Folge ich")}{followingUsers ? ` (${followingUsers.filter((u) => u.followed).length})` : ""}</button>
		<button class:active={tab === "recipes"} onclick={() => openTab("recipes")}>{t("Alternativrezepte")} ({user.alt_recipes?.length ?? 0})</button>
		<button class:active={tab === "trash"} onclick={() => openTab("trash")}>🗑 {t("Papierkorb")}{trash ? ` (${trash.length})` : ""}</button>
		<button class:active={tab === "settings"} onclick={() => openTab("settings")}>{t("Einstellungen")}</button>
	</div>

	{#if tab === "factories"}
		{#if loading}
			<p class="c-muted">{t("Lade…")}</p>
		{:else if factories.length === 0}
			<div class="c-card empty">
				<p>{t("Du hast noch keine Factories gespeichert.")}</p>
				<p class="c-muted">{t("Öffne den Editor, plane deine Fabrik und wähle im Menü (☰ oben links) „In Profil speichern“ – oder drücke Strg+S.")}</p>
				<a class="c-btn primary" href="/" data-sveltekit-reload>{t("Zum Editor")}</a>
			</div>
		{:else}
			<div class="grid">
				{#each factories as factory (factory.id)}
					<FactoryCard {factory} showAuthor={false} showStatus>
						{#snippet actions()}
							<a class="c-btn small primary" href={`/?open=${factory.id}`} data-sveltekit-reload>{t("Im Editor öffnen")}</a>
							<a class="c-btn small" href={`/f/${factory.id}`}>{t("Details")}</a>
							{#if !factory.removed}
								<select class="c-input vis" title={t("Sichtbarkeit")} value={factory.visibility} disabled={busy}
									onchange={(e) => setVisibility(factory, (e.target as HTMLSelectElement).value as Visibility)}>
									{#each visibilities as key (key)}
										<option value={key} disabled={key !== "private" && !user.email_verified && factory.visibility !== key}>{visibilityLabel(key)}</option>
									{/each}
								</select>
							{/if}
							<button class="c-btn small" onclick={() => (versionsFor = factory)} title={t("Ältere Stände ansehen und wiederherstellen")}>{t("Versionen")}</button>
							<button class="c-btn small danger" disabled={busy} onclick={() => deleteFactory(factory)}>{t("Löschen")}</button>
						{/snippet}
					</FactoryCard>
				{/each}
			</div>
		{/if}
		{#if coauthored.length > 0}
			<h2 class="shared-head">{t("Mit mir geteilt (Co-Autor)")}</h2>
			<div class="grid">
				{#each coauthored as factory (factory.id)}
					<FactoryCard {factory}>
						{#snippet actions()}
							<a class="c-btn small primary" href={`/?open=${factory.id}`} data-sveltekit-reload>{t("Im Editor öffnen")}</a>
							<a class="c-btn small" href={`/f/${factory.id}`}>{t("Details")}</a>
						{/snippet}
					</FactoryCard>
				{/each}
			</div>
		{/if}
	{:else if tab === "trash"}
		<p class="c-muted" style="margin-bottom: 12px;">{t("Gelöschte Factories bleiben {n} Tage hier und werden danach endgültig entfernt.", { n: trashDays })}</p>
		{#if trash === null}
			<p class="c-muted">{t("Lade…")}</p>
		{:else if trash.length === 0}
			<div class="c-card empty"><p>{t("Der Papierkorb ist leer.")}</p></div>
		{:else}
			<div class="grid">
				{#each trash as factory (factory.id)}
					<FactoryCard {factory} showAuthor={false}>
						{#snippet actions()}
							<span class="c-muted small-note">{t("endgültig weg am {date}", { date: formatDate(factory.purge_at) })}</span>
							<button class="c-btn small primary" disabled={busy} onclick={() => restoreFactory(factory)}>{t("Wiederherstellen")}</button>
							<button class="c-btn small danger" disabled={busy} onclick={() => purgeFactory(factory)}>{t("Endgültig löschen")}</button>
						{/snippet}
					</FactoryCard>
				{/each}
			</div>
		{/if}
	{:else if tab === "collections"}
		<form class="c-row new-collection" onsubmit={(e) => { e.preventDefault(); createCollection(); }}>
			<input class="c-input" maxlength="100" placeholder={t("Neue Sammlung, z. B. „Meine Megabase“")} bind:value={newCollection} />
			<button class="c-btn primary" disabled={busy || !newCollection.trim()}>{t("Anlegen")}</button>
		</form>
		{#if collections === null}
			<p class="c-muted">{t("Lade…")}</p>
		{:else if collections.length === 0}
			<div class="c-card empty">
				<p>{t("Noch keine Sammlungen.")}</p>
				<p class="c-muted">{t("Bündle mehrere Factories – eigene und fremde – z. B. alle Abschnitte einer Megabase. Öffentliche Sammlungen erscheinen auf deinem Profil.")}</p>
			</div>
		{:else}
			<div class="grid">
				{#each collections as c (c.id)}
					<CollectionCard collection={c} showStatus />
				{/each}
			</div>
		{/if}
	{:else if tab === "bookmarks"}
		{#if bookmarks === null}
			<p class="c-muted">{t("Lade…")}</p>
		{:else if bookmarks.length === 0}
			<div class="c-card empty">
				<p>{t("Noch nichts gemerkt.")}</p>
				<p class="c-muted">{t("Auf der Seite einer geteilten Factory merkst du sie dir mit „🔖 Merken“.")}</p>
				<a class="c-btn primary" href="/factories">{t("Zu den Community-Factories")}</a>
			</div>
		{:else}
			<div class="grid">
				{#each bookmarks as factory (factory.id)}
					<FactoryCard {factory}>
						{#snippet actions()}
							<a class="c-btn small primary" href={`/?open=${factory.id}`} data-sveltekit-reload>{t("Im Editor öffnen")}</a>
							<button class="c-btn small" disabled={busy} onclick={() => unbookmark(factory)}>{t("Entfernen")}</button>
						{/snippet}
					</FactoryCard>
				{/each}
			</div>
		{/if}
	{:else if tab === "recipes"}
		<AltRecipePicker />
	{:else if tab === "following"}
		{#if followingUsers === null}
			<p class="c-muted">{t("Lade…")}</p>
		{:else if followingUsers.length === 0}
			<div class="c-card empty">
				<p>{t("Du folgst noch niemandem.")}</p>
				<p class="c-muted">{t("Öffne das Profil eines Erstellers (z. B. über eine Factory) und klicke auf „+ Folgen“.")}</p>
			</div>
		{:else}
			<p class="c-muted" style="margin-bottom: 10px;">{t("Neue öffentliche Factories dieser Leute erscheinen in deinem")} <a href="/feed">{t("Feed")}</a>.</p>
			<ul class="following">
				{#each followingUsers as u (u.username)}
					<li class="c-card">
						<a href={`/u/${encodeURIComponent(u.username)}`}><strong>{u.username}</strong></a>
						<span class="c-muted">{tn(u.public_factories, "1 geteilte Factory", "{n} geteilte Factories")} · {t("seit {date}", { date: formatDate(u.since) })}</span>
						<span class="spacer"></span>
						<FollowButton username={u.username} small bind:followed={u.followed} />
					</li>
				{/each}
			</ul>
		{/if}
	{:else}
		<div class="settings">
			<form class="c-card" onsubmit={(e) => { e.preventDefault(); saveAutosave(); }}>
				<h2>{t("Editor")}</h2>
				<label class="c-field">
					<span>{t("Automatisch speichern")}</span>
					<select bind:value={autosave}>
						{#each autosaveChoices as s (s)}
							<option value={s}>{autosaveLabel(s)}</option>
						{/each}
					</select>
					<span class="c-hint">{t("Speichert Factories, die mit deinem Profil verknüpft sind, automatisch, sobald sie so lange ungespeicherte Änderungen haben. Kopien fremder Factories und neue Tabs speicherst du einmal selbst (Strg+S).")}</span>
				</label>
				<div class="c-actions"><button class="c-btn primary" disabled={busy || autosave === (user.autosave_seconds ?? 0)}>{t("Speichern")}</button></div>
			</form>

			<form class="c-card" onsubmit={(e) => { e.preventDefault(); saveBio(); }}>
				<h2>{t("Profil")}</h2>
				<label class="c-field">
					<span>{t("Über mich")} <span class="c-muted">({t("öffentlich sichtbar")})</span></span>
					<textarea maxlength="1000" bind:value={bio} placeholder={t("z. B. Spielstil, Lieblings-Mods, Server…")}></textarea>
				</label>
				<div class="c-actions"><button class="c-btn primary" disabled={busy}>{t("Speichern")}</button></div>
			</form>

			<form class="c-card" onsubmit={(e) => { e.preventDefault(); saveEmail(); }}>
				<h2>{t("E-Mail-Adresse")}</h2>
				<label class="c-field">
					<span>{t("E-Mail")} {user.email_verified ? "✓ " + t("bestätigt") : "(" + t("nicht bestätigt") + ")"}</span>
					<input type="email" required maxlength="190" autocomplete="email" bind:value={newEmail} />
				</label>
				<label class="c-field">
					<span>{t("Aktuelles Passwort")}</span>
					<input type="password" required autocomplete="current-password" bind:value={emailPassword} />
				</label>
				<div class="c-actions"><button class="c-btn primary" disabled={busy || newEmail.trim() === user.email}>{t("E-Mail ändern")}</button></div>
			</form>

			<form class="c-card" onsubmit={(e) => { e.preventDefault(); savePassword(); }}>
				<h2>{t("Passwort ändern")}</h2>
				<label class="c-field">
					<span>{t("Aktuelles Passwort")}</span>
					<input type="password" required autocomplete="current-password" bind:value={currentPassword} />
				</label>
				<label class="c-field">
					<span>{t("Neues Passwort (mind. 8 Zeichen)")}</span>
					<input type="password" required minlength="8" autocomplete="new-password" bind:value={newPassword} />
				</label>
				<label class="c-field">
					<span>{t("Neues Passwort wiederholen")}</span>
					<input type="password" required minlength="8" autocomplete="new-password" bind:value={newPassword2} />
				</label>
				<div class="c-actions"><button class="c-btn primary" disabled={busy}>{t("Passwort ändern")}</button></div>
			</form>

			<form class="c-card" onsubmit={(e) => { e.preventDefault(); saveDigest(); }}>
				<h2>{t("Benachrichtigungen")}</h2>
				<p class="c-muted" style="margin-bottom: 10px;">{t("Kommentare, Bewertungen, neue Follower, Weiterentwicklungen und Einladungen siehst du unter 🔔.")}</p>
				<label class="c-check">
					<input type="checkbox" bind:checked={digest} disabled={!user.email_verified} />
					<span>{t("Wöchentliche Zusammenfassung per E-Mail")}</span>
				</label>
				<span class="c-hint">{t("Höchstens eine E-Mail pro Woche und nur, wenn es Neues gibt.")}</span>
				<div class="c-actions"><button class="c-btn primary" disabled={busy || digest === (user.digest_weekly ?? false)}>{t("Speichern")}</button></div>
				<PushSettings />
				<details class="notify-details">
					<summary>{t("Einzeln einstellen")}</summary>
					<NotifySettings />
				</details>
			</form>

			<TwoFactorSettings />

			<DeviceSessions />

			<div class="c-card">
				<h2>Steam</h2>
				{#if user.steam_linked}
					<p class="c-muted" style="margin-bottom: 12px;">✓ {t("Verknüpft – du kannst dich mit Steam anmelden.")}</p>
					<div class="c-actions"><button class="c-btn" disabled={busy} onclick={unlinkSteam}>{t("Verknüpfung lösen")}</button></div>
				{:else}
					<p class="c-muted" style="margin-bottom: 12px;">{t("Verknüpfe dein Steam-Konto, um dich mit einem Klick anzumelden. Wir bekommen nur deine Steam-ID, kein Passwort.")}</p>
					<div class="c-actions"><a class="c-btn primary" href="/api/auth/steam?mode=link&next=%2Fkonto">{t("Mit Steam verknüpfen")}</a></div>
				{/if}
			</div>

			<div class="c-card">
				<h2>{t("Meine Daten")}</h2>
				<p class="c-muted" style="margin-bottom: 12px;">{t("Lade alles herunter, was zu deinem Konto gespeichert ist: Kontodaten, Bewertungen, Kommentare, Merkliste, wem du folgst – und jede Factory als Datei, die du im Editor wieder öffnen kannst.")}</p>
				<div class="c-actions"><a class="c-btn primary" href={api.exportUrl} download>{t("Datenexport herunterladen (ZIP)")}</a></div>
			</div>

			<form class="c-card danger-zone" onsubmit={(e) => { e.preventDefault(); deleteAccount(); }}>
				<h2>{t("Konto löschen")}</h2>
				<p class="c-muted" style="margin-bottom: 12px;">{t("Löscht dein Konto und alle deine gespeicherten und geteilten Factories endgültig.")}</p>
				<label class="c-field">
					<span>{t("Passwort zur Bestätigung")}</span>
					<input type="password" required autocomplete="current-password" bind:value={deletePassword} />
				</label>
				<div class="c-actions"><button class="c-btn danger" disabled={busy}>{t("Konto endgültig löschen")}</button></div>
			</form>
		</div>
	{/if}
{:else}
	<p class="c-muted">{t("Lade…")}</p>
{/if}

{#if versionsFor}
	<!-- svelte-ignore a11y_no_static_element_interactions -->
	<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (versionsFor = null)}>
		<div class="c-modal" role="dialog" aria-modal="true">
			<h2>{t("Versionen von „{title}“", { title: versionsFor.title })}</h2>
			<RevisionList factoryId={versionsFor.id} title={versionsFor.title} onRestored={(f) => (factories = factories.map((x) => (x.id === f.id ? f : x)))} />
			<div class="c-actions" style="margin-top: 14px;"><button class="c-btn" onclick={() => (versionsFor = null)}>{t("Schließen")}</button></div>
		</div>
	</div>
{/if}

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		gap: 16px;
		flex-wrap: wrap;
		margin-bottom: 16px;
		h1 { margin-bottom: 2px !important; }
	}
	.tabs {
		display: flex;
		gap: 4px;
		margin-bottom: 18px;
		border-bottom: 1px solid var(--background-200);
		button {
			padding: 8px 14px;
			font-weight: 600;
			color: var(--background-600);
			border-bottom: 2px solid transparent;
			margin-bottom: -1px;
			&.active {
				color: var(--text);
				border-bottom-color: var(--primary);
			}
		}
	}
	.grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
		gap: 14px;
	}
	.empty {
		text-align: center;
		padding: 30px;
		display: flex;
		flex-direction: column;
		gap: 10px;
		align-items: center;
	}
	.settings {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
		gap: 16px;
		align-items: start;
	}
	.vis {
		width: auto;
		padding: 3px 6px;
		font-size: 0.9em;
	}
	.shared-head {
		margin: 24px 0 10px;
	}
	.small-note {
		font-size: 0.8em;
	}
	.new-collection {
		margin-bottom: 14px;
		max-width: 560px;
		input {
			flex: 1;
		}
	}
	.notify-details {
		margin-top: 10px;
		summary {
			cursor: pointer;
			font-weight: 600;
		}
	}
	.following {
		list-style: none;
		display: flex;
		flex-direction: column;
		gap: 8px;
		max-width: 720px;
		li {
			display: flex;
			align-items: center;
			gap: 10px;
			flex-wrap: wrap;
		}
		a {
			text-decoration: none;
		}
		.spacer {
			flex: 1;
		}
	}
	.danger-zone {
		border-color: var(--danger-color);
	}
</style>
