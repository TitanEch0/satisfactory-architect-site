<script lang="ts">
	import type { GraphNodeProductionProperties, ProductionExtractionDetails } from "$lib/datamodel/GraphNode.svelte";
	import type { GraphPage } from "$lib/datamodel/GraphPage.svelte";
	import type { Id } from "$lib/datamodel/IdGen.svelte";
	import { floatToString, formatPower, loadFileFromDisk, openLinkInNewTab, parseFloatExpr, saveFileToDisk, showConfirmationPrompt } from "$lib/utilties";
	import { getContext, untrack } from "svelte";
	import PresetSvg from "../icons/PresetSvg.svelte";
	import type { SvgPresetName } from "../icons/svgPresets";
	import { satisfactoryDatabase } from "$lib/satisfactoryDatabase";
	import { buildingName } from "$lib/community/gameNames";
	import SfIconView from "../SFIconView.svelte";
	import type { EventStream } from "$lib/EventStream.svelte";
	import { darkTheme, globals } from "$lib/datamodel/globals.svelte";
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { changelog } from "$lib/datamodel/constants";
	import { checkDataModelConsistency, repairDataModelConsistency } from "$lib/datamodel/consistencyTools";
	import { editorUi } from "$lib/community/editorUi.svelte";
	import { linkedFactory, session } from "$lib/community/session.svelte";
	import type { ContextMenuItem } from "$lib/EventStream.svelte";
	import { collabAuth } from "$lib/community/collab.svelte";
	import { i18n, t } from "$lib/community/i18n.svelte";
	import { clampClock, clockPercent, consumptionFactor, machineCount, supportsClock } from "$lib/community/clock";

	interface Props {
		page: GraphPage;
	}
	const {
		page,
	}: Props = $props();

	const appState = getContext<AppState>("app-state");
	const eventStream = getContext<EventStream>("overlay-layer-event-stream");

	interface AggregateResult<T> {
		hasValues: boolean;
		value: T | undefined;
		setValues: (value: T) => void;
	}
	function aggregateValues<I, V>(items: I[], getValue: (value: I) => V, setValue: (items: I, value: V) => void): AggregateResult<V> {
		function setValues(value: V) {
			for (const item of items) {
				setValue(item, value);
			}
		}
		if (items.length === 0) {
			return { hasValues: false, value: undefined, setValues };
		}
		const first = getValue(items[0]);
		for (let i = 1; i < items.length; i++) {
			const value = getValue(items[i]);
			if (value !== first) {
				return { hasValues: true, value: undefined, setValues };
			}
		}
		return { hasValues: true, value: first, setValues };
	}

	const selectedNodes = $derived.by(() => Array.from(
		page.selectedNodes.values()
			.map(id => page.nodes.get(id))
			.filter(n => n !== undefined)
	));
	const selectedEdges = $derived.by(() => Array.from(
		page.selectedEdges.values()
			.map(id => page.edges.get(id))
			.filter(e => e !== undefined)
	));
	const aggPurityModifier = $derived.by(() => {
		const purityValues = selectedNodes
			.values()
			.map(node => node.properties)
			.filter(properties => properties.type === "production")
			.map(properties => properties as GraphNodeProductionProperties)
			.filter(properties => properties.details.type === "extraction")
			.map(properties => properties.details as ProductionExtractionDetails)
			.filter(details => {
				const building = satisfactoryDatabase.extractionBuildings[details.buildingClassName];
				return building && building.supportsPurity;
			});
		return aggregateValues(
			Array.from(purityValues),
			v => v.purityModifier,
			(v, value) => v.purityModifier = value,
		);
	});
	const aggAutoMultiplier = $derived.by(() => {
		const multiplierValues = selectedNodes
			.values()
			.map(node => node.properties)
			.filter(properties => properties.type === "production")
			.map(properties => properties as GraphNodeProductionProperties)
			.filter(properties => properties.details.type === "factory-input" || properties.details.type === "factory-output");

		return aggregateValues(
			Array.from(multiplierValues),
			v => v.autoMultiplier,
			(v, value) => {
				v.autoMultiplier = value;
				globals.useAutoRateForFactoryInOutput = value;
			},
		);
	});;
	const aggCustomColor = $derived.by(() => {
		const customColorValues = selectedNodes
			.values()
			.map(node => node.properties)
			.filter(properties => properties.type === "production")
			.map(properties => properties as GraphNodeProductionProperties);

		return aggregateValues(
			Array.from(customColorValues),
			v => v.customColor,
			(v, value) => v.customColor = value
		);
	});
	const aggDisplayType = $derived.by(() => {
		return aggregateValues(
			selectedEdges,
			v => v.properties.displayType,
			(v, value) => v.properties.displayType = value,
		);
	});
	const aggStartOrientation = $derived.by(() => {
		const edges = selectedEdges.filter(e => {
			if (!e.startNode) return false;
			if (e.startNode.properties.type !== "resource-joint") return true;
			return !e.startNode.properties.locked;
		});
		return aggregateValues(
			edges,
			v => v.properties.startOrientation,
			(v, value) => v.properties.startOrientation = value,
		);
	});
	const aggEndOrientation = $derived.by(() => {
		const edges = selectedEdges.filter(e => {
			if (!e.endNode) return false;
			if (e.endNode.properties.type !== "resource-joint") return true;
			return !e.endNode.properties.locked;
		});
		return aggregateValues(
			edges,
			v => v.properties.endOrientation,
			(v, value) => v.properties.endOrientation = value,
		);
	});
	const aggIsDrainLine = $derived.by(() => {
		return aggregateValues(
			selectedEdges,
			v => v.properties.isDrainLine,
			(v, value) => v.properties.isDrainLine = value,
		);
	});

	let initialNodeMultipliers: Record<Id, number> = {};
	$effect(() => {
		initialNodeMultipliers = {};
		for (const nodeId of page.selectedNodes.values()) {
			untrack(() => {
				const node = page.nodes.get(nodeId);
				if (node && node.properties.type === "production" && !node.properties.autoMultiplier) {
					initialNodeMultipliers[node.id] = node.properties.multiplier;
				}
				
			});
		}
		if (Object.values(initialNodeMultipliers).length === 1) {
			// example.com: one machine node – the field is its machine count (multiplier = machines × clock speed)
			const firstId = Object.keys(initialNodeMultipliers)[0];
			const props = untrack(() => page.nodes.get(firstId)?.properties);
			const c = clockPercent(props as GraphNodeProductionProperties | undefined) / 100;
			nodesMultiplier = initialNodeMultipliers[firstId] / c;
			initialNodeMultipliers[firstId] = c;
			singleMachine = supportsClock(props as GraphNodeProductionProperties | undefined);
		} else {
			singleMachine = false;
			nodesMultiplier = 1.0;
		}
	});
	let nodesMultiplier: number = $state(1.0);
	/** exactly one machine node selected: the multiplier field shows its machine count */
	let singleMachine = $state(false);

	// example.com: clock speed of the selected machines (keeps their throughput, changes the machine count)
	const clockNodes = $derived(
		selectedNodes
			.map((n) => n.properties)
			.filter((p): p is GraphNodeProductionProperties => supportsClock(p as GraphNodeProductionProperties)),
	);
	const aggClock = $derived(aggregateValues(clockNodes, (p) => clockPercent(p), () => {}));
	let clockDraft = $state("");
	$effect(() => {
		const v = aggClock.value;
		clockDraft = v === undefined ? "" : String(Math.round(v * 100) / 100);
	});
	function applyClock(value: string) {
		const parsed = parseFloatExpr(value.replace("%", "").trim(), false);
		if (isNaN(parsed) || parsed <= 0) {
			clockDraft = aggClock.value === undefined ? "" : String(Math.round(aggClock.value * 100) / 100);
			return;
		}
		const clock = clampClock(parsed);
		for (const p of clockNodes) p.clockSpeed = clock;
		clockDraft = String(Math.round(clock * 100) / 100);
		// the single-node machine field follows (same throughput, other machine count)
		if (singleMachine && clockNodes.length === 1) {
			const id = Object.keys(initialNodeMultipliers)[0];
			initialNodeMultipliers[id] = clock / 100;
			nodesMultiplier = (clockNodes[0].multiplier ?? 0) / (clock / 100);
		}
	}
	function setNodesMultiplier(value: number) {
		nodesMultiplier = value;
		for (const nodeId of page.selectedNodes.values()) {
			const node = page.nodes.get(nodeId);
			const initialMultiplier = initialNodeMultipliers[nodeId] ?? 1.0;
			if (node && node.properties.type === "production" && !node.properties.autoMultiplier) {
				node.properties.multiplier = initialMultiplier * nodesMultiplier;
			}
		}
	}
	const hasProductionNodesSelected = $derived.by(() => {
		for (const nodeId of page.selectedNodes.values()) {
			const node = page.nodes.get(nodeId);
			if (node && node.properties.type === "production" && !node.properties.autoMultiplier) {
				return true;
			}
		}
		return false;
	});

	interface UsedBuilding {
		buildingClassName: string;
		displayName: string;
		icon: string;
		count: number;
		variablePowerRecipes: number[];
		/** MW used / produced by all of them (with clock speed) */
		consumed: number;
		produced: number;
	}
	const usedBuildings: UsedBuilding[] = $derived.by(() => {
		const used: Record<string, UsedBuilding> = {};
		for (const node of selectedNodes) {
			if (node.properties.type !== "production") continue;
			const details = node.properties.details;
			let buildingClassName: string | undefined;
			let variablePower: number | undefined;
			switch (details.type) {
				case "recipe":
					const recipe = satisfactoryDatabase.recipes[details.recipeClassName];
					buildingClassName = recipe?.producedIn;
					variablePower = recipe?.customPowerConsumption?.max;
					if (variablePower) {
						variablePower *= node.properties.multiplier * consumptionFactor(node.properties);
					}
					break;
				case "extraction":
					buildingClassName = details.buildingClassName;
					break;
				case "power-production":
					buildingClassName = details.powerBuildingClassName;
					break;
			}
			if (buildingClassName) {
				// example.com: machines, not the throughput factor; power with the clock speed
				const count = machineCount(node.properties);
				if (!used[buildingClassName]) {
					const building = satisfactoryDatabase.buildings[buildingClassName];
					if (!building)
						continue;
					used[buildingClassName] = {
						buildingClassName: buildingClassName,
						displayName: buildingName(building.className, building.displayName),
						icon: building.icon,
						count: 0,
						variablePowerRecipes: [],
						consumed: 0,
						produced: 0,
					};
				}
				const b = satisfactoryDatabase.buildings[buildingClassName];
				used[buildingClassName].consumed += (b?.powerConsumption ?? 0) * node.properties.multiplier * consumptionFactor(node.properties);
				used[buildingClassName].produced += (b?.powerProduction ?? 0) * node.properties.multiplier;
				if (variablePower) {
					used[buildingClassName].variablePowerRecipes.push(variablePower);
				}
				used[buildingClassName].count += count;
			}
		}
		return Object.values(used).toReversed();
	});
	const { powerConsumed, powerProduced } = $derived.by(() => {
		let powerConsumed = 0;
		let powerProduced = 0;
		for (const usedBuilding of usedBuildings) {
			if (usedBuilding.variablePowerRecipes.length === 0) {
				powerConsumed += usedBuilding.consumed;
				powerProduced += usedBuilding.produced;
			} else {
				for (const recipeVariablePower of usedBuilding.variablePowerRecipes) {
					powerConsumed += recipeVariablePower;
				}
			}
		}
		return { powerConsumed, powerProduced };
	});

	/** Full page load, so the editor saves its state and starts fresh when coming back */
	function goTo(path: string) {
		location.href = path;
	}

	function communityMenuItems(): ContextMenuItem[] {
		const user = session.user;
		const link = linkedFactory.value;
		const items: ContextMenuItem[] = [];
		if (user) {
			if (editorUi.canQuickSave && link) {
				items.push({ label: t("Speichern: „{title}“", { title: link.title.length > 28 ? link.title.slice(0, 27) + "…" : link.title }), hint: t("Strg+S"), icon: "cloud", onClick: () => editorUi.quickSave(appState) });
				items.push({ label: t("Speichern unter / Details…"), icon: "edit", onClick: () => editorUi.dialog = "save" });
			} else {
				items.push({ label: t("In Profil speichern…"), hint: t("Strg+S"), icon: "cloud", onClick: () => editorUi.dialog = "save" });
			}
			items.push({ label: t("Factory teilen…"), icon: "export", onClick: () => editorUi.dialog = "share" });
			items.push({ label: t("Meine Factories ({name})", { name: user.username }), icon: "load", onClick: () => goTo("/konto") });
		} else {
			items.push({ label: t("Anmelden / Registrieren"), icon: "cloud", onClick: () => goTo("/anmelden?next=%2F") });
		}
		items.push({ label: t("Community-Factories"), icon: "import", onClick: () => goTo("/factories") });
		if (user?.is_admin) {
			items.push({ label: t("Admin-Übersicht"), icon: "debug", onClick: () => goTo("/admin") });
		}
		items.push({ label: i18n.lang === "de" ? "Sprache: Deutsch → English" : "Language: English → Deutsch", icon: "refresh", onClick: () => session.setLang(i18n.lang === "de" ? "en" : "de") });
		return items;
	}

	/** the collaboration server only accepts logged-in users: fetch the access token before the dialog connects */
	async function openCollaboration() {
		if (!session.user) {
			editorUi.toast(t("Melde dich an, um gemeinsam mit anderen zu planen."), "info", 5000);
			setTimeout(() => goTo("/anmelden?next=%2F"), 1200);
			return;
		}
		try {
			await collabAuth.ensureToken();
			eventStream.emit({ type: "showConnectionOverlay" });
		} catch (e: any) {
			editorUi.toast(e?.message ?? t("Die Zusammenarbeit ist gerade nicht verfügbar."), "error", 6000);
		}
	}

	function showMenu() {
		eventStream.emit({
			type: "showContextMenu",
			x: 0,
			y: 30,
			items: [
				...communityMenuItems(),
				{
					label: t("Produktionskette planen…"),
					icon: "branch",
					onClick: () => (editorUi.planner = true),
				},
				{
					label: t("Vorlage einfügen…"),
					icon: "add",
					onClick: () => (editorUi.templates = true),
				},
				{
					label: t("Alle Seiten speichern"),
					icon: "save-as",
					onClick: saveAllPages,
				},
				{
					label: t("Aktuelle Seite speichern"),
					icon: "export",
					onClick: saveCurrentPage,
				},
				{
					label: t("Datei laden"),
					icon: "load",
					onClick: loadFile,
				},
				{
					label: t("Datei importieren"),
					icon: "import",
					onClick: importFile,
				},
				...(collabAuth.available ? [{
					label: t("Gemeinsam bearbeiten (Multi-User)"),
					icon: "refresh" as const,
					onClick: openCollaboration,
				}] : []),
				{
					label: darkTheme.value ? t("Helles Design") : t("Dunkles Design"),
					icon: darkTheme.value ? "light-theme" : "dark-theme",
					onClick: () => darkTheme.value = !darkTheme.value,
				},
				{
					label: t("Änderungen des Original-Editors"),
					icon: "note",
					onClick: () => eventStream.emit({
						type: "showChangelog",
						changelog: changelog,
					}),
				},
				{
					label: t("Original auf GitHub"),
					icon: "github",
					onClick: () => openLinkInNewTab("https://github.com/ArthurHeitmann/satisfactory-architect"),
				},
				{
					label: "Debug",
					icon: "debug",
					onClick: () => eventStream.emit({
						type: "showContextMenu",
						x: 0,
						y: 30,
						items: [
							{
								label: globals.debugConsoleLog ? t("Debug-Log ausschalten") : t("Debug-Log einschalten"),
								onClick: () => globals.debugConsoleLog = !globals.debugConsoleLog
							},
							{
								label: globals.debugShowNodeIds ? t("Knoten-IDs ausblenden") : t("Knoten-IDs anzeigen"),
								onClick: () => globals.debugShowNodeIds = !globals.debugShowNodeIds
							},
							{
								label: globals.debugShowEdgeIds ? t("Verbindungs-IDs ausblenden") : t("Verbindungs-IDs anzeigen"),
								onClick: () => globals.debugShowEdgeIds = !globals.debugShowEdgeIds
							},
							{
								label: t("Konsistenz prüfen"),
								onClick: () => checkDataModelConsistency(appState)
							},
							{
								label: t("Inkonsistenzen reparieren"),
								onClick: () => repairDataModelConsistency(appState)
							},
						],
					}),
				},
			]
		});
	}

	function saveAllPages() {
		const jsonData = JSON.stringify(appState.toJSON());
		saveFileToDisk("save.json", jsonData);
	}

	function saveCurrentPage() {
		const jsonData = JSON.stringify(appState.toJSON({ filterPageIds: [page.id] }));
		saveFileToDisk(`${page.name}.json`, jsonData);
	}

	async function loadFile() {
		const text = await loadFileFromDisk();
		if (!text) return;
		let jsonData;
		try {
			jsonData = JSON.parse(text);
		} catch (error) {
			console.error("Failed to parse JSON from file", error);
			return;
		}
		const answer = await showConfirmationPrompt(eventStream, {
			message: t("Nach dem Laden dieser Datei gehen ungespeicherte Änderungen verloren.\nFortfahren?"),
			confirmLabel: t("Laden"),
		});
		if (answer !== true) {
			return;
		}
		appState.replaceFromJSON(jsonData);
		// the workspace no longer belongs to the saved factory
		linkedFactory.value = null;
	}

	async function importFile() {
		const text = await loadFileFromDisk();
		if (!text) return;
		let jsonData;
		try {
			jsonData = JSON.parse(text);
		} catch (error) {
			console.error("Failed to parse JSON from file", error);
			return;
		}
		appState.insertPagesFromJSON(jsonData, "external");
	}
	
	function onMultiplierChange(value: string, isEnter: boolean) {
		const parsedValue = parseFloatExpr(value, !isEnter);
		if (!isNaN(parsedValue)) {
			setNodesMultiplier(parsedValue);
		}
	}

	type DisplayMethod = {text: string} | {icon: SvgPresetName};
</script>

{#snippet optionButton<T>(agg: AggregateResult<T>, value: T, canToggleToNull: boolean, display: DisplayMethod)}
	<button
		class="toggle-button"
		class:selected={agg.value === value}
		onclick={() => {
			if (agg.value === value) {
				if (canToggleToNull) {
					agg.setValues(null as any);
				}
			} else {
				agg.setValues(value);
			}
		}}
	>
		{#if "text" in display}
			<div class="button-text">{display.text}</div>
		{:else if "icon" in display}
			<PresetSvg name={display.icon} size={18} color="currentColor" />
		{/if}
	</button>
{/snippet}
{#snippet optionButtons<T>(agg: AggregateResult<T>, title: string, canToggleToNull: boolean, pairs: {v: T, display: DisplayMethod}[])}
	{#if agg.hasValues}
		<div class="option-group">
			{#if title}
				<div class="title">{title}</div>
			{/if}
			{#each pairs as pair}
				{@render optionButton(agg, pair.v, canToggleToNull, pair.display)}
			{/each}
		</div>
	{/if}
{/snippet}
	<div class="properties-toolbar scrollbar-hidden">
	<div class="option-group">
		<button class="click-button" onclick={showMenu}>
			<PresetSvg name={"hamburger-menu"} size={18} color="currentColor" />
		</button>
		<button class="click-button" onclick={() => page.history.undo()} disabled={!page.history.canUndo}>
			<PresetSvg name={"undo"} size={18} color="currentColor" />
		</button>
		<button class="click-button" onclick={() => page.history.redo()} disabled={!page.history.canRedo}>
			<PresetSvg name={"redo"} size={18} color="currentColor" />
		</button>
		<button class="toggle-button" class:selected={page.view.enableGridSnap} onclick={() => page.view.enableGridSnap = !page.view.enableGridSnap} data-tooltip={t("Am Raster ausrichten")} data-tooltip-position="bottom">
			<PresetSvg name={"grid"} size={18} color="currentColor" />
		</button>
	</div>
	{@render optionButtons(aggAutoMultiplier, "", true, [
		{v: true, display: {text: t("Auto-Rate")}},
	])}
	{#if hasProductionNodesSelected}
		<div class="option-group">
			<div class="title">{singleMachine ? t("Maschinen") : t("Multiplikator")}</div>
			<input
				class="multiplier-input"
				value={floatToString(nodesMultiplier, 4)}
				oninput={e => {
					const value = (e.target as HTMLInputElement).value;
					onMultiplierChange(value, false);
				}}
				onkeydown={e => {
					if (e.key === "Enter") {
						(e.target as HTMLInputElement).blur();
					}
				}}
				onblur={e => {
					const value = (e.target as HTMLInputElement).value;
					onMultiplierChange(value, true);
				}}
			/>
		</div>
	{/if}
	{#if aggClock.hasValues}
		<div class="option-group" data-tooltip={t("Takt der Maschinen (1–250 %). Die Menge pro Minute bleibt gleich, die Anzahl der Maschinen und der Strom ändern sich.")} data-tooltip-position="bottom">
			<div class="title">{t("Takt")}</div>
			<input
				class="multiplier-input clock-input"
				list="clock-presets"
				placeholder={t("gemischt")}
				bind:value={clockDraft}
				onkeydown={(e) => {
					if (e.key === "Enter") (e.target as HTMLInputElement).blur();
				}}
				onblur={(e) => applyClock((e.target as HTMLInputElement).value)}
			/>
			<span class="unit">%</span>
			<datalist id="clock-presets">
				<option value="50"></option>
				<option value="100"></option>
				<option value="150"></option>
				<option value="200"></option>
				<option value="250"></option>
			</datalist>
		</div>
	{/if}
	{#if aggCustomColor.hasValues}
		<div class="option-group">
			<div class="title">{t("Farbe")}</div>
			<button
				class="click-button color-button"
				style="--custom-color: {aggCustomColor.value ?? "--node-background-color"};"
				onclick={(e) => {
					const target = (e.currentTarget as HTMLElement);
					const rect = target.getBoundingClientRect();
					eventStream.emit({
						type: "showColorPicker",
						x: rect.left,
						y: rect.bottom + 4,
						currentColor: () => aggCustomColor.value,
						onSelect: (color) => aggCustomColor.setValues(color),
					});
				}}
			>
				<div class="circle"></div>
			</button>
		</div>
	{/if}
	{@render optionButtons(aggPurityModifier, "", false, [
		{v: 0.5 as const, display: {text: t("Unrein")}},
		{v: 1.0 as const, display: {text: t("Normal")}},
		{v: 2.0 as const, display: {text: t("Rein")}},
	])}
	{@render optionButtons(aggDisplayType, "", false, [
		{v: "straight" as const, display: {icon: "straight-line"}},
		{v: "curved" as const, display: {icon: "curved-line"}},
		{v: "angled" as const, display: {icon: "angled-line"}},
		{v: "teleport" as const, display: {icon: "teleport-line"}},
	])}
	{@render optionButtons(aggIsDrainLine, "", true, [
		{v: true, display: {text: t("Nur Überlauf")}},
	])}
	{@render optionButtons(aggStartOrientation, "", true, [
		{v: "right" as const, display: {icon: "arrow-right-base-left"}},
		{v: "left" as const, display: {icon: "arrow-left-base-right"}},
		{v: "top" as const, display: {icon: "arrow-up-base-bottom"}},
		{v: "bottom" as const, display: {icon: "arrow-down-base-top"}},
	])}
	{@render optionButtons(aggEndOrientation, "", true, [
		{v: "left" as const, display: {icon: "arrow-right-base-right"}},
		{v: "right" as const, display: {icon: "arrow-left-base-left"}},
		{v: "bottom" as const, display: {icon: "arrow-up-base-top"}},
		{v: "top" as const, display: {icon: "arrow-down-base-bottom"}},
	])}
	<div class="spacer"></div>
	{#if usedBuildings.length > 0}
		<div class="option-group">
			{#each usedBuildings as building}
				{#if building.icon}
					<div class="used-building" data-tooltip={building.displayName} data-tooltip-position="bottom">
						<SfIconView icon={building.icon} size={24} quality="min" />
						<span class="building-count">{floatToString(building.count, 1)}</span>
					</div>
				{/if}
			{/each}
		</div>
	{/if}
	{#if powerConsumed !== 0 || powerProduced !== 0}
		<div class="option-group">
			{#if powerProduced !== 0}
				<PresetSvg name="power" size={18} color="currentColor" />
				<span class="power-value">+{formatPower(powerProduced)}</span>
			{/if}
			{#if powerConsumed !== 0}
				<PresetSvg name="power" size={18} color="currentColor" />
				<span class="power-value">{powerProduced === 0 ? "" : "-"}{formatPower(powerConsumed)}</span>
			{/if}
			{#if powerConsumed !== 0 && powerProduced !== 0}
				<span class="power-value">
					= {formatPower(powerProduced - powerConsumed)}
				</span>
			{/if}
		</div>
	{/if}
</div>

<style lang="scss">
	.properties-toolbar {
		height: 30px;
		background-color: var(--properties-toolbar-background-color);
		border-bottom: 1px solid var(--properties-toolbar-border-color);
		display: flex;
		align-items: center;
		overflow-x: auto;
	}

	.option-group {
		display: flex;
		align-items: center;
		gap: 4px;
		height: 100%;
		border-right: 1px solid var(--toolbar-border-color);
		padding: 0 8px;
		white-space: nowrap;
		font-size: 14px;

		.title {
			margin-right: 4px;
		}

		input {
			width: 60px;
		}

		:where(.toggle-button, .click-button) {
			display: flex;
			align-items: center;
			justify-content: center;
			border-radius: var(--rounded-border-radius);
			height: 24px;
			min-width: 24px;

			&:hover {
				background: var(--toggle-button-hover-background-color);
			}
			
			&:active {
				background: var(--toggle-button-active-background-color);
			}

			&:disabled {
				color: var(--toggle-button-disabled-text-color);
				cursor: default;
			}
		}
		
		.toggle-button {
			&.selected {
				color: var(--toggle-button-selected-text-color);
				background: var(--toggle-button-selected-background-color);
			}

			.button-text {
				padding: 0 4px;
			}
		}

		.color-button {
			.circle {
				width: 16px;
				height: 16px;
				border-radius: 50%;
				border: 2px solid var(--color-button-selected-border-color);
				background: var(--custom-color);
			}
		}

		.used-building {
			display: flex;
			align-items: center;
			gap: 4px;

			& + .used-building {
				margin-left: 4px;
			}
		}
	}

	.spacer {
		flex-grow: 1;

		& + .option-group {
			border-left: 1px solid var(--toolbar-border-color);
		}
	}
</style>
