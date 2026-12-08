// example.com: power of an editor page – consumption and production of its machines, power imported from pages used as
// factories (their named "Strom-Ausgang" nodes) and the power this page exports through its own power outputs.
import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
import type { GraphPage } from "$lib/datamodel/GraphPage.svelte";
import type { GraphNode, PowerSourceRef } from "$lib/datamodel/GraphNode.svelte";
import { buildingName } from "./gameNames";
import { formatPower } from "$lib/utilties";
import { t } from "./i18n.svelte";
import { consumptionFactor, machineCount } from "./clock";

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
	/** what is left for other pages: power of the linked generators minus what this page needs of it itself */
	mw: number;
	/** power of the linked generators */
	gross: number;
	/** part of `gross` this page uses itself */
	own: number;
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
	/** power every source has left after this page's needs – generators by node id, imports by "factory node id|output id" */
	free: Map<string, number>;
	/** power every source offers this page (same keys as `free`) */
	supply: Map<string, number>;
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
	/** power of the used factories' outputs, by "factory node id|output id" (sources buildings can connect to) */
	const importPower = new Map<string, number>();
	for (const node of page.nodes.values()) {
		const p = node.properties;
		if (p.type !== "production") continue;
		const d = p.details;
		const m = Number(p.multiplier) || 0;
		if (d.type === "factory-reference") {
			const ref = page.context.appState.pages.find((x) => x.id === d.factoryId);
			if (!ref || visited.has(ref.id)) continue;
			for (const e of pagePower(ref, visited).exports) {
				if (e.gross <= 0) continue;
				const mw = e.mw * m;
				importPower.set(`${node.id}|${e.nodeId}`, Math.max(0, mw));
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
			mw = -(r?.customPowerConsumption ? r.customPowerConsumption.average : (b?.powerConsumption ?? 0)) * m * consumptionFactor(p);
		} else if (d.type === "extraction") {
			cls = d.buildingClassName;
			mw = -(db.buildings[cls]?.powerConsumption ?? 0) * m * consumptionFactor(p);
		} else if (d.type === "power-production") {
			cls = d.powerBuildingClassName;
			const b = db.buildings[cls];
			mw = ((b?.powerProduction ?? 0) - (b?.powerConsumption ?? 0)) * m;
		}
		if (!cls || mw === 0) continue;
		const b = db.buildings[cls];
		const row = rows.get(cls) ?? { c: cls, name: b ? buildingName(b.className, b.displayName) : cls, icon: b?.icon ?? "", count: 0, mw: 0 };
		row.count += machineCount(p);
		row.mw += mw;
		rows.set(cls, row);
		if (mw < 0) use -= mw;
		else prod += mw;
	}
	const surplus = prod - use;
	const { exports, free, supply } = allocatePower(page, importPower);
	return {
		rows: [...rows.values()].sort((a, b) => a.mw - b.mw),
		imports,
		use,
		prod,
		surplus,
		exports,
		exported: exports.reduce((sum, e) => sum + Math.max(0, e.mw), 0),
		free,
		supply,
	};
}

/**
 * Splits the power this page needs over its sources. Buildings connected to a source use that source; buildings without
 * a connection use the power that is left: first generators without a power output, then imported power, then the
 * generators of the power outputs (each in proportion to what it has left). A power output exports what its
 * generators have left after that.
 */
function allocatePower(page: GraphPage, importPower: Map<string, number>): { exports: PowerExport[]; free: Map<string, number>; supply: Map<string, number> } {
	const outputs = powerOutputs(page);
	const outputOfGen = new Map<string, string>();
	for (const o of outputs) for (const g of linkedGenerators(page, o)) outputOfGen.set(g.id, o.id);
	// what every source has left – generators by node id, imports by "factory node id|output id"
	const left = new Map<string, number>();
	const gross = new Map<string, number>();
	for (const n of page.nodes.values()) {
		if (!isGenerator(n)) continue;
		gross.set(n.id, generatorPower(n));
		left.set(n.id, generatorPower(n));
	}
	for (const [k, mw] of importPower) left.set(k, mw);
	const supply = new Map(left);
	let unassigned = 0;
	for (const n of page.nodes.values()) {
		if (n.properties.type !== "production") continue;
		const mw = consumerPower(n);
		if (mw <= 0) continue;
		const src = n.properties.powerSource;
		const key = !src ? "" : gross.has(src.node) ? src.node : `${src.node}|${src.output ?? ""}`;
		if (key && left.has(key)) left.set(key, left.get(key)! - mw);
		else unassigned += mw;
	}
	const tiers = [
		[...gross.keys()].filter((id) => !outputOfGen.has(id)),
		[...importPower.keys()],
		[...gross.keys()].filter((id) => outputOfGen.has(id)),
	];
	for (const tier of tiers) {
		if (unassigned <= 1e-9) break;
		const available = tier.reduce((sum, k) => sum + Math.max(0, left.get(k) ?? 0), 0);
		if (available <= 0) continue;
		const take = Math.min(unassigned, available);
		for (const k of tier) {
			const l = left.get(k) ?? 0;
			if (l > 0) left.set(k, l - (take * l) / available);
		}
		unassigned -= take;
	}
	const exports = outputs.map((n) => {
		const gens = linkedGenerators(page, n);
		const g = gens.reduce((sum, x) => sum + (gross.get(x.id) ?? 0), 0);
		const mw = gens.reduce((sum, x) => sum + (left.get(x.id) ?? 0), 0);
		return {
			nodeId: n.id,
			name: (n.properties as { name?: string }).name?.trim() || "",
			mw,
			gross: g,
			own: g - mw,
			sources: gens.length,
		};
	});
	return { exports, free: left, supply };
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
 * Positions (relative to the node) of power connectors of a production node: on the right edge below its item output
 * joints (power sources), or on the left edge below its item input joints (power input of a building); centred when
 * there are no such joints.
 */
export function powerConnectorSlots(
	page: GraphPage,
	node: GraphNode,
	count: number,
	_jointRadius = 16,
	side: "input" | "output" = "output",
): { x: number; y: number }[] {
	if (count <= 0) return [];
	const ys: number[] = [];
	for (const id of node.children) {
		const j = page.nodes.get(id);
		const p = j?.properties as { type?: string; jointType?: string } | undefined;
		if (p?.type === "resource-joint" && p.jointType === side) ys.push(j!.position.y);
	}
	// same grid as the item joints (gridSize apart), continuing their column
	const step = 50;
	const start = ys.length > 0 ? Math.max(...ys) + step : -((count - 1) * step) / 2;
	const x = side === "output" ? node.size.x / 2 : -node.size.x / 2;
	return Array.from({ length: count }, (_, i) => ({ x, y: start + i * step }));
}

// ---------------------------------------------------------------------------------------------------------------------
// power input of buildings: each consuming building can take its power from a generator or from a power output of a
// page used as a factory (drag a line between the connectors)
// ---------------------------------------------------------------------------------------------------------------------

/** MW a single building of this node draws (recipe or extraction), 0 for nodes without power consumption */
function unitConsumption(node: GraphNode): number {
	const p = node.properties;
	if (p.type !== "production") return 0;
	const d = p.details;
	if (d.type === "recipe") {
		const r = db.recipes[d.recipeClassName];
		const b = r?.producedIn ? db.buildings[r.producedIn] : undefined;
		return r?.customPowerConsumption ? r.customPowerConsumption.average : (b?.powerConsumption ?? 0);
	}
	if (d.type === "extraction") return db.buildings[d.buildingClassName]?.powerConsumption ?? 0;
	return 0;
}

/** buildings that need power get a power input */
export function isConsumer(node: GraphNode | undefined): boolean {
	return !!node && unitConsumption(node) > 0;
}

/** MW the buildings of a node draw (× count) */
export function consumerPower(node: GraphNode): number {
	const p = node.properties;
	return p.type === "production" ? unitConsumption(node) * (Number(p.multiplier) || 0) * consumptionFactor(p) : 0;
}

export interface FactoryPowerExport {
	/** id of the power output node in the used page */
	nodeId: string;
	name: string;
	mw: number;
}

/** power outputs (with power) of the page a factory-reference node uses, × number of copies */
export function factoryPowerExports(page: GraphPage, node: GraphNode): FactoryPowerExport[] {
	const p = node.properties;
	if (p.type !== "production" || p.details.type !== "factory-reference") return [];
	const factoryId = p.details.factoryId;
	const ref = page.context.appState.pages.find((x) => x.id === factoryId);
	if (!ref || ref.id === page.id) return [];
	const copies = Number(p.multiplier) || 0;
	return pagePower(ref, new Set([page.id])).exports
		.filter((e) => e.gross > 0)
		.map((e) => ({ nodeId: e.nodeId, name: e.name, mw: e.mw * copies }));
}

export interface PowerSourceInfo {
	ref: PowerSourceRef;
	node: GraphNode;
	/** absolute position of the source's power connector */
	x: number;
	y: number;
	name: string;
	mw: number;
}

/** every power source of a page with the position of its connector */
export function powerSources(page: GraphPage, jointRadius = 16): PowerSourceInfo[] {
	const out: PowerSourceInfo[] = [];
	for (const n of page.nodes.values()) {
		if (isGenerator(n)) {
			const slot = powerConnectorSlots(page, n, 1, jointRadius)[0];
			const o = outputOfGenerator(page, n.id);
			const p = n.properties as { details: { powerBuildingClassName: string } };
			const c = p.details.powerBuildingClassName;
			out.push({
				ref: { node: n.id },
				node: n,
				x: n.position.x + slot.x,
				y: n.position.y + slot.y,
				name: (o?.properties as { name?: string } | undefined)?.name?.trim() || buildingName(c, db.buildings[c]?.displayName ?? c),
				mw: generatorPower(n),
			});
			continue;
		}
		const exps = factoryPowerExports(page, n);
		const slots = powerConnectorSlots(page, n, exps.length, jointRadius);
		exps.forEach((e, i) => out.push({
			ref: { node: n.id, output: e.nodeId },
			node: n,
			x: n.position.x + slots[i].x,
			y: n.position.y + slots[i].y,
			name: e.name,
			mw: e.mw,
		}));
	}
	return out;
}

export function samePowerSource(a: PowerSourceRef | null | undefined, b: PowerSourceRef | null | undefined): boolean {
	return !!a && !!b && a.node === b.node && (a.output ?? "") === (b.output ?? "");
}

/** the source a building is connected to, if it still exists */
export function sourceOfConsumer(page: GraphPage, node: GraphNode, jointRadius = 16): PowerSourceInfo | undefined {
	const p = node.properties;
	if (p.type !== "production" || !p.powerSource) return undefined;
	const ref = p.powerSource;
	const n = page.nodes.get(ref.node);
	if (!n) return undefined;
	return powerSources(page, jointRadius).find((s) => samePowerSource(s.ref, ref));
}

/** buildings connected to a source */
export function consumersOf(page: GraphPage, ref: PowerSourceRef): GraphNode[] {
	return [...page.nodes.values()].filter((n) => n.properties.type === "production" && samePowerSource(n.properties.powerSource, ref) && isConsumer(n));
}

/** MW the buildings connected to a source draw */
export function sourceLoad(page: GraphPage, ref: PowerSourceRef): number {
	return consumersOf(page, ref).reduce((sum, n) => sum + consumerPower(n), 0);
}

/** connects buildings to a source (null disconnects them) */
export function connectConsumers(page: GraphPage, ref: PowerSourceRef | null, ids: string[]): void {
	for (const id of ids) {
		const n = page.nodes.get(id);
		if (!n || n.properties.type !== "production" || !isConsumer(n)) continue;
		n.properties.powerSource = ref ? { node: ref.node, ...(ref.output ? { output: ref.output } : {}) } : null;
	}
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

// ---------------------------------------------------------------------------------------------------------------------
// a power output is one pool: the power plant exists once, every page that uses its page as a factory takes from it
// ---------------------------------------------------------------------------------------------------------------------

export interface ExportUse {
	pageId: string;
	page: string;
	mw: number;
}

export interface ExportPool {
	/** power of the linked generators */
	gross: number;
	/** what the power plant page needs itself */
	own: number;
	/** what is offered to other pages (× the most copies a page uses) */
	pool: number;
	/** what the pages using the factory take from it */
	uses: ExportUse[];
	/** what is still available */
	free: number;
}

/** the power output `outputId` of `source` and what the pages using `source` as a factory take from it */
export function exportPool(source: GraphPage, outputId: string): ExportPool | undefined {
	const e = pagePower(source).exports.find((x) => x.nodeId === outputId);
	if (!e) return undefined;
	const uses: ExportUse[] = [];
	let copies = 1;
	let first = true;
	for (const q of source.context.appState.pages) {
		if (q.id === source.id) continue;
		let info: PagePowerInfo | null = null;
		let used = 0;
		for (const n of q.nodes.values()) {
			const p = n.properties;
			if (p.type !== "production" || p.details.type !== "factory-reference" || p.details.factoryId !== source.id) continue;
			const m = Number(p.multiplier) || 0;
			copies = first ? m : Math.max(copies, m);
			first = false;
			info ??= pagePower(q);
			const key = `${n.id}|${outputId}`;
			used += (info.supply.get(key) ?? 0) - (info.free.get(key) ?? 0);
		}
		if (used > 1e-9) uses.push({ pageId: q.id, page: q.name, mw: used });
	}
	const pool = e.mw * copies;
	return { gross: e.gross * copies, own: e.own * copies, pool, uses, free: pool - uses.reduce((sum, u) => sum + u.mw, 0) };
}

/** what a generator has left: its share of what is left of its power output (or of what its page left it) */
export function generatorFree(page: GraphPage, generator: GraphNode): number {
	const left = pagePower(page).free.get(generator.id) ?? generatorPower(generator);
	const out = outputOfGenerator(page, generator.id);
	if (!out) return left;
	const pool = exportPool(page, out.id);
	if (!pool || pool.pool <= 0) return left;
	return (left * pool.free) / pool.pool;
}

/** signed power ("−30 MW" when more is used than there is) */
export function signedPower(mw: number): string {
	return mw < -1e-6 ? `−${formatPower(-mw)}` : formatPower(Math.max(0, mw));
}

/** "525 MW erzeugt / − 5 MW Kohle / − 195 MW Öl …" for tooltips; the current page is marked */
export function poolBreakdown(pool: ExportPool, source: GraphPage, currentPageId: string): string {
	const here = (id: string, name: string) => (id === currentPageId ? `${name} ${t("(diese Seite)")}` : name);
	const lines = [t("{gross} erzeugt", { gross: formatPower(pool.gross) })];
	if (pool.own > 1e-6) lines.push(`− ${formatPower(pool.own)} ${here(source.id, source.name)}`);
	for (const u of pool.uses) lines.push(`− ${formatPower(u.mw)} ${here(u.pageId, u.page)}`);
	lines.push(`= ${t("{free} frei", { free: signedPower(pool.free) })}`);
	return lines.join("\n");
}
