// German/English for the community features. The German text is the key; en.ts holds the English texts.
// `npm run check-i18n` (scripts/check-i18n.mjs) fails when a t("…") text has no English entry.
import { browser } from "$app/environment";
import { en } from "./en";

export type Lang = "de" | "en";
const STORAGE_KEY = "community-lang";

function detect(): Lang {
	if (!browser) return "de";
	const saved = localStorage.getItem(STORAGE_KEY);
	if (saved === "de" || saved === "en") return saved;
	return (navigator.languages?.[0] ?? navigator.language ?? "").toLowerCase().startsWith("de") ? "de" : "en";
}

class I18n {
	lang: Lang = $state(detect());

	constructor() {
		if (browser) document.documentElement.lang = this.lang;
	}

	set(lang: Lang) {
		this.lang = lang;
		if (browser) {
			localStorage.setItem(STORAGE_KEY, lang);
			document.documentElement.lang = lang;
		}
	}

	get locale(): string {
		return this.lang === "de" ? "de-DE" : "en-GB";
	}
}

export const i18n = new I18n();

/** Text in the current language; {name} placeholders are filled from params. */
export function t(de: string, params?: Record<string, string | number>): string {
	let text = i18n.lang === "en" ? (en[de] ?? de) : de;
	if (params) {
		for (const [k, v] of Object.entries(params)) {
			text = text.replaceAll(`{${k}}`, String(v));
		}
	}
	return text;
}

/** Picks singular/plural: tn(n, "{n} Seite", "{n} Seiten") */
export function tn(n: number, one: string, many: string): string {
	return t(n === 1 ? one : many, { n });
}
