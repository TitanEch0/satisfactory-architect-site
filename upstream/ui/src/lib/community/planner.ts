// example.com: production chain planner – from "X per minute of item Y" to the machines, raw resources and by-products,
// and a new editor page with all nodes connected.
import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
import type { SFRecipe } from "$lib/satisfactoryDatabaseTypes";
import type { AppState } from "$lib/datamodel/AppState.svelte";
import { GraphPage } from "$lib/datamodel/GraphPage.svelte";
import { GraphEdge, type GraphEdgeProperties } from "$lib/datamodel/GraphEdge.svelte";
import type { GraphNode } from "$lib/datamodel/GraphNode.svelte";
import { isAlternate } from "./altRecipes";

/** items that come out of the ground (ores, water, oil, gases …): always raw inputs */
const RAW_ITEMS = new Set(Object.values(db.extractionBuildings).flatMap((e) => e.outputs));
const AVOID_CATEGORIES = new Set(["Categories/Packaging", "Categories/Unpackaging"]);

export function isRaw(item: string): boolean {
	return RAW_ITEMS.has(item) || recipeCandidates(item).length === 0;
}

const candidatesCache = new Map<string, SFRecipe[]>();

/** recipes that make the item, standard recipes first */
export function recipeCandidates(item: string): SFRecipe[] {
	let list = candidatesCache.get(item);
	if (!list) {
		list = Object.values(db.recipes)
			.filter((r) => r.outputs.some((o) => o.itemClass === item))
			.sort((a, b) => Number(isAlternate(a.className)) - Number(isAlternate(b.className)) || a.recipeDisplayName.localeCompare(b.recipeDisplayName));
		candidatesCache.set(item, list);
	}
	return list;
}

/** standard recipe, or an unlocked alternate when preferred */
export function defaultRecipe(item: string, unlockedAlts: Set<string>, preferAlts: boolean): SFRecipe | null {
	const list = recipeCandidates(item);
	if (list.length === 0) return null;
	if (preferAlts) {
		const alt = list.find((r) => unlockedAlts.has(r.className));
		if (alt) return alt;
	}
	const name = db.parts[item]?.displayName;
	return (
		list.find((r) => !isAlternate(r.className) && r.recipeDisplayName === name && r.outputs[0].itemClass === item) ??
		list.find((r) => !isAlternate(r.className) && !AVOID_CATEGORIES.has(r.category) && r.outputs[0].itemClass === item) ??
		list.find((r) => !isAlternate(r.className) && !AVOID_CATEGORIES.has(r.category)) ??
		list[0]
	);
}

export interface PlanStep {
	item: string;
	recipe: SFRecipe;
	/** number of machines (may be fractional = underclocked) */
	machines: number;
	depth: number;
}

export interface Plan {
	target: string;
	rate: number;
	steps: PlanStep[];
	/** raw inputs per minute */
	raw: Map<string, number>;
	/** surplus outputs per minute (not used further) */
	byproducts: Map<string, number>;
	/** items whose recipe would need themselves again (treated as input) */
	cycles: string[];
	depth: Map<string, number>;
	/** average power in MW */
	power: number;
}

/**
 * Plans the chain for `rate`/min of `target`. `choice` overrides the recipe per item (recipe class or "raw" = buy as input).
 */
export function planChain(target: string, rate: number, choice: Record<string, string>, unlockedAlts: Set<string>, preferAlts: boolean): Plan {
	const recipeOf = (item: string): SFRecipe | null => {
		if (RAW_ITEMS.has(item) && item !== target) return null;
		const c = choice[item];
		if (c === "raw") return null;
		if (c && db.recipes[c]?.outputs.some((o) => o.itemClass === item)) return db.recipes[c];
		return defaultRecipe(item, unlockedAlts, preferAlts);
	};

	// depth-first post order over the chosen recipes = producers before consumers; reversed = consumers first
	const post: string[] = [];
	const state = new Map<string, "visiting" | "done">();
	const cycles = new Set<string>();
	const visit = (item: string) => {
		state.set(item, "visiting");
		const r = recipeOf(item);
		if (r) {
			for (const input of r.inputs) {
				const s = state.get(input.itemClass);
				if (s === "visiting") cycles.add(input.itemClass);
				else if (!s) visit(input.itemClass);
			}
		}
		state.set(item, "done");
		post.push(item);
	};
	visit(target);
	const order = post.reverse();

	const demand = new Map<string, number>([[target, rate]]);
	const depth = new Map<string, number>([[target, 0]]);
	const steps: PlanStep[] = [];
	const raw = new Map<string, number>();
	const byproducts = new Map<string, number>();
	let power = 0;
	for (const item of order) {
		const need = demand.get(item) ?? 0;
		if (need <= 1e-9) continue;
		const r = cycles.has(item) ? null : recipeOf(item);
		if (!r) {
			raw.set(item, (raw.get(item) ?? 0) + need);
			continue;
		}
		const out = r.outputs.find((o) => o.itemClass === item)!.amountPerMinute;
		const machines = need / out;
		const d = depth.get(item) ?? 0;
		steps.push({ item, recipe: r, machines, depth: d });
		const b = db.buildings[r.producedIn];
		power += r.customPowerConsumption ? r.customPowerConsumption.average * machines : (b?.powerConsumption ?? 0) * machines;
		for (const input of r.inputs) {
			demand.set(input.itemClass, (demand.get(input.itemClass) ?? 0) + input.amountPerMinute * machines);
			depth.set(input.itemClass, Math.max(depth.get(input.itemClass) ?? 0, d + 1));
		}
		for (const o of r.outputs) {
			if (o.itemClass !== item) byproducts.set(o.itemClass, (byproducts.get(o.itemClass) ?? 0) + o.amountPerMinute * machines);
		}
	}
	return { target, rate, steps, raw, byproducts, cycles: [...cycles], depth, power };
}

/* ------------------------------------------------------------------ editor page */

const COL_WIDTH = 320;
const ROW_HEIGHT = 260;
const round = (n: number) => Math.round(n * 10000) / 10000;

function joint(page: GraphPage, node: GraphNode, item: string, type: "input" | "output"): GraphNode | undefined {
	for (const id of node.children) {
		const j = page.nodes.get(id);
		const p = j?.properties as { type?: string; resourceClassName?: string; jointType?: string } | undefined;
		if (p?.type === "resource-joint" && p.resourceClassName === item && p.jointType === type) return j;
	}
	return undefined;
}

/** connects the output joint for `item` of `from` with the matching input joint of `to` */
export function connect(page: GraphPage, from: GraphNode | undefined, to: GraphNode | undefined, item: string) {
	if (!from || !to) return;
	const start = joint(page, from, item, "output");
	const end = joint(page, to, item, "input");
	if (!start || !end) return;
	const properties: GraphEdgeProperties = { displayType: "curved", isDrainLine: false, startOrientation: null, endOrientation: null };
	page.addEdgeBetweenNodes(new GraphEdge(page.context, page.idGen.nextId(), "item-flow", "", "", properties), start, end);
}

export function setRate(node: GraphNode, value: number) {
	const p = node.properties as { multiplier?: number; autoMultiplier?: boolean };
	p.multiplier = round(value);
	p.autoMultiplier = false;
}

/**
 * Creates a page with the plan: raw inputs on the left, the target on the right, columns by depth.
 * The page is filled before it is added, so a shared session receives it complete.
 */
export function createPlanPage(app: AppState, plan: Plan, name: string): GraphPage {
	const page = GraphPage.newDefault(app, name);
	page.icon = db.parts[plan.target]?.icon ?? page.icon;
	const maxDepth = Math.max(0, ...plan.steps.map((s) => s.depth), ...[...plan.raw.keys()].map((i) => plan.depth.get(i) ?? 0));
	const colX = (depth: number) => (maxDepth - depth) * COL_WIDTH;
	const rows = new Map<number, number>();
	const place = (col: number) => {
		const row = rows.get(col) ?? 0;
		rows.set(col, row + 1);
		return { x: col, y: row * ROW_HEIGHT };
	};

	const producers = new Map<string, GraphNode>();
	// raw inputs: one column left of their first consumer
	for (const [item, perMin] of plan.raw) {
		const d = plan.depth.get(item) ?? maxDepth;
		const pos = place(colX(d));
		const n = page.makeNewNode({ type: "factory-input", partClassName: item }, pos);
		setRate(n, perMin);
		producers.set(item, n);
	}
	for (const step of plan.steps) {
		const pos = place(colX(step.depth));
		const n = page.makeNewNode({ type: "recipe", recipeClassName: step.recipe.className }, pos);
		setRate(n, step.machines);
		producers.set(step.item, n);
	}
	// target and by-products as factory outputs, right of the last column
	const outCol = colX(-1);
	const targetOut = page.makeNewNode({ type: "factory-output", partClassName: plan.target }, place(outCol));
	setRate(targetOut, plan.rate);
	const byNodes = new Map<string, GraphNode>();
	for (const [item, perMin] of plan.byproducts) {
		const n = page.makeNewNode({ type: "factory-output", partClassName: item }, place(outCol));
		setRate(n, perMin);
		byNodes.set(item, n);
	}

	// connections: every input of a step from the producer of that item
	for (const step of plan.steps) {
		const consumer = producers.get(step.item);
		for (const input of step.recipe.inputs) connect(page, producers.get(input.itemClass), consumer, input.itemClass);
		for (const o of step.recipe.outputs) {
			if (o.itemClass !== step.item && byNodes.has(o.itemClass)) connect(page, consumer, byNodes.get(o.itemClass), o.itemClass);
		}
	}
	connect(page, producers.get(plan.target), targetOut, plan.target);

	fitView(page);
	addFilledPage(app, page);
	return page;
}

/** view of a page so that all its nodes are visible */
export function fitView(page: GraphPage) {
	const xs = [...page.nodes.values()].map((n) => n.position.x);
	const ys = [...page.nodes.values()].map((n) => n.position.y);
	if (xs.length === 0) return;
	const minX = Math.min(...xs) - 150, maxX = Math.max(...xs) + 250, minY = Math.min(...ys) - 150, maxY = Math.max(...ys) + 250;
	const w = typeof window !== "undefined" ? window.innerWidth : 1600;
	const h = typeof window !== "undefined" ? window.innerHeight - 120 : 900;
	const scale = Math.max(0.2, Math.min(1.2, w / (maxX - minX), h / (maxY - minY)));
	page.view.scale = scale;
	page.view.offset.x = -minX * scale + (w - (maxX - minX) * scale) / 2;
	page.view.offset.y = -minY * scale + 40;
}

/**
 * Adds a filled page and shows it. An empty page that was open before is replaced by it (starting on a blank page with
 * a template or a plan should not leave the blank page behind).
 */
export function addFilledPage(app: AppState, page: GraphPage) {
	const previous = app.currentPage;
	app.addPage(page);
	app.setCurrentPage(page);
	if (previous && previous.id !== page.id && previous.nodes.size === 0 && app.pages.some((p) => p.id === previous.id)) {
		app.removePage(previous.id);
	}
}
