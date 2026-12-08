<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// Leaderboard of a month: most active creators and most popular factories (ratings, bookmarks, comments, wins).
	import { goto } from "$app/navigation";
	import { page } from "$app/state";
	import { api, type FactoryMeta } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { i18n, t } from "$lib/community/i18n.svelte";

	type Creator = { username: string; score: number; shared: number; wins: number };
	let factories: (FactoryMeta & { score: number })[] = $state([]);
	let creators: Creator[] = $state([]);
	let loading = $state(true);
	let error = $state("");

	// the current month and the five before (UTC)
	const months = (() => {
		const out: string[] = [];
		const d = new Date();
		for (let i = 0; i < 6; i++) {
			const m = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() - i, 1));
			out.push(m.toISOString().slice(0, 7));
		}
		return out;
	})();
	const month = $derived(page.url.searchParams.get("monat") ?? months[0]);
	const monthLabel = (m: string) => new Date(m + "-01T12:00:00Z").toLocaleDateString(i18n.locale, { month: "long", year: "numeric" });

	$effect(() => {
		load(month);
	});

	async function load(m: string) {
		loading = true;
		error = "";
		try {
			const res = await api.leaderboard(m);
			factories = res.factories;
			creators = res.creators;
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}

	const medal = (i: number) => (i === 0 ? "🥇" : i === 1 ? "🥈" : i === 2 ? "🥉" : `${i + 1}.`);
</script>

<svelte:head>
	<title>{t("Bestenliste")} · Satisfactory Architect</title>
</svelte:head>
<Seo description={t("Bestenliste der Community: die aktivsten Satisfactory-Bauer und die am besten bewerteten Factories.")} />

<div class="head">
	<div>
		<h1>🏅 {t("Bestenliste")}</h1>
		<p class="c-muted">{t("Wer im Monat am meisten bewegt hat: Bewertungen, Merkliste, Kommentare, neue Factories und Challenge-Siege.")}</p>
	</div>
	<select class="c-input" value={month} onchange={(e) => goto(`/bestenliste?monat=${(e.target as HTMLSelectElement).value}`, { noScroll: true })}>
		{#each months as m (m)}<option value={m}>{monthLabel(m)}</option>{/each}
	</select>
</div>

{#if error}<div class="c-error">{error}</div>{/if}

<div class="layout" class:dim={loading}>
	<section class="c-card creators">
		<h2>{t("Top-Ersteller")}</h2>
		{#if creators.length === 0 && !loading}
			<p class="c-muted">{t("In diesem Monat noch keine Aktivität.")}</p>
		{:else}
			<ol>
				{#each creators as c, i (c.username)}
					<li>
						<span class="rank">{medal(i)}</span>
						<a href={`/u/${encodeURIComponent(c.username)}`}>{c.username}</a>
						<span class="c-muted detail">
							{c.shared > 0 ? t("{n} neu geteilt", { n: c.shared }) : ""}{c.wins > 0 ? (c.shared > 0 ? " · " : "") + t("{n}× Challenge gewonnen", { n: c.wins }) : ""}
						</span>
						<b class="score">{c.score.toLocaleString()}</b>
					</li>
				{/each}
			</ol>
			<p class="c-hint">{t("Punkte: Bewertung 3 (+ Sterne), gemerkt 2, Kommentar 1, neue öffentliche Factory 2, Challenge-Sieg 10.")}</p>
		{/if}
	</section>

	<section>
		<h2>{t("Beliebteste Factories im {month}", { month: monthLabel(month) })}</h2>
		{#if factories.length === 0 && !loading}
			<p class="c-muted">{t("In diesem Monat noch keine Aktivität.")}</p>
		{:else}
			<div class="c-grid">
				{#each factories as f, i (f.id)}
					<FactoryCard factory={f}>
						{#snippet actions()}
							<span class="rank-badge">{medal(i)}</span>
						{/snippet}
					</FactoryCard>
				{/each}
			</div>
		{/if}
	</section>
</div>

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		gap: 12px;
		flex-wrap: wrap;
		margin-bottom: 16px;
		h1 {
			margin-bottom: 4px;
		}
		select {
			width: auto;
		}
	}
	.layout {
		display: grid;
		grid-template-columns: 320px minmax(0, 1fr);
		gap: 20px;
		align-items: start;
		@media (max-width: 860px) {
			grid-template-columns: 1fr;
		}
		&.dim {
			opacity: 0.6;
		}
	}
	.creators ol {
		list-style: none;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 6px;
		margin: 8px 0;
		li {
			display: grid;
			grid-template-columns: 36px 1fr auto;
			grid-template-rows: auto auto;
			column-gap: 6px;
			align-items: center;
		}
		.rank {
			grid-row: span 2;
			font-size: 1.1em;
		}
		a {
			font-weight: 600;
			text-decoration: none;
		}
		.score {
			grid-row: span 2;
			grid-column: 3;
		}
		.detail {
			font-size: 0.8em;
			grid-column: 2;
		}
	}
	.rank-badge {
		font-size: 1.2em;
	}
</style>
