<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// community: two factories side by side – products, raw resources, power, size, alternate recipes.
	import { page } from "$app/state";
	import { goto } from "$app/navigation";
	import { api, type FactoryMeta } from "$lib/community/api";
	import { session } from "$lib/community/session.svelte";
	import { t } from "$lib/community/i18n.svelte";
	import { refName } from "$lib/community/gameNames";
	import { altRecipe } from "$lib/community/altRecipes";
	import { floatToString, formatPower } from "$lib/utilties";
	import { onMount } from "svelte";

	let a: FactoryMeta | null = $state(null);
	let b: FactoryMeta | null = $state(null);
	let inputA = $state("");
	let inputB = $state("");
	let error = $state("");
	let mine: FactoryMeta[] = $state([]);

	/** factory id from a link (…/f/AbCdEfGhIj) or the id itself */
	function parseId(s: string): string | null {
		const m = s.trim().match(/(?:\/f\/|^)([A-Za-z0-9]{10})(?:[/?#]|$)/);
		return m ? m[1] : null;
	}

	async function load() {
		error = "";
		const ida = page.url.searchParams.get("a");
		const idb = page.url.searchParams.get("b");
		inputA = ida ?? "";
		inputB = idb ?? "";
		try {
			a = ida ? (await api.getFactory(ida)).factory : null;
			b = idb ? (await api.getFactory(idb)).factory : null;
		} catch (e: any) {
			error = e.message;
		}
	}

	function apply() {
		const ida = parseId(inputA);
		const idb = parseId(inputB);
		if ((inputA && !ida) || (inputB && !idb)) {
			error = t("Bitte einen Factory-Link oder eine ID (10 Zeichen) eingeben.");
			return;
		}
		const q = new URLSearchParams();
		if (ida) q.set("a", ida);
		if (idb) q.set("b", idb);
		goto(`/vergleich?${q}`, { replaceState: true }).then(load);
	}

	onMount(async () => {
		await load();
		await session.load();
		if (session.user) {
			try {
				const res = await api.myFactories();
				mine = [...res.factories, ...res.coauthored];
			} catch {
				// optional
			}
		}
	});

	const resources = $derived.by(() => {
		const all = new Map<string, { c: string; n: string; i: string; a: number; b: number }>();
		for (const r of a?.stats?.resources ?? []) all.set(r.c, { c: r.c, n: refName(r), i: r.i, a: r.r, b: 0 });
		for (const r of b?.stats?.resources ?? []) {
			const e = all.get(r.c) ?? { c: r.c, n: refName(r), i: r.i, a: 0, b: 0 };
			e.b = r.r;
			all.set(r.c, e);
		}
		return [...all.values()].sort((x, y) => Math.max(y.a, y.b) - Math.max(x.a, x.b));
	});

	const products = $derived.by(() => {
		const pa = new Set((a?.products ?? []).map((p) => p.c));
		const pb = new Set((b?.products ?? []).map((p) => p.c));
		const all = new Map([...(a?.products ?? []), ...(b?.products ?? [])].map((p) => [p.c, p]));
		return [...all.values()].map((p) => ({ ...p, inA: pa.has(p.c), inB: pb.has(p.c) })).sort((x, y) => refName(x).localeCompare(refName(y)));
	});

	const fmt = (n: number) => floatToString(n, n < 10 ? 2 : 1);
	const alts = (f: FactoryMeta | null) => (f?.stats?.alts ?? []).map((c) => altRecipe(c)?.name ?? c);
</script>

<svelte:head>
	<title>{t("Factories vergleichen")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

<h1>{t("Factories vergleichen")}</h1>
<form class="pick" onsubmit={(e) => { e.preventDefault(); apply(); }}>
	<label class="c-field">
		<span>{t("Factory A")}</span>
		<input class="c-input" list="cmp-mine" bind:value={inputA} placeholder={t("Link oder ID")} />
	</label>
	<label class="c-field">
		<span>{t("Factory B")}</span>
		<input class="c-input" list="cmp-mine" bind:value={inputB} placeholder={t("Link oder ID")} />
	</label>
	<datalist id="cmp-mine">
		{#each mine as f (f.id)}<option value={f.id}>{f.title}</option>{/each}
	</datalist>
	<button class="c-btn primary" type="submit">{t("Vergleichen")}</button>
</form>
<p class="c-hint">{t("Tipp: Auf jeder Factory-Seite gibt es „Vergleichen…“. Eigene Factories stehen in der Auswahlliste.")}</p>
{#if error}<div class="c-error">{error}</div>{/if}

{#if a || b}
	<div class="table-wrap">
		<table class="cmp">
			<thead>
				<tr>
					<th></th>
					{#each [a, b] as f, i (i)}
						<th>
							{#if f}
								{#if f.thumb_url}<img class="thumb" src={f.thumb_url} alt="" />{/if}
								<a href={`/f/${f.id}`}>{f.title}</a>
								<div class="c-hint">{t("von {author}", { author: f.author ?? "?" })}</div>
							{:else}–{/if}
						</th>
					{/each}
				</tr>
			</thead>
			<tbody>
				<tr><th>{t("Karte")}</th><td>{a?.map_label ?? "–"}</td><td>{b?.map_label ?? "–"}</td></tr>
				<tr><th>{t("Spielversion")}</th><td>{a?.game_version || "–"}</td><td>{b?.game_version || "–"}</td></tr>
				<tr><th>{t("Seiten / Knoten")}</th><td>{a ? `${a.page_count} / ${a.node_count}` : "–"}</td><td>{b ? `${b.page_count} / ${b.node_count}` : "–"}</td></tr>
				<tr><th>{t("Gebäude")}</th><td>{a ? fmt(a.building_count) : "–"}</td><td>{b ? fmt(b.building_count) : "–"}</td></tr>
				<tr><th>{t("Stromverbrauch")}</th><td>{a?.stats ? formatPower(a.stats.power_use) : "–"}</td><td>{b?.stats ? formatPower(b.stats.power_use) : "–"}</td></tr>
				<tr><th>{t("Stromerzeugung")}</th><td>{a?.stats ? formatPower(a.stats.power_prod) : "–"}</td><td>{b?.stats ? formatPower(b.stats.power_prod) : "–"}</td></tr>
				<tr>
					<th>{t("Bewertung")}</th>
					<td>{a?.rating_avg ? `★ ${floatToString(a.rating_avg, 1)} (${a.rating_count})` : "–"}</td>
					<td>{b?.rating_avg ? `★ ${floatToString(b.rating_avg, 1)} (${b.rating_count})` : "–"}</td>
				</tr>
				<tr><th>{t("Mods")}</th><td>{a ? (a.mods.length ? a.mods.map((m) => m.name).join(", ") : t("Vanilla")) : "–"}</td><td>{b ? (b.mods.length ? b.mods.map((m) => m.name).join(", ") : t("Vanilla")) : "–"}</td></tr>
				<tr class="section"><th colspan="3">{t("Produziert")}</th></tr>
				{#each products as p (p.c)}
					<tr>
						<th class="item">{#if p.i}<img src={p.i} alt="" />{/if}{refName(p)}</th>
						<td class:yes={p.inA}>{p.inA ? "✓" : "–"}</td>
						<td class:yes={p.inB}>{p.inB ? "✓" : "–"}</td>
					</tr>
				{/each}
				<tr class="section"><th colspan="3">{t("Rohstoffbedarf pro Minute")}</th></tr>
				{#each resources as r (r.c)}
					<tr>
						<th class="item">{#if r.i}<img src={r.i} alt="" />{/if}{r.n}</th>
						<td class:less={a && b && r.a < r.b}>{r.a ? fmt(r.a) : "–"}</td>
						<td class:less={a && b && r.b < r.a}>{r.b ? fmt(r.b) : "–"}</td>
					</tr>
				{:else}
					<tr><td colspan="3" class="c-muted">{t("Keine Rohstoffdaten (ältere Speicherstände).")}</td></tr>
				{/each}
				<tr class="section"><th colspan="3">{t("Alternativrezepte")}</th></tr>
				<tr><th></th><td>{alts(a).join(", ") || "–"}</td><td>{alts(b).join(", ") || "–"}</td></tr>
			</tbody>
		</table>
	</div>
	<p class="c-hint">{t("Grün: weniger Rohstoffe als die andere Factory. Werte aus dem letzten Speichern.")}</p>
{/if}

<style lang="scss">
	.pick {
		display: flex;
		flex-wrap: wrap;
		gap: 12px;
		align-items: flex-end;
		.c-field {
			flex: 1;
			min-width: 220px;
			margin: 0;
		}
	}
	.table-wrap {
		overflow-x: auto;
		margin-top: 14px;
	}
	.cmp {
		width: 100%;
		border-collapse: collapse;
		th,
		td {
			padding: 6px 10px;
			border-bottom: 1px solid var(--background-200);
			text-align: left;
			vertical-align: top;
		}
		thead th {
			width: 40%;
		}
		thead th:first-child,
		tbody th {
			width: 20%;
			font-weight: 600;
		}
		.thumb {
			display: block;
			width: 100%;
			max-width: 260px;
			aspect-ratio: 16 / 10;
			object-fit: cover;
			border-radius: 6px;
			margin-bottom: 6px;
		}
		.section th {
			padding-top: 16px;
			color: var(--primary);
		}
		.item {
			display: flex;
			align-items: center;
			gap: 6px;
			font-weight: normal;
			img {
				width: 20px;
				height: 20px;
			}
		}
		.yes {
			color: var(--success-color);
		}
		.less {
			color: var(--success-color);
			font-weight: 600;
		}
	}
</style>
