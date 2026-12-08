// Derived data for saved/shared factories, computed in the browser from the editor save (the server has no game data):
//  - products: the end products of a factory (factory outputs + recipe outputs that go nowhere)
//  - thumbnail: a 1200×630 JPEG drawn from the first page (used on cards, the detail page and link previews)
//  - stats: power use/production and the raw resources (mined or fed in), like the editor's own summary
//  - drawPage: the same drawing for the read-only viewer (/ansehen/<id>)
import { satisfactoryDatabase } from "$lib/satisfactoryDatabase";
import { clockPercent, consumptionFactor, machineCount } from "./clock";
import { siteHost } from "./site";
import { resourceJointNodeRadius, splitterMergerNodeRadius, productionNodeIconSize } from "$lib/datamodel/constants";
import type { FactoryStats, ProductRef } from "./api";
import { buildingName, partName, recipeName } from "./gameNames";
import { t } from "./i18n.svelte";

type Json = any;

export const THUMB_WIDTH = 1200;
export const THUMB_HEIGHT = 630;

function iconUrl(icon: string | undefined): string | null {
	if (!icon) return null;
	const data = satisfactoryDatabase.icons[icon];
	if (!data) return null;
	return `/img/FactoryGame/${data.name}_${data.resolutions[0]}.webp`;
}

function partRef(itemClass: string): ProductRef | null {
	const part = satisfactoryDatabase.parts[itemClass];
	if (!part) return null;
	const icon = iconUrl(part.icon);
	return { c: itemClass, n: part.displayName, i: icon ?? "" };
}

// ------------------------------------------------------------------ products

/** End products of all pages: explicit factory outputs first, then recipe outputs that are not connected onwards. */
export function extractProducts(appJson: Json, max = 20): ProductRef[] {
	const explicit = new Map<string, ProductRef>();
	const loose = new Map<string, ProductRef>();
	for (const page of appJson?.pages ?? []) {
		const nodes: Record<string, Json> = page.nodes ?? {};
		for (const node of Object.values(nodes)) {
			const p = node.properties;
			if (p?.type !== "production") continue;
			const d = p.details;
			if (d?.type === "factory-output") {
				const ref = partRef(d.partClassName);
				if (ref) explicit.set(ref.c, ref);
			} else if (d?.type === "recipe") {
				for (const joint of p.resourceJoints ?? []) {
					if (joint.type !== "output") continue;
					const jointNode = nodes[joint.id];
					const resource = jointNode?.properties?.resourceClassName;
					if (!resource || (jointNode.edges ?? []).length > 0) continue;
					const ref = partRef(resource);
					if (ref) loose.set(ref.c, ref);
				}
			}
		}
	}
	for (const key of explicit.keys()) loose.delete(key);
	return [...explicit.values(), ...loose.values()].slice(0, max);
}

// ------------------------------------------------------------------ resources and power

/**
 * Power (MW) and raw resources (items/min) of all pages, with the editor's rules: the multiplier is the number of
 * buildings; miners use base rate × purity; recipes with variable power count their maximum.
 * Resources = mined by extraction nodes + fed in by factory inputs + recipe inputs that are not connected.
 */
export function computeStats(appJson: Json): FactoryStats {
	let powerUse = 0;
	let powerProd = 0;
	const alts = new Set<string>();
	const rates = new Map<string, number>();
	const add = (itemClass: string, rate: number) => {
		if (rate > 0) rates.set(itemClass, (rates.get(itemClass) ?? 0) + rate);
	};
	for (const page of appJson?.pages ?? []) {
		const nodes: Record<string, Json> = page.nodes ?? {};
		for (const node of Object.values(nodes)) {
			const p = node.properties;
			if (p?.type !== "production") continue;
			const d = p.details;
			const m = Number(p.multiplier) || 0;
			if (d?.type === "recipe") {
				const recipe = satisfactoryDatabase.recipes[d.recipeClassName];
				if (!recipe) continue;
				if (recipe.className.startsWith("Recipe_Alternate_")) alts.add(recipe.className);
				const building = satisfactoryDatabase.buildings[recipe.producedIn];
				powerUse += (recipe.customPowerConsumption ? recipe.customPowerConsumption.max * m : (building?.powerConsumption ?? 0) * m) * consumptionFactor(p);
				for (const joint of p.resourceJoints ?? []) {
					if (joint.type !== "input") continue;
					const jointNode = nodes[joint.id];
					const item = jointNode?.properties?.resourceClassName;
					if (!item || (jointNode.edges ?? []).length > 0) continue;
					const input = recipe.inputs.find((i) => i.itemClass === item);
					if (input) add(item, input.amountPerMinute * m);
				}
			} else if (d?.type === "extraction") {
				const building = satisfactoryDatabase.buildings[d.buildingClassName];
				const extractor = satisfactoryDatabase.extractionBuildings[d.buildingClassName];
				powerUse += (building?.powerConsumption ?? 0) * m * consumptionFactor(p);
				if (extractor) add(d.partClassName, extractor.baseProductionRate * (extractor.supportsPurity ? (d.purityModifier ?? 1) : 1) * m);
			} else if (d?.type === "power-production") {
				const building = satisfactoryDatabase.buildings[d.powerBuildingClassName];
				powerProd += (building?.powerProduction ?? 0) * m;
				powerUse += (building?.powerConsumption ?? 0) * m;
			} else if (d?.type === "factory-input") {
				add(d.partClassName, m);
			}
		}
	}
	const resources = [...rates.entries()]
		.map(([c, r]) => ({ ...(partRef(c) ?? { c, n: c, i: "" }), r: Math.round(r * 100) / 100 }))
		.sort((a, b) => b.r - a.r)
		.slice(0, 40);
	return { v: 2, power_use: Math.round(powerUse * 10) / 10, power_prod: Math.round(powerProd * 10) / 10, resources, alts: [...alts].sort() };
}

/** One row of the building list: a machine type with its count and what it runs. */
export interface BuildingRow {
	c: string;
	name: string;
	icon: string | null;
	/** number of machines (fractions = one machine runs slower) */
	count: number;
	/** MW for all of them */
	power: number;
	uses: { name: string; count: number }[];
}

/** the editor's game data names the smelter "Foundry" (upstream data bug); the building list shows the right name */
/** Buildings by type over all pages, for the building list / print view. */
export function buildingList(appJson: Json): BuildingRow[] {
	const rows = new Map<string, BuildingRow>();
	const add = (buildingClass: string, use: string, m: number, power: number) => {
		const b = satisfactoryDatabase.buildings[buildingClass];
		if (!b || m <= 0) return;
		const row = rows.get(buildingClass) ?? { c: buildingClass, name: buildingName(b.className, b.displayName), icon: iconUrl(b.icon), count: 0, power: 0, uses: [] };
		row.count += m;
		row.power += power;
		const u = row.uses.find((x) => x.name === use);
		if (u) u.count += m;
		else row.uses.push({ name: use, count: m });
		rows.set(buildingClass, row);
	};
	for (const page of appJson?.pages ?? []) {
		for (const node of Object.values(page.nodes ?? {}) as Json[]) {
			const p = node.properties;
			if (p?.type !== "production") continue;
			const d = p.details;
			const m = Number(p.multiplier) || 0;
			// machines (with the clock speed) and their power
			const n = machineCount(p);
			const f = consumptionFactor(p);
			if (d?.type === "recipe") {
				const r = satisfactoryDatabase.recipes[d.recipeClassName];
				if (!r) continue;
				const b = satisfactoryDatabase.buildings[r.producedIn];
				add(r.producedIn, recipeName(r.className, r.recipeDisplayName), n, (r.customPowerConsumption ? r.customPowerConsumption.max * m : (b?.powerConsumption ?? 0) * m) * f);
			} else if (d?.type === "extraction") {
				const b = satisfactoryDatabase.buildings[d.buildingClassName];
				const partDef = satisfactoryDatabase.parts[d.partClassName];
				const part = partDef ? partName(partDef.className, partDef.displayName) : d.partClassName;
				const purity = d.purityModifier === 0.5 ? ` (${t("unrein")})` : d.purityModifier === 2 ? ` (${t("rein")})` : "";
				add(d.buildingClassName, part + purity, n, (b?.powerConsumption ?? 0) * m * f);
			} else if (d?.type === "power-production") {
				const b = satisfactoryDatabase.buildings[d.powerBuildingClassName];
				const fuelDef = satisfactoryDatabase.parts[d.fuelClassName];
				const fuel = fuelDef ? partName(fuelDef.className, fuelDef.displayName) : d.fuelClassName;
				add(d.powerBuildingClassName, fuel, n, -(b?.powerProduction ?? 0) * m + (b?.powerConsumption ?? 0) * m);
			}
		}
	}
	for (const row of rows.values()) {
		row.count = Math.round(row.count * 100) / 100;
		row.power = Math.round(row.power * 10) / 10;
		for (const u of row.uses) u.count = Math.round(u.count * 100) / 100;
		row.uses.sort((a, b) => b.count - a.count);
	}
	return [...rows.values()].sort((a, b) => b.count - a.count);
}

/** Short summary of a save for comparing two versions. */
export interface SaveSummary {
	pages: { id: string; name: string; nodes: number; buildings: number }[];
	buildings: number;
	products: ProductRef[];
	stats: FactoryStats;
}

export function summarize(appJson: Json): SaveSummary {
	const pages = (appJson?.pages ?? []).map((page: Json) => {
		let buildings = 0;
		const nodes = Object.values(page.nodes ?? {}) as Json[];
		for (const n of nodes) {
			const p = n.properties;
			if (p?.type === "production" && ["recipe", "extraction", "power-production"].includes(p.details?.type)) buildings += Math.max(0, machineCount(p));
		}
		return { id: String(page.id), name: String(page.name ?? ""), nodes: nodes.length, buildings: Math.ceil(buildings) };
	});
	return {
		pages,
		buildings: pages.reduce((a: number, p: { buildings: number }) => a + p.buildings, 0),
		products: extractProducts(appJson, 40),
		stats: computeStats(appJson),
	};
}

// ------------------------------------------------------------------ thumbnail

function productionIcon(details: Json): string | undefined {
	switch (details?.type) {
		case "recipe":
			return satisfactoryDatabase.buildings[satisfactoryDatabase.recipes[details.recipeClassName]?.producedIn]?.icon;
		case "factory-output":
		case "factory-input":
			return satisfactoryDatabase.parts[details.partClassName]?.icon;
		case "extraction":
			return satisfactoryDatabase.buildings[details.buildingClassName]?.icon;
		case "power-production":
			return satisfactoryDatabase.buildings[details.powerBuildingClassName]?.icon;
		default:
			return undefined;
	}
}

const imageCache = new Map<string, Promise<HTMLImageElement | null>>();
function loadImage(url: string): Promise<HTMLImageElement | null> {
	let p = imageCache.get(url);
	if (!p) {
		p = new Promise((resolve) => {
			const img = new Image();
			img.onload = () => resolve(img);
			img.onerror = () => resolve(null);
			img.src = url;
		});
		imageCache.set(url, p);
	}
	return p;
}

function roundRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
	ctx.beginPath();
	ctx.roundRect(x, y, w, h, Math.min(r, w / 2, h / 2));
}

/** Writes the start of a text note into its box (HTML/markdown stripped, clipped to the box). */
function drawNoteText(ctx: CanvasRenderingContext2D, content: string, x: number, y: number, w: number, h: number, scale: number) {
	const text = content.replace(/<[^>]*>/g, " ").replace(/&nbsp;/g, " ").replace(/[#*_`>]/g, "").replace(/\s+/g, " ").trim();
	if (!text) return;
	const size = Math.max(9, Math.min(22, 16 * scale));
	ctx.save();
	ctx.beginPath();
	ctx.rect(x + 4, y + 4, w - 8, h - 8);
	ctx.clip();
	ctx.fillStyle = "#b3b3b3";
	ctx.font = `400 ${size}px "Funnel Sans", sans-serif`;
	ctx.textBaseline = "top";
	const words = text.split(" ");
	let line = "";
	let ly = y + 8;
	for (const word of words) {
		const next = line ? line + " " + word : word;
		if (ctx.measureText(next).width > w - 16 && line) {
			ctx.fillText(line, x + 8, ly);
			line = word;
			ly += size * 1.3;
			if (ly > y + h) break;
		} else {
			line = next;
		}
	}
	if (ly <= y + h) ctx.fillText(line, x + 8, ly);
	ctx.restore();
}

/** Picks the page to show: the first page that has production nodes, else the first page. */
function pickPage(appJson: Json): Json | null {
	const pages: Json[] = appJson?.pages ?? [];
	return pages.find((p) => Object.values(p.nodes ?? {}).some((n: Json) => n.properties?.type === "production")) ?? pages[0] ?? null;
}

/** absolute positions: child nodes (item joints) are stored relative to their parent */
function absPositions(page: Json): (n: Json) => { x: number; y: number } {
	const byId: Record<string, Json> = page?.nodes ?? {};
	const absCache = new Map<string, { x: number; y: number }>();
	const abs = (n: Json, depth = 0): { x: number; y: number } => {
		const cached = absCache.get(n.id);
		if (cached) return cached;
		let pos = { x: n.position?.x ?? 0, y: n.position?.y ?? 0 };
		const parent = n.parentNode ? byId[n.parentNode] : null;
		if (parent && depth < 10) {
			const pp = abs(parent, depth + 1);
			pos = { x: pp.x + pos.x, y: pp.y + pos.y };
		}
		absCache.set(n.id, pos);
		return pos;
	};
	return abs;
}

function extent(n: Json): { w: number; h: number } {
	const t = n.properties?.type;
	if (t === "resource-joint") return { w: resourceJointNodeRadius * 2, h: resourceJointNodeRadius * 2 };
	if (t === "splitter" || t === "merger") return { w: splitterMergerNodeRadius * 2, h: splitterMergerNodeRadius * 2 };
	return { w: Math.max(n.size?.x || 0, 80), h: Math.max(n.size?.y || 0, 70) };
}

/** bounding box of a page in its own coordinates, null for an empty page */
export function pageBounds(page: Json): { minX: number; minY: number; maxX: number; maxY: number } | null {
	const nodes: Json[] = Object.values(page?.nodes ?? {});
	if (nodes.length === 0) return null;
	const abs = absPositions(page);
	let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
	for (const n of nodes) {
		const { w, h } = extent(n);
		minX = Math.min(minX, abs(n).x - w / 2);
		maxX = Math.max(maxX, abs(n).x + w / 2);
		minY = Math.min(minY, abs(n).y - h / 2);
		maxY = Math.max(maxY, abs(n).y + h / 2);
	}
	return { minX, minY, maxX, maxY };
}

/** short label under a machine: building count, e.g. "×2.5" */
function nodeLabel(p: Json): string {
	if (p?.type !== "production") return "";
	const m = Number(p.multiplier) || 0;
	const d = p.details;
	if (d?.type === "factory-input" || d?.type === "factory-output") return `${Math.round(m * 100) / 100}/min`;
	if (d?.type === "recipe" || d?.type === "extraction" || d?.type === "power-production") {
		const clock = clockPercent(p);
		return `×${Math.round(machineCount(p) * 100) / 100}${Math.abs(clock - 100) > 1e-6 ? ` @${Math.round(clock)}%` : ""}`;
	}
	return "";
}

/**
 * Draws one page onto a canvas: edges, machines with their icons, item joints and notes.
 * view: page coordinates → canvas pixels (x * scale + offX). labels: building counts (viewer).
 */
export async function drawPage(ctx: CanvasRenderingContext2D, page: Json, view: { scale: number; offX: number; offY: number }, opts: { labels?: boolean } = {}) {
	const nodes: Json[] = Object.values(page?.nodes ?? {});
	const edges: Json[] = Object.values(page?.edges ?? {});
	const byId: Record<string, Json> = page?.nodes ?? {};
	const abs = absPositions(page);
	const { scale, offX, offY } = view;
	const tx = (x: number) => x * scale + offX;
	const ty = (y: number) => y * scale + offY;

	// preload icons
	const iconFor = new Map<Json, string>();
	for (const n of nodes) {
		const p = n.properties;
		let icon: string | undefined;
		if (p?.type === "production") icon = productionIcon(p.details);
		else if (p?.type === "resource-joint" || p?.type === "splitter" || p?.type === "merger") icon = satisfactoryDatabase.parts[p.resourceClassName]?.icon;
		const url = iconUrl(icon);
		if (url) iconFor.set(n, url);
	}
	const images = new Map<string, HTMLImageElement | null>();
	await Promise.all([...new Set(iconFor.values())].map(async (u) => images.set(u, await loadImage(u))));

	// edges
	ctx.lineCap = "round";
	ctx.strokeStyle = "rgba(216, 105, 49, 0.75)";
	ctx.lineWidth = Math.max(1.5, 3 * scale);
	for (const e of edges) {
		const a = byId[e.startNodeId];
		const b = byId[e.endNodeId];
		if (!a || !b) continue;
		ctx.beginPath();
		ctx.moveTo(tx(abs(a).x), ty(abs(a).y));
		ctx.lineTo(tx(abs(b).x), ty(abs(b).y));
		ctx.stroke();
	}

	// nodes (production first, joints on top)
	const order = (n: Json) => (n.properties?.type === "production" || n.properties?.type === "text-note" ? 0 : 1);
	for (const n of [...nodes].sort((a, b) => order(a) - order(b))) {
		const p = n.properties;
		const cx = tx(abs(n).x);
		const cy = ty(abs(n).y);
		const img = iconFor.has(n) ? images.get(iconFor.get(n)!) : null;
		if (p?.type === "production" || p?.type === "text-note") {
			const { w, h } = extent(n);
			roundRect(ctx, cx - (w * scale) / 2, cy - (h * scale) / 2, w * scale, h * scale, 8 * scale);
			ctx.fillStyle = p.type === "text-note" ? "#1f1f1f" : (p.customColor ?? "#1a1a1a");
			ctx.fill();
			ctx.lineWidth = Math.max(1, 2 * scale);
			ctx.strokeStyle = p.type === "text-note" ? "#333333" : "#4d4d4d";
			ctx.stroke();
			if (img) {
				const s = productionNodeIconSize * scale;
				ctx.drawImage(img, cx - s / 2, cy - s / 2 - (opts.labels ? 6 * scale : 0), s, s);
			}
			if (opts.labels) {
				const label = nodeLabel(p);
				if (label && scale > 0.35) {
					ctx.fillStyle = "#e0e0e0";
					ctx.font = `600 ${Math.max(9, 13 * scale)}px "Funnel Sans", sans-serif`;
					ctx.textAlign = "center";
					ctx.textBaseline = "alphabetic";
					ctx.fillText(label, cx, cy + (h * scale) / 2 - 6 * scale);
					ctx.textAlign = "start";
				}
			}
			if (p.type === "text-note" && typeof p.content === "string") {
				drawNoteText(ctx, p.content, cx - (w * scale) / 2, cy - (h * scale) / 2, w * scale, h * scale, scale);
			}
		} else if (p?.type === "resource-joint" || p?.type === "splitter" || p?.type === "merger") {
			const r = (p.type === "resource-joint" ? resourceJointNodeRadius : splitterMergerNodeRadius) * scale;
			ctx.beginPath();
			ctx.arc(cx, cy, r, 0, Math.PI * 2);
			ctx.fillStyle = p.type === "resource-joint" ? "#262626" : "#333333";
			ctx.fill();
			ctx.lineWidth = Math.max(1, 1.5 * scale);
			ctx.strokeStyle = "#666666";
			ctx.stroke();
			if (img) {
				const s = r * 1.5;
				ctx.drawImage(img, cx - s / 2, cy - s / 2, s, s);
			}
		}
	}
}

/**
 * Draws the factory as a JPEG data URL (1200×630): edges, machines with their icons, item joints,
 * and a bottom bar with the title and the site name.
 */
export async function renderThumbnail(appJson: Json, title: string): Promise<string> {
	const canvas = document.createElement("canvas");
	canvas.width = THUMB_WIDTH;
	canvas.height = THUMB_HEIGHT;
	const ctx = canvas.getContext("2d")!;

	// background with the editor's dot grid
	ctx.fillStyle = "#0f0f0f";
	ctx.fillRect(0, 0, THUMB_WIDTH, THUMB_HEIGHT);
	ctx.fillStyle = "#262626";
	for (let x = 12; x < THUMB_WIDTH; x += 25) {
		for (let y = 12; y < THUMB_HEIGHT; y += 25) {
			ctx.fillRect(x, y, 2, 2);
		}
	}

	const footer = 96;
	const page = pickPage(appJson);
	if (page) {
		const bounds = pageBounds(page);
		if (bounds) {
			const pad = 40;
			const availW = THUMB_WIDTH - pad * 2;
			const availH = THUMB_HEIGHT - footer - pad * 2;
			const scale = Math.min(availW / Math.max(bounds.maxX - bounds.minX, 1), availH / Math.max(bounds.maxY - bounds.minY, 1), 1.6);
			const offX = pad + (availW - (bounds.maxX - bounds.minX) * scale) / 2 - bounds.minX * scale;
			const offY = pad + (availH - (bounds.maxY - bounds.minY) * scale) / 2 - bounds.minY * scale;
			await drawPage(ctx, page, { scale, offX, offY });
		}
	}

	// footer: title + site
	const grad = ctx.createLinearGradient(0, THUMB_HEIGHT - footer - 30, 0, THUMB_HEIGHT);
	grad.addColorStop(0, "rgba(15,15,15,0)");
	grad.addColorStop(0.35, "rgba(15,15,15,0.92)");
	grad.addColorStop(1, "rgba(15,15,15,1)");
	ctx.fillStyle = grad;
	ctx.fillRect(0, THUMB_HEIGHT - footer - 30, THUMB_WIDTH, footer + 30);
	ctx.fillStyle = "#d86931";
	ctx.fillRect(0, THUMB_HEIGHT - 6, THUMB_WIDTH, 6);
	try {
		await document.fonts?.load('700 40px "Funnel Sans"');
	} catch {
		// fall back to sans-serif
	}
	ctx.textBaseline = "middle";
	ctx.fillStyle = "#f0f0f0";
	ctx.font = '700 40px "Funnel Sans", sans-serif';
	let text = title.trim() || "Factory";
	while (ctx.measureText(text).width > THUMB_WIDTH - 420 && text.length > 4) {
		text = text.slice(0, -2).trimEnd() + "…";
		text = text.replace(/……$/, "…");
	}
	ctx.fillText(text, 40, THUMB_HEIGHT - 52);
	ctx.font = '500 24px "Funnel Sans", sans-serif';
	ctx.fillStyle = "#999999";
	const site = siteHost();
	ctx.fillText(site, THUMB_WIDTH - 40 - ctx.measureText(site).width, THUMB_HEIGHT - 50);

	return canvas.toDataURL("image/jpeg", 0.82);
}

/** Everything the server stores next to the save. Never throws: a failed thumbnail must not block saving. */
export async function factoryExtras(appJson: Json, title: string): Promise<{ thumbnail?: string; products: ProductRef[]; stats?: FactoryStats }> {
	const products = extractProducts(appJson);
	let stats: FactoryStats | undefined;
	try {
		stats = computeStats(appJson);
	} catch (e) {
		console.warn("Stats could not be computed", e);
	}
	try {
		return { thumbnail: await renderThumbnail(appJson, title), products, stats };
	} catch (e) {
		console.warn("Thumbnail could not be rendered", e);
		return { products, stats };
	}
}
