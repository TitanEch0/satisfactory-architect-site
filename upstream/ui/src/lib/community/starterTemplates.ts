// example.com: standard templates for an easy start – a fixed portfolio built into the site (not stored on the server).
// Production chains are built by the planner with the standard recipes, so they always match the game data; power
// plants are a generator node with its fuel inputs and a named power output.
import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
import type { AppState } from "$lib/datamodel/AppState.svelte";
import { GraphPage } from "$lib/datamodel/GraphPage.svelte";
import { addFilledPage, connect, createPlanPage, fitView, planChain, setRate, type Plan } from "./planner";
import { linkGenerators } from "./power";

export type StarterGroup = "start" | "steel" | "oil" | "elevator" | "power";

export interface ChainTemplate {
	kind: "chain";
	id: string;
	group: StarterGroup;
	/** item made at the end of the chain */
	item: string;
	/** default rate per minute */
	rate: number;
}

export interface PowerTemplate {
	kind: "power";
	id: string;
	group: "power";
	building: string;
	fuel: string;
	/** default number of generators */
	count: number;
}

export type StarterTemplate = ChainTemplate | PowerTemplate;

export const STARTER_GROUPS: StarterGroup[] = ["start", "steel", "oil", "elevator", "power"];

const chain = (group: StarterGroup, item: string, rate: number): ChainTemplate => ({ kind: "chain", id: item, group, item, rate });
const power = (building: string, fuel: string, count: number): PowerTemplate => ({ kind: "power", id: `${building}|${fuel}`, group: "power", building, fuel, count });

/** rates chosen so the machines run at full speed (whole numbers of machines) */
export const STARTER_TEMPLATES: StarterTemplate[] = [
	// first steps (tiers 0–2)
	chain("start", "Desc_IronPlate_C", 60),
	chain("start", "Desc_IronRod_C", 60),
	chain("start", "Desc_IronScrew_C", 120),
	chain("start", "Desc_Cable_C", 60),
	chain("start", "Desc_Cement_C", 60),
	chain("start", "Desc_CopperSheet_C", 20),
	chain("start", "Desc_IronPlateReinforced_C", 10),
	chain("start", "Desc_Rotor_C", 8),
	chain("start", "Desc_ModularFrame_C", 4),
	// steel and motors (tiers 3–4)
	chain("steel", "Desc_SteelPlate_C", 30),
	chain("steel", "Desc_SteelPipe_C", 40),
	chain("steel", "Desc_SteelPlateReinforced_C", 6),
	chain("steel", "Desc_Stator_C", 10),
	chain("steel", "Desc_Motor_C", 5),
	// oil (tier 5)
	chain("oil", "Desc_Plastic_C", 40),
	chain("oil", "Desc_Rubber_C", 40),
	chain("oil", "Desc_LiquidFuel_C", 80),
	chain("oil", "Desc_CircuitBoard_C", 7.5),
	chain("oil", "Desc_Computer_C", 2.5),
	chain("oil", "Desc_ModularFrameHeavy_C", 2),
	// space elevator parts
	chain("elevator", "Desc_SpaceElevatorPart_1_C", 2),
	chain("elevator", "Desc_SpaceElevatorPart_2_C", 5),
	chain("elevator", "Desc_SpaceElevatorPart_3_C", 2.5),
	chain("elevator", "Desc_SpaceElevatorPart_4_C", 1),
	chain("elevator", "Desc_SpaceElevatorPart_5_C", 1),
	// power
	power("Build_GeneratorBiomass_Automated_C", "Desc_GenericBiomass_C", 4),
	power("Build_GeneratorCoal_C", "Desc_Coal_C", 8),
	power("Build_GeneratorFuel_C", "Desc_LiquidFuel_C", 4),
].filter((tpl) => (tpl.kind === "chain" ? !!db.parts[tpl.item] : !!db.powerProducers[tpl.building]?.fuels[tpl.fuel]));

/** the chain with the standard recipes */
export function starterPlan(tpl: ChainTemplate, rate: number): Plan {
	return planChain(tpl.item, rate, {}, new Set(), false);
}

/** net MW of `count` generators */
export function generatorsPower(tpl: PowerTemplate, count: number): number {
	const b = db.buildings[tpl.building];
	return ((b?.powerProduction ?? 0) - (b?.powerConsumption ?? 0)) * count;
}

/** fuel (and water) per minute for `count` generators */
export function generatorsInputs(tpl: PowerTemplate, count: number): { item: string; perMin: number }[] {
	const fuel = db.powerProducers[tpl.building]?.fuels[tpl.fuel];
	return (fuel?.inputs ?? []).map((i) => ({ item: i.itemClass, perMin: i.amountPerMinute * count }));
}

export function createChainPage(app: AppState, tpl: ChainTemplate, rate: number, name: string): GraphPage {
	return createPlanPage(app, starterPlan(tpl, rate), name);
}

/** fuel inputs on the left, the generators, and a power output named `outputName` on the right */
export function createPowerPage(app: AppState, tpl: PowerTemplate, count: number, name: string, outputName: string): GraphPage {
	const page = GraphPage.newDefault(app, name);
	page.icon = db.buildings[tpl.building]?.icon ?? page.icon;
	const gen = page.makeNewNode({ type: "power-production", powerBuildingClassName: tpl.building, fuelClassName: tpl.fuel }, { x: 350, y: 0 });
	setRate(gen, count);
	const inputs = generatorsInputs(tpl, 1);
	inputs.forEach((input, i) => {
		const n = page.makeNewNode({ type: "factory-input", partClassName: input.item }, { x: 0, y: (i - (inputs.length - 1) / 2) * 200 });
		setRate(n, input.perMin * count);
		connect(page, n, gen, input.item);
	});
	const out = page.makeNewNode({ type: "power-output", name: outputName, sources: [] }, { x: 700, y: 0 });
	linkGenerators(page, out, [gen.id]);
	fitView(page);
	addFilledPage(app, page);
	return page;
}
