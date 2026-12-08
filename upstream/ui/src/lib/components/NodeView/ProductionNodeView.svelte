<script lang="ts">
	import { satisfactoryDatabase } from "$lib/satisfactoryDatabase";
	import { productionNodeIconSize } from "$lib/datamodel/constants";
	import SfIconView from "../SFIconView.svelte";
	import SvgInput from "../SvgInput.svelte";
	import { floatToString, formatPower, parseFloatExpr } from "$lib/utilties";
	import {
		connectConsumers, consumerPower, exportPool, factoryPowerExports, generatorFree, generatorPower, isConsumer, linkGenerators,
		outputOfGenerator, poolBreakdown, powerConnectorSlots, signedPower, powerOutputs, powerSources, sourceLoad, sourceOfConsumer, POWER_ICON,
	} from "$lib/community/power";
	import type { PowerSourceRef } from "../../datamodel/GraphNode.svelte";
	import { getContext } from "svelte";
	import { clockPercent, formatClock, machineCount, supportsClock } from "$lib/community/clock";
	import type { EventStream } from "$lib/EventStream.svelte";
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

	// community: power connectors. Right edge: the power outputs of a used factory page, or the power of a generator
	// (yellow when it feeds a power output or buildings, grey otherwise). Left edge: the power input of a building.
	// Lines are dragged between them like between item joints.
	const R = resourceJointNodeRadius;

	// what every source has left: a power output is one pool shared by its own page and every page that uses it as a
	// factory, so the same number shows wherever it appears
	const powerSlots = $derived.by(() => {
		const d = node.properties.details;
		let entries: { ref: PowerSourceRef; name: string; mw: number; load: number; free: number; breakdown: string; linked: boolean; generator: boolean }[] = [];
		if (d.type === "factory-reference") {
			const source = page.context.appState.pages.find((p) => p.id === d.factoryId);
			entries = factoryPowerExports(page, node).map((e) => {
				const ref = { node: node.id, output: e.nodeId };
				const load = sourceLoad(page, ref);
				const pool = source ? exportPool(source, e.nodeId) : undefined;
				return {
					ref, name: e.name, mw: e.mw, load,
					free: pool?.free ?? e.mw - load,
					breakdown: pool && source ? poolBreakdown(pool, source, page.id) : "",
					linked: true, generator: false,
				};
			});
		} else if (d.type === "power-production") {
			const out = outputOfGenerator(page, node.id);
			const ref = { node: node.id };
			const load = sourceLoad(page, ref);
			const mw = generatorPower(node);
			const pool = out ? exportPool(page, out.id) : undefined;
			entries = [{
				ref, name: (out?.properties as { name?: string } | undefined)?.name ?? "", mw, load,
				free: generatorFree(page, node),
				breakdown: pool ? poolBreakdown(pool, page, page.id) : "",
				linked: !!out || load > 0, generator: true,
			}];
		}
		const slots = powerConnectorSlots(page, node, entries.length, R);
		return entries.map((e, i) => ({ ...e, ...slots[i] }));
	});

	const powerInput = $derived.by(() => {
		if (!isConsumer(node)) return null;
		const slot = powerConnectorSlots(page, node, 1, R, "input")[0];
		return { ...slot, mw: consumerPower(node), src: sourceOfConsumer(page, node, R) };
	});

	/** S-curve between two connectors (local coordinates), leaving the source to the right, entering the input from the left */
	function curve(sx: number, sy: number, ex: number, ey: number): string {
		const dx = Math.max(60, Math.abs(ex - sx) / 2);
		return `M${sx},${sy} C${sx + dx},${sy} ${ex - dx},${ey} ${ex},${ey}`;
	}

	const inputLine = $derived.by(() => {
		const src = powerInput?.src;
		if (!powerInput || !src) return null;
		return curve(src.x + R - node.position.x, src.y - node.position.y, powerInput.x - R, powerInput.y);
	});

	const eventStream = getContext<EventStream>("event-stream");

	/** click or right-click on the line to this building's power input: menu to remove just this connection */
	function inputLineMenu(e: MouseEvent) {
		e.preventDefault();
		e.stopPropagation();
		eventStream.emit({
			type: "showContextMenu",
			x: e.clientX,
			y: e.clientY,
			items: [{ label: t("Strom-Verbindung entfernen"), icon: "delete", onClick: () => connectConsumers(page, null, [node.id]) }],
		});
	}

	// dragging a line: from a power source (to a building, a power output or free space) or from a power input (to a source)
	type DragKind = { type: "source"; ref: PowerSourceRef; generator: boolean } | { type: "input" };
	let linkDrag: { fx: number; fy: number; x: number; y: number; input: boolean } | null = $state(null);
	let linkStart: { x: number; y: number } | null = null;
	let dragKind: DragKind | null = null;

	function pointOf(e: MouseEvent | TouchEvent): { x: number; y: number } {
		const src = "touches" in e ? (e.touches[0] ?? e.changedTouches[0]) : e;
		return page.screenToPageCoords({ x: src.clientX, y: src.clientY });
	}

	function startLink(e: MouseEvent | TouchEvent, kind: DragKind, from: { x: number; y: number }) {
		if ("button" in e && e.button !== 0) return;
		e.stopPropagation();
		e.preventDefault();
		const p = pointOf(e);
		linkStart = p;
		dragKind = kind;
		const input = kind.type === "input";
		linkDrag = { fx: from.x + (input ? -R : R), fy: from.y, x: p.x - node.position.x, y: p.y - node.position.y, input };
		window.addEventListener("mousemove", moveLink);
		window.addEventListener("touchmove", moveLink, { passive: false });
		window.addEventListener("mouseup", endLink);
		window.addEventListener("touchend", endLink);
	}

	function moveLink(e: MouseEvent | TouchEvent) {
		if ("touches" in e) e.preventDefault();
		if (!linkDrag) return;
		const p = pointOf(e);
		linkDrag = { ...linkDrag, x: p.x - node.position.x, y: p.y - node.position.y };
	}

	function inside(n: { position: { x: number; y: number }; size: { x: number; y: number } }, p: { x: number; y: number }): boolean {
		return Math.abs(p.x - n.position.x) <= n.size.x / 2 && Math.abs(p.y - n.position.y) <= n.size.y / 2;
	}

	/** the building under the point – its power input or its box */
	function consumerAt(p: { x: number; y: number }) {
		for (const n of page.nodes.values()) {
			if (!isConsumer(n)) continue;
			const slot = powerConnectorSlots(page, n, 1, R, "input")[0];
			if (Math.hypot(p.x - n.position.x - slot.x, p.y - n.position.y - slot.y) <= R + 10 || inside(n, p)) return n;
		}
		return undefined;
	}

	/** the power source under the point – a connector, or the nearest connector of the node under the point */
	function sourceAt(p: { x: number; y: number }) {
		const all = powerSources(page, R);
		const dist = (s: { x: number; y: number }) => Math.hypot(p.x - s.x, p.y - s.y);
		const near = all.filter((s) => dist(s) <= R + 10 || inside(s.node, p));
		return near.sort((a, b) => dist(a) - dist(b))[0];
	}

	/** a building that is part of a selection passes the action on to all selected buildings */
	function consumerIds(n: { id: string }): string[] {
		if (!page.selectedNodes.has(n.id)) return [n.id];
		return [...page.selectedNodes].filter((id) => isConsumer(page.nodes.get(id)));
	}

	function endLink(e: MouseEvent | TouchEvent) {
		window.removeEventListener("mousemove", moveLink);
		window.removeEventListener("touchmove", moveLink);
		window.removeEventListener("mouseup", endLink);
		window.removeEventListener("touchend", endLink);
		const p = pointOf(e);
		const start = linkStart;
		const kind = dragKind;
		linkDrag = null;
		linkStart = null;
		dragKind = null;
		if (!kind) return;
		if (kind.type === "input") {
			const src = sourceAt(p);
			if (src) connectConsumers(page, src.ref, consumerIds(node));
			return;
		}
		const consumer = consumerAt(p);
		if (consumer) {
			connectConsumers(page, kind.ref, consumerIds(consumer));
			return;
		}
		if (!kind.generator) return;
		const target = powerOutputs(page).find((o) => inside(o, p));
		if (target) {
			linkGenerators(page, target, [node.id]);
		} else if (start && Math.hypot(p.x - start.x, p.y - start.y) > 40) {
			const out = page.makeNewNode({ type: "power-output", name: page.name, sources: [] }, { x: p.x + 110, y: p.y });
			linkGenerators(page, out, [node.id]);
		}
	}

	function sourceTitle(s: { name: string; mw: number; free: number; breakdown: string; linked: boolean }): string {
		if (!s.linked && s.free >= s.mw - 1e-6) return t("{mw} – zu einem Gebäude oder Strom-Ausgang ziehen (oder auf freie Fläche für einen neuen Ausgang)", { mw: formatPower(s.mw) });
		const head = `${s.name ? `${s.name}: ` : ""}${t("{free} frei", { free: signedPower(s.free) })}`;
		const breakdown = s.breakdown ? `\n\n${s.breakdown}` : "";
		return `${head}${breakdown}\n\n${t("Zu einem Gebäude ziehen, um es zu versorgen")}`;
	}

	$effect(() => node.reorderRecipeJoints(page));

	/** community: only real colour values from (shared) factory data go into the style attribute */
	function safeColor(c: string | undefined): string | null {
		return c && /^(#[0-9a-fA-F]{3,8}|(rgb|hsl)a?\([0-9.,%\s]+\))$/.test(c) ? c : null;
	}

	// community: the number on a machine is the machine count; the multiplier behind it is machines × clock speed
	const hasClock = $derived(supportsClock(node.properties));
	const clock = $derived(clockPercent(node.properties));

	function onMultiplierChange(value: string, isEnter: boolean) {
		const parsedValue = parseFloatExpr(value, !isEnter);
		if (!isNaN(parsedValue)) {
			node.properties.multiplier = parsedValue * (clock / 100);
		}
	}
</script>

<g
	class="recipe-node-view"
	class:selected={isSelected}
	class:highlight-attachable={highlightAttachable}
	class:highlight-hovered={highlightHovered}
	style="--background-color: {safeColor(node.properties.customColor) ?? 'var(--node-background-color)'};"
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
			value={floatToString(hasClock ? machineCount(node.properties) : node.properties.multiplier, 3)}
			onChange={(value) => onMultiplierChange(value, false)}
			onEnter={(value) => onMultiplierChange(value, true)}
			textAlign="right"
		/>
	{/if}
	{#if hasClock && Math.abs(clock - 100) > 1e-6}
		<text class="clock-badge" class:over={clock > 100} x={productionNodeIconSize / 2 + 4} y={-productionNodeIconSize / 2 + 2} text-anchor="end">
			<title>{t("Takt {clock} – {n} Maschinen", { clock: formatClock(clock), n: floatToString(machineCount(node.properties), 3) })}</title>
			{Math.round(clock * 10) / 10}%
		</text>
	{/if}
	{#if inputLine}
		<g class="power-link-group">
			<path class="power-link" d={inputLine} />
			<!-- svelte-ignore a11y_no_static_element_interactions, a11y_click_events_have_key_events -->
			<path
				class="power-link-hit"
				d={inputLine}
				onmousedown={(e) => e.stopPropagation()}
				ontouchstart={(e) => e.stopPropagation()}
				onclick={inputLineMenu}
				oncontextmenu={inputLineMenu}
			><title>{t("Klicken, um diese Strom-Verbindung zu entfernen")}</title></path>
		</g>
	{/if}
	{#if linkDrag}
		<path class="power-drag-line" d={linkDrag.input ? curve(linkDrag.x, linkDrag.y, linkDrag.fx, linkDrag.fy) : curve(linkDrag.fx, linkDrag.fy, linkDrag.x, linkDrag.y)} />
		<circle class="power-drag-end" cx={linkDrag.x} cy={linkDrag.y} r="5" />
	{/if}
	{#each powerSlots as s, i (i)}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<g
			class="power-joint draggable"
			class:unlinked={!s.linked}
			transform={`translate(${s.x}, ${s.y})`}
			onmousedown={(e) => startLink(e, { type: "source", ref: s.ref, generator: s.generator }, s)}
			ontouchstart={(e) => startLink(e, { type: "source", ref: s.ref, generator: s.generator }, s)}
		>
			<title>{sourceTitle(s)}</title>
			<circle r={R} />
			<g class="power-icon">
				<SfIconView icon={POWER_ICON} x={-(R - 4)} y={-(R - 4)} size={(R - 4) * 2} quality="min" />
			</g>
			<!-- like the rate of an item joint; only what is still available -->
			<g class="power-mw" class:over={s.free < -1e-6}>
				<SvgInput x={-30} y={11} width={60} height={9} fontSize={11} textAlign="center" value={signedPower(s.free)} />
			</g>
			{#if s.name}<text class="power-name" x="0" y={R + 13} text-anchor="middle">{s.name}</text>{/if}
		</g>
	{/each}
	{#if powerInput}
		{@const pin = powerInput}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<g
			class="power-joint draggable"
			class:unlinked={!pin.src}
			transform={`translate(${pin.x}, ${pin.y})`}
			onmousedown={(e) => startLink(e, { type: "input" }, pin)}
			ontouchstart={(e) => startLink(e, { type: "input" }, pin)}
		>
			<title>{pin.src ? t("Strom von „{name}“: {mw}", { name: pin.src.name, mw: formatPower(pin.mw) }) : t("Braucht {mw} – zu einer Stromquelle ziehen", { mw: formatPower(pin.mw) })}</title>
			<circle r={R} />
			<g class="power-icon">
				<SfIconView icon={POWER_ICON} x={-(R - 4)} y={-(R - 4)} size={(R - 4) * 2} quality="min" />
			</g>
			<g class="power-mw">
				<SvgInput x={-30} y={11} width={60} height={9} fontSize={11} textAlign="center" value={formatPower(pin.mw)} />
			</g>
			{#if pin.src?.name}<text class="power-name" x="0" y={R + 13} text-anchor="middle">{pin.src.name}</text>{/if}
		</g>
	{/if}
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

	.power-link {
		fill: none;
		stroke: #e5b93a;
		stroke-width: 2;
		stroke-dasharray: 6 5;
		opacity: 0.8;
		pointer-events: none;
	}
	.clock-badge {
		font-size: 11px;
		font-weight: 700;
		fill: #7fb8e6;
		paint-order: stroke;
		stroke: var(--node-background-color);
		stroke-width: 3px;
		&.over {
			fill: #f0a040;
		}
	}
	.power-link-hit {
		fill: none;
		stroke: transparent;
		stroke-width: 14;
		pointer-events: stroke;
		cursor: pointer;
	}
	.power-link-group:hover .power-link {
		stroke-dasharray: none;
		stroke-width: 3;
		opacity: 1;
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
			stroke-width: var(--rounded-border-width);
		}
		.power-mw {
			--node-editable-text-color: #e5b93a;
			font-weight: 600;
		}
		.power-mw.over {
			--node-editable-text-color: var(--error-color, #e5533a);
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
				--node-editable-text-color: currentColor;
				opacity: 0.8;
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
