<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { api } from "$lib/community/api";
	import { onMount } from "svelte";
	import { t } from "$lib/community/i18n.svelte";

	let token = "";
	let password = $state("");
	let password2 = $state("");
	let busy = $state(false);
	let error = $state("");

	onMount(() => {
		token = new URLSearchParams(location.search).get("token") ?? "";
		history.replaceState(history.state, "", location.pathname);
		if (!token) error = t("Der Link ist unvollständig. Bitte fordere einen neuen an.");
	});

	async function submit(e: SubmitEvent) {
		e.preventDefault();
		error = "";
		if (password !== password2) {
			error = t("Die Passwörter stimmen nicht überein.");
			return;
		}
		busy = true;
		try {
			const res = await api.reset(token, password);
			// with two-factor login the new password is used for a normal login (with code)
			location.href = res.login_required ? "/anmelden?next=%2Fkonto" : "/konto";
		} catch (err: any) {
			error = err.message;
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>{t("Neues Passwort")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

<div class="wrap c-card">
	<h1>{t("Neues Passwort setzen")}</h1>
	{#if error}<div class="c-error">{error}</div>{/if}
	<form onsubmit={submit}>
		<label class="c-field">
			<span>{t("Neues Passwort (mind. 8 Zeichen)")}</span>
			<input type="password" required minlength="8" autocomplete="new-password" bind:value={password} />
		</label>
		<label class="c-field">
			<span>{t("Wiederholen")}</span>
			<input type="password" required minlength="8" autocomplete="new-password" bind:value={password2} />
		</label>
		<button class="c-btn primary" type="submit" disabled={busy}>{busy ? t("Speichere…") : t("Passwort speichern")}</button>
		<a class="c-btn link" href="/anmelden" style="margin-left: 12px;">{t("Neuen Link anfordern")}</a>
	</form>
</div>

<style>
	.wrap {
		max-width: 440px;
		margin: 20px auto 0;
		padding: 22px;
	}
</style>
