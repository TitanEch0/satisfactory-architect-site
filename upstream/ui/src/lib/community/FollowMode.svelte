<script lang="ts">
	// example.com: "Folgen" in shared sessions – this editor switches to the page of the followed participant and keeps
	// their cursor in view. Ends with Escape, a click/scroll on the canvas, or when they leave.
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { t } from "./i18n.svelte";

	const { app }: { app: AppState } = $props();
	const conn = $derived(app.serverConnection);
	const followed = $derived(conn.followUserId ? conn.otherClients.find((c) => c.userId === conn.followUserId) : undefined);
	const name = $derived(conn.followUserId ? (conn.names[conn.followUserId] ?? conn.followUserId) : "");

	$effect(() => {
		const c = followed;
		if (!c) return;
		// same page as the followed participant
		if (c.currentPageId && c.currentPageId !== app.currentPage?.id && app.pages.some((p) => p.id === c.currentPageId)) {
			const page = app.pages.find((p) => p.id === c.currentPageId)!;
			app.setCurrentPage(page);
			return;
		}
		// keep their cursor in the middle area of the view
		const page = app.currentPage;
		const svg = page?.svgElement;
		if (!page || !svg) return;
		const rect = svg.getBoundingClientRect();
		const sx = c.cursor.x * page.view.scale + page.view.offset.x;
		const sy = c.cursor.y * page.view.scale + page.view.offset.y;
		const inside = sx > rect.width * 0.2 && sx < rect.width * 0.8 && sy > rect.height * 0.2 && sy < rect.height * 0.8;
		if (!inside) {
			page.view.offset.x = rect.width / 2 - c.cursor.x * page.view.scale;
			page.view.offset.y = rect.height / 2 - c.cursor.y * page.view.scale;
		}
	});

	function stop() {
		conn.followUserId = null;
	}

	function onPointer(e: Event) {
		if (!conn.followUserId) return;
		const el = e.target as Element | null;
		// own interaction with the canvas ends following (the toolbar and dialogs do not)
		if (el?.closest?.(".page-view svg")) stop();
	}
</script>

<svelte:window
	onkeydown={(e) => e.key === "Escape" && conn.followUserId && stop()}
	onpointerdown={onPointer}
	onwheel={onPointer}
/>

{#if followed}
	<div class="follow-banner" role="status">
		<span>👁 {t("Du folgst {name}", { name })}</span>
		<button type="button" onclick={stop}>{t("Beenden")}</button>
	</div>
{/if}

<style lang="scss">
	.follow-banner {
		position: fixed;
		top: 64px;
		left: 50%;
		transform: translateX(-50%);
		z-index: 1000;
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 6px 12px;
		background-color: var(--popup-background-color);
		border: 1px solid var(--primary);
		border-radius: 999px;
		box-shadow: var(--shadow-medium);
		font-size: 13px;
		button {
			border: none;
			background: var(--primary);
			color: white;
			border-radius: 999px;
			padding: 2px 10px;
			cursor: pointer;
		}
	}
</style>
