<script lang="ts">
	// example.com: on an empty page – start with a standard template or the planner (easy start for new players).
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { SvelteSet } from "svelte/reactivity";
	import { editorUi } from "./editorUi.svelte";
	import { tour } from "./tour.svelte";
	import { t } from "./i18n.svelte";

	const { app }: { app: AppState } = $props();

	/** pages the hint was closed on (until the editor is reloaded) */
	const dismissed = new SvelteSet<string>();

	const page = $derived(app.currentPage);
	const show = $derived(
		!!page && page.nodes.size === 0 && !dismissed.has(page.id) && !tour.open && !editorUi.templates && !editorUi.planner && !editorUi.dialog,
	);
</script>

{#if show && page}
	<div class="start-hint" role="note">
		<button class="close" aria-label={t("Schließen")} title={t("Schließen")} onclick={() => dismissed.add(page.id)}>×</button>
		<b>{t("Leere Seite")}</b>
		<p>{t("Starte mit einer fertigen Vorlage oder lass dir eine Produktionskette planen. Oder füge mit Rechtsklick selbst Maschinen hinzu.")}</p>
		<div class="buttons">
			<button class="c-btn primary" onclick={() => (editorUi.templates = true)}>{t("Vorlage wählen")}</button>
			<button class="c-btn" onclick={() => (editorUi.planner = true)}>{t("Produktionskette planen")}</button>
		</div>
	</div>
{/if}

<style lang="scss">
	.start-hint {
		position: fixed;
		left: 50%;
		top: 42%;
		transform: translate(-50%, -50%);
		z-index: 40;
		width: min(400px, calc(100vw - 32px));
		padding: 16px 18px 14px;
		border-radius: var(--rounded-border-radius-big);
		background-color: var(--popup-background-color);
		border: 1px solid var(--background-200);
		box-shadow: var(--shadow-medium);
		text-align: center;
		p {
			margin: 6px 0 12px;
			font-size: 0.92em;
			opacity: 0.85;
		}
	}
	.buttons {
		display: flex;
		justify-content: center;
		gap: 8px;
		flex-wrap: wrap;
	}
	.close {
		position: absolute;
		right: 6px;
		top: 4px;
		background: none;
		border: none;
		color: inherit;
		font-size: 18px;
		line-height: 1;
		cursor: pointer;
		opacity: 0.6;
		&:hover {
			opacity: 1;
		}
	}
</style>
