<script lang="ts">
	import { api } from "$lib/community/api";
	import { nextPath, session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t } from "$lib/community/i18n.svelte";

	type Mode = "login" | "register" | "forgot" | "twofactor";
	let ticket = $state("");
	let code = $state("");
	let mode: Mode = $state("login");
	let login = $state("");
	let password = $state("");
	let username = $state("");
	let email = $state("");
	let password2 = $state("");
	let acceptPrivacy = $state(false);
	let busy = $state(false);
	let error = $state("");
	let notice = $state("");

	onMount(async () => {
		if (new URLSearchParams(location.search).get("modus") === "registrieren") mode = "register";
		await session.load();
		if (session.user) finish();
	});

	function finish() {
		// full load, so the editor (if that is the target) starts with the new session
		location.href = nextPath("/konto");
	}

	function switchMode(m: Mode) {
		mode = m;
		error = "";
		notice = "";
	}

	async function submit(e: SubmitEvent) {
		e.preventDefault();
		error = "";
		notice = "";
		busy = true;
		try {
			if (mode === "login") {
				const res = await api.login(login.trim(), password);
				if (res.two_factor && res.ticket) {
					// second step: code from the authenticator app (or a recovery code)
					ticket = res.ticket;
					mode = "twofactor";
					return;
				}
				session.user = res.user ?? null;
				finish();
			} else if (mode === "twofactor") {
				const res = await api.twoFactorLogin(ticket, code.trim());
				session.user = res.user;
				finish();
			} else if (mode === "register") {
				if (password !== password2) {
					error = t("Die Passwörter stimmen nicht überein.");
					return;
				}
				const res = await api.register(username.trim(), email.trim(), password, acceptPrivacy);
				session.user = res.user;
				finish();
			} else {
				await api.forgot(email.trim());
				notice = t("Falls ein Konto mit dieser Adresse existiert, haben wir dir einen Link zum Zurücksetzen geschickt (1 Stunde gültig). Schau auch im Spam-Ordner nach.");
			}
		} catch (err: any) {
			error = err.message;
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>{mode === "register" ? t("Registrieren") : t("Anmelden")} · Satisfactory Architect</title>
</svelte:head>

<div class="wrap">
	<div class="c-card box">
		{#if mode !== "forgot"}
			<div class="tabs">
				<button class:active={mode === "login"} onclick={() => switchMode("login")}>{t("Anmelden")}</button>
				<button class:active={mode === "register"} onclick={() => switchMode("register")}>{t("Registrieren")}</button>
			</div>
		{:else}
			<h1>{t("Passwort vergessen")}</h1>
		{/if}

		{#if error}<div class="c-error">{error}</div>{/if}
		{#if notice}<div class="c-success">{notice}</div>{/if}

		<form onsubmit={submit}>
			{#if mode === "twofactor"}
				<p class="c-muted" style="margin-bottom: 10px;">{t("Gib den 6-stelligen Code aus deiner Authenticator-App ein – oder einen deiner Wiederherstellungscodes.")}</p>
				<label class="c-field">
					<span>{t("Code")}</span>
					<input type="text" inputmode="text" autocomplete="one-time-code" required maxlength="12" bind:value={code} />
				</label>
				<button class="c-btn primary full" type="submit" disabled={busy}>{busy ? t("Melde an…") : t("Bestätigen")}</button>
				<button class="c-btn link forgot" type="button" onclick={() => { switchMode("login"); code = ""; }}>{t("Zurück")}</button>
			{:else if mode === "login"}
				<label class="c-field">
					<span>{t("Benutzername oder E-Mail")}</span>
					<input type="text" autocomplete="username" required bind:value={login} />
				</label>
				<label class="c-field">
					<span>{t("Passwort")}</span>
					<input type="password" autocomplete="current-password" required bind:value={password} />
				</label>
				<button class="c-btn primary full" type="submit" disabled={busy}>{busy ? t("Melde an…") : t("Anmelden")}</button>
				<button class="c-btn link forgot" type="button" onclick={() => switchMode("forgot")}>{t("Passwort vergessen?")}</button>
			{:else if mode === "register"}
				{#if !session.registrationOpen}
					<div class="c-notice">{t("Die Registrierung ist derzeit geschlossen.")}</div>
				{/if}
				<label class="c-field">
					<span>{t("Benutzername")}</span>
					<input type="text" autocomplete="username" required minlength="3" maxlength="24" pattern="[A-Za-z0-9_\-]+" bind:value={username} />
					<span class="c-hint">{t("3–24 Zeichen: Buchstaben, Zahlen, _ und -. Wird öffentlich bei geteilten Factories angezeigt.")}</span>
				</label>
				<label class="c-field">
					<span>{t("E-Mail")}</span>
					<input type="email" autocomplete="email" required maxlength="190" bind:value={email} />
					<span class="c-hint">{t("Für die Bestätigung und zum Zurücksetzen des Passworts. Wird nicht öffentlich angezeigt.")}</span>
				</label>
				<label class="c-field">
					<span>{t("Passwort")}</span>
					<input type="password" autocomplete="new-password" required minlength="8" bind:value={password} />
					<span class="c-hint">{t("Mindestens 8 Zeichen.")}</span>
				</label>
				<label class="c-field">
					<span>{t("Passwort wiederholen")}</span>
					<input type="password" autocomplete="new-password" required minlength="8" bind:value={password2} />
				</label>
				<label class="c-check">
					<input type="checkbox" required bind:checked={acceptPrivacy} />
					<span>{t("Ich habe die")} <a href="/datenschutz" target="_blank">{t("Datenschutzhinweise")}</a> {t("gelesen.")}</span>
				</label>
				<button class="c-btn primary full" type="submit" disabled={busy || !session.registrationOpen}>{busy ? t("Registriere…") : t("Konto erstellen")}</button>
			{:else}
				<p class="c-muted" style="margin-bottom: 12px;">{t("Gib die E-Mail-Adresse deines Kontos ein. Du bekommst einen Link zum Setzen eines neuen Passworts.")}</p>
				<label class="c-field">
					<span>{t("E-Mail")}</span>
					<input type="email" autocomplete="email" required bind:value={email} />
				</label>
				<button class="c-btn primary full" type="submit" disabled={busy}>{busy ? t("Sende…") : t("Link anfordern")}</button>
				<button class="c-btn link forgot" type="button" onclick={() => switchMode("login")}>← {t("Zurück zur Anmeldung")}</button>
			{/if}
		</form>
	</div>
	<p class="c-muted info">
		{t("Mit einem Konto kannst du deine Factories online in deinem Profil speichern, auf anderen Geräten öffnen und mit der Community teilen. Der Editor selbst funktioniert auch ohne Konto (Speicherung im Browser).")}
	</p>
</div>

<style lang="scss">
	.wrap {
		max-width: 440px;
		margin: 20px auto 0;
	}
	.box {
		padding: 22px;
	}
	.tabs {
		display: flex;
		margin-bottom: 18px;
		border-bottom: 1px solid var(--background-200);
		button {
			flex: 1;
			padding: 8px;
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
	.full {
		width: 100%;
		margin-top: 4px;
	}
	.forgot {
		display: block;
		margin: 12px auto 0;
		font-size: 0.9em;
	}
	.info {
		margin-top: 14px;
		font-size: 0.9em;
		text-align: center;
	}
</style>
