<script lang="ts">
	// example.com: "Produktionskette planen" – target item and rate in, machines/raw resources out, then a new page.
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
	import SfIconView from "$lib/components/SFIconView.svelte";
	import { floatToString, formatPower } from "$lib/utilties";
	import { editorUi } from "./editorUi.svelte";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";
	import { partName, recipeName, buildingName } from "./gameNames";
	import { createPlanPage, isRaw, planChain, recipeCandidates } from "./planner";
	import { isAlternate } from "./altRecipes";

	const { app }: { app: AppState } = $props();

	// items that can be planned (everything that has a recipe), by shown name
	const items = Object.values(db.parts)
		.filter((p) => recipeCandidates(p.className).length > 0)
		.map((p) => ({ c: p.className, name: partName(p.className, p.displayName), icon: p.icon }))
		.sort((a, b) => a.name.localeCompare(b.name));
	const byName = new Map(items.map((i) => [i.name.toLowerCase(), i.c]));

	let query = $state("");
	let target = $state("");
	let rate = $state(10);
	let preferAlts = $state(false);
	let choice: Record<string, string> = $state({});
	let error = $state("");

	const unlocked = $derived(new Set(session.user?.alt_recipes ?? []));
	const plan = $derived(target && rate > 0 ? planChain(target, rate, choice, unlocked, preferAlts) : null);
	const steps = $derived(plan ? [...plan.steps].sort((a, b) => a.depth - b.depth || a.item.localeCompare(b.item)) : []);

	function pickTarget() {
		const c = byName.get(query.trim().toLowerCase());
		if (c) {
			target = c;
			choice = {};
			error = "";
		}
	}

	const name = (c: string) => partName(c, db.parts[c]?.displayName ?? c);

	function setChoice(item: string, value: string) {
		choice = { ...choice, [item]: value };
	}

	function create() {
		if (!plan) return;
		try {
			createPlanPage(app, plan, t("Plan: {item}", { item: name(plan.target) }));
			editorUi.planner = false;
			editorUi.toast(t("Neue Seite mit {n} Maschinengruppen angelegt.", { n: plan.steps.length }));
		} catch (e: any) {
			console.error(e);
			error = e?.message ?? String(e);
		}
	}

	function close() {
		editorUi.planner = false;
	}
</script>

<!-- svelte-ignore a11y_no_static_element_interactions -->
<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && close()} onkeydown={(e) => e.key === "Escape" && close()}>
	<div class="c-modal planner">
		<h2>{t("Produktionskette planen")}</h2>
		<p class="c-hint">{t("Ziel eingeben – der Plan zeigt Maschinen, Rohstoffe und Nebenprodukte. Rezepte lassen sich pro Schritt ändern; danach entsteht eine neue Seite mit allen Verbindungen.")}</p>
		{#if error}<div class="c-error">{error}</div>{/if}
		<div class="target">
			<label class="c-field grow">
				<span>{t("Was willst du herstellen?")}</span>
				<input type="text" list="planner-items" bind:value={query} onchange={pickTarget} oninput={pickTarget} placeholder={t("z. B. Schwerer modularer Rahmen")} />
				<datalist id="planner-items">
					{#each items as i (i.c)}<option value={i.name}></option>{/each}
				</datalist>
			</label>
			<label class="c-field rate">
				<span>{t("pro Minute")}</span>
				<input type="number" min="0.1" step="any" bind:value={rate} />
			</label>
		</div>
		{#if unlocked.size > 0}
			<label class="c-check">
				<input type="checkbox" bind:checked={preferAlts} onchange={() => (choice = {})} />
				<span>{t("Meine freigeschalteten Alternativrezepte bevorzugen ({n})", { n: unlocked.size })}</span>
			</label>
		{/if}

		{#if plan}
			<div class="steps">
				<table>
					<thead><tr><th>{t("Produkt")}</th><th>{t("Rezept")}</th><th class="num">{t("Maschinen")}</th></tr></thead>
					<tbody>
						{#each steps as s (s.item)}
							{@const b = db.buildings[s.recipe.producedIn]}
							<tr>
								<td class="item"><SfIconView icon={db.parts[s.item]?.icon ?? ""} size={22} quality="min" /> {name(s.item)}</td>
								<td>
									<select value={s.recipe.className} onchange={(e) => setChoice(s.item, (e.target as HTMLSelectElement).value)}>
										{#each recipeCandidates(s.item) as r (r.className)}
											<option value={r.className}>{recipeName(r.className, r.recipeDisplayName)}{isAlternate(r.className) && unlocked.has(r.className) ? " ★" : ""}</option>
										{/each}
										{#if s.item !== plan.target}<option value="raw">{t("– als Eingang liefern –")}</option>{/if}
									</select>
								</td>
								<td class="num">{floatToString(s.machines, 2)} × {b ? buildingName(b.className, b.displayName) : s.recipe.producedIn}</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
			<div class="summary">
				<div>
					<h3>{t("Rohstoffe / Eingänge")}</h3>
					<ul>
						{#each [...plan.raw] as [item, perMin] (item)}
							<li>
								<SfIconView icon={db.parts[item]?.icon ?? ""} size={20} quality="min" /> {name(item)}: <b>{floatToString(perMin, 2)}/min</b>
								{#if choice[item] === "raw" && !isRaw(item)}
									<button class="c-btn link small" onclick={() => setChoice(item, "")}>{t("selbst herstellen")}</button>
								{/if}
							</li>
						{/each}
					</ul>
				</div>
				<div>
					{#if plan.byproducts.size > 0}
						<h3>{t("Nebenprodukte")}</h3>
						<ul>
							{#each [...plan.byproducts] as [item, perMin] (item)}
								<li><SfIconView icon={db.parts[item]?.icon ?? ""} size={20} quality="min" /> {name(item)}: <b>{floatToString(perMin, 2)}/min</b></li>
							{/each}
						</ul>
					{/if}
					<h3>{t("Strom")}</h3>
					<p>{t("ca. {mw} Verbrauch", { mw: formatPower(plan.power) })}</p>
					{#if plan.cycles.length > 0}
						<p class="c-hint">{t("Kreislauf erkannt bei {items} – wird als Eingang angenommen.", { items: plan.cycles.map(name).join(", ") })}</p>
					{/if}
				</div>
			</div>
			<p class="c-hint">{t("Nebenprodukte werden nicht weiterverwendet, sondern als Ausgang angelegt. Bruchteile bedeuten heruntergetaktete Maschinen.")}</p>
		{/if}

		<div class="c-actions">
			<button class="c-btn" onclick={close}>{t("Abbrechen")}</button>
			<button class="c-btn primary" disabled={!plan} onclick={create}>{t("Als neue Seite anlegen")}</button>
		</div>
	</div>
</div>

<style lang="scss">
	.planner {
		width: min(760px, calc(100vw - 32px));
		max-height: calc(100vh - 60px);
		overflow: auto;
	}
	.target {
		display: flex;
		gap: 12px;
		.grow {
			flex: 1;
		}
		.rate {
			width: 130px;
		}
	}
	.steps {
		max-height: 300px;
		overflow: auto;
		margin: 10px 0;
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius);
	}
	table {
		width: 100%;
		border-collapse: collapse;
		font-size: 13px;
		th,
		td {
			padding: 4px 8px;
			border-bottom: 1px solid var(--background-200);
			text-align: left;
		}
		.num {
			text-align: right;
			white-space: nowrap;
		}
		.item {
			white-space: nowrap;
			display: flex;
			align-items: center;
			gap: 6px;
		}
		select {
			max-width: 260px;
		}
	}
	.summary {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 16px;
		h3 {
			margin: 6px 0;
			font-size: 14px;
		}
		ul {
			list-style: none;
			margin: 0;
			padding: 0;
			font-size: 13px;
		}
		li {
			display: flex;
			align-items: center;
			gap: 6px;
			flex-wrap: wrap;
			padding: 2px 0;
		}
	}
</style>
