<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { api } from "$lib/community/api";
	import { session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t } from "$lib/community/i18n.svelte";

	let status: "busy" | "ok" | "error" = $state("busy");
	let error = $state("");

	onMount(async () => {
		const token = new URLSearchParams(location.search).get("token") ?? "";
		history.replaceState(history.state, "", location.pathname);
		try {
			await api.verify(token);
			await session.load(true);
			status = "ok";
		} catch (e: any) {
			error = e.message;
			status = "error";
		}
	});
</script>

<svelte:head>
	<title>{t("E-Mail bestätigen")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

<div class="wrap c-card">
	<h1>{t("E-Mail bestätigen")}</h1>
	{#if status === "busy"}
		<p class="c-muted">{t("Bestätige…")}</p>
	{:else if status === "ok"}
		<div class="c-success">{t("Danke! Deine E-Mail-Adresse ist bestätigt. Du kannst jetzt Factories teilen und bewerten.")}</div>
		<div class="c-row">
			<a class="c-btn primary" href="/" data-sveltekit-reload>{t("Zum Editor")}</a>
			<a class="c-btn" href={session.user ? "/konto" : "/anmelden"}>{session.user ? t("Meine Factories") : t("Anmelden")}</a>
		</div>
	{:else}
		<div class="c-error">{error}</div>
		<p class="c-muted">{t("Angemeldet kannst du unter „Meine Factories“ eine neue Bestätigungs-Mail anfordern.")}</p>
	{/if}
</div>

<style>
	.wrap {
		max-width: 520px;
		margin: 20px auto 0;
		padding: 22px;
	}
</style>
