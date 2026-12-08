// Lists every t("…") / tn(n, "…", "…") text of the community features and checks that src/lib/community/en.json
// has an English entry for it. Usage: node scripts/check-i18n.mjs [--missing-json]
import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

const root = fileURLToPath(new URL("..", import.meta.url));
const sources = [
	"src/lib/community",
	"src/routes/(community)",
	"src/routes/+page.svelte",
	"src/lib/components/PageView/PropertiesToolbar.svelte",
	"src/lib/components/OverlayLayer/ConnectionOverlay.svelte",
	"src/lib/components/OverlayLayer/ReconnectOverlay.svelte",
	"src/lib/components/PageView/ConnectionStatus.svelte",
	"src/lib/components/NodeView/ProductionNodeView.svelte",
	"src/lib/components/NodeView/NodeView.svelte",
	"src/lib/components/EdgeView/EdgeView.svelte",
	"src/lib/components/PageView/PageView.svelte",
	"src/lib/components/PagesBar/PageButton.svelte",
	"src/lib/components/PageView/ToolModeSelector.svelte",
	"src/lib/components/OverlayLayer/CorruptSaveOverlay.svelte",
	"src/lib/components/OverlayLayer/IconPickerOverlay.svelte",
	"src/lib/components/RecipeSelector.svelte",
	"src/lib/components/NodeView/SplitterMergerNodeView.svelte",
];

function files(p) {
	const full = join(root, p);
	if (statSync(full).isFile()) return [full];
	return readdirSync(full).flatMap((f) => files(join(p, f)));
}

const keys = new Set();
const str = String.raw`"((?:[^"\\]|\\.)*)"`;
const reT = new RegExp(String.raw`\bt\(\s*` + str, "g");
const reTn = new RegExp(String.raw`\btn\([^,]+,\s*` + str + String.raw`\s*,\s*` + str, "g");
// texts that are passed to t() through a variable (e.g. the visibility messages in konto)
const reMarked = new RegExp(String.raw`(private|link|public):\s*` + str + ",", "g");

for (const f of sources.flatMap(files)) {
	if (!/\.(svelte|ts)$/.test(f)) continue;
	const src = readFileSync(f, "utf8");
	for (const m of src.matchAll(reT)) keys.add(JSON.parse(`"${m[1]}"`));
	for (const m of src.matchAll(/\bt\('([^'\\]*)'/g)) keys.add(m[1]);
	for (const m of src.matchAll(reTn)) { keys.add(JSON.parse(`"${m[1]}"`)); keys.add(JSON.parse(`"${m[2]}"`)); }
	if (f.endsWith("konto\\+page.svelte") || f.endsWith("konto/+page.svelte")) {
		for (const m of src.matchAll(reMarked)) keys.add(JSON.parse(`"${m[2]}"`));
	}
}

const en = JSON.parse(readFileSync(join(root, "src/lib/community/en.json"), "utf8"));
const missing = [...keys].filter((k) => !(k in en)).sort();
const unused = Object.keys(en).filter((k) => !keys.has(k)).sort();

if (process.argv.includes("--missing-json")) {
	console.log(JSON.stringify(Object.fromEntries(missing.map((k) => [k, ""])), null, "\t"));
} else {
	console.log(`${keys.size} texts, ${missing.length} without English, ${unused.length} unused English entries`);
	for (const k of missing) console.log("MISSING:", k);
	for (const k of unused) console.log("unused: ", k);
	if (missing.length) process.exit(1);
}
