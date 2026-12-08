<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// Building list / print view: every machine type with its count and what it runs, power, raw resources and
	// products – with checkboxes to tick off while building in the game (kept in this browser).
	import { page } from "$app/state";
	import { api, type FactoryMeta, type FactoryStats, type ProductRef } from "$lib/community/api";
	import { session } from "$lib/community/session.svelte";
	import { t } from "$lib/community/i18n.svelte";
	import { refName } from "$lib/community/gameNames";
	import type { BuildingRow } from "$lib/community/factoryInsights";

	const id = $derived(page.params.id ?? "");
	let factory: FactoryMeta | null = $state(null);
	let rows: BuildingRow[] = $state([]);
	let stats: FactoryStats | null = $state(null);
	let products: ProductRef[] = $state([]);
	let done: Record<string, boolean> = $state({});
	let error = $state("");
	let loading = $state(true);

	const storeKey = $derived(`bauliste-${id}`);

	$effect(() => {
		load(id);
	});

	async function load(fid: string) {
		loading = true;
		error = "";
		try {
			await session.load();
			const [meta, data, insights] = await Promise.all([api.getFactory(fid), api.getFactoryData(fid), import("$lib/community/factoryInsights")]);
			factory = meta.factory;
			rows = insights.buildingList(data);
			stats = insights.computeStats(data);
			products = insights.extractProducts(data, 40);
			try {
				done = JSON.parse(localStorage.getItem(`bauliste-${fid}`) ?? "{}");
			} catch {
				done = {};
			}
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}

	function toggle(c: string) {
		done = { ...done, [c]: !done[c] };
		localStorage.setItem(storeKey, JSON.stringify(done));
	}

	function reset() {
		done = {};
		localStorage.removeItem(storeKey);
	}

	const fmt = (n: number) => n.toLocaleString(undefined, { maximumFractionDigits: 2 });
	const totalMachines = $derived(rows.reduce((a, r) => a + Math.ceil(r.count), 0));
	const doneCount = $derived(rows.filter((r) => done[r.c]).length);
</script>

<svelte:head>
	<title>{factory ? factory.title : "Factory"} · {t("Bauliste")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

{#if loading && !factory}
	<p class="c-muted">{t("Lade…")}</p>
{:else if !factory}
	<div class="c-error">{error || t("Factory nicht gefunden.")}</div>
{:else}
	<div class="head">
		<div>
			<a class="back no-print" href={`/f/${factory.id}`}>← {t("Zur Factory-Seite")}</a>
			<h1>{t("Bauliste")}: {factory.title}</h1>
			<div class="c-muted">
				{factory.author ? t("von {author}", { author: factory.author }) + " · " : ""}{location.host}/f/{factory.id}
			</div>
		</div>
		<div class="c-row no-print">
			{#if doneCount > 0}<button class="c-btn" onclick={reset}>{t("Haken zurücksetzen")}</button>{/if}
			<button class="c-btn primary" onclick={() => window.print()}>🖨 {t("Drucken / PDF")}</button>
		</div>
	</div>

	<section class="summary">
		<div class="c-card"><b>{totalMachines}</b><span>{t("Maschinen (aufgerundet)")}</span></div>
		{#if stats}
			<div class="c-card"><b>{fmt(stats.power_use)} MW</b><span>{t("Stromverbrauch")}</span></div>
			{#if stats.power_prod > 0}<div class="c-card"><b>{fmt(stats.power_prod)} MW</b><span>{t("Stromerzeugung")}</span></div>{/if}
		{/if}
		<div class="c-card no-print"><b>{doneCount}/{rows.length}</b><span>{t("Gebäudetypen abgehakt")}</span></div>
	</section>

	<h2>{t("Gebäude")}</h2>
	<table class="list">
		<thead><tr><th class="check"></th><th>{t("Gebäude")}</th><th class="num">{t("Anzahl")}</th><th>{t("Wofür")}</th><th class="num">{t("Strom")}</th></tr></thead>
		<tbody>
			{#each rows as r (r.c)}
				<tr class:done={done[r.c]}>
					<td class="check"><input type="checkbox" checked={!!done[r.c]} onchange={() => toggle(r.c)} aria-label={r.name} /></td>
					<td class="name">{#if r.icon}<img src={r.icon} alt="" />{/if}<span>{r.name}</span></td>
					<td class="num"><b>{Math.ceil(r.count)}</b>{#if Math.ceil(r.count) !== r.count}<span class="c-muted exact"> ({fmt(r.count)})</span>{/if}</td>
					<td class="uses">{#each r.uses as u, i (u.name)}{i > 0 ? " · " : ""}{u.name} ×{fmt(u.count)}{/each}</td>
					<td class="num">{r.power < 0 ? "+" + fmt(-r.power) : fmt(r.power)} MW</td>
				</tr>
			{:else}
				<tr><td colspan="5" class="c-muted">{t("Keine Gebäude in dieser Planung.")}</td></tr>
			{/each}
		</tbody>
	</table>
	<p class="c-hint">{t("Bruchteile = untertaktete Maschinen (z. B. 2,5 = zwei volle und eine auf 50 %). Strom: Nennwerte, Kraftwerke mit +.")}</p>

	<div class="cols">
		{#if stats && stats.resources.length > 0}
			<section>
				<h2>{t("Rohstoffe & Zufuhr")}</h2>
				<ul class="items">
					{#each stats.resources as r (r.c)}
						<li>{#if r.i}<img src={r.i} alt="" />{/if}<span>{refName(r)}</span><b>{fmt(r.r)}/min</b></li>
					{/each}
				</ul>
			</section>
		{/if}
		{#if products.length > 0}
			<section>
				<h2>{t("Produziert")}</h2>
				<ul class="items">
					{#each products as p (p.c)}
						<li>{#if p.i}<img src={p.i} alt="" />{/if}<span>{refName(p)}</span></li>
					{/each}
				</ul>
			</section>
		{/if}
	</div>
{/if}

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-end;
		gap: 12px;
		flex-wrap: wrap;
		margin-bottom: 14px;
		h1 {
			margin: 4px 0 2px;
		}
	}
	.back {
		text-decoration: none;
	}
	.summary {
		display: flex;
		flex-wrap: wrap;
		gap: 10px;
		margin-bottom: 18px;
		.c-card {
			display: flex;
			flex-direction: column;
			min-width: 150px;
			b {
				font-size: 1.3em;
			}
			span {
				font-size: 0.85em;
				color: var(--background-600);
			}
		}
	}
	.list {
		width: 100%;
		border-collapse: collapse;
		margin-bottom: 6px;
		th,
		td {
			padding: 6px 8px;
			border-bottom: 1px solid var(--background-200);
			text-align: left;
			vertical-align: middle;
		}
		.num {
			text-align: right;
			white-space: nowrap;
		}
		.check {
			width: 28px;
		}
		.name {
			display: flex;
			align-items: center;
			gap: 8px;
			img {
				width: 28px;
				height: 28px;
				object-fit: contain;
			}
		}
		.uses {
			font-size: 0.88em;
		}
		.exact {
			font-size: 0.85em;
		}
		tr.done td:not(.check) {
			text-decoration: line-through;
			opacity: 0.55;
		}
	}
	.cols {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
		gap: 20px;
		margin-top: 20px;
	}
	.items {
		list-style: none;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 4px;
		li {
			display: flex;
			align-items: center;
			gap: 8px;
			span {
				flex: 1;
			}
		}
		img {
			width: 24px;
			height: 24px;
			object-fit: contain;
		}
	}
	@media print {
		.list tr.done td:not(.check) {
			text-decoration: none;
			opacity: 1;
		}
	}
</style>
