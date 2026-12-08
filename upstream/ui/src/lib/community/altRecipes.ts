// Alternate recipes of the game (from the editor's database): for "which ones have I unlocked" and
// "which ones does this factory use / which do I lack".
import { satisfactoryDatabase } from "$lib/satisfactoryDatabase";

export interface AltRecipe {
	c: string;
	/** name without "Alternate: " */
	name: string;
	/** first output = the product it makes */
	product: string;
	icon: string | null;
}

function iconUrl(icon: string | undefined): string | null {
	if (!icon) return null;
	const data = satisfactoryDatabase.icons[icon];
	return data ? `/img/FactoryGame/${data.name}_${data.resolutions[0]}.webp` : null;
}

export function isAlternate(recipeClass: string): boolean {
	return recipeClass.startsWith("Recipe_Alternate_");
}

let cache: AltRecipe[] | null = null;

/** all alternate recipes, sorted by product and name */
export function allAltRecipes(): AltRecipe[] {
	if (cache) return cache;
	cache = Object.values(satisfactoryDatabase.recipes)
		.filter((r) => isAlternate(r.className))
		.map((r) => {
			const part = satisfactoryDatabase.parts[r.outputs[0]?.itemClass ?? ""];
			return {
				c: r.className,
				name: r.recipeDisplayName.replace(/^Alternate:\s*/, ""),
				product: part?.displayName ?? "",
				icon: iconUrl(part?.icon),
			};
		})
		.sort((a, b) => a.product.localeCompare(b.product) || a.name.localeCompare(b.name));
	return cache;
}

export function altRecipe(c: string): AltRecipe | undefined {
	return allAltRecipes().find((r) => r.c === c);
}
