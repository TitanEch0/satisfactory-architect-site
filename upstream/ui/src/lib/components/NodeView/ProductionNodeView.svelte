<script lang="ts">
	import { satisfactoryDatabase } from "$lib/satisfactoryDatabase";
	import { productionNodeIconSize } from "$lib/datamodel/constants";
	import SfIconView from "../SFIconView.svelte";
	import SvgInput from "../SvgInput.svelte";
	import { floatToString, formatPower, parseFloatExpr } from "$lib/utilties";
	import { pagePower, POWER_ICON } from "$lib/community/power";
	import { resourceJointNodeRadius } from "$lib/datamodel/constants";
	import { globals } from "../../datamodel/globals.svelte";
	import type { GraphNode, GraphNodeProductionProperties } from "../../datamodel/GraphNode.svelte";

	interface Props {
		node: GraphNode<GraphNodeProductionProperties>;
	}
	const {
		node,
	}: Props = $props();

	const page = $derived(node.context.page);

	const isSelected = $derived(page.selectedNodes.has(node.id));
	const highlightAttachable = $derived(page.highlightedNodes.attachable.has(node.id));
	const highlightHovered = $derived(page.highlightedNodes.hovered.has(node.id));

	const { icon } = $derived.by(() => {
		const details = node.properties.details;
		switch (details.type) {
			case "recipe": {
				const building = satisfactoryDatabase.buildings[satisfactoryDatabase.recipes[details.recipeClassName]?.producedIn];
				return {
					icon: building?.icon,
				};
			}
			case "factory-output":
			case "factory-input": {
				const part = satisfactoryDatabase.parts[details.partClassName];
				return {
					icon: part?.icon,
				};
			}
			case "extraction": {
				const building = satisfactoryDatabase.buildings[details.buildingClassName];
				return {
					icon: building?.icon,
				};
			}
			case "power-production":
				const building = satisfactoryDatabase.buildings[details.powerBuildingClassName];
				return {
					icon: building?.icon,
				};
			case "factory-reference":
				const factoryPage = page.context.appState.pages.find(p => p.id === details.factoryId);
				return {
					icon: factoryPage?.icon,
				};
			default:
				return {
					icon: undefined,
				};
		}
	});

	const factoryName = $derived.by(() => {
		if (node.properties.details.type !== "factory-reference") {
			return undefined;
		}
		const pageId = node.properties.details.factoryId;
		const factoryPage = page.context.appState.pages.find((p) => p.id === pageId);
		if (!factoryPage) {
			return `Factory (${pageId})`;
		}
		return factoryPage.name;
	});

	// example.com: power the used page offers through its named power outputs (× number of copies)
	const factoryPower = $derived.by(() => {
		const d = node.properties.details;
		if (d.type !== "factory-reference") return [];
		const ref = page.context.appState.pages.find((p) => p.id === d.factoryId);
		if (!ref || ref.id === page.id) return [];
		const copies = Number(node.properties.multiplier) || 0;
		return pagePower(ref, new Set([page.id])).exports
			.filter((e) => e.mw > 0)
			.map((e) => ({ name: e.name, mw: e.mw * copies }));
	});
	// right edge, below the item output joints (or centred when there are none)
	const powerSlots = $derived.by(() => {
		if (factoryPower.length === 0) return [];
		const outY: number[] = [];
		for (const id of node.children) {
			const j = page.nodes.get(id);
			const p = j?.properties as { type?: string; jointType?: string } | undefined;
			if (p?.type === "resource-joint" && p.jointType === "output") outY.push(j!.position.y);
		}
		const step = 2 * resourceJointNodeRadius + 26;
		const start = outY.length > 0 ? Math.max(...outY) + step : -((factoryPower.length - 1) * step) / 2;
		return factoryPower.map((e, i) => ({ ...e, x: node.size.x / 2, y: start + i * step }));
	});

	$effect(() => node.reorderRecipeJoints(page));

	function onMultiplierChange(value: string, isEnter: boolean) {
		const parsedValue = parseFloatExpr(value, !isEnter);
		if (!isNaN(parsedValue)) {
			node.properties.multiplier = parsedValue;
		}
	}
</script>

<g
	class="recipe-node-view"
	class:selected={isSelected}
	class:highlight-attachable={highlightAttachable}
	class:highlight-hovered={highlightHovered}
	style="--background-color: {node.properties.customColor ?? 'var(--node-background-color)'};"
>
	<rect
		class="background"
		x={-node.size.x / 2}
		y={-node.size.y / 2}
		width={node.size.x}
		height={node.size.y}
	/>
	{#if icon}
		<SfIconView
			icon={icon}
			x={-productionNodeIconSize / 2}
			y={-productionNodeIconSize / 2}
			size={productionNodeIconSize}
		/>
	{/if}
	{#if node.properties.details.type !== "factory-reference"}
		<SvgInput
			x={-productionNodeIconSize / 2}
			y={productionNodeIconSize / 2 - 10}
			width={productionNodeIconSize}
			height={10}
			isEditable={!node.properties.autoMultiplier}
			fontSize={12}
			value={floatToString(node.properties.multiplier, 3)}
			onChange={(value) => onMultiplierChange(value, false)}
			onEnter={(value) => onMultiplierChange(value, true)}
			textAlign="right"
		/>
	{/if}
	{#each powerSlots as s, i (i)}
		<g class="power-joint" transform={`translate(${s.x}, ${s.y})`}>
			<title>{s.name ? `${s.name}: ` : ""}+{formatPower(s.mw)}</title>
			<circle r={resourceJointNodeRadius} />
			<g class="power-icon">
				<SfIconView icon={POWER_ICON} x={-11} y={-11} size={22} quality="min" />
			</g>
			<text class="power-mw" x={resourceJointNodeRadius + 4} y="4">{formatPower(s.mw)}</text>
			{#if s.name}<text class="power-name" x={resourceJointNodeRadius + 4} y="17">{s.name}</text>{/if}
		</g>
	{/each}
	{#if factoryName}
		<foreignObject
			x={-node.size.x / 2 + 12}
			y={productionNodeIconSize / 2}
			width={node.size.x - 24}
			height={node.size.y / 2 - productionNodeIconSize / 2}
			class="factory-name"
		>
			<div>
				{factoryName}
			</div>
		</foreignObject>
	{/if}
	{#if globals.debugShowNodeIds}
		<text
			x="0"
			y="-15"
			text-anchor="middle"
			style="pointer-events: none; font-size: 11px; font-family: monospace;"
		>
			n {node.id}
		</text>
	{/if}
</g>

<style lang="scss">
	.recipe-node-view {
		.background {
			fill: var(--background-color);
			stroke: var(--node-border-color);
			stroke-width: var(--rounded-border-width);
			rx: var(--rounded-border-radius-big);
			ry: var(--rounded-border-radius-big);
			transition: stroke 0.1s ease-in-out;
		}

		&:where(:hover, .highlight-attachable):not(:where(.selected, .highlight-hovered)) {
			.background {
				stroke: var(--node-border-hover-color);
			}
		}

		&:where(.selected, .highlight-hovered) {
			.background {
				stroke: var(--node-border-selected-color);
			}
		}
	}

	.power-joint {
		circle {
			fill: var(--node-background-color);
			stroke: #e5b93a;
			stroke-width: 2;
		}
		.power-mw {
			font-size: 11px;
			font-weight: 600;
			fill: #e5b93a;
		}
		.power-name {
			font-size: 10px;
			fill: currentColor;
			opacity: 0.85;
		}
	}
	/* grey game stencil -> power yellow */
	.power-icon {
		filter: brightness(0) saturate(100%) invert(78%) sepia(43%) saturate(756%) hue-rotate(358deg) brightness(95%) contrast(88%);
	}
	.factory-name {
		pointer-events: none;
		overflow: hidden;

		div {
			text-align: center;
			font-size: 11px;
			line-break: anywhere;
		}
	}
</style>
