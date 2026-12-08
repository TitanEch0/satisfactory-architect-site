// Values of the deployment that are not part of the code. The operator's legal notice comes from upstream/ui/.env at build
// time (VITE_IMPRINT_URL, see .env.example); the site's own host is read from the browser, the collaboration server
// from the site's API (/api/me → collab_url).

/** legal notice and privacy policy of the operator, e.g. "https://example.com/impressum/" ("" = not set) */
export const IMPRINT_URL: string = String(import.meta.env.VITE_IMPRINT_URL ?? "").trim();

/** host of the operator's website, e.g. "example.com" */
export const OPERATOR_HOST: string = (() => {
	try {
		return IMPRINT_URL ? new URL(IMPRINT_URL).host : "";
	} catch {
		return "";
	}
})();

/** this site, e.g. "satisfactory.example.com" */
export function siteHost(): string {
	return typeof location !== "undefined" ? location.host : "";
}

/** host of a collaboration server URL (wss://collab.example.com → collab.example.com) */
export function hostOf(url: string | null | undefined): string {
	try {
		return url ? new URL(url.replace(/^ws/, "http")).host : "";
	} catch {
		return "";
	}
}
