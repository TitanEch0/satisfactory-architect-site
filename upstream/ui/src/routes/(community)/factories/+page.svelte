<script lang="ts">
	import { goto } from "$app/navigation";
	import { page } from "$app/state";
	import { api, type FactoryMeta, type ModRef, type ProductRef } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t } from "$lib/community/i18n.svelte";

	let factories: FactoryMeta[] = $state([]);
	let total = $state(0);
	let pages = $state(1);
	let loading = $state(true);
	let error = $state("");
	let modFacets: (ModRef & { count: number })[] = $state([]);
	let itemFacets: (ProductRef & { count: number })[] = $state([]);

	// filters live in the URL so lists can be linked
	const params = $derived(page.url.searchParams);
	let q = $state(page.url.searchParams.get("q") ?? "");
	const map = $derived(params.get("map") ?? "");
	const mod = $derived(params.get("mod") ?? "");
	const item = $derived(params.get("item") ?? "");
	const tag = $derived(params.get("tag") ?? "");
	const version = $derived(params.get("version") ?? "");
	const sort = $derived(params.get("sort") ?? "new");
	const pageNo = $derived(Math.max(1, Number(params.get("page") ?? 1) || 1));

	onMount(() => {
		session.load();
		api.sharedMods().then((r) => (modFacets = r.mods)).catch(() => {});
		api.sharedItems().then((r) => (itemFacets = r.items)).catch(() => {});
	});

	$effect(() => {
		const query = { q: params.get("q") ?? "", map, mod, item, tag, version, sort, page: pageNo };
		load(query);
	});

	let requestNo = 0;
	async function load(query: { q: string; map: string; mod: string; item: string; tag: string; version: string; sort: string; page: number }) {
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

<div class="head">
	<div>
		<h1>{t("Community-Factories")}</h1>
		<p class="c-muted">{t("Geteilte Fabrik-Planungen – öffne sie im Editor oder importiere einzelne Seiten in deinen Arbeitsbereich.")}</p>
	</div>
	{#if session.user}
		<a class="c-btn primary" href="/" data-sveltekit-reload>{t("Eigene Factory teilen")}</a>
	{/if}
</div>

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
				<option value={i.c}>{i.n} ({i.count})</option>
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
		</select>
	</label>
</div>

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
