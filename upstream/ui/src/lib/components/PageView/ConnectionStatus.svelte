<script lang="ts">
    import { EventStream } from "$lib/EventStream.svelte";
	import type { ServerConnection } from "$lib/sync/ServerConnection.svelte";
    import { getContext } from "svelte";
	import { t, tn } from "$lib/community/i18n.svelte";
	import { getColorFromSeed } from "$lib/utilties";

	interface Props {
		serverConnection: ServerConnection;
	}

	const { serverConnection }: Props = $props();

	const eventStream = getContext<EventStream>("event-stream");

	const isConnected = $derived(serverConnection.state === "InRoom");
	const userCount = $derived(serverConnection.otherClients.length);
	// the presence list includes this editor
	const personCount = $derived(Math.max(1, userCount));
	// example.com: other participants by name – click to follow them
	const others = $derived(serverConnection.otherClients.filter((c) => c.userId !== serverConnection.ownUserId));
	function toggleFollow(userId: string, e: Event) {
		e.stopPropagation();
		serverConnection.followUserId = serverConnection.followUserId === userId ? null : userId;
	}

	function openConnectionOverlay() {
		eventStream.emit({
			type: "showConnectionOverlay",
		})
	}
</script>

{#if isConnected && serverConnection.outOfSync}
	<!-- example.com: this editor's page list differs from the session's -->
	<div class="out-of-sync" role="alert">
		<span>{t("Deine Seiten weichen von der gemeinsamen Sitzung ab.")}</span>
		<button type="button" onclick={() => serverConnection.resync()}>{t("Neu synchronisieren")}</button>
	</div>
{/if}

{#if isConnected}
	<div class="connection-status-row">
		{#each others as c (c.userId)}
			<button
				type="button"
				class="follow-chip"
				class:active={serverConnection.followUserId === c.userId}
				style="--chip-color: {getColorFromSeed(c.userId)}"
				title={serverConnection.followUserId === c.userId ? t("Nicht mehr folgen") : t("Folgen: Ansicht und Seite dieser Person übernehmen")}
				onclick={(e) => toggleFollow(c.userId, e)}
			>👁 {serverConnection.names[c.userId] ?? c.userId}</button>
		{/each}
		<div class="connection-status" onclick={openConnectionOverlay}>
			<span class="status-dot"></span>
			<span>{tn(personCount, "{n} Person", "{n} Personen")}</span>
		</div>
	</div>
{/if}

<style lang="scss">
	.connection-status-row {
		position: absolute;
		bottom: 10px;
		right: 10px;
		display: flex;
		align-items: center;
		gap: 6px;
	}
	.follow-chip {
		padding: 3px 8px;
		font-size: 12px;
		background-color: var(--toolbar-background-color);
		border: 2px solid var(--chip-color);
		border-radius: 999px;
		color: inherit;
		cursor: pointer;
		&.active {
			background-color: var(--chip-color);
			color: #111;
		}
	}
	.connection-status {
		display: flex;
		align-items: center;
		gap: 6px;
		padding: 4px 6px;
		background-color: var(--toolbar-background-color);
		border: 2px solid var(--toolbar-border-color);
		border-radius: var(--rounded-border-radius);
		font-size: 12px;
		user-select: none;
		cursor: pointer;
	}

	.out-of-sync {
		position: absolute;
		bottom: 84px;
		right: 10px;
		max-width: 300px;
		display: flex;
		flex-direction: column;
		align-items: flex-start;
		gap: 8px;
		padding: 10px 12px;
		background-color: var(--toolbar-background-color);
		border: 2px solid var(--danger-color);
		border-radius: var(--rounded-border-radius);
		font-size: 13px;
		z-index: 5;

		button {
			padding: 4px 10px;
			border-radius: var(--rounded-border-radius);
			border: 1px solid var(--primary);
			background-color: var(--primary);
			color: white;
			cursor: pointer;
		}
	}

	.status-dot {
		width: 8px;
		height: 8px;
		border-radius: 50%;
		background-color: var(--connection-status-color);
	}
</style>
