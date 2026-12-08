<script lang="ts">
	// Power and raw resources of a factory (computed from the save, like the editor's summary).
	import type { FactoryStats } from "./api";
	import { t } from "./i18n.svelte";
	import { refName } from "./gameNames";

	interface Props {
		stats: FactoryStats;
		/** link the resources to the community filter */
		linkResources?: boolean;
	}
	const { stats, linkResources = true }: Props = $props();

	const net = $derived(Math.round((stats.power_prod - stats.power_use) * 10) / 10);
	const fmt = (n: number) => n.toLocaleString(undefined, { maximumFractionDigits: n < 10 ? 2 : 1 });
</script>

<div class="balance">
	<div class="power">
		<div><span class="c-label">{t("Stromverbrauch")}</span><b>{fmt(stats.power_use)} MW</b></div>
		{#if stats.power_prod > 0}
			<div><span class="c-label">{t("Stromerzeugung")}</span><b>{fmt(stats.power_prod)} MW</b></div>
			<div><span class="c-label">{t("Bilanz")}</span><b class:neg={net < 0} class:pos={net >= 0}>{net >= 0 ? "+" : ""}{fmt(net)} MW</b></div>
		{/if}
	</div>
	{#if stats.resources.length > 0}
		<div class="c-label res-title">{t("Rohstoffe & Zufuhr")}</div>
		<ul class="resources">
			{#each stats.resources as r (r.c)}
				<li>
					{#if linkResources}
						<a href={`/factories?resource=${encodeURIComponent(r.c)}`} title={t("Weitere Factories, die {item} brauchen", { item: refName(r) })}>
							{#if r.i}<img src={r.i} alt="" loading="lazy" />{/if}<span>{refName(r)}</span>
						</a>
					{:else}
						<span class="plain">{#if r.i}<img src={r.i} alt="" loading="lazy" />{/if}<span>{refName(r)}</span></span>
					{/if}
					<span class="rate">{fmt(r.r)}/min</span>
				</li>
			{/each}
		</ul>
	{:else}
		<p class="c-hint">{t("Keine Rohstoffe oder Zufuhren erkannt.")}</p>
	{/if}
	<p class="c-hint">{t("Nennwerte aus der Planung (Gebäudezahl × Rate), ohne Übertaktung.")}</p>
</div>

<style lang="scss">
	.power {
		display: flex;
		flex-wrap: wrap;
		gap: 8px 20px;
		margin-bottom: 10px;
		div {
			display: flex;
			flex-direction: column;
		}
		.neg {
			color: var(--danger-color);
		}
		.pos {
			color: var(--success-color);
		}
	}
	.res-title {
		display: block;
		margin-bottom: 4px;
	}
	.resources {
		list-style: none;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 4px;
		margin-bottom: 8px;
		li {
			display: flex;
			align-items: center;
			gap: 8px;
		}
		a,
		.plain {
			flex: 1;
			display: flex;
			align-items: center;
			gap: 8px;
			color: var(--text);
			text-decoration: none;
			font-size: 0.92em;
		}
		a:hover span {
			text-decoration: underline;
		}
		img {
			width: 24px;
			height: 24px;
			object-fit: contain;
		}
		.rate {
			font-variant-numeric: tabular-nums;
			font-weight: 600;
		}
	}
</style>
