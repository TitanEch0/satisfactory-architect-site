<script lang="ts">
	// Views and editor copies per week (last 12 weeks) for the creator and co-authors of a factory.
	import { onMount } from "svelte";
	import { api, formatDate, type FactoryTraffic } from "./api";
	import { t } from "./i18n.svelte";
	import WeeklyBars from "./WeeklyBars.svelte";

	const { factoryId }: { factoryId: string } = $props();

	let stats: FactoryTraffic | null = $state(null);
	let error = $state("");
	let showTable = $state(false);

	onMount(async () => {
		try {
			stats = await api.factoryStats(factoryId);
		} catch (e: any) {
			error = e.message;
		}
	});
</script>

<div class="c-card view-stats">
	<h2>{t("Aufrufe")}</h2>
	{#if error}
		<div class="c-error">{error}</div>
	{:else if !stats}
		<p class="c-muted">{t("Lade…")}</p>
	{:else}
		<p class="c-hint">
			{t("Aufrufe insgesamt: {views} · im Editor geöffnet: {copies}×.", { views: stats.total_views.toLocaleString(), copies: stats.total_copies.toLocaleString() })}
			{#if stats.tracked_since}{t("Wochenwerte seit {date}.", { date: formatDate(stats.tracked_since) })}{:else}{t("Wochenwerte werden ab jetzt gezählt.")}{/if}
		</p>
		<div class="charts">
			<WeeklyBars title={t("Aufrufe pro Woche")} values={stats.views} weekStarts={stats.week_starts} />
			<WeeklyBars title={t("Im Editor geöffnet")} values={stats.copies} weekStarts={stats.week_starts} />
		</div>
		<button class="c-btn link small" onclick={() => (showTable = !showTable)}>{showTable ? t("Tabelle ausblenden") : t("Als Tabelle")}</button>
		{#if showTable}
			<table>
				<thead><tr><th>{t("Woche ab")}</th><th>{t("Aufrufe")}</th><th>{t("Im Editor geöffnet")}</th></tr></thead>
				<tbody>
					{#each stats.week_starts as w, i (w)}
						<tr><td>{formatDate(w)}</td><td>{stats.views[i]}</td><td>{stats.copies[i]}</td></tr>
					{/each}
				</tbody>
			</table>
		{/if}
		<p class="c-hint">{t("Eigene Aufrufe zählen nicht; pro Besucher höchstens einmal am Tag.")}</p>
	{/if}
</div>

<style lang="scss">
	.charts {
		display: grid;
		grid-template-columns: 1fr;
		gap: 12px;
		margin: 10px 0 6px;
	}
	table {
		width: 100%;
		border-collapse: collapse;
		font-size: 0.9em;
		margin: 6px 0;
		th,
		td {
			text-align: right;
			padding: 3px 6px;
			border-bottom: 1px solid var(--background-200);
		}
		th:first-child,
		td:first-child {
			text-align: left;
		}
	}
</style>
