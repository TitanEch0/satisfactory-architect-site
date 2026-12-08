<script lang="ts">
	import { api, modUrl, type ModRef, type ModSearchResult } from "./api";
	import { onDestroy } from "svelte";
	import { t, tn } from "./i18n.svelte";

	interface Props {
		selected: ModRef[];
	}
	let { selected = $bindable() }: Props = $props();

	let query = $state("");
	let results: ModSearchResult[] = $state([]);
	let total = $state(0);
	let loading = $state(false);
	let error = $state("");
	let open = $state(false);
	let timer: ReturnType<typeof setTimeout> | null = null;
	let requestNo = 0;

	async function search(q: string) {
		const no = ++requestNo;
		loading = true;
		error = "";
		try {
			const res = await api.searchMods(q);
			if (no !== requestNo) return;
			results = res.mods;
			total = res.count;
		} catch (e: any) {
			if (no !== requestNo) return;
			error = e.message;
			results = [];
		} finally {
			if (no === requestNo) loading = false;
		}
	}

	function onInput() {
		open = true;
		if (timer) clearTimeout(timer);
		timer = setTimeout(() => search(query.trim()), 300);
	}

	function onFocus() {
		open = true;
		if (results.length === 0 && !loading) search(query.trim());
	}

	function isSelected(id: string) {
		return selected.some((m) => m.id === id);
	}

	function toggle(mod: ModSearchResult) {
		if (isSelected(mod.id)) {
			selected = selected.filter((m) => m.id !== mod.id);
		} else {
			selected = [...selected, { id: mod.id, ref: mod.ref, name: mod.name, logo: mod.logo }];
		}
	}

	function remove(id: string) {
		selected = selected.filter((m) => m.id !== id);
	}

	function formatDownloads(n: number) {
		return n >= 1000 ? `${Math.round(n / 100) / 10}k` : String(n);
	}

	onDestroy(() => timer && clearTimeout(timer));
</script>

<div class="mod-picker">
	{#if selected.length > 0}
		<div class="selected">
			{#each selected as mod (mod.id)}
				<span class="c-chip">
					{#if mod.logo}<img src={mod.logo} alt="" loading="lazy" />{/if}
					<a href={modUrl(mod)} target="_blank" rel="noopener noreferrer">{mod.name}</a>
					<button type="button" class="remove" title={t("Entfernen")} onclick={() => remove(mod.id)}>×</button>
				</span>
			{/each}
		</div>
	{:else}
		<div class="c-hint">{t("Keine Mods ausgewählt (Vanilla).")}</div>
	{/if}

	<input
		class="c-input"
		type="search"
		placeholder={t("Mod auf ficsit.app suchen…")}
		bind:value={query}
		oninput={onInput}
		onfocus={onFocus}
	/>

	{#if open}
		<div class="results scrollbar-thin">
			{#if loading && results.length === 0}
				<div class="c-hint pad">{t("Suche…")}</div>
			{:else if error}
				<div class="c-hint pad">{error}</div>
			{:else if results.length === 0}
				<div class="c-hint pad">{t("Keine Mods gefunden.")}</div>
			{:else}
				{#each results as mod (mod.id)}
					<button type="button" class="result" class:checked={isSelected(mod.id)} onclick={() => toggle(mod)}>
						{#if mod.logo}
							<img src={mod.logo} alt="" loading="lazy" />
						{:else}
							<span class="no-logo"></span>
						{/if}
						<span class="text">
							<span class="name">{mod.name}</span>
							<span class="desc">{mod.description}</span>
						</span>
						<span class="meta">{formatDownloads(mod.downloads)} ⬇</span>
						<span class="tick">{isSelected(mod.id) ? "✓" : "+"}</span>
					</button>
				{/each}
				<div class="c-hint pad">
					{tn(total, "1 Treffer", "{n} Treffer")}{total > results.length ? " – " + t("die {n} besten werden angezeigt", { n: results.length }) : ""}. {t("Daten von")}
					<a href="https://ficsit.app" target="_blank" rel="noopener noreferrer">ficsit.app</a>
				</div>
			{/if}
			<div class="close-row"><button type="button" class="c-btn small" onclick={() => (open = false)}>{t("Fertig")}</button></div>
		</div>
	{/if}
</div>

<style lang="scss">
	.mod-picker {
		display: flex;
		flex-direction: column;
		gap: 8px;
	}
	.selected {
		display: flex;
		flex-wrap: wrap;
		gap: 6px;
		a {
			color: inherit;
			text-decoration: none;
			&:hover { text-decoration: underline; }
		}
	}
	.remove {
		font-size: 1.1em;
		line-height: 1;
		padding: 0 2px;
		opacity: 0.7;
		&:hover { opacity: 1; }
	}
	.results {
		max-height: 300px;
		overflow-y: auto;
		border: 1px solid var(--background-300);
		border-radius: var(--rounded-border-radius);
		background-color: var(--background-50);
	}
	.pad { padding: 8px 10px; }
	.result {
		display: flex;
		align-items: center;
		gap: 10px;
		width: 100%;
		padding: 6px 10px;
		text-align: left;
		border-bottom: 1px solid var(--background-150, var(--background-200));
		&:hover { background-color: var(--background-100); }
		&.checked { background-color: color-mix(in srgb, var(--primary) 15%, transparent); }
		img, .no-logo {
			width: 36px;
			height: 36px;
			border-radius: 4px;
			object-fit: cover;
			flex-shrink: 0;
			background-color: var(--background-200);
		}
	}
	.text {
		display: flex;
		flex-direction: column;
		min-width: 0;
		flex: 1;
	}
	.name { font-weight: 600; }
	.desc {
		font-size: 0.8em;
		color: var(--background-600);
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
	}
	.meta {
		font-size: 0.8em;
		color: var(--background-600);
		white-space: nowrap;
	}
	.tick {
		width: 22px;
		text-align: center;
		font-weight: 700;
		color: var(--primary);
	}
	.close-row {
		display: flex;
		justify-content: flex-end;
		padding: 6px;
		position: sticky;
		bottom: 0;
		background-color: var(--background-50);
	}
	a { color: var(--primary); }
</style>
