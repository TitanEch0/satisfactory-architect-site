// example.com: power of an editor page – consumption and production of its machines, power imported from pages used as
// factories (their named "Strom-Ausgang" nodes) and the power this page exports through its own power outputs.
import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
import type { GraphPage } from "$lib/datamodel/GraphPage.svelte";
import type { GraphNode } from "$lib/datamodel/GraphNode.svelte";
import { buildingName } from "./gameNames";

/** game icon for power (lightning stencil), tinted yellow where it is shown (class "power-icon") */
export const POWER_ICON = "IconDesc_PowerStencil";

export interface PowerRow {
	c: string;
	name: string;
	icon: string;
	count: number;
	/** positive = production, negative = consumption */
	mw: number;
}

export interface PowerImport {
	/** name of the power output in the used page */
	name: string;
	page: string;
	mw: number;
}

export interface PowerExport {
	nodeId: string;
	name: string;
	mw: number;
	/** number of linked generator nodes */
	sources: number;
}

export interface PagePowerInfo {
	rows: PowerRow[];
	imports: PowerImport[];
	/** power of the machines (+ imports) */
	use: number;
	prod: number;
	/** surplus before exports */
	surplus: number;
	exports: PowerExport[];
	exported: number;
}

export function powerOutputs(page: GraphPage): GraphNode[] {
	return [...page.nodes.values()].filter((n) => n.properties.type === "power-output");
}

/** `seen` guards against pages that use each other as factories */
export function pagePower(page: GraphPage, seen: Set<string> = new Set()): PagePowerInfo {
	const rows = new Map<string, PowerRow>();
	const imports: PowerImport[] = [];
	let use = 0;
	let prod = 0;
	const visited = new Set(seen).add(page.id);
	for (const node of page.nodes.values()) {
		const p = node.properties;
		if (p.type !== "production") continue;
		const d = p.details;
		const m = Number(p.multiplier) || 0;
		if (d.type === "factory-reference") {
			const ref = page.context.appState.pages.find((x) => x.id === d.factoryId);
			if (!ref || visited.has(ref.id)) continue;
			for (const e of pagePower(ref, visited).exports) {
				const mw = e.mw * m;
				if (mw <= 0) continue;
				imports.push({ name: e.name, page: ref.name, mw });
				prod += mw;
			}
			continue;
		}
		let cls: string | undefined;
		let mw = 0;
		if (d.type === "recipe") {
			const r = db.recipes[d.recipeClassName];
			cls = r?.producedIn;
			const b = cls ? db.buildings[cls] : undefined;
			mw = -(r?.customPowerConsumption ? r.customPowerConsumption.average : (b?.powerConsumption ?? 0)) * m;
		} else if (d.type === "extraction") {
			cls = d.buildingClassName;
			mw = -(db.buildings[cls]?.powerConsumption ?? 0) * m;
		} else if (d.type === "power-production") {
			cls = d.powerBuildingClassName;
			const b = db.buildings[cls];
			mw = ((b?.powerProduction ?? 0) - (b?.powerConsumption ?? 0)) * m;
		}
		if (!cls || mw === 0) continue;
		const b = db.buildings[cls];
		const row = rows.get(cls) ?? { c: cls, name: b ? buildingName(b.className, b.displayName) : cls, icon: b?.icon ?? "", count: 0, mw: 0 };
		row.count += m;
		row.mw += mw;
		rows.set(cls, row);
		if (mw < 0) use -= mw;
		else prod += mw;
	}
	const surplus = prod - use;
	// every power output carries the power of the generators linked to it (separate grids are possible)
	const exports = powerOutputs(page).map((n) => {
		const props = n.properties as { name?: string; sources?: string[] };
		const sources = linkedGenerators(page, n);
		return {
			nodeId: n.id,
			name: props.name?.trim() || "",
			mw: sources.reduce((sum, g) => sum + generatorPower(g), 0),
			sources: sources.length,
		};
	});
	return {
		rows: [...rows.values()].sort((a, b) => a.mw - b.mw),
		imports,
		use,
		prod,
		surplus,
		exports,
		exported: exports.reduce((sum, e) => sum + e.mw, 0),
	};
}

/** net MW of a power-production node (production minus its own consumption, × count) */
export function generatorPower(node: GraphNode): number {
	const p = node.properties;
	if (p.type !== "production" || p.details.type !== "power-production") return 0;
	const b = db.buildings[p.details.powerBuildingClassName];
	return ((b?.powerProduction ?? 0) - (b?.powerConsumption ?? 0)) * (Number(p.multiplier) || 0);
}

export function isGenerator(node: GraphNode | undefined): boolean {
	return !!node && node.properties.type === "production" && node.properties.details.type === "power-production";
}

/** generator nodes a power output takes its power from (ids of removed nodes are skipped) */
export function linkedGenerators(page: GraphPage, output: GraphNode): GraphNode[] {
	const ids = (output.properties as { sources?: string[] }).sources ?? [];
	return ids.map((id) => page.nodes.get(id)).filter((n): n is GraphNode => isGenerator(n));
}

/** the power output a generator feeds, if any */
export function outputOfGenerator(page: GraphPage, generatorId: string): GraphNode | undefined {
	return powerOutputs(page).find((o) => ((o.properties as { sources?: string[] }).sources ?? []).includes(generatorId));
}

/** links generators to a power output (a generator feeds only one output: it is removed from the others) */
export function linkGenerators(page: GraphPage, output: GraphNode | null, generatorIds: string[]): void {
	for (const o of powerOutputs(page)) {
		const props = o.properties as { sources?: string[] };
		const keep = (props.sources ?? []).filter((id) => !generatorIds.includes(id));
		const next = o === output ? [...keep, ...generatorIds] : keep;
		if (next.length !== (props.sources ?? []).length || o === output) props.sources = next;
	}
}

/**
 * Positions (relative to the node) of power connectors on the right edge of a production node: below its item output
 * joints, or centred when it has none.
 */
export function powerConnectorSlots(page: GraphPage, node: GraphNode, count: number, jointRadius = 16): { x: number; y: number }[] {
	if (count <= 0) return [];
	const outY: number[] = [];
	for (const id of node.children) {
		const j = page.nodes.get(id);
		const p = j?.properties as { type?: string; jointType?: string } | undefined;
		if (p?.type === "resource-joint" && p.jointType === "output") outY.push(j!.position.y);
	}
	const step = 2 * jointRadius + 36;   // room for the MW and name labels below each connector
	const start = outY.length > 0 ? Math.max(...outY) + step : -((count - 1) * step) / 2;
	return Array.from({ length: count }, (_, i) => ({ x: node.size.x / 2, y: start + i * step }));
}

/** creates a power output right of the given generators and links them */
export function createOutputFor(page: GraphPage, generators: GraphNode[], name: string): GraphNode {
	const xs = generators.map((g) => g.position.x + g.size.x / 2);
	const ys = generators.map((g) => g.position.y);
	const pos = generators.length > 0
		? { x: Math.max(...xs) + 200, y: ys.reduce((a, b) => a + b, 0) / ys.length }
		: { x: (-page.view.offset.x + 200) / page.view.scale, y: (-page.view.offset.y + 150) / page.view.scale };
	const node = page.makeNewNode({ type: "power-output", name, sources: [] }, pos);
	linkGenerators(page, node, generators.map((g) => g.id));
	return node;
}
