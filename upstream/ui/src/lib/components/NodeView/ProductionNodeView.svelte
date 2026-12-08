<script lang="ts">
	import { satisfactoryDatabase } from "$lib/satisfactoryDatabase";
	import { productionNodeIconSize } from "$lib/datamodel/constants";
	import SfIconView from "../SFIconView.svelte";
	import SvgInput from "../SvgInput.svelte";
	import { floatToString, formatPower, parseFloatExpr } from "$lib/utilties";
	import { generatorPower, linkGenerators, outputOfGenerator, pagePower, powerConnectorSlots, powerOutputs, POWER_ICON } from "$lib/community/power";
	import { t } from "$lib/community/i18n.svelte";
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
	// example.com: power connectors on the right edge – the outputs of a used factory page, or the power of a generator
	// (yellow when it feeds a named power output, grey otherwise)
	const powerSlots = $derived.by(() => {
		const d = node.properties.details;
		let entries: { name: string; mw: number; linked: boolean; draggable: boolean }[] = [];
		if (d.type === "factory-reference") {
			entries = factoryPower.map((e) => ({ ...e, linked: true, draggable: false }));
		} else if (d.type === "power-production") {
			const out = outputOfGenerator(page, node.id);
			entries = [{ name: (out?.properties as { name?: string } | undefined)?.name ?? "", mw: generatorPower(node), linked: !!out, draggable: true }];
		}
		const slots = powerConnectorSlots(page, node, entries.length, resourceJointNodeRadius);
		return entries.map((e, i) => ({ ...e, ...slots[i] }));
	});

	// example.com: drag a line from a generator's power connector – drop on a power output to feed it, on free space to
	// create a new power output there
	let linkDrag: { x: number; y: number } | null = $state(null);
	let linkStart: { x: number; y: number } | null = null;

	function pointOf(e: MouseEvent | TouchEvent): { x: number; y: number } {
		const src = "touches" in e ? (e.touches[0] ?? e.changedTouches[0]) : e;
		return page.screenToPageCoords({ x: src.clientX, y: src.clientY });
	}

	function startLink(e: MouseEvent | TouchEvent) {
		if ("button" in e && e.button !== 0) return;
		e.stopPropagation();
		e.preventDefault();
		const p = pointOf(e);
		linkStart = p;
		linkDrag = { x: p.x - node.position.x, y: p.y - node.position.y };
		window.addEventListener("mousemove", moveLink);
		window.addEventListener("touchmove", moveLink, { passive: false });
		window.addEventListener("mouseup", endLink);
		window.addEventListener("touchend", endLink);
	}

	function moveLink(e: MouseEvent | TouchEvent) {
		if ("touches" in e) e.preventDefault();
		const p = pointOf(e);
		linkDrag = { x: p.x - node.position.x, y: p.y - node.position.y };
	}

	function endLink(e: MouseEvent | TouchEvent) {
		window.removeEventListener("mousemove", moveLink);
		window.removeEventListener("touchmove", moveLink);
		window.removeEventListener("mouseup", endLink);
		window.removeEventListener("touchend", endLink);
		const p = pointOf(e);
		const start = linkStart;
		linkDrag = null;
		linkStart = null;
		const target = powerOutputs(page).find((o) => Math.abs(p.x - o.position.x) <= o.size.x / 2 && Math.abs(p.y - o.position.y) <= o.size.y / 2);
		if (target) {
			linkGenerators(page, target, [node.id]);
		} else if (start && Math.hypot(p.x - start.x, p.y - start.y) > 40) {
			const out = page.makeNewNode({ type: "power-output", name: page.name, sources: [] }, { x: p.x + 110, y: p.y });
			linkGenerators(page, out, [node.id]);
		}
	}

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
	{#if linkDrag && powerSlots[0]}
		{@const s0 = powerSlots[0]}
		<path class="power-drag-line" d={`M${s0.x + resourceJointNodeRadius},${s0.y} C${(s0.x + linkDrag.x) / 2},${s0.y} ${(s0.x + linkDrag.x) / 2},${linkDrag.y} ${linkDrag.x},${linkDrag.y}`} />
		<circle class="power-drag-end" cx={linkDrag.x} cy={linkDrag.y} r="5" />
	{/if}
	{#each powerSlots as s, i (i)}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<g
			class="power-joint"
			class:unlinked={!s.linked}
			class:draggable={s.draggable}
			transform={`translate(${s.x}, ${s.y})`}
			onmousedown={s.draggable ? startLink : undefined}
			ontouchstart={s.draggable ? startLink : undefined}
		>
			<title>{s.linked ? `${s.name ? `${s.name}: ` : ""}+${formatPower(s.mw)}` : t("{mw} – zu einem Strom-Ausgang ziehen (oder auf freie Fläche für einen neuen)", { mw: formatPower(s.mw) })}</title>
			<circle r={resourceJointNodeRadius} />
			<g class="power-icon">
				<SfIconView icon={POWER_ICON} x={-11} y={-11} size={22} quality="min" />
			</g>
			<text class="power-mw" x="0" y={resourceJointNodeRadius + 12} text-anchor="middle">{formatPower(s.mw)}</text>
			{#if s.name}<text class="power-name" x="0" y={resourceJointNodeRadius + 24} text-anchor="middle">{s.name}</text>{/if}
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

	.power-drag-line {
		fill: none;
		stroke: #e5b93a;
		stroke-width: 2;
		stroke-dasharray: 6 5;
		pointer-events: none;
	}
	.power-drag-end {
		fill: #e5b93a;
		pointer-events: none;
	}
	.power-joint {
		/* same "+" cursor as the normal resource joints */
		&.draggable :global(:not(:where(text, foreignObject, foreignObject *))) {
			cursor: cell;
		}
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
		&.unlinked {
			circle {
				stroke: var(--node-border-color, #555);
				stroke-dasharray: 4 3;
			}
			.power-mw {
				fill: currentColor;
				opacity: 0.7;
			}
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
