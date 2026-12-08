<script lang="ts">
	// One measure per week as columns (small multiple): thin bars with a rounded top, one baseline,
	// the latest week labelled directly, every week on hover. Values also appear in the table view of the admin page.
	import { formatDate } from "./api";

	interface Props {
		title: string;
		values: number[];
		weekStarts: number[];
	}
	const { title, values, weekStarts }: Props = $props();

	const W = 320;
	const H = 120;
	const top = 26;
	const bottom = 20;
	const max = $derived(Math.max(1, ...values));
	const total = $derived(values.reduce((a, b) => a + b, 0));
	const band = $derived(W / Math.max(values.length, 1));
	const barW = $derived(Math.min(24, band - 2));
	let hover: number | null = $state(null);

	function barPath(i: number, v: number): string {
		const h = ((H - top - bottom) * v) / max;
		if (h <= 0) return "";
		const x = i * band + (band - barW) / 2;
		const y = H - bottom - h;
		const r = Math.min(4, h, barW / 2);
		// rounded data end (top), square at the baseline
		return `M${x},${H - bottom} L${x},${y + r} Q${x},${y} ${x + r},${y} L${x + barW - r},${y} Q${x + barW},${y} ${x + barW},${y + r} L${x + barW},${H - bottom} Z`;
	}

	const fmtWeek = (ts: number) => formatDate(ts);
</script>

<figure class="chart">
	<figcaption>
		<span class="title">{title}</span>
		<span class="total">{total.toLocaleString()}</span>
	</figcaption>
	<div class="plot">
		<svg viewBox={`0 0 ${W} ${H}`} role="img" aria-label={`${title}: ${values.join(", ")}`}>
			<line x1="0" x2={W} y1={H - bottom} y2={H - bottom} class="baseline" />
			<line x1="0" x2={W} y1={top} y2={top} class="grid" />
			<text x="0" y={top - 5} class="axis">{max.toLocaleString()}</text>
			{#each values as v, i (i)}
				<path d={barPath(i, v)} class="bar" class:dim={hover !== null && hover !== i} />
			{/each}
			{#if values.length > 0}
				{@const last = values.length - 1}
				{@const v = values[last]}
				<text x={last * band + band / 2} y={H - bottom - ((H - top - bottom) * v) / max - 6} text-anchor="middle" class="label">{v.toLocaleString()}</text>
			{/if}
			<text x="0" y={H - 5} class="axis">{weekStarts.length ? fmtWeek(weekStarts[0]) : ""}</text>
			<text x={W} y={H - 5} text-anchor="end" class="axis">{weekStarts.length ? fmtWeek(weekStarts[weekStarts.length - 1]) : ""}</text>
			<!-- hit targets: the whole week band, larger than the bar -->
			{#each values as _v, i (i)}
				<rect x={i * band} y="0" width={band} height={H - bottom} fill="transparent" role="presentation"
					onmouseenter={() => (hover = i)} onmouseleave={() => (hover = null)} />
			{/each}
		</svg>
		{#if hover !== null}
			<div class="tip" style={`left: ${((hover + 0.5) / values.length) * 100}%`}>
				<span class="c-muted">{fmtWeek(weekStarts[hover])}</span>
				<b>{values[hover].toLocaleString()}</b>
			</div>
		{/if}
	</div>
</figure>

<style lang="scss">
	.chart {
		margin: 0;
	}
	figcaption {
		display: flex;
		justify-content: space-between;
		align-items: baseline;
		margin-bottom: 4px;
		.title {
			font-weight: 600;
		}
		.total {
			color: var(--background-600);
			font-size: 0.9em;
		}
	}
	.plot {
		position: relative;
	}
	svg {
		display: block;
		width: 100%;
		height: auto;
		overflow: visible;
	}
	.bar {
		fill: var(--primary);
		&.dim {
			opacity: 0.45;
		}
	}
	.baseline {
		stroke: var(--background-400, #666);
		stroke-width: 1;
	}
	.grid {
		stroke: var(--background-200, #333);
		stroke-width: 1;
		stroke-dasharray: 2 3;
	}
	.axis {
		fill: var(--background-600, #999);
		font-size: 10px;
	}
	.label {
		fill: var(--text);
		font-size: 11px;
		font-weight: 600;
	}
	.tip {
		position: absolute;
		top: -6px;
		transform: translate(-50%, -100%);
		display: flex;
		flex-direction: column;
		align-items: center;
		padding: 4px 8px;
		border-radius: 6px;
		background-color: var(--popup-background-color, #222);
		border: 1px solid var(--background-300, #444);
		font-size: 0.8em;
		pointer-events: none;
		white-space: nowrap;
	}
</style>
