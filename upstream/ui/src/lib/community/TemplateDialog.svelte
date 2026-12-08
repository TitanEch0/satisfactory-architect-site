<script lang="ts">
	// example.com: "Vorlage einfügen" – standard factories chosen by the team, inserted as new pages of the workspace.
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { onMount } from "svelte";
	import { api, type FactoryMeta } from "./api";
	import { editorUi } from "./editorUi.svelte";
	import { t, tn } from "./i18n.svelte";
	import { refName } from "./gameNames";

	const { app }: { app: AppState } = $props();

	let templates: FactoryMeta[] | null = $state(null);
	let error = $state("");
	let busy = $state(false);
	let query = $state("");

	onMount(async () => {
		try {
			templates = (await api.templates()).factories;
		} catch (e: any) {
			error = e.message;
		}
	});

	const shown = $derived(
		((templates as FactoryMeta[] | null) ?? []).filter((f) => {
			const q = query.trim().toLowerCase();
			return !q || f.title.toLowerCase().includes(q) || f.products.some((p) => refName(p).toLowerCase().includes(q));
		}),
	);

	async function insert(f: FactoryMeta) {
		busy = true;
		error = "";
		try {
			const data = await api.getFactoryData(f.id, true);
			const pages = app.insertPagesFromJSON(data, "external");
			if (pages.length > 0) app.setCurrentPage(pages[0]);
			editorUi.templates = false;
			editorUi.toast(tn(pages.length, "Vorlage „{title}“ eingefügt (1 Seite)", "Vorlage „{title}“ eingefügt ({n} Seiten)").replace("{title}", f.title));
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	function close() {
		editorUi.templates = false;
	}
</script>

<!-- svelte-ignore a11y_no_static_element_interactions -->
<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && close()} onkeydown={(e) => e.key === "Escape" && close()}>
	<div class="c-modal templates">
		<h2>{t("Vorlage einfügen")}</h2>
		<p class="c-hint">{t("Fertige Standard-Fabriken vom Team. Die Seiten kommen zusätzlich in deinen Arbeitsbereich – nichts wird überschrieben.")}</p>
		{#if error}<div class="c-error">{error}</div>{/if}
		{#if templates === null}
			<p class="c-muted">{t("Lade…")}</p>
		{:else if templates.length === 0}
			<p class="c-muted">{t("Noch keine Vorlagen vorhanden.")}</p>
		{:else}
			<input class="c-input search" type="search" placeholder={t("Vorlagen durchsuchen …")} bind:value={query} />
			<ul>
				{#each shown as f (f.id)}
					<li>
						{#if f.thumb_url}<img class="thumb" src={f.thumb_url} alt="" loading="lazy" />{:else}<div class="thumb"></div>{/if}
						<div class="info">
							<b>{f.title}</b>
							<span class="c-hint">{tn(f.page_count, "1 Seite", "{n} Seiten")} · {t("von {author}", { author: f.author ?? "?" })}</span>
							<span class="products">
								{#each f.products.slice(0, 8) as p (p.c)}
									{#if p.i}<img src={p.i} alt={refName(p)} title={refName(p)} />{/if}
								{/each}
							</span>
						</div>
						<button class="c-btn primary small" disabled={busy} onclick={() => insert(f)}>{t("Einfügen")}</button>
					</li>
				{/each}
			</ul>
		{/if}
		<div class="c-actions">
			<button class="c-btn" onclick={close}>{t("Schließen")}</button>
		</div>
	</div>
</div>

<style lang="scss">
	.templates {
		width: min(640px, calc(100vw - 32px));
		max-height: calc(100vh - 60px);
		overflow: auto;
	}
	.search {
		width: 100%;
		margin-bottom: 10px;
	}
	ul {
		list-style: none;
		margin: 0;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 8px;
	}
	li {
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 8px;
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius);
	}
	.thumb {
		width: 96px;
		height: 60px;
		object-fit: cover;
		border-radius: 4px;
		background-color: var(--background-200);
		flex: none;
	}
	.info {
		flex: 1;
		min-width: 0;
		display: flex;
		flex-direction: column;
		gap: 2px;
	}
	.products img {
		width: 20px;
		height: 20px;
		margin-right: 2px;
	}
</style>
