<script lang="ts">
	// Tab strip above the editor: one tab per factory/workspace, save status, autosave.
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import type { EventStream } from "$lib/EventStream.svelte";
	import { Debouncer, showConfirmationPrompt } from "$lib/utilties";
	import { onDestroy, onMount } from "svelte";
	import { editorUi } from "./editorUi.svelte";
	import { i18n, t } from "./i18n.svelte";
	import { linkedFactory, session } from "./session.svelte";
	import { contentHash, editorTabs, type EditorTab } from "./tabs.svelte";

	interface Props {
		app: AppState;
		eventStream: EventStream;
	}
	const { app, eventStream }: Props = $props();

	const MAX_TABS = 12;

	editorTabs.init(app);

	// content hash of the workspace (debounced): drives "unsaved" and autosave
	const hashDebouncer = new Debouncer((json: unknown) => {
		editorTabs.currentHash = contentHash(json);
	}, 800);
	$effect(() => {
		const json = app.toJSON();
		hashDebouncer.call(json);
	});

	// title and profile link of the active tab follow the workspace
	$effect(() => {
		void linkedFactory.value;
		void app.name;
		void app.pages[0]?.name;
		editorTabs.syncActive(app);
	});

	// ------------------------------------------------------------------ autosave
	let dirtySince: number | null = null;
	$effect(() => {
		if (editorTabs.dirty) {
			if (dirtySince === null) dirtySince = Date.now();
		} else {
			dirtySince = null;
		}
	});
	const autosaveSeconds = $derived(session.user?.autosave_seconds ?? 0);
	let timer: ReturnType<typeof setInterval> | null = null;
	onMount(() => {
		timer = setInterval(async () => {
			if (!autosaveSeconds || dirtySince === null || editorUi.saving || editorTabs.busy) return;
			if (!editorUi.canQuickSave || !editorTabs.dirty) return;
			if (Date.now() - dirtySince < autosaveSeconds * 1000) return;
			const ok = await editorUi.quickSave(app, { silent: true });
			if (!ok) dirtySince = Date.now(); // retry after another interval, not every 2 s
		}, 2000);
	});
	onDestroy(() => {
		if (timer) clearInterval(timer);
		hashDebouncer.cancel();
	});

	// ------------------------------------------------------------------ actions
	function blockedByCollaboration(): boolean {
		if (editorTabs.inCollaboration(app)) {
			editorUi.toast(t("Während einer gemeinsamen Sitzung kannst du keine Tabs wechseln. Verlasse zuerst die Sitzung."), "error", 6000);
			return true;
		}
		return false;
	}

	async function select(tab: EditorTab) {
		if (tab.id === editorTabs.activeId || blockedByCollaboration()) return;
		await editorTabs.switchTo(app, tab.id);
	}

	async function add() {
		if (blockedByCollaboration()) return;
		if (editorTabs.tabs.length >= MAX_TABS) {
			editorUi.toast(t("Maximal {n} Tabs. Schließe zuerst einen Tab.", { n: MAX_TABS }), "error");
			return;
		}
		await editorTabs.open(app);
	}

	async function close(tab: EditorTab, e: Event) {
		e.stopPropagation();
		if (tab.id === editorTabs.activeId && blockedByCollaboration()) return;
		if (editorTabs.tabHasUnsaved(tab)) {
			const answer = await showConfirmationPrompt(eventStream, {
				message: t("„{title}“ schließen?", { title: label(tab) }) + "\n\n" + t("Nicht in deinem Profil gespeicherte Änderungen in diesem Tab gehen verloren."),
				confirmLabel: t("Schließen"),
				cancelLabel: t("Abbrechen"),
			});
			if (answer !== true) return;
		}
		await editorTabs.close(app, tab.id);
	}

	function label(tab: EditorTab): string {
		return tab.title || t("Neuer Tab");
	}

	// ------------------------------------------------------------------ status text
	const status = $derived.by(() => {
		const tab = editorTabs.active;
		if (editorUi.saving) return { text: t("Speichert…"), kind: "busy" };
		if (!tab?.link || !editorUi.canQuickSave) {
			return session.user ? { text: t("Nicht im Profil gespeichert"), kind: "warn" } : { text: t("Nur im Browser gespeichert"), kind: "muted" };
		}
		if (editorTabs.dirty) {
			return { text: autosaveSeconds ? t("Ungespeichert – Autosave nach {n} s", { n: autosaveSeconds }) : t("Ungespeicherte Änderungen"), kind: "warn" };
		}
		if (editorUi.lastSavedAt) {
			const time = new Date(editorUi.lastSavedAt).toLocaleTimeString(i18n.locale, { hour: "2-digit", minute: "2-digit" });
			return { text: t("Gespeichert {time}", { time }), kind: "ok" };
		}
		return { text: t("Im Profil gespeichert"), kind: "ok" };
	});
</script>

<div class="factory-tabs scrollbar-hidden">
	{#each editorTabs.tabs as tab (tab.id)}
		{@const active = tab.id === editorTabs.activeId}
		{@const unsaved = editorTabs.tabHasUnsaved(tab)}
		<div class="tab" class:active role="tab" tabindex="0" aria-selected={active} title={label(tab)}
			onclick={() => select(tab)} onkeydown={(e) => e.key === "Enter" && select(tab)}>
			{#if tab.link}<span class="cloud" title={t("Mit deinem Profil verknüpft")}>☁</span>{/if}
			<span class="title">{label(tab)}</span>
			{#if unsaved}<span class="dot" title={t("Ungespeicherte Änderungen")}>●</span>{/if}
			<button class="close" title={t("Tab schließen")} onclick={(e) => close(tab, e)}>×</button>
		</div>
	{/each}
	<button class="add" title={t("Neuer Tab")} onclick={add} disabled={editorTabs.busy}>+</button>
	<div class="spacer"></div>
	{#if session.loaded}
		<button class="status {status.kind}" onclick={() => (editorUi.canQuickSave ? editorUi.quickSave(app) : (editorUi.dialog = "save"))}
			title={editorUi.canQuickSave ? t("Jetzt speichern (Strg+S)") : t("In Profil speichern (Strg+S)")}>
			{status.text}
		</button>
	{/if}
</div>

<style lang="scss">
	.factory-tabs {
		display: flex;
		align-items: stretch;
		height: 32px;
		flex-shrink: 0;
		overflow-x: auto;
		background-color: var(--pages-bar-background-color, var(--background-100));
		border-bottom: 1px solid var(--pages-bar-border-color);
		user-select: none;
	}
	.tab {
		display: flex;
		align-items: center;
		gap: 5px;
		max-width: 220px;
		min-width: 90px;
		padding: 0 4px 0 10px;
		border-right: 1px solid var(--pages-bar-border-color);
		font-size: 0.85em;
		color: var(--background-600);
		cursor: pointer;
		flex-shrink: 0;

		&:hover {
			background-color: var(--pages-bar-button-hover-background-color);
		}
		&.active {
			background-color: var(--background);
			color: var(--text);
			box-shadow: inset 0 2px 0 var(--primary);
		}
	}
	.title {
		flex: 1;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
	.cloud {
		font-size: 0.9em;
		opacity: 0.7;
	}
	.dot {
		color: var(--primary);
		font-size: 0.7em;
	}
	.close {
		width: 20px;
		height: 20px;
		border-radius: 4px;
		line-height: 1;
		font-size: 1.1em;
		opacity: 0.6;
		&:hover {
			opacity: 1;
			background-color: var(--pages-bar-button-active-background-color);
		}
	}
	.add {
		width: 32px;
		font-size: 1.2em;
		flex-shrink: 0;
		&:hover {
			background-color: var(--pages-bar-button-hover-background-color);
		}
	}
	.spacer {
		flex: 1;
	}
	.status {
		padding: 0 12px;
		font-size: 0.8em;
		white-space: nowrap;
		flex-shrink: 0;
		color: var(--background-600);
		&:hover {
			color: var(--text);
		}
		&.warn {
			color: var(--primary);
		}
		&.ok::before {
			content: "✓ ";
		}
	}
</style>
