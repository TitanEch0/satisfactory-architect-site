<script lang="ts">
	// "📚 Sammlung": add a factory to your collections (or remove it), create a new one on the spot.
	import { api, type Collection } from "./api";
	import { t } from "./i18n.svelte";

	interface Props {
		factoryId: string;
	}
	const { factoryId }: Props = $props();

	let open = $state(false);
	let collections: Collection[] | null = $state(null);
	let busy = $state(false);
	let error = $state("");
	let newTitle = $state("");

	async function toggleOpen() {
		open = !open;
		if (open && collections === null) {
			try {
				collections = (await api.myCollections(factoryId)).collections;
			} catch (e: any) {
				error = e.message;
			}
		}
	}

	async function toggle(c: Collection) {
		busy = true;
		error = "";
		try {
			if (c.contains) await api.removeFromCollection(c.id, factoryId);
			else await api.addToCollection(c.id, factoryId);
			collections = (collections ?? []).map((x) => (x.id === c.id ? { ...x, contains: !c.contains, count: x.count + (c.contains ? -1 : 1) } : x));
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	async function create() {
		const title = newTitle.trim();
		if (!title) return;
		busy = true;
		error = "";
		try {
			const c = (await api.createCollection({ title })).collection;
			await api.addToCollection(c.id, factoryId);
			collections = [{ ...c, contains: true, count: 1 }, ...(collections ?? [])];
			newTitle = "";
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}
</script>

<div class="picker">
	<button class="c-btn" onclick={toggleOpen} aria-expanded={open}>📚 {t("Sammlung")}</button>
	{#if open}
		<div class="c-card menu">
			{#if error}<div class="c-error">{error}</div>{/if}
			{#if collections === null}
				<p class="c-muted">{t("Lade…")}</p>
			{:else}
				{#each collections as c (c.id)}
					<label class="c-check">
						<input type="checkbox" checked={c.contains} disabled={busy} onchange={() => toggle(c)} />
						<span>{c.title} <span class="c-muted">({c.count})</span></span>
					</label>
				{:else}
					<p class="c-hint">{t("Noch keine Sammlungen.")}</p>
				{/each}
			{/if}
			<form class="new" onsubmit={(e) => { e.preventDefault(); create(); }}>
				<input class="c-input" maxlength="100" placeholder={t("Neue Sammlung…")} bind:value={newTitle} />
				<button class="c-btn small primary" disabled={busy || !newTitle.trim()}>+</button>
			</form>
			<a class="c-hint" href="/konto?tab=collections">{t("Sammlungen verwalten")}</a>
		</div>
	{/if}
</div>

<style lang="scss">
	.picker {
		position: relative;
		display: inline-block;
	}
	.menu {
		position: absolute;
		z-index: 20;
		top: calc(100% + 4px);
		left: 0;
		min-width: 260px;
		display: flex;
		flex-direction: column;
		gap: 6px;
		box-shadow: var(--shadow-medium);
	}
	.new {
		display: flex;
		gap: 6px;
		input {
			flex: 1;
		}
	}
</style>
