<script lang="ts">
	// example.com: "Vorlage einfügen" – the standard portfolio built into the site (production chains and power plants for
	// an easy start, rate adjustable) and the factories the team marked as templates. Inserted as new pages of the
	// workspace; an empty page that is open gets replaced.
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { onMount } from "svelte";
	import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
	import SfIconView from "$lib/components/SFIconView.svelte";
	import { floatToString, formatPower } from "$lib/utilties";
	import { api, type FactoryMeta } from "./api";
	import { editorUi } from "./editorUi.svelte";
	import { t, tn } from "./i18n.svelte";
	import { buildingName, partName, refName } from "./gameNames";
	import {
		createChainPage, createPowerPage, generatorsInputs, generatorsPower, starterPlan, STARTER_GROUPS, STARTER_TEMPLATES,
		type StarterGroup, type StarterTemplate,
	} from "./starterTemplates";

	const { app }: { app: AppState } = $props();

	let tab: "standard" | "team" = $state("standard");
	let templates: FactoryMeta[] | null = $state(null);
	let error = $state("");
	let busy = $state(false);
	let query = $state("");
	/** rate per minute (chains) or number of generators (power) per template */
	let amounts: Record<string, number> = $state(Object.fromEntries(STARTER_TEMPLATES.map((s) => [s.id, s.kind === "chain" ? s.rate : s.count])));

	onMount(async () => {
		try {
			templates = (await api.templates()).factories;
		} catch (e: any) {
			error = e.message;
		}
	});

	const item = (cls: string) => partName(cls, db.parts[cls]?.displayName ?? cls);
	const building = (cls: string) => buildingName(cls, db.buildings[cls]?.displayName ?? cls);

	function groupTitle(g: StarterGroup): string {
		switch (g) {
			case "start": return t("Erste Schritte (Stufe 0–2)");
			case "steel": return t("Stahl und Motoren (Stufe 3–4)");
			case "oil": return t("Öl (Stufe 5)");
			case "elevator": return t("Weltraumaufzug");
			case "power": return t("Strom");
		}
	}

	function title(s: StarterTemplate): string {
		return s.kind === "chain" ? item(s.item) : t("{fuel}-Kraftwerk", { fuel: item(s.fuel) });
	}

	function icon(s: StarterTemplate): string {
		return s.kind === "chain" ? (db.parts[s.item]?.icon ?? "") : (db.buildings[s.building]?.icon ?? "");
	}

	const valid = (n: number) => Number.isFinite(n) && n > 0 && n <= 100000;

	/** what the template needs: machines, power, raw inputs */
	const details = $derived(
		Object.fromEntries(
			STARTER_TEMPLATES.map((s) => {
				const n = Number(amounts[s.id]);
				if (!valid(n)) return [s.id, null];
				if (s.kind === "chain") {
					const plan = starterPlan(s, n);
					const machines = plan.steps.reduce((sum, st) => sum + Math.ceil(st.machines - 1e-6), 0);
					return [s.id, {
						text: `${tn(machines, "1 Maschine", "{n} Maschinen")} · ${formatPower(plan.power)}`,
						inputs: [...plan.raw].map(([cls, perMin]) => ({ cls, perMin })),
					}];
				}
				return [s.id, {
					text: `${floatToString(n, 2)} × ${building(s.building)} · +${formatPower(generatorsPower(s, n))}`,
					inputs: generatorsInputs(s, n).map((i) => ({ cls: i.item, perMin: i.perMin })),
				}];
			}),
		) as Record<string, { text: string; inputs: { cls: string; perMin: number }[] } | null>,
	);

	const shownStandard = $derived(
		STARTER_TEMPLATES.filter((s) => {
			const q = query.trim().toLowerCase();
			return !q || title(s).toLowerCase().includes(q) || (s.kind === "power" && building(s.building).toLowerCase().includes(q));
		}),
	);

	const shownTeam = $derived(
		((templates as FactoryMeta[] | null) ?? []).filter((f) => {
			const q = query.trim().toLowerCase();
			return !q || f.title.toLowerCase().includes(q) || f.products.some((p) => refName(p).toLowerCase().includes(q));
		}),
	);

	function insertStandard(s: StarterTemplate) {
		const n = Number(amounts[s.id]);
		if (!valid(n)) return;
		error = "";
		try {
			let name: string;
			if (s.kind === "chain") {
				name = `${title(s)} ${floatToString(n, 2)}/min`;
				createChainPage(app, s, n, name);
			} else {
				name = title(s);
				createPowerPage(app, s, n, name, name);
			}
			editorUi.templates = false;
			editorUi.toast(t("Vorlage „{title}“ eingefügt", { title: name }));
		} catch (e: any) {
			console.error(e);
			error = e?.message ?? String(e);
		}
	}

	async function insertTeam(f: FactoryMeta) {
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
		<div class="tabs" role="tablist">
			<button role="tab" class:active={tab === "standard"} aria-selected={tab === "standard"} onclick={() => (tab = "standard")}>{t("Standard-Vorlagen")}</button>
			<button role="tab" class:active={tab === "team"} aria-selected={tab === "team"} onclick={() => (tab = "team")}>
				{t("Vom Team")}{#if templates && templates.length > 0}&nbsp;({templates.length}){/if}
			</button>
		</div>
		{#if error}<div class="c-error">{error}</div>{/if}
		<input class="c-input search" type="search" placeholder={t("Vorlagen durchsuchen …")} bind:value={query} />

		{#if tab === "standard"}
			<p class="c-hint">{t("Fertige Produktionsketten und Kraftwerke mit den Standard-Rezepten. Menge anpassen und einfügen – die Vorlage kommt als neue Seite dazu, nichts wird überschrieben.")}</p>
			{#each STARTER_GROUPS as g (g)}
				{@const list = shownStandard.filter((s) => s.group === g)}
				{#if list.length > 0}
					<h3>{groupTitle(g)}</h3>
					<ul>
						{#each list as s (s.id)}
							{@const d = details[s.id]}
							<li>
								<span class="icon"><SfIconView icon={icon(s)} size={36} quality="min" /></span>
								<div class="info">
									<b>{title(s)}</b>
									{#if d}
										<span class="c-hint">{d.text}</span>
										<span class="inputs">
											{#each d.inputs as i (i.cls)}
												<span class="c-chip" title={item(i.cls)}><SfIconView icon={db.parts[i.cls]?.icon ?? ""} size={16} quality="min" />{floatToString(i.perMin, 1)}/min</span>
											{/each}
										</span>
									{:else}
										<span class="c-hint">{t("Bitte eine Menge größer als 0 eingeben.")}</span>
									{/if}
								</div>
								<label class="amount" title={s.kind === "chain" ? t("Menge pro Minute") : t("Anzahl Generatoren")}>
									{#if s.kind === "power"}<span>×</span>{/if}
									<input class="c-input" type="number" min="0" step="any" bind:value={amounts[s.id]} />
									{#if s.kind === "chain"}<span>/min</span>{/if}
								</label>
								<button class="c-btn primary small" disabled={!d} onclick={() => insertStandard(s)}>{t("Einfügen")}</button>
							</li>
						{/each}
					</ul>
				{/if}
			{/each}
			{#if shownStandard.length === 0}<p class="c-muted">{t("Keine passende Vorlage.")}</p>{/if}
		{:else}
			<p class="c-hint">{t("Fertige Standard-Fabriken vom Team. Die Seiten kommen zusätzlich in deinen Arbeitsbereich – nichts wird überschrieben.")}</p>
			{#if templates === null}
				<p class="c-muted">{t("Lade…")}</p>
			{:else if templates.length === 0}
				<p class="c-muted">{t("Noch keine Vorlagen vorhanden.")}</p>
			{:else}
				<ul>
					{#each shownTeam as f (f.id)}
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
							<button class="c-btn primary small" disabled={busy} onclick={() => insertTeam(f)}>{t("Einfügen")}</button>
						</li>
					{/each}
				</ul>
			{/if}
		{/if}
		<div class="c-actions">
			<button class="c-btn" onclick={close}>{t("Schließen")}</button>
		</div>
	</div>
</div>

<style lang="scss">
	.templates {
		width: min(720px, calc(100vw - 32px));
		max-height: calc(100vh - 60px);
		overflow: auto;
	}
	.tabs {
		display: flex;
		gap: 4px;
		margin-bottom: 10px;
		border-bottom: 1px solid var(--background-200);
		button {
			background: none;
			border: none;
			border-bottom: 2px solid transparent;
			color: inherit;
			font: inherit;
			padding: 6px 12px;
			cursor: pointer;
			opacity: 0.75;
			&.active {
				border-bottom-color: var(--primary);
				opacity: 1;
				font-weight: 600;
			}
			&:hover {
				opacity: 1;
			}
		}
	}
	.search {
		width: 100%;
		margin-bottom: 6px;
	}
	h3 {
		margin: 14px 0 6px;
		font-size: 0.95em;
		opacity: 0.85;
	}
	ul {
		list-style: none;
		margin: 0;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 6px;
	}
	li {
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 6px 8px;
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius);
	}
	.icon {
		display: flex;
		flex: none;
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
	.inputs {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		margin-top: 2px;
	}
	.amount {
		display: flex;
		align-items: center;
		gap: 4px;
		flex: none;
		font-size: 0.9em;
		input {
			width: 72px;
			padding: 3px 6px;
		}
	}
	.products img {
		width: 20px;
		height: 20px;
		margin-right: 2px;
	}
	@media (max-width: 560px) {
		li {
			flex-wrap: wrap;
		}
	}
</style>
