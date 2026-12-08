<script lang="ts">
	// "Welche Alternativrezepte habe ich im Spiel freigeschaltet?" – grouped by product, with search.
	import { allAltRecipes } from "./altRecipes";
	import { api } from "./api";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	const recipes = allAltRecipes();
	let selected: string[] = $state([...(session.user?.alt_recipes ?? [])]);
	let query = $state("");
	let busy = $state(false);
	let message = $state("");

	const filtered = $derived.by(() => {
		const q = query.trim().toLowerCase();
		return q ? recipes.filter((r) => r.name.toLowerCase().includes(q) || r.product.toLowerCase().includes(q)) : recipes;
	});
	const groups = $derived.by(() => {
		const map = new Map<string, typeof recipes>();
		for (const r of filtered) map.set(r.product, [...(map.get(r.product) ?? []), r]);
		return [...map.entries()];
	});
	const changed = $derived(JSON.stringify([...selected].sort()) !== JSON.stringify([...(session.user?.alt_recipes ?? [])].sort()));

	function setAll(on: boolean) {
		const visible = new Set(filtered.map((r) => r.c));
		selected = on ? [...new Set([...selected, ...visible])] : selected.filter((c) => !visible.has(c));
	}

	async function save() {
		busy = true;
		message = "";
		try {
			session.user = (await api.setAltRecipes(selected)).user;
			message = t("Gespeichert – {n} Alternativrezepte freigeschaltet.", { n: selected.length });
		} catch (e: any) {
			message = e.message;
		} finally {
			busy = false;
		}
	}
</script>

<div class="picker">
	<p class="c-muted intro">
		{t("Hake an, welche Alternativrezepte du im Spiel schon hast (aus Festplatten im Spiel). Dann zeigt dir die Community-Liste auf Wunsch nur Factories, die du nachbauen kannst, und jede Factory-Seite, welche Rezepte dir fehlen.")}
	</p>
	<div class="toolbar">
		<input class="c-input" type="search" placeholder={t("Rezept oder Produkt suchen…")} bind:value={query} />
		<button class="c-btn small" onclick={() => setAll(true)}>{t("Alle angezeigten an")}</button>
		<button class="c-btn small" onclick={() => setAll(false)}>{t("Alle angezeigten aus")}</button>
		<span class="c-muted">{t("{n} von {total} freigeschaltet", { n: selected.length, total: recipes.length })}</span>
		<span class="spacer"></span>
		<button class="c-btn primary" disabled={busy || !changed} onclick={save}>{t("Speichern")}</button>
	</div>
	{#if message}<p class="c-hint">{message}</p>{/if}
	<div class="groups">
		{#each groups as [product, list] (product)}
			<div class="c-card group">
				<div class="product">
					{#if list[0].icon}<img src={list[0].icon} alt="" loading="lazy" />{/if}
					<strong>{product}</strong>
				</div>
				{#each list as r (r.c)}
					<label class="c-check">
						<input type="checkbox" value={r.c} bind:group={selected} />
						<span>{r.name}</span>
					</label>
				{/each}
			</div>
		{/each}
	</div>
</div>

<style lang="scss">
	.intro {
		margin-bottom: 12px;
		max-width: 820px;
	}
	.toolbar {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
		align-items: center;
		margin-bottom: 12px;
		position: sticky;
		top: 60px;
		z-index: 5;
		padding: 8px 0;
		background-color: var(--background-100, var(--background));
		input {
			width: 240px;
		}
		.spacer {
			flex: 1;
		}
	}
	.groups {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
		gap: 10px;
	}
	.group {
		display: flex;
		flex-direction: column;
		gap: 4px;
	}
	.product {
		display: flex;
		align-items: center;
		gap: 8px;
		margin-bottom: 4px;
		img {
			width: 26px;
			height: 26px;
			object-fit: contain;
		}
	}
</style>
