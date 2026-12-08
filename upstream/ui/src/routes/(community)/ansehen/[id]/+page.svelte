<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { siteHost } from "$lib/community/site";
	// Read-only view of a factory in the browser: pages, machines with counts, belts – without opening an editor tab.
	import { page } from "$app/state";
	import { onDestroy } from "svelte";
	import { api, type FactoryMeta } from "$lib/community/api";
	import { session } from "$lib/community/session.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";
	import ResourceBalance from "$lib/community/ResourceBalance.svelte";

	const id = $derived(page.params.id ?? "");
	let factory: FactoryMeta | null = $state(null);
	let data: any = $state(null);
	let pageIndex = $state(0);
	let error = $state("");
	let loading = $state(true);
	let canvas: HTMLCanvasElement | undefined = $state();
	let wrap: HTMLDivElement | undefined = $state();
	let view = { scale: 1, offX: 0, offY: 0 };
	let insights: typeof import("$lib/community/factoryInsights") | null = null;

	const pages = $derived<any[]>(data?.pages ?? []);
	const current = $derived(pages[pageIndex] ?? null);

	$effect(() => {
		load(id);
	});

	async function load(fid: string) {
		loading = true;
		error = "";
		try {
			await session.load();
			const [meta, json, mod] = await Promise.all([api.getFactory(fid), api.getFactoryData(fid), import("$lib/community/factoryInsights")]);
			insights = mod;
			factory = meta.factory;
			data = json;
			const first = (json.pages ?? []).findIndex((p: any) => Object.values(p.nodes ?? {}).some((n: any) => n.properties?.type === "production"));
			pageIndex = Math.max(0, first);
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}

	// fit the page into the canvas whenever the page changes
	$effect(() => {
		if (current && canvas && wrap) {
			fit();
		}
	});

	function fit() {
		if (!canvas || !wrap || !insights || !current) return;
		const w = wrap.clientWidth;
		const h = wrap.clientHeight;
		const b = insights.pageBounds(current);
		if (!b) {
			view = { scale: 1, offX: w / 2, offY: h / 2 };
		} else {
			const pad = 30;
			const scale = Math.min((w - pad * 2) / Math.max(b.maxX - b.minX, 1), (h - pad * 2) / Math.max(b.maxY - b.minY, 1), 1.5);
			view = { scale, offX: (w - (b.maxX - b.minX) * scale) / 2 - b.minX * scale, offY: (h - (b.maxY - b.minY) * scale) / 2 - b.minY * scale };
		}
		requestDraw();
	}

	let frame = 0;
	let drawing = false;
	let again = false;
	function requestDraw() {
		cancelAnimationFrame(frame);
		frame = requestAnimationFrame(draw);
	}

	async function draw() {
		if (!canvas || !wrap || !insights || !current) return;
		if (drawing) {
			again = true;
			return;
		}
		drawing = true;
		const dpr = window.devicePixelRatio || 1;
		const w = wrap.clientWidth;
		const h = wrap.clientHeight;
		if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) {
			canvas.width = Math.round(w * dpr);
			canvas.height = Math.round(h * dpr);
		}
		const ctx = canvas.getContext("2d")!;
		ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
		ctx.fillStyle = "#0f0f0f";
		ctx.fillRect(0, 0, w, h);
		// dot grid that moves with the view
		const step = 25 * view.scale;
		if (step > 6) {
			ctx.fillStyle = "#262626";
			const sx = ((view.offX % step) + step) % step;
			const sy = ((view.offY % step) + step) % step;
			for (let x = sx; x < w; x += step) for (let y = sy; y < h; y += step) ctx.fillRect(x, y, 2, 2);
		}
		try {
			await insights.drawPage(ctx, current, view, { labels: true });
		} finally {
			drawing = false;
			if (again) {
				again = false;
				requestDraw();
			}
		}
	}

	// ------------------------------------------------------------------ pan + zoom
	let dragging: { x: number; y: number } | null = null;
	function onPointerDown(e: PointerEvent) {
		dragging = { x: e.clientX, y: e.clientY };
		(e.target as HTMLElement).setPointerCapture(e.pointerId);
	}
	function onPointerMove(e: PointerEvent) {
		if (!dragging) return;
		view = { ...view, offX: view.offX + e.clientX - dragging.x, offY: view.offY + e.clientY - dragging.y };
		dragging = { x: e.clientX, y: e.clientY };
		requestDraw();
	}
	function onPointerUp() {
		dragging = null;
	}
	function zoomAt(factor: number, cx: number, cy: number) {
		const scale = Math.min(4, Math.max(0.05, view.scale * factor));
		const f = scale / view.scale;
		view = { scale, offX: cx - (cx - view.offX) * f, offY: cy - (cy - view.offY) * f };
		requestDraw();
	}
	function onWheel(e: WheelEvent) {
		e.preventDefault();
		const rect = canvas!.getBoundingClientRect();
		zoomAt(e.deltaY < 0 ? 1.15 : 1 / 1.15, e.clientX - rect.left, e.clientY - rect.top);
	}
	function zoomButton(factor: number) {
		if (wrap) zoomAt(factor, wrap.clientWidth / 2, wrap.clientHeight / 2);
	}

	// ------------------------------------------------------------------ export the page as a PNG
	let exporting = $state(false);
	async function exportPng() {
		if (!insights || !current || !factory) return;
		const b = insights.pageBounds(current);
		if (!b) return;
		exporting = true;
		try {
			const pad = 60;
			const footer = 90;
			const w = b.maxX - b.minX;
			const h = b.maxY - b.minY;
			const scale = Math.min(2, 4000 / Math.max(w, 1), 4000 / Math.max(h, 1));
			const out = document.createElement("canvas");
			out.width = Math.round(w * scale + pad * 2);
			out.height = Math.round(h * scale + pad * 2 + footer);
			const ctx = out.getContext("2d")!;
			ctx.fillStyle = "#0f0f0f";
			ctx.fillRect(0, 0, out.width, out.height);
			await insights.drawPage(ctx, current, { scale, offX: pad - b.minX * scale, offY: pad - b.minY * scale }, { labels: true });
			ctx.fillStyle = "#d86931";
			ctx.fillRect(0, out.height - 6, out.width, 6);
			ctx.textBaseline = "middle";
			ctx.fillStyle = "#f0f0f0";
			ctx.font = '700 34px "Funnel Sans", sans-serif';
			const pageName = current.name && current.name !== factory.title ? ` – ${current.name}` : "";
			ctx.fillText(factory.title + pageName, pad, out.height - footer / 2);
			ctx.font = '500 22px "Funnel Sans", sans-serif';
			ctx.fillStyle = "#999999";
			const site = siteHost() + (factory.author ? ` · ${factory.author}` : "");
			ctx.fillText(site, out.width - pad - ctx.measureText(site).width, out.height - footer / 2);
			const blob: Blob | null = await new Promise((r) => out.toBlob(r, "image/png"));
			if (!blob) return;
			const a = document.createElement("a");
			a.href = URL.createObjectURL(blob);
			a.download = `${(factory.title + pageName).replace(/[^\p{L}\p{N} _-]+/gu, "").replace(/\s+/g, " ").trim() || "factory"}.png`;
			a.click();
			setTimeout(() => URL.revokeObjectURL(a.href), 5000);
		} finally {
			exporting = false;
		}
	}

	function onResize() {
		requestDraw();
	}
	onDestroy(() => cancelAnimationFrame(frame));

	const nodeCount = (p: any) => Object.values(p?.nodes ?? {}).filter((n: any) => n.properties?.type === "production").length;
</script>

<svelte:window onresize={onResize} />
<svelte:head>
	<title>{factory ? factory.title : "Factory"} · {t("Ansehen")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

{#if loading && !factory}
	<p class="c-muted">{t("Lade…")}</p>
{:else if !factory}
	<div class="c-error">{error || t("Factory nicht gefunden.")}</div>
{:else}
	<div class="head">
		<div>
			<a class="back" href={`/f/${factory.id}`}>← {t("Zur Factory-Seite")}</a>
			<h1>{factory.title}</h1>
			<div class="c-muted">{factory.author ? t("von {author}", { author: factory.author }) + " · " : ""}{t("Nur-Lesen-Ansicht – ziehen zum Verschieben, Mausrad zum Zoomen.")}</div>
		</div>
		<div class="c-row">
			<button class="c-btn" disabled={exporting} onclick={exportPng} title={t("Die ganze Seite in hoher Auflösung als PNG speichern")}>🖼 {exporting ? t("Lade…") : t("Als Bild speichern")}</button>
			<a class="c-btn" href={`/bauliste/${factory.id}`}>📋 {t("Bauliste")}</a>
			<a class="c-btn primary" href={`/?open=${factory.id}`} data-sveltekit-reload>{t("Im Editor öffnen")}</a>
		</div>
	</div>

	{#if pages.length > 1}
		<div class="pages">
			{#each pages as p, i (p.id)}
				<button class:active={i === pageIndex} onclick={() => (pageIndex = i)}>{p.name || t("Seite {n}", { n: i + 1 })} <span class="c-muted">({nodeCount(p)})</span></button>
			{/each}
		</div>
	{/if}

	<div class="layout">
		<div class="canvas-wrap" bind:this={wrap}>
			<canvas bind:this={canvas} onpointerdown={onPointerDown} onpointermove={onPointerMove} onpointerup={onPointerUp} onpointercancel={onPointerUp} onwheel={onWheel}></canvas>
			<div class="zoom">
				<button onclick={() => zoomButton(1.25)} title={t("Vergrößern")}>+</button>
				<button onclick={() => zoomButton(0.8)} title={t("Verkleinern")}>−</button>
				<button onclick={fit} title={t("Einpassen")}>⤢</button>
			</div>
			{#if current && nodeCount(current) === 0 && Object.keys(current.nodes ?? {}).length === 0}
				<div class="empty c-muted">{t("Diese Seite ist leer.")}</div>
			{/if}
		</div>
		{#if factory.stats}
			<aside class="c-card side">
				<h2>{t("Strom & Rohstoffe")}</h2>
				<ResourceBalance stats={factory.stats} />
				<p class="c-hint">{tn(factory.building_count, "1 Gebäude", "{n} Gebäude")} · {tn(factory.page_count, "{n} Seite", "{n} Seiten")}</p>
			</aside>
		{/if}
	</div>
{/if}

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-end;
		gap: 12px;
		flex-wrap: wrap;
		margin-bottom: 10px;
		h1 {
			margin: 4px 0 2px;
		}
	}
	.back {
		text-decoration: none;
	}
	.pages {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		margin-bottom: 8px;
		button {
			padding: 4px 10px;
			border-radius: var(--rounded-border-radius);
			border: 1px solid var(--background-300);
			&.active {
				border-color: var(--primary);
				background-color: color-mix(in srgb, var(--primary) 15%, transparent);
			}
		}
	}
	.layout {
		display: grid;
		grid-template-columns: minmax(0, 1fr) 300px;
		gap: 14px;
		@media (max-width: 900px) {
			grid-template-columns: 1fr;
		}
	}
	.canvas-wrap {
		position: relative;
		height: calc(100dvh - 260px);
		min-height: 360px;
		border-radius: var(--rounded-border-radius-big);
		overflow: hidden;
		border: 1px solid var(--background-200);
		canvas {
			display: block;
			width: 100%;
			height: 100%;
			cursor: grab;
			touch-action: none;
			&:active {
				cursor: grabbing;
			}
		}
	}
	.zoom {
		position: absolute;
		right: 10px;
		bottom: 10px;
		display: flex;
		flex-direction: column;
		gap: 4px;
		button {
			width: 32px;
			height: 32px;
			border-radius: 6px;
			background-color: rgba(30, 30, 30, 0.9);
			color: #eee;
			font-size: 1.1em;
		}
	}
	.empty {
		position: absolute;
		inset: 0;
		display: flex;
		align-items: center;
		justify-content: center;
		pointer-events: none;
	}
	.side {
		align-self: start;
	}
</style>
