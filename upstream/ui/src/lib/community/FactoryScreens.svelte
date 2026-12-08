<script lang="ts">
	// example.com: pictures of a factory from the game – gallery with a full view; creator and co-authors add, caption and
	// delete them (the team can delete too). Pictures are shrunk in the browser before the upload (max. 1920 px).
	import { onMount } from "svelte";
	import { api, formatDate, type FactoryScreen } from "./api";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	const { factoryId, canEdit }: { factoryId: string; canEdit: boolean } = $props();

	let screens: FactoryScreen[] = $state([]);
	let max = $state(8);
	let busy = $state(false);
	let error = $state("");
	let viewing: number | null = $state(null);
	let fileInput: HTMLInputElement | undefined = $state();

	const canDelete = $derived(canEdit || session.can("factories.remove"));
	const current = $derived(viewing !== null ? screens[viewing] : null);

	onMount(async () => {
		try {
			const res = await api.screens(factoryId);
			screens = res.screens;
			max = res.max;
		} catch {
			// no pictures shown
		}
	});

	/** shrinks to max. 1920 px and re-encodes (WebP, JPEG as fallback) */
	async function shrink(file: File): Promise<Blob> {
		const bitmap = await createImageBitmap(file);
		const scale = Math.min(1, 1920 / Math.max(bitmap.width, bitmap.height));
		const canvas = document.createElement("canvas");
		canvas.width = Math.round(bitmap.width * scale);
		canvas.height = Math.round(bitmap.height * scale);
		canvas.getContext("2d")!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();
		const blob = await new Promise<Blob | null>((r) => canvas.toBlob(r, "image/webp", 0.85));
		if (blob && blob.type === "image/webp") return blob;
		return (await new Promise<Blob | null>((r) => canvas.toBlob(r, "image/jpeg", 0.85)))!;
	}

	async function upload(e: Event) {
		const files = [...((e.target as HTMLInputElement).files ?? [])];
		(e.target as HTMLInputElement).value = "";
		if (files.length === 0) return;
		busy = true;
		error = "";
		try {
			for (const file of files.slice(0, Math.max(0, max - screens.length))) {
				if (!file.type.startsWith("image/")) continue;
				const res = await api.uploadScreen(factoryId, await shrink(file), "");
				screens = res.screens;
			}
		} catch (err: any) {
			error = err.message;
		} finally {
			busy = false;
		}
	}

	async function editCaption(s: FactoryScreen) {
		const caption = prompt(t("Beschreibung des Bildes:"), s.caption);
		if (caption === null) return;
		try {
			screens = (await api.updateScreen(factoryId, s.id, caption.trim())).screens;
		} catch (err: any) {
			error = err.message;
		}
	}

	async function remove(s: FactoryScreen) {
		if (!confirm(t("Dieses Bild löschen?"))) return;
		try {
			screens = (await api.deleteScreen(factoryId, s.id)).screens;
			viewing = null;
		} catch (err: any) {
			error = err.message;
		}
	}

	function onKey(e: KeyboardEvent) {
		const i = viewing;
		if (i === null) return;
		if (e.key === "Escape") viewing = null;
		if (e.key === "ArrowRight") viewing = (i + 1) % screens.length;
		if (e.key === "ArrowLeft") viewing = (i - 1 + screens.length) % screens.length;
	}
</script>

<svelte:window onkeydown={onKey} />

{#if screens.length > 0 || canEdit}
	<div class="c-card screens">
		<div class="head">
			<h2>{t("Bilder aus dem Spiel")}</h2>
			{#if canEdit && screens.length < max}
				<button class="c-btn small" disabled={busy} onclick={() => fileInput?.click()}>{busy ? t("Lade hoch…") : "+ " + t("Bild hinzufügen")}</button>
				<input bind:this={fileInput} type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onchange={upload} />
			{/if}
		</div>
		{#if error}<div class="c-error">{error}</div>{/if}
		{#if screens.length === 0}
			<p class="c-hint">{t("Zeig, wie die Factory im Spiel aussieht: bis zu {n} Screenshots (JPEG, PNG oder WebP).", { n: max })}</p>
		{:else}
			<div class="grid">
				{#each screens as s, i (s.id)}
					<button class="shot" onclick={() => (viewing = i)} title={s.caption || t("Vergrößern")}>
						<img src={s.thumb} alt={s.caption} loading="lazy" />
					</button>
				{/each}
			</div>
		{/if}
	</div>
{/if}

{#if current}
	<!-- svelte-ignore a11y_no_static_element_interactions -->
	<div class="lightbox" onmousedown={(e) => e.target === e.currentTarget && (viewing = null)}>
		<figure>
			<img src={current.url} alt={current.caption} />
			<figcaption>
				<span>{current.caption || " "}</span>
				<span class="meta">{viewing! + 1}/{screens.length} · {current.author ?? ""} · {formatDate(current.created_at)}</span>
				<span class="actions">
					{#if canEdit}<button class="c-btn small" onclick={() => editCaption(current)}>{t("Beschreibung")}</button>{/if}
					{#if canDelete}<button class="c-btn small danger" onclick={() => remove(current)}>{t("Löschen")}</button>{/if}
					<button class="c-btn small" onclick={() => (viewing = null)}>{t("Schließen")}</button>
				</span>
			</figcaption>
		</figure>
		{#if screens.length > 1}
			<button class="nav prev" aria-label={t("Vorheriges Bild")} onclick={() => (viewing = (viewing! - 1 + screens.length) % screens.length)}>‹</button>
			<button class="nav next" aria-label={t("Nächstes Bild")} onclick={() => (viewing = (viewing! + 1) % screens.length)}>›</button>
		{/if}
	</div>
{/if}

<style lang="scss">
	.head {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 8px;
		margin-bottom: 8px;
		h2 {
			margin: 0;
		}
	}
	.grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
		gap: 6px;
	}
	.shot {
		padding: 0;
		border: none;
		background: none;
		cursor: zoom-in;
		img {
			width: 100%;
			aspect-ratio: 16 / 10;
			object-fit: cover;
			border-radius: 6px;
			display: block;
		}
	}
	.lightbox {
		position: fixed;
		inset: 0;
		z-index: 2000;
		background-color: rgba(0, 0, 0, 0.85);
		display: flex;
		align-items: center;
		justify-content: center;
		figure {
			margin: 0;
			max-width: 92vw;
			max-height: 92vh;
			display: flex;
			flex-direction: column;
			gap: 8px;
		}
		img {
			max-width: 92vw;
			max-height: 80vh;
			object-fit: contain;
			border-radius: 6px;
		}
		figcaption {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: 10px;
			color: #eee;
			.meta {
				opacity: 0.7;
				font-size: 0.9em;
			}
			.actions {
				margin-left: auto;
				display: flex;
				gap: 6px;
			}
		}
		.nav {
			position: absolute;
			top: 50%;
			transform: translateY(-50%);
			border: none;
			background: rgba(0, 0, 0, 0.5);
			color: #fff;
			font-size: 40px;
			width: 48px;
			height: 64px;
			cursor: pointer;
			border-radius: 6px;
			&.prev {
				left: 12px;
			}
			&.next {
				right: 12px;
			}
		}
	}
</style>
