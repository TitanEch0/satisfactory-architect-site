<script lang="ts">
	// example.com: "Strom-Ausgang" – named power output fed by the generator nodes linked to it (right-click a generator:
	// "Strom an … liefern"). Pages that use this page as a factory show the name and the power.
	import type { GraphNode, GraphNodePowerOutputProperties } from "$lib/datamodel/GraphNode.svelte";
	import { isNodeSelectable } from "$lib/datamodel/nodeTypeProperties.svelte";
	import { floatToString, formatPower } from "$lib/utilties";
	import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
	import { t } from "./i18n.svelte";
	import { buildingName } from "./gameNames";
	import { machineCount } from "./clock";
	import { exportPool, generatorPower, linkedGenerators, linkGenerators, poolBreakdown, powerConnectorSlots, POWER_ICON, signedPower } from "./power";
	import SfIconView from "$lib/components/SFIconView.svelte";
	import { getContext } from "svelte";
	import type { EventStream } from "$lib/EventStream.svelte";

	const { node }: { node: GraphNode<GraphNodePowerOutputProperties> } = $props();

	const page = $derived(node.context.page);
	const isSelected = $derived(page.selectedNodes.has(node.id));
	const isSelectable = $derived(isNodeSelectable(node));
	const generators = $derived(linkedGenerators(page, node));
	const gross = $derived(generators.reduce((sum, g) => sum + generatorPower(g), 0));
	// what is still available after this page and every page using it as a factory took their share
	const pool = $derived(exportPool(page, node.id));
	const free = $derived(pool?.free ?? gross);
	const eventStream = getContext<EventStream>("event-stream");

	/** click or right-click on a line: menu to remove just this connection */
	function lineMenu(e: MouseEvent, generatorId: string) {
		e.preventDefault();
		e.stopPropagation();
		eventStream.emit({
			type: "showContextMenu",
			x: e.clientX,
			y: e.clientY,
			items: [{ label: t("Strom-Verbindung entfernen"), icon: "delete", onClick: () => linkGenerators(page, null, [generatorId]) }],
		});
	}

	// "10 × Kohlegenerator, 2 × Treibstoffgenerator"
	const summary = $derived.by(() => {
		const counts = new Map<string, number>();
		for (const g of generators) {
			const p = g.properties;
			if (p.type !== "production" || p.details.type !== "power-production") continue;
			const c = p.details.powerBuildingClassName;
			counts.set(c, (counts.get(c) ?? 0) + machineCount(p));
		}
		return [...counts].map(([c, n]) => `${floatToString(n, 2)} × ${buildingName(c, db.buildings[c]?.displayName ?? c)}`).join(", ");
	});

	// dashed lines from the power connector of each generator to this box (local coordinates)
	const lines = $derived(
		generators.map((g) => {
			const slot = powerConnectorSlots(page, g, 1)[0];
			const sx = g.position.x + slot.x + 18 - node.position.x;
			const sy = g.position.y + slot.y - node.position.y;
			const ex = -node.size.x / 2;
			const mx = (sx + ex) / 2;
			return { id: g.id, d: `M${sx},${sy} C${mx},${sy} ${mx},0 ${ex},0` };
		}),
	);
</script>

{#each lines as l (l.id)}
	<g class="power-link-group">
		<path class="power-link" d={l.d} />
		<!-- svelte-ignore a11y_no_static_element_interactions, a11y_click_events_have_key_events -->
		<path
			class="power-link-hit"
			d={l.d}
			onmousedown={(e) => e.stopPropagation()}
			ontouchstart={(e) => e.stopPropagation()}
			onclick={(e) => lineMenu(e, l.id)}
			oncontextmenu={(e) => lineMenu(e, l.id)}
		><title>{t("Klicken, um diese Strom-Verbindung zu entfernen")}</title></path>
	</g>
{/each}
<g class="power-output" class:selectable={isSelectable} class:selected={isSelected}>
	<rect class="background" x={-node.size.x / 2} y={-node.size.y / 2} width={node.size.x} height={node.size.y} />
	<foreignObject x={-node.size.x / 2} y={-node.size.y / 2} width={node.size.x} height={node.size.y}>
		<div class="content" title={pool ? `${summary}\n\n${poolBreakdown(pool, page, page.id)}` : summary}>
			<span class="bolt power-icon" aria-hidden="true"><SfIconView icon={POWER_ICON} size={30} /></span>
			<div class="text">
				<input
					class="name"
					type="text"
					maxlength="60"
					placeholder={t("Name des Strom-Ausgangs")}
					bind:value={node.properties.name}
					onpointerdown={(e) => e.stopPropagation()}
					onkeydown={(e) => e.stopPropagation()}
				/>
				{#if generators.length > 0}
					<span class="value" class:over={free < -1e-6}>{free < -1e-6 ? signedPower(free) : `+${formatPower(free)}`} · {summary}</span>
				{:else}
					<span class="value none">{t("Kein Kraftwerk angeschlossen – Rechtsklick auf ein Kraftwerk")}</span>
				{/if}
			</div>
		</div>
	</foreignObject>
</g>

<style lang="scss">
	.power-link {
		fill: none;
		stroke: #e5b93a;
		stroke-width: 2;
		stroke-dasharray: 6 5;
		opacity: 0.8;
		pointer-events: none;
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
	.power-output {
		.background {
			fill: var(--node-background-color);
			stroke: #e5b93a;
			stroke-width: var(--rounded-border-width);
			rx: var(--rounded-border-radius-big);
			ry: var(--rounded-border-radius-big);
			transition: stroke 0.1s ease-in-out;
		}
		&.selected .background {
			stroke: var(--node-border-selected-color, var(--primary));
		}
	}
	.content {
		width: 100%;
		height: 100%;
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 6px 10px;
		box-sizing: border-box;
		.bolt {
			display: flex;
			flex: none;
		}
		.power-icon {
			filter: brightness(0) saturate(100%) invert(78%) sepia(43%) saturate(756%) hue-rotate(358deg) brightness(95%) contrast(88%);
		}
		.text {
			flex: 1;
			min-width: 0;
			display: flex;
			flex-direction: column;
			gap: 2px;
		}
		.name {
			width: 100%;
			border: none;
			border-bottom: 1px dashed transparent;
			background: transparent;
			color: inherit;
			font: inherit;
			font-weight: 600;
			font-size: 14px;
			padding: 0;
			&:hover,
			&:focus {
				border-bottom-color: currentColor;
				outline: none;
			}
		}
		.value {
			font-size: 12px;
			color: #e5b93a;
			white-space: nowrap;
			overflow: hidden;
			text-overflow: ellipsis;
			&.over {
				color: var(--error-color, #e5533a);
			}
			&.none {
				opacity: 0.75;
				color: inherit;
				white-space: normal;
				font-size: 11px;
			}
		}
	}
</style>
