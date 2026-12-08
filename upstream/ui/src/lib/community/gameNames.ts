// example.com: names of items, buildings and recipes in the visitor's language.
// The editor's database (satisfactoryDatabase.ts) and the stats stored on the server stay English; only what is shown is translated.
// German names come from the game itself (scripts/GameNamesDe.ts → gameNamesDe.ts). A language change reloads the page.
import { i18n } from "./i18n.svelte";
import { gameNamesDe } from "./gameNamesDe";

const de = () => i18n.lang === "de";

/** item (part) name; `en` is the English name from the database or a stored stat */
export function partName(cls: string, en: string): string {
	return (de() && gameNamesDe.parts[cls]) || en;
}

export function buildingName(cls: string, en: string): string {
	return (de() && gameNamesDe.buildings[cls]) || en;
}

export function recipeName(cls: string, en: string): string {
	return (de() && gameNamesDe.recipes[cls]) || en;
}

/** stored item reference {c: class, n: English name} */
export function refName(ref: { c: string; n: string }): string {
	return partName(ref.c, ref.n);
}

/** prefix of alternate recipes in the current language ("Alternate: " / "Alternativ: ") */
export function stripAlternate(name: string): string {
	return name.replace(/^(Alternate|Alternativ):\s*/, "");
}

// recipe categories of the editor (not part of the game's Docs JSON)
const CATEGORIES_DE: Record<string, string> = {
	"Categories/SpaceElevator": "Weltraumlift",
	"Categories/Ingots": "Barren",
	"Categories/Compounds": "Verbindungen",
	"Categories/StandardParts": "Standardteile",
	"Categories/Electronics": "Elektronik",
	"Categories/Communications": "Kommunikation",
	"Categories/OilProducts": "Ölprodukte",
	"Categories/AdvancedRefinement": "Erweiterte Raffinierung",
	"Categories/Containers": "Behälter",
	"Categories/Packaging": "Abfüllen",
	"Categories/Unpackaging": "Entleeren",
	"Categories/Fuel": "Treibstoff",
	"Categories/IndustrialParts": "Industrieteile",
	"Categories/Other": "Sonstiges",
	"Categories/Nuclear": "Nuklear",
	"Categories/QuantumTechnology": "Quantentechnologie",
	"Categories/RawResourceConversion": "Rohstoffumwandlung",
	"Categories/Biomass": "Biomasse",
	"Categories/AlienRemains": "Alien-Überreste",
	"Categories/PowerShards": "Energiefragmente",
	"Categories/Tools": "Werkzeuge",
	"Categories/Ammunition": "Munition",
	"Categories/Consumables": "Verbrauchsgüter",
	"Categories/FICSMAS": "FICSMAS-Feiertagsevent",
	"Categories/ExtractableResources": "Abbaubare Ressourcen",
	"Categories/RawMaterials": "Rohstoffe",
};

export function categoryName(key: string, en: string): string {
	return (de() && CATEGORIES_DE[key]) || en;
}

/**
 * Soft hyphens inside long words (German compounds like "Kunststoffbeschichtung"), so narrow tiles break them with a "-"
 * instead of cutting them anywhere. Only for display – search and sorting use the plain name.
 */
export function softHyphens(text: string): string {
	// shorter words fit into one line of a tile and stay whole
	return text.replace(/[\p{L}]{15,}/gu, (w) => {
		let out = w.slice(0, 3);
		for (let i = 3; i < w.length - 3; i++) out += "\u00AD" + w[i];
		return out + w.slice(Math.max(3, w.length - 3));
	});
}
