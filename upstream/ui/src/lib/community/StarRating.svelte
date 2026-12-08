<script lang="ts">
	// Star display (average) or input (own rating, 1–5).
	import { i18n, t } from "./i18n.svelte";
	interface Props {
		value: number | null;
		count?: number;
		size?: number;
		/** when set, the stars are clickable */
		onRate?: (stars: number) => void;
		disabled?: boolean;
	}
	const { value, count, size = 16, onRate, disabled = false }: Props = $props();

	let hover: number | null = $state(null);
	const shown = $derived(hover ?? value ?? 0);
	const labels = $derived(["", t("schlecht"), t("mäßig"), t("okay"), t("gut"), t("hervorragend")]);

	function fill(i: number): number {
		// 0..1 fill of star i (1-based), for averages like 3.6
		return Math.max(0, Math.min(1, shown - (i - 1)));
	}
</script>

<span class="stars" class:interactive={!!onRate && !disabled} style:--size="{size}px" onmouseleave={() => (hover = null)} role={onRate ? "radiogroup" : "img"}
	aria-label={onRate ? t("Bewertung abgeben") : value ? t("{n} von 5 Sternen", { n: value.toFixed(1) }) : t("noch nicht bewertet")}>
	{#each [1, 2, 3, 4, 5] as i (i)}
		{#if onRate}
			<button type="button" class="star" {disabled} title="{i} {i === 1 ? t('Stern') : t('Sterne')} – {labels[i]}"
				onmouseenter={() => (hover = i)} onfocus={() => (hover = i)} onblur={() => (hover = null)} onclick={() => onRate(i)}
				role="radio" aria-checked={value === i}>
				<span class="bg">★</span><span class="fg" style:width="{fill(i) * 100}%">★</span>
			</button>
		{:else}
			<span class="star"><span class="bg">★</span><span class="fg" style:width="{fill(i) * 100}%">★</span></span>
		{/if}
	{/each}
	{#if count !== undefined}
		<span class="count">{value !== null && count > 0 ? value.toLocaleString(i18n.locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) : "–"} ({count})</span>
	{/if}
</span>

<style lang="scss">
	.stars {
		display: inline-flex;
		align-items: center;
		gap: 1px;
		font-size: var(--size);
		line-height: 1;
		vertical-align: middle;
	}
	.star {
		position: relative;
		display: inline-block;
		width: 1em;
		height: 1em;
		padding: 0;
	}
	.bg, .fg {
		position: absolute;
		left: 0;
		top: 0;
		overflow: hidden;
		white-space: nowrap;
	}
	.bg {
		color: var(--background-300);
	}
	.fg {
		color: #f5b301;
	}
	.interactive .star {
		cursor: pointer;
		&:hover {
			transform: scale(1.12);
		}
	}
	.count {
		margin-left: 6px;
		font-size: 0.8em;
		color: var(--background-600);
	}
</style>
