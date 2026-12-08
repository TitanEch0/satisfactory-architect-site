<script lang="ts">
	import { t } from "$lib/community/i18n.svelte";
	import { getContext, onDestroy, onMount } from "svelte";
	import UserEvents, { type CursorEvent, type DragEvent } from "../UserEvents.svelte";
	import { isNodeSelectable, isNodeDraggable, isNodeDeletable, getNodeRadius, isResourceNodeSplittable } from "../../datamodel/nodeTypeProperties.svelte";
	import ResourceJointNodeView from "./ResourceJointNodeView.svelte";
	import type { ContextMenuItem, EventStream } from "$lib/EventStream.svelte";
	import { assertUnreachable } from "$lib/utilties";
	import { gridSize } from "../../datamodel/constants";
	import ProductionNodeView from "./ProductionNodeView.svelte";
	import SplitterMergerNodeView from "./SplitterMergerNodeView.svelte";
	import type { GraphNode, GraphNodeProductionProperties, GraphNodeResourceJointProperties, GraphNodeSplitterMergerProperties, GraphNodeTextNoteProperties, GraphNodePowerOutputProperties, JointDragType } from "../../datamodel/GraphNode.svelte";
	import { blockStateChanges, globals, unblockStateChanges } from "../../datamodel/globals.svelte";
	import TextNoteNodeView from "./TextNoteNodeView.svelte";
	import PowerOutputNodeView from "$lib/community/PowerOutputNodeView.svelte";
	import { clockPercent, supportsClock, wholeMachinesClock } from "$lib/community/clock";
	import { connectConsumers, createOutputFor, isConsumer, isGenerator, linkGenerators, outputOfGenerator, powerOutputs, powerSources, samePowerSource } from "$lib/community/power";
	import { type ServerConnection } from "$lib/sync/ServerConnection.svelte";
	
	interface Props {
		node: GraphNode;
	}
	const { node }: Props = $props();

	const serverConnection: ServerConnection = node.context.appState.serverConnection;
	const commandQueue = serverConnection.dispatchCommandQueue;
	commandQueue.watchNodeOrEdgeChange(() => node);

	const eventStream = getContext<EventStream>("event-stream");
	const page = $derived(node.context.page);
	
	const isSelectable = isNodeSelectable(node);
	const isDraggable = isNodeDraggable(node);
	const isSelected = $derived(page.selectedNodes.has(node.id));
	const isDeletable = isNodeDeletable(node);
	const isResourceSplittable = isResourceNodeSplittable(node);
	
	const position = $derived(node.getAbsolutePosition(page));
	
	const isMovingResourceJoint = node.properties.type === "resource-joint" && node.properties.jointDragType !== undefined;
	const jointDragType = isMovingResourceJoint ? node.properties.jointDragType! : null;
	const dragOwnerUserId = isMovingResourceJoint ? (node.properties as GraphNodeResourceJointProperties).dragOwnerUserId : null;
	// Only allow interactions if we are the drag owner (or no owner is set for local-only drags)
	const isOwnDrag = $derived(
		!dragOwnerUserId || serverConnection.ownUserId === dragOwnerUserId
	);
	const enableEvents = $derived(
		(page.userEventsPriorityNodeId ? page.userEventsPriorityNodeId === node.id : true) && isOwnDrag
	);
	// svelte-ignore state_referenced_locally
	let dragStartPoint = $state(isMovingResourceJoint ? position : null);
	let newNodeDragHasFinished = $state(false);
	let enableWindowClick = $state(false);
	let ownerCheckInterval: number | null = null;

	const contextMenuItems = $derived.by(() => {
		const items: ContextMenuItem[] = [];
		const selectedCount = page.selectedNodes.size;
		if (isDeletable) {
			if (isSelected && (selectedCount > 1 || !page.selectedNodes.has(node.id))) {
				items.push({
					label: t("{n} Knoten löschen", { n: selectedCount }),
					icon: "delete",
					hint: "Del",
					onClick: () => page.removeSelectedNodes(),
				});
			} else {
				items.push({
					label: t("Knoten löschen"),
					icon: "delete",
					hint: "Del",
					onClick: () => page.removeNode(node.id),
				});
			}
		}
		if (isSelected) {
			items.push({
				label: selectedCount === 1 ? t("Knoten kopieren") : t("{n} Knoten kopieren", { n: selectedCount }),
				icon: "copy",
				hint: "Ctrl+C",
				onClick: () => page.copyOrCutSelection("copy"),
			});
			items.push({
				label: selectedCount === 1 ? t("Knoten ausschneiden") : t("{n} Knoten ausschneiden", { n: selectedCount }),
				icon: "cut",
				hint: "Ctrl+X",
				onClick: () => page.copyOrCutSelection("cut"),
			});
		}
		let supportsNewIncomingConnection = false;
		let supportsNewOutgoingConnection = false;
		if (node.properties.type === "resource-joint" && node.properties.locked) {
			if (node.properties.jointType === "output") {
				supportsNewOutgoingConnection = true;
			} else if (node.properties.jointType === "input") {
				supportsNewIncomingConnection = true;
			}
		} else if (node.properties.type === "splitter" || node.properties.type === "merger") {
			const edges = node.edges.values().map(id => page.edges.get(id)).filter(e => e !== undefined);
			let incomingCount = 0;
			let outgoingCount = 0;
			for (const edge of edges) {
				if (edge.startNodeId === node.id) {
					outgoingCount++;
				} else if (edge.endNodeId === node.id) {
					incomingCount++;
				}
			}
			if (node.properties.type === "splitter") {
				supportsNewIncomingConnection = incomingCount === 0;
				supportsNewOutgoingConnection = true;
			} else if (node.properties.type === "merger") {
				supportsNewIncomingConnection = true;
				supportsNewOutgoingConnection = outgoingCount === 0;
			} else {
				assertUnreachable(node.properties.type);
			}
		}
		if (supportsNewIncomingConnection) {
			items.push({
				label: t("Eingehende Verbindung hinzufügen"),
				icon: "arrow-right-base-right",
				onClick: startNewIncomingConnection,
			});
		}
		if (supportsNewOutgoingConnection) {
			items.push({
				label: t("Ausgehende Verbindung hinzufügen"),
				icon: "arrow-right-base-left",
				onClick: startNewOutgoingConnection,
			});
		}
		if (node.properties.type === "production" && node.properties.details.type === "factory-reference") {
			items.push({
				label: t("Ein-/Ausgänge aktualisieren"),
				icon: "refresh",
				onClick: node.updateExternalFactoryJoints.bind(node),
			});
		}
		// example.com: generators feed a named power output (one output per grid)
		if (isGenerator(node)) {
			const targets = isSelected && selectedCount > 1
				? [...page.selectedNodes].map((id) => page.nodes.get(id)).filter((n): n is GraphNode => isGenerator(n))
				: [node];
			const ids = targets.map((g) => g.id);
			const current = outputOfGenerator(page, node.id);
			items.push({
				label: targets.length > 1 ? t("Neuer Strom-Ausgang für {n} Kraftwerke", { n: targets.length }) : t("Neuer Strom-Ausgang für dieses Kraftwerk"),
				icon: "power",
				onClick: () => createOutputFor(page, targets, page.name),
			});
			for (const out of powerOutputs(page)) {
				const name = (out.properties as GraphNodePowerOutputProperties).name || t("ohne Namen");
				const linked = targets.every((g) => outputOfGenerator(page, g.id) === out);
				items.push({
					label: linked ? t("Liefert an „{name}“ ✓", { name }) : t("Strom an „{name}“ liefern", { name }),
					icon: "power",
					onClick: () => linkGenerators(page, linked ? null : out, ids),
				});
			}
			if (current && targets.length === 1) {
				items.push({
					label: t("Vom Strom-Ausgang trennen"),
					icon: "delete",
					onClick: () => linkGenerators(page, null, ids),
				});
			}
		}
		// example.com: clock speed – whole machines (same throughput, lower clock) or back to 100 %
		if (supportsClock(node.properties)) {
			const machines = (isSelected && selectedCount > 1
				? [...page.selectedNodes].map((id) => page.nodes.get(id)).filter((n): n is GraphNode => !!n && supportsClock(n.properties))
				: [node]).map((n) => n.properties as GraphNodeProductionProperties);
			const rounding = machines.map((p) => [p, wholeMachinesClock(p)] as const).filter(([, c]) => c !== null);
			if (rounding.length > 0) {
				items.push({
					label: t("Ganze Maschinen (Takt anpassen)"),
					icon: "infinity",
					onClick: () => { for (const [p, c] of rounding) p.clockSpeed = c!; },
				});
			}
			if (machines.some((p) => Math.abs(clockPercent(p) - 100) > 1e-6)) {
				items.push({
					label: t("Takt auf 100 % zurücksetzen"),
					icon: "refresh",
					onClick: () => { for (const p of machines) p.clockSpeed = 100; },
				});
			}
		}
		// example.com: buildings take their power from a generator or a power output of a used factory
		if (isConsumer(node)) {
			const targets = isSelected && selectedCount > 1
				? [...page.selectedNodes].map((id) => page.nodes.get(id)).filter((n): n is GraphNode => isConsumer(n))
				: [node];
			const ids = targets.map((n) => n.id);
			const sourceOf = (n: GraphNode) => (n.properties as GraphNodeProductionProperties).powerSource;
			const sources = powerSources(page).slice(0, 12);
			// same name more than once (two generators of one grid, a factory used twice): number them
			const total = new Map<string, number>();
			for (const src of sources) total.set(src.name, (total.get(src.name) ?? 0) + 1);
			const seen = new Map<string, number>();
			for (const src of sources) {
				const k = (seen.get(src.name) ?? 0) + 1;
				seen.set(src.name, k);
				const name = (total.get(src.name) ?? 0) > 1 ? `${src.name} (${k})` : src.name;
				const linked = targets.every((n) => samePowerSource(sourceOf(n), src.ref));
				items.push({
					label: linked ? t("Strom von „{name}“ ✓", { name }) : t("Strom von „{name}“ beziehen", { name }),
					icon: "power",
					onClick: () => connectConsumers(page, linked ? null : src.ref, ids),
				});
			}
			if (targets.some((n) => sourceOf(n))) {
				items.push({
					label: t("Strom-Eingang trennen"),
					icon: "delete",
					onClick: () => connectConsumers(page, null, ids),
				});
			}
		}
		if (node.properties.type === "production") {
			if (node.properties.details.type === "factory-input" || node.properties.details.type === "factory-output") {
				items.push({
					label: node.properties.autoMultiplier ? t("Manuelle Rate") : t("Auto-Rate"),
					icon: "infinity",
					onClick: () => {
						const properties = node.properties as GraphNodeProductionProperties;
						properties.autoMultiplier = !properties.autoMultiplier;
						globals.useAutoRateForFactoryInOutput = properties.autoMultiplier;
					},
				});
			}
			// if (node.properties.details.type === "extraction") {
			// 	const details = node.properties.details;
			// 	items.push({
			// 		label: "Make impure",
			// 		onClick: () => details.purityModifier = 0.5,
			// 	});
			// 	items.push({
			// 		label: "Make normal",
			// 		onClick: () => details.purityModifier = 1,
			// 	});
			// 	items.push({
			// 		label: "Make pure",
			// 		onClick: () => details.purityModifier = 2,
			// 	});
			// }
		}
		return items;
	});

	let dragType: "moveSelf" | "moveSelected" | "moveNewResourceJoint" | null = isMovingResourceJoint ? "moveNewResourceJoint" : null;
	// svelte-ignore state_referenced_locally
	const connectableNodes = isMovingResourceJoint && isOwnDrag ? page.getResourceJointAttachableNodes(node as GraphNode<GraphNodeResourceJointProperties>) : [];
	const indirectlyConnectableNodes = connectableNodes
		.filter(n => n.parentNode)
		.map(n => ({ node: page.nodes.get(n.parentNode!)!, joint: n }))
		.filter(n => n.node);
	
	/**
	 * Cleanup orphaned drag state when the drag owner disconnects.
	 * Multiple users may trigger this cleanup simultaneously, but since they
	 * apply the same non-conflicting modifications, this is safe.
	 */
	function checkDragOwnerConnected(): void {
		if (!dragOwnerUserId) return;
		if (!serverConnection.isUserConnected(dragOwnerUserId)) {
			// Owner disconnected, clean up the orphaned drag state
			page.onResourceJointDragEnd(node);
		}
	}

	onMount(() => {
		// Only highlight attachable nodes for the drag owner
		if (isOwnDrag) {
			for (const n of [...connectableNodes, ...indirectlyConnectableNodes.map(n => n.node)]) {
				page.highlightedNodes.attachable.add(n.id);
			}
		}

		if (jointDragType === "click-to-connect" && isOwnDrag) {
			page.userEventsPriorityNodeId = node.id;
			setTimeout(() => {
				enableWindowClick = true;
			}, 0);
		}

		// Start interval to check if drag owner is still connected
		if (dragOwnerUserId && dragOwnerUserId !== serverConnection.ownUserId) {
			ownerCheckInterval = window.setInterval(checkDragOwnerConnected, 1000);
		}

		if (isMovingResourceJoint) {
			blockStateChanges();
		}
	});
	onDestroy(() => {
		if (page.userEventsPriorityNodeId === node.id) {
			page.userEventsPriorityNodeId = null;
		}
		if (ownerCheckInterval !== null) {
			window.clearInterval(ownerCheckInterval);
			ownerCheckInterval = null;
		}
		if (isMovingResourceJoint) {
			unblockStateChanges();
		}
	});

	function getInRangeJointNode(): GraphNode | null {
		const nodeRadius = getNodeRadius(node);

		let minDistance = Infinity;
		let closestNode: GraphNode | null = null;
		function onCandidate(n: GraphNode, distance: number) {
			if (distance < minDistance) {
				minDistance = distance;
				closestNode = n;
			}
		}

		for (const n of indirectlyConnectableNodes) {
			const nAbsPosition = n.node.getAbsolutePosition(page);
			const xPoints = [
				nAbsPosition.x - n.node.size.x / 2,
				nAbsPosition.x + n.node.size.x / 2,
			];
			const yPoints = [
				nAbsPosition.y - n.node.size.y / 2,
				nAbsPosition.y + n.node.size.y / 2,
			];
			const isInsideWidth = position.x >= xPoints[0] && position.x <= xPoints[1];
			const isInsideHeight = position.y >= yPoints[0] && position.y <= yPoints[1];
			let distances: number[] = [];
			if (isInsideWidth && isInsideHeight) {
				distances.push(0);
			}
			else if (isInsideWidth) {
				distances.push(Math.abs(position.y - yPoints[0]));
				distances.push(Math.abs(position.y - yPoints[1]));
			}
			else if (isInsideHeight) {
				distances.push(Math.abs(position.x - xPoints[0]));
				distances.push(Math.abs(position.x - xPoints[1]));
			}
			distances = distances.filter(d => d < nodeRadius);
			if (distances.length === 0) {
				continue;
			}
			const distance = Math.min(...distances);
			onCandidate(n.joint, distance);
		}
		for (const n of connectableNodes) {
			const nAbsPosition = n.getAbsolutePosition(page);
			const distance = Math.sqrt(
				Math.pow(position.x - nAbsPosition.x, 2) +
				Math.pow(position.y - nAbsPosition.y, 2)
			);
			const otherRadius = getNodeRadius(n);
			if (distance < nodeRadius + otherRadius) {
				onCandidate(n, distance);
			}
		}
		
		return closestNode;
	}

	function startMoveResourceJoint(jointDragType: JointDragType, preferredJointType?: "input" | "output") {
		const ownerUserId = serverConnection.ownUserId;
		let newNode: GraphNode<GraphNodeResourceJointProperties>;
		if (node.properties.type === "resource-joint") {
			newNode = page.startMovingRecipeResourceJoint(node, position, preferredJointType ?? node.properties.jointType, jointDragType, node.properties.resourceClassName, node.properties.layoutOrientation, ownerUserId);
		} else if (node.properties.type === "splitter" || node.properties.type === "merger") {
			const jointType = node.properties.type === "splitter" ? "output" : "input";
			newNode = page.startMovingRecipeResourceJoint(node, position, preferredJointType ?? jointType, jointDragType, node.properties.resourceClassName, undefined, ownerUserId);
		} else {
			throw new Error("Node is not a resource joint or splitter/merger node, cannot start moving resource joint");
		}
		page.clearHighlightedNodes();
	}

	function moveResourceJoint(deltaX: number, deltaY: number) {
		if (node.properties.type !== "resource-joint") {
			return;
		}
		if (newNodeDragHasFinished) {
			return;
		}
		// move node
		page.moveNode(node, deltaX, deltaY);
		// highlight nodes
		page.highlightedNodes.hovered.clear();
		page.highlightedNodes.hovered.add(node.id);
		page.highlightedNodes.hovered.add(node.properties.dragStartNodeId!);
		// snap to in-range joint node
		const inRangeJointNode = getInRangeJointNode();
		if (inRangeJointNode) {
			page.highlightedNodes.hovered.add(inRangeJointNode.id);
			if (inRangeJointNode.parentNode) {
				page.highlightedNodes.hovered.add(inRangeJointNode.parentNode);
			}
			const inRangeNodePos = inRangeJointNode.getAbsolutePosition(page);
			node.position.x = inRangeNodePos.x;
			node.position.y = inRangeNodePos.y;
		}
	}

	function endMoveResourceJoint(e: CursorEvent) {
		if (node.properties.type !== "resource-joint") {
			return;
		}
		if (newNodeDragHasFinished) {
			return;
		}
		page.clearHighlightedNodes();

		const targetNode = getInRangeJointNode();

		if (targetNode) {
			page.connectResourceJoints(node, targetNode);
		}
		else if (dragType === "moveNewResourceJoint") {
			const originalNode = page.nodes.get(node.properties.dragStartNodeId!);
			if (!originalNode) {
				page.onResourceJointDragEnd(node);
				return;
			}
			const dragStartPos = originalNode.getAbsolutePosition(page);
			const dragEndPos = node.getAbsolutePosition(page);
			const dragDistance = Math.sqrt(
				Math.pow(dragEndPos.x - dragStartPos.x, 2) +
				Math.pow(dragEndPos.y - dragStartPos.y, 2)
			);
			if (dragDistance < gridSize) {
				page.onResourceJointDragEnd(node);
			}
			else {
				newNodeDragHasFinished = true;
				const edge = page.edges.get(node.edges.values().next().value || "");
				const isInput = edge?.endNodeId === node.id;
				eventStream.emit({
					type: "showProductionSelector",
					page: page,
					x: e.clientX,
					y: e.clientY,
					autofocus: !e.isTouchEvent,
					requiredInputsClassName: isInput ? node.properties.resourceClassName : undefined,
					requiredOutputsClassName: !isInput ? node.properties.resourceClassName : undefined,
					onSelect: (details) => {
						const point = page.screenToPageCoords({x: e.clientX, y: e.clientY});
						const newNode = page.makeNewNode(details, point);
						let destJoint: GraphNode | null = null;
						for (const jointId of newNode.children) {
							const joint = page.nodes.get(jointId);
							if (!joint || joint.properties.type !== "resource-joint") {
								continue;
							}
							if (joint.properties.resourceClassName !== (node.properties as GraphNodeResourceJointProperties).resourceClassName) {
								continue;
							}
							destJoint = joint;
							break;
						}
						if (!destJoint) {
							destJoint = newNode;
						}
						for (const edgeId of node.edges) {
							const edge = page.edges.get(edgeId);
							if (!edge) {
								continue;
							}
							if (edge.startNodeId === node.id) {
								edge.connectNode(destJoint, "start", page);
							} else {
								edge.connectNode(destJoint, "end", page);
							}
						}
						node.edges.clear();
						page.removeNode(node.id);
						for (let i = 0; i < 5; i++) {
							const destJointPos = destJoint.getAbsolutePosition(page);
							const posDelta = {
								x: node.position.x - destJointPos.x,
								y: node.position.y - destJointPos.y,
							};
							if (posDelta.x === 0 && posDelta.y === 0) {
								break;
							}
							newNode.onDragStart();
							newNode.move(posDelta.x, posDelta.y, 0);
							newNode.reorderRecipeJoints(page);
						}
					},
					onCancel: () => {
						page.onResourceJointDragEnd(node);
					},
				});
			}
		}
		else {
			page.onResourceJointDragEnd(node);
		}
	}

	function onDragStart(e: DragEvent) {
		const point = page.screenToPageCoords({ x: e.cursorEvent.clientX, y: e.cursorEvent.clientY });
		dragStartPoint = point;
		if (isSelected) {
			dragType = "moveSelected";
			page.startMovingSelectedNodes();
		} else {
			dragType = "moveSelf";
			page.startMovingNode(node);
		}
	}

	function onDrag(e: DragEvent) {
		const point = page.screenToPageCoords({ x: e.cursorEvent.clientX, y: e.cursorEvent.clientY });
		const deltaX = point.x - dragStartPoint!.x;
		const deltaY = point.y - dragStartPoint!.y;
		if (dragType === "moveSelected") {
			page.moveSelectedNodes(deltaX, deltaY);
		} else if (dragType === "moveSelf") {
			page.moveNode(node, deltaX, deltaY);
		}
	}

	function onDragEnd(e: DragEvent) {
		dragType = null;
	}

	function onSplitResourceStart(event: CursorEvent) {
		startMoveResourceJoint("drag-to-connect");
	}

	function onCursorMove(event: CursorEvent) {
		const point = page.screenToPageCoords({ x: event.clientX, y: event.clientY });
		const deltaX = point.x - dragStartPoint!.x;
		const deltaY = point.y - dragStartPoint!.y;
		moveResourceJoint(deltaX, deltaY);
	}

	function startNewIncomingConnection() {
		startMoveResourceJoint("click-to-connect", "input");
	}

	function startNewOutgoingConnection() {
		startMoveResourceJoint("click-to-connect", "output");
	}

	function onClick(event: CursorEvent) {
		if (isSelectable) {
			if (event.hasShiftKey) {
				page.toggleNodeSelection(node);
			} else if (!isSelected) {
				page.clearAllSelection();
				page.selectNode(node);
			}
		}
	}

	function onContextMenu(event: MouseEvent) {
		event.preventDefault();
		eventStream.emit({
			type: "showContextMenu",
			x: event.clientX,
			y: event.clientY,
			items: contextMenuItems,
		});
	}
</script>

<UserEvents
	id="Node {node.id}"
	onDragStart={enableEvents && isDraggable ? onDragStart : null}
	onDrag={enableEvents && isDraggable ? onDrag : null}
	onDragEnd={enableEvents && isDraggable ? onDragEnd : null}
	onClick={enableEvents && isSelectable ? onClick : null}
	onWindowClick={enableEvents && enableWindowClick ? endMoveResourceJoint : null}
	onCursorDown={enableEvents && isResourceSplittable ? onSplitResourceStart : null}
	onCursorMove={enableEvents && jointDragType ? onCursorMove : null}
	onWindowCursorUp={enableEvents && jointDragType === "drag-to-connect" ? endMoveResourceJoint : null}
	onContextMenu={enableEvents && contextMenuItems.length > 0 ? onContextMenu : null}
>
	{#snippet children({ listeners })}
		<g
			{...listeners}
			transform={`translate(${position.x}, ${position.y})`}
			data-node-id={node.id}
			data-node-type={node.properties.type}
		>
			{#if node.properties.type === "production"}
				<ProductionNodeView node={node as GraphNode<GraphNodeProductionProperties>} />
			{:else if node.properties.type === "resource-joint"}
				<ResourceJointNodeView node={node as GraphNode<GraphNodeResourceJointProperties>} />
			{:else if node.properties.type === "splitter" || node.properties.type === "merger"}
				<SplitterMergerNodeView node={node as GraphNode<GraphNodeSplitterMergerProperties>} />
			{:else if node.properties.type === "text-note"}
				<TextNoteNodeView node={node as GraphNode<GraphNodeTextNoteProperties>} />
			{:else if node.properties.type === "power-output"}
				<PowerOutputNodeView node={node as GraphNode<GraphNodePowerOutputProperties>} />
			{:else}
				<circle
					class="node-view"
					cx={-10}
					cy={-10}
					r="20"
					fill="red"
				/>
			{/if}
		</g>
	{/snippet}
</UserEvents>
