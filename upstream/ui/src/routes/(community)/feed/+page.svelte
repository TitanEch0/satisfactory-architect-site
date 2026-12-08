<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// New public factories of the creators you follow.
	import { goto } from "$app/navigation";
	import { page } from "$app/state";
	import { api, type FactoryMeta } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";

	let factories: FactoryMeta[] = $state([]);
	let total = $state(0);
	let pages = $state(1);
	let following = $state(0);
	let loading = $state(true);
	let error = $state("");

	const pageNo = $derived(Math.max(1, Number(page.url.searchParams.get("page") ?? 1) || 1));

	$effect(() => {
		load(pageNo);
	});

	async function load(no: number) {
		loading = true;
		error = "";
		await session.load();
		if (!session.user) {
			goto("/anmelden?next=%2Ffeed", { replaceState: true });
			return;
		}
		try {
			const res = await api.feed(no);
			factories = res.factories;
			total = res.total;
			pages = res.pages;
			following = res.following;
			session.feedUnread = 0;   // opening the feed marks everything as seen
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}
</script>

<svelte:head>
	<title>{t("Feed")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

<h1>{t("Feed")}</h1>
<p class="c-muted intro">
	{t("Neue öffentliche Factories von Erstellern, denen du folgst.")}
	{#if following > 0}
		<a href="/konto?tab=following">{tn(following, "Du folgst 1 Person", "Du folgst {n} Personen")}</a>
	{/if}
</p>

{#if error}<div class="c-error">{error}</div>{/if}

{#if loading && factories.length === 0}
	<p class="c-muted">{t("Lade…")}</p>
{:else if following === 0}
	<div class="c-card empty">
		<p>{t("Du folgst noch niemandem.")}</p>
		<p class="c-muted">{t("Öffne das Profil eines Erstellers (z. B. über eine Factory) und klicke auf „+ Folgen“.")}</p>
		<a class="c-btn primary" href="/factories">{t("Zu den Community-Factories")}</a>
	</div>
{:else if factories.length === 0}
	<div class="c-card empty">{t("Die Leute, denen du folgst, haben noch nichts öffentlich geteilt.")}</div>
{:else}
	<div class="c-grid" class:dim={loading}>
		{#each factories as factory (factory.id)}
			<FactoryCard {factory} />
		{/each}
	</div>
	{#if pages > 1}
		<div class="pager">
			<a class="c-btn" class:disabled={pageNo <= 1} href={`/feed?page=${pageNo - 1}`}>← {t("Zurück")}</a>
			<span>{t("Seite {n} von {total}", { n: pageNo, total: pages })}</span>
			<a class="c-btn" class:disabled={pageNo >= pages} href={`/feed?page=${pageNo + 1}`}>{t("Weiter")} →</a>
		</div>
	{/if}
	<p class="c-muted count">{tn(total, "1 Factory", "{n} Factories")}</p>
{/if}

<style lang="scss">
	h1 {
		margin-bottom: 4px;
	}
	.intro {
		margin-bottom: 16px;
	}
	.empty {
		text-align: center;
		padding: 30px;
		display: flex;
		flex-direction: column;
		gap: 10px;
		align-items: center;
	}
	.dim {
		opacity: 0.6;
	}
	.pager {
		display: flex;
		justify-content: center;
		align-items: center;
		gap: 16px;
		margin-top: 24px;
		.disabled {
			pointer-events: none;
			opacity: 0.5;
		}
	}
	.count {
		margin-top: 12px;
		text-align: center;
		font-size: 0.9em;
	}
</style>
