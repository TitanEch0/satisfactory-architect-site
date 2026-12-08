<script lang="ts">
	// What changed between two states of a factory: pages, buildings, power, products, raw resources.
	import type { SaveSummary } from "./factoryInsights";
	import { t } from "./i18n.svelte";
	import { refName } from "./gameNames";

	interface Props {
		a: SaveSummary;
		b: SaveSummary;
		labelA: string;
		labelB: string;
	}
	const { a, b, labelA, labelB }: Props = $props();

	const fmt = (n: number) => (Math.round(n * 10) / 10).toLocaleString();
	const sign = (n: number) => (n > 0 ? "+" : "") + fmt(n);

	const pages = $derived.by(() => {
		const ids = new Set([...a.pages.map((p) => p.id), ...b.pages.map((p) => p.id)]);
		return [...ids].map((id) => {
			const pa = a.pages.find((p) => p.id === id);
			const pb = b.pages.find((p) => p.id === id);
			return { id, name: pb?.name ?? pa?.name ?? "", pa, pb };
		}).filter((p) => !p.pa || !p.pb || p.pa.nodes !== p.pb.nodes || p.pa.buildings !== p.pb.buildings || p.pa.name !== p.pb.name);
	});

	const productsAdded = $derived(b.products.filter((p) => !a.products.some((x) => x.c === p.c)));
	const productsRemoved = $derived(a.products.filter((p) => !b.products.some((x) => x.c === p.c)));

	const resources = $derived.by(() => {
		const all = new Map<string, { n: string; i: string; ra: number; rb: number }>();
		for (const r of a.stats.resources) all.set(r.c, { n: refName(r), i: r.i, ra: r.r, rb: 0 });
		for (const r of b.stats.resources) all.set(r.c, { n: refName(r), i: r.i, ra: all.get(r.c)?.ra ?? 0, rb: r.r });
		return [...all.entries()].map(([c, v]) => ({ c, ...v, d: v.rb - v.ra })).filter((r) => Math.abs(r.d) >= 0.01).sort((x, y) => Math.abs(y.d) - Math.abs(x.d));
	});

	const unchanged = $derived(pages.length === 0 && productsAdded.length === 0 && productsRemoved.length === 0 && resources.length === 0
		&& a.buildings === b.buildings && a.stats.power_use === b.stats.power_use && a.stats.power_prod === b.stats.power_prod);
</script>

<div class="compare">
	<table>
		<thead><tr><th></th><th>{labelA}</th><th>{labelB}</th><th>{t("Änderung")}</th></tr></thead>
		<tbody>
			<tr><td>{t("Seiten")}</td><td>{a.pages.length}</td><td>{b.pages.length}</td><td class:chg={a.pages.length !== b.pages.length}>{sign(b.pages.length - a.pages.length)}</td></tr>
			<tr><td>{t("Gebäude")}</td><td>{a.buildings}</td><td>{b.buildings}</td><td class:chg={a.buildings !== b.buildings}>{sign(b.buildings - a.buildings)}</td></tr>
			<tr><td>{t("Stromverbrauch")}</td><td>{fmt(a.stats.power_use)} MW</td><td>{fmt(b.stats.power_use)} MW</td><td class:chg={a.stats.power_use !== b.stats.power_use}>{sign(b.stats.power_use - a.stats.power_use)} MW</td></tr>
			<tr><td>{t("Stromerzeugung")}</td><td>{fmt(a.stats.power_prod)} MW</td><td>{fmt(b.stats.power_prod)} MW</td><td class:chg={a.stats.power_prod !== b.stats.power_prod}>{sign(b.stats.power_prod - a.stats.power_prod)} MW</td></tr>
		</tbody>
	</table>

	{#if unchanged}
		<p class="c-muted">{t("Keine inhaltlichen Unterschiede (nur Position oder Ansicht geändert).")}</p>
	{/if}

	{#if pages.length > 0}
		<h4>{t("Seiten")}</h4>
		<ul>
			{#each pages as p (p.id)}
				<li>
					{#if !p.pa}<span class="add">+ {t("neu")}:</span> {p.name} ({p.pb?.buildings} {t("Gebäude")})
					{:else if !p.pb}<span class="del">− {t("entfernt")}:</span> {p.name}
					{:else}
						{p.pb.name}{p.pa.name !== p.pb.name ? ` (${t("vorher")}: ${p.pa.name})` : ""}:
						{t("Gebäude")} {p.pa.buildings} → {p.pb.buildings}, {t("Knoten")} {p.pa.nodes} → {p.pb.nodes}
					{/if}
				</li>
			{/each}
		</ul>
	{/if}

	{#if productsAdded.length > 0 || productsRemoved.length > 0}
		<h4>{t("Produziert")}</h4>
		<ul>
			{#each productsAdded as p (p.c)}<li><span class="add">+</span> {refName(p)}</li>{/each}
			{#each productsRemoved as p (p.c)}<li><span class="del">−</span> {refName(p)}</li>{/each}
		</ul>
	{/if}

	{#if resources.length > 0}
		<h4>{t("Rohstoffe & Zufuhr")}</h4>
		<ul>
			{#each resources as r (r.c)}
				<li>{r.n}: {fmt(r.ra)} → {fmt(r.rb)}/min <span class={r.d > 0 ? "add" : "del"}>({sign(r.d)})</span></li>
			{/each}
		</ul>
	{/if}
</div>

<style lang="scss">
	.compare {
		margin-top: 10px;
		padding: 10px;
		border: 1px solid var(--background-300);
		border-radius: var(--rounded-border-radius);
		font-size: 0.92em;
	}
	table {
		width: 100%;
		border-collapse: collapse;
		margin-bottom: 8px;
		th,
		td {
			text-align: left;
			padding: 3px 6px;
		}
		th {
			font-weight: 600;
			color: var(--background-600);
		}
		.chg {
			font-weight: 700;
		}
	}
	h4 {
		margin: 8px 0 4px;
	}
	ul {
		padding-left: 18px;
	}
	.add {
		color: var(--success-color);
		font-weight: 600;
	}
	.del {
		color: var(--danger-color);
		font-weight: 600;
	}
</style>
