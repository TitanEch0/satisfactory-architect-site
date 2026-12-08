<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { goto } from "$app/navigation";
	import { page } from "$app/state";
	import { api, type FactoryMeta, type ModRef, type ProductRef } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t } from "$lib/community/i18n.svelte";
	import { refName } from "$lib/community/gameNames";

	let factories: FactoryMeta[] = $state([]);
	let total = $state(0);
	let pages = $state(1);
	let loading = $state(true);
	let error = $state("");
	let modFacets: (ModRef & { count: number })[] = $state([]);
	let itemFacets: (ProductRef & { count: number })[] = $state([]);
	let resourceFacets: (ProductRef & { count: number })[] = $state([]);
	let highlights: { featured: FactoryMeta[]; trending: FactoryMeta[]; challenge: import("$lib/community/api").Challenge | null } | null = $state(null);

	// filters live in the URL so lists can be linked
	const params = $derived(page.url.searchParams);
	let q = $state(page.url.searchParams.get("q") ?? "");
	const map = $derived(params.get("map") ?? "");
	const mod = $derived(params.get("mod") ?? "");
	const item = $derived(params.get("item") ?? "");
	const tag = $derived(params.get("tag") ?? "");
	const resource = $derived(params.get("resource") ?? "");
	const buildable = $derived(params.get("buildable") ?? "");
	const version = $derived(params.get("version") ?? "");
	const sort = $derived(params.get("sort") ?? "new");
	const pageNo = $derived(Math.max(1, Number(params.get("page") ?? 1) || 1));

	onMount(() => {
		session.load();
		api.sharedMods().then((r) => (modFacets = r.mods)).catch(() => {});
		// names in the visitor's language, sorted by them
		const byName = <T extends ProductRef>(list: T[]) => [...list].sort((a, b) => refName(a).localeCompare(refName(b)));
		api.sharedItems().then((r) => (itemFacets = byName(r.items))).catch(() => {});
		api.sharedResources().then((r) => (resourceFacets = byName(r.resources))).catch(() => {});
		api.highlights().then((r) => (highlights = r)).catch(() => {});
	});

	$effect(() => {
		const query = { q: params.get("q") ?? "", map, mod, item, resource, tag, version, sort, page: pageNo, buildable };
		load(query);
	});

	let requestNo = 0;
	async function load(query: { q: string; map: string; mod: string; item: string; resource: string; tag: string; version: string; sort: string; page: number; buildable: string }) {
		const no = ++requestNo;
		loading = true;
		error = "";
		try {
			const res = await api.shared(query);
			if (no !== requestNo) return;
			factories = res.factories;
			total = res.total;
			pages = res.pages;
		} catch (e: any) {
			if (no === requestNo) error = e.message;
		} finally {
			if (no === requestNo) loading = false;
		}
	}

	function setParam(key: string, value: string) {
		const url = new URL(page.url);
		if (value) url.searchParams.set(key, value);
		else url.searchParams.delete(key);
		if (key !== "page") url.searchParams.delete("page");
		goto(url.pathname + url.search, { keepFocus: true, noScroll: key !== "page", replaceState: key === "q" });
	}

	let searchTimer: ReturnType<typeof setTimeout> | null = null;
	function onSearchInput() {
		if (searchTimer) clearTimeout(searchTimer);
		searchTimer = setTimeout(() => setParam("q", q.trim()), 350);
	}
</script>

<svelte:head>
	<title>{t("Community-Factories")} · Satisfactory Architect</title>
</svelte:head>
<Seo description={t("Community-Factories für Satisfactory: geteilte Fabriken mit Karte, Mods und Bewertungen durchsuchen und direkt im Editor öffnen.")} />

<div class="head">
	<div>
		<h1>{t("Community-Factories")}</h1>
		<p class="c-muted">{t("Geteilte Fabrik-Planungen – öffne sie im Editor oder importiere einzelne Seiten in deinen Arbeitsbereich.")}</p>
	</div>
	{#if session.user}
		<a class="c-btn primary" href="/" data-sveltekit-reload>{t("Eigene Factory teilen")}</a>
	{/if}
</div>

{#if highlights?.challenge && pageNo === 1 && !params.toString()}
	{@const c = highlights.challenge}
	<a class="c-card challenge-banner" href={`/challenges/${c.id}`}>
		<span class="flag">🏁</span>
		<div>
			<strong>{t("Challenge")}: {c.title}</strong>
			<div class="c-muted">
				{c.phase === "submission" ? t("Jetzt einreichen – bis {date}", { date: new Date(c.submit_until * 1000).toLocaleDateString() }) : t("Jetzt abstimmen – bis {date}", { date: new Date(c.vote_until * 1000).toLocaleDateString() })}
				· {t("{n} Einreichungen", { n: c.entries })}
			</div>
		</div>
	</a>
{/if}

{#if highlights && pageNo === 1 && !params.toString() && (highlights.featured.length > 0 || highlights.trending.length > 0)}
	{@const week = highlights.featured[0]}
	<section class="highlights">
		{#if week}
			<a class="c-card week" href={`/f/${week.id}`}>
				{#if week.thumb_url}<img src={week.thumb_url} alt="" width="1200" height="630" />{/if}
				<div class="week-text">
					<span class="c-chip week-chip">🏆 {t("Factory der Woche")}</span>
					<h2>{week.title}</h2>
					<div class="c-muted">{t("von {author}", { author: week.author ?? "?" })}</div>
					{#if week.featured_note}<p>{week.featured_note}</p>{/if}
				</div>
			</a>
		{/if}
		{#if highlights.featured.length > 1}
			<h2>{t("Vom Team empfohlen")}</h2>
			<div class="c-grid">
				{#each highlights.featured.slice(1) as factory (factory.id)}
					<FactoryCard {factory} />
				{/each}
			</div>
		{/if}
		{#if highlights.trending.length > 0}
			<h2>{t("Im Trend")} <span class="c-muted small">({t("letzte 7 Tage")})</span></h2>
			<div class="c-grid">
				{#each highlights.trending as factory (factory.id)}
					<FactoryCard {factory} />
				{/each}
			</div>
		{/if}
		<h2>{t("Alle Factories")}</h2>
	</section>
{/if}

<div class="filters c-card">
	<label class="c-field grow">
		<span>{t("Suche")}</span>
		<input type="search" placeholder={t("Titel, Beschreibung oder Benutzer")} bind:value={q} oninput={onSearchInput} />
	</label>
	<label class="c-field">
		<span>{t("Karte")}</span>
		<select value={map} onchange={(e) => setParam("map", (e.target as HTMLSelectElement).value)}>
			<option value="">{t("Alle")}</option>
			{#each Object.entries(session.maps) as [key, label] (key)}
				<option value={key}>{label}</option>
			{/each}
		</select>
	</label>
	<label class="c-field">
		<span>{t("Mods")}</span>
		<select value={mod} onchange={(e) => setParam("mod", (e.target as HTMLSelectElement).value)}>
			<option value="">{t("Alle")}</option>
			<option value="vanilla">{t("Nur Vanilla (ohne Mods)")}</option>
			{#each modFacets as m (m.id)}
				<option value={m.id}>{m.name} ({m.count})</option>
			{/each}
		</select>
	</label>
	<label class="c-field">
		<span>{t("Produziert")}</span>
		<select value={item} onchange={(e) => setParam("item", (e.target as HTMLSelectElement).value)}>
			<option value="">{t("Alle")}</option>
			{#if item && !itemFacets.some((i) => i.c === item)}
				<option value={item}>{item}</option>
			{/if}
			{#each itemFacets as i (i.c)}
				<option value={i.c}>{refName(i)} ({i.count})</option>
			{/each}
		</select>
	</label>
	<label class="c-field">
		<span>{t("Braucht Rohstoff")}</span>
		<select value={resource} onchange={(e) => setParam("resource", (e.target as HTMLSelectElement).value)}>
			<option value="">{t("Alle")}</option>
			{#if resource && !resourceFacets.some((i) => i.c === resource)}
				<option value={resource}>{resource}</option>
			{/if}
			{#each resourceFacets as i (i.c)}
				<option value={i.c}>{refName(i)} ({i.count})</option>
			{/each}
		</select>
	</label>
	<label class="c-field">
		<span>{t("Tag")}</span>
		<select value={tag} onchange={(e) => setParam("tag", (e.target as HTMLSelectElement).value)}>
			<option value="">{t("Alle")}</option>
			{#each Object.entries(session.tags) as [key, label] (key)}
				<option value={key}>{label}</option>
			{/each}
		</select>
	</label>
	<label class="c-field">
		<span>{t("Spielversion")}</span>
		<select value={version} onchange={(e) => setParam("version", (e.target as HTMLSelectElement).value)}>
			<option value="">{t("Alle")}</option>
			{#if version && !session.gameVersions.includes(version)}
				<option value={version}>{version}</option>
			{/if}
			{#each session.gameVersions as v (v)}
				<option value={v}>{v}</option>
			{/each}
		</select>
	</label>
	<label class="c-field">
		<span>{t("Sortierung")}</span>
		<select value={sort} onchange={(e) => setParam("sort", (e.target as HTMLSelectElement).value)}>
			<option value="new">{t("Neueste")}</option>
			<option value="rating">{t("Beste Bewertung")}</option>
			<option value="popular">{t("Beliebteste")}</option>
			<option value="updated">{t("Zuletzt aktualisiert")}</option>
			<option value="buildings">{t("Größte")}</option>
			<option value="bookmarks">{t("Am häufigsten gemerkt")}</option>
			<option value="comments">{t("Meiste Kommentare")}</option>
			<option value="power_low">{t("Geringster Stromverbrauch")}</option>
			<option value="power_high">{t("Höchster Stromverbrauch")}</option>
		</select>
	</label>
</div>

{#if session.user}
	<label class="c-check buildable">
		<input type="checkbox" checked={buildable === "1"} onchange={(e) => setParam("buildable", (e.target as HTMLInputElement).checked ? "1" : "")} />
		<span>{t("Nur Factories, die ich nachbauen kann")} <span class="c-muted">({t("mit meinen {n} Alternativrezepten", { n: session.user.alt_recipes?.length ?? 0 })} – <a href="/konto?tab=recipes">{t("ändern")}</a>)</span></span>
	</label>
{/if}

{#if error}
	<div class="c-error">{error}</div>
{/if}

<p class="c-muted count">
	{#if loading}{t("Lade…")}{:else}{total} {total === 1 ? "Factory" : "Factories"}{/if}
</p>

{#if !loading && factories.length === 0 && !error}
	<div class="c-card empty">
		{t("Noch keine passenden Factories geteilt.")}
		{#if !session.user}<a href="/anmelden?next=%2F">{t("Registriere dich")}</a> {t("und teile die erste!")}{/if}
	</div>
{/if}

<div class="grid" class:dim={loading}>
	{#each factories as factory (factory.id)}
		<FactoryCard {factory} />
	{/each}
</div>

{#if pages > 1}
	<div class="pager">
		<button class="c-btn" disabled={pageNo <= 1} onclick={() => setParam("page", String(pageNo - 1))}>← {t("Zurück")}</button>
		<span>{t("Seite {n} von {total}", { n: pageNo, total: pages })}</span>
		<button class="c-btn" disabled={pageNo >= pages} onclick={() => setParam("page", String(pageNo + 1))}>{t("Weiter")} →</button>
	</div>
{/if}

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		gap: 16px;
		flex-wrap: wrap;
		margin-bottom: 16px;
		h1 { margin-bottom: 4px; }
	}
	.filters {
		display: flex;
		gap: 0 14px;
		flex-wrap: wrap;
		padding-bottom: 2px;
		margin-bottom: 12px;

		.c-field { min-width: 170px; }
		.grow { flex: 1; min-width: 220px; }
	}
	.count { margin-bottom: 10px; font-size: 0.9em; }
	.buildable { margin-bottom: 10px; }
	.challenge-banner {
		display: flex;
		align-items: center;
		gap: 14px;
		margin-bottom: 16px;
		color: var(--text);
		text-decoration: none;
		border-color: var(--primary);
		.flag { font-size: 1.8em; }
		&:hover strong { text-decoration: underline; }
	}
	.highlights {
		margin-bottom: 18px;
		h2 { margin: 18px 0 10px; }
		.small { font-size: 0.7em; font-weight: 400; }
	}
	.week {
		display: grid;
		grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
		gap: 18px;
		align-items: center;
		color: var(--text);
		text-decoration: none;
		@media (max-width: 760px) { grid-template-columns: 1fr; }
		img {
			width: 100%;
			height: auto;
			border-radius: var(--rounded-border-radius);
			background-color: #0f0f0f;
		}
		h2 { margin: 8px 0 2px; }
		&:hover h2 { text-decoration: underline; }
	}
	.week-chip {
		background-color: var(--primary);
		color: var(--button-primary-text-color);
		font-weight: 600;
	}
	.grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
		gap: 14px;
		&.dim { opacity: 0.6; }
	}
	.empty { text-align: center; padding: 30px; }
	.pager {
		display: flex;
		justify-content: center;
		align-items: center;
		gap: 16px;
		margin-top: 24px;
	}
</style>
