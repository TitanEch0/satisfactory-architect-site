import data from "./en.json";

/** English texts, keyed by the German text (see i18n.svelte.ts). Checked by scripts/check-i18n.mjs. */
export const en: Record<string, string> = data;
