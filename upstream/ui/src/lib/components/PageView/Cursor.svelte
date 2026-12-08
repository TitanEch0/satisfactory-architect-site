<script lang="ts">
    import { Spring } from "svelte/motion";
    import PresetSvg from "../icons/PresetSvg.svelte";


	interface Props {
		x: number,
		y: number,
		color: string,
		/** example.com: name of the participant */
		label?: string,
	}
	const { x, y, color, label }: Props = $props();

	const xSpring = Spring.of(() => x, { damping: 0.6, stiffness: 0.08 });
	const ySpring = Spring.of(() => y, { damping: 0.6, stiffness: 0.08 });
</script>

<g
	class="cursor"
	style="--cursor-x: {xSpring.current}px; --cursor-y: {ySpring.current}px;"
	>
	<PresetSvg name="cursor" size={20} color={color} />
	{#if label}
		<text x="18" y="30" class="label" fill={color}>{label}</text>
	{/if}
</g>

<style>
	.cursor {
		transform: translate(var(--cursor-x), var(--cursor-y));
	}
	.label {
		font-size: 12px;
		font-weight: 600;
		paint-order: stroke;
		stroke: var(--background-color, #111);
		stroke-width: 3px;
	}
</style>
