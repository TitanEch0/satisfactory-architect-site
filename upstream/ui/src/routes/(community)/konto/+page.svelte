<script lang="ts">
	import { goto } from "$app/navigation";
	import { api, formatDate, visibilities, visibilityLabel, type FactoryMeta, type Visibility } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { linkedFactory, session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t } from "$lib/community/i18n.svelte";

	let factories: FactoryMeta[] = $state([]);
	let loading = $state(true);
	let error = $state("");
	let notice = $state("");
	let tab: "factories" | "settings" = $state("factories");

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
		await loadFactories();
	});

	async function loadFactories() {
		loading = true;
		try {
			factories = (await api.myFactories()).factories;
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
		if (!confirm(t("„{title}“ endgültig löschen? Das kann nicht rückgängig gemacht werden.", { title: f.title }))) return;
		await api.deleteFactory(f.id);
		if (linkedFactory.value?.id === f.id) linkedFactory.value = null;
		factories = factories.filter((x) => x.id !== f.id);
		flash(t("„{title}“ wurde gelöscht.", { title: f.title }));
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
		<button class:active={tab === "factories"} onclick={() => (tab = "factories")}>{t("Meine Factories")} ({factories.length})</button>
		<button class:active={tab === "settings"} onclick={() => (tab = "settings")}>{t("Einstellungen")}</button>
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
							<button class="c-btn small danger" disabled={busy} onclick={() => deleteFactory(factory)}>{t("Löschen")}</button>
						{/snippet}
					</FactoryCard>
				{/each}
			</div>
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
	.danger-zone {
		border-color: var(--danger-color);
	}
</style>
