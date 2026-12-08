<script lang="ts">
	// Text chat in a shared session (messages go through our collaboration server and are not stored permanently).
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { ServerConnectionState, type SaChatMessage } from "$lib/sync/ServerConnection.svelte";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";
	import { tick, untrack } from "svelte";

	interface Props {
		app: AppState;
	}
	const { app }: Props = $props();
	const connection = app.serverConnection;

	let open = $state(false);
	let messages: SaChatMessage[] = $state([]);
	let unread = $state(0);
	let text = $state("");
	let list: HTMLUListElement | undefined = $state();

	const inRoom = $derived(connection.state === ServerConnectionState.InRoom);

	connection.onChatMessage = async (event) => {
		if (event.type === "sa_chat_history") {
			messages = event.messages;
		} else {
			messages = [...messages, event.message].slice(-100);
			if (!open && event.message.u !== session.user?.id) unread++;
		}
		await tick();
		list?.scrollTo({ top: list.scrollHeight });
	};

	// entering a room: load its recent messages; leaving: clear
	$effect(() => {
		if (inRoom) {
			untrack(() => connection.sendChat({ type: "sa_chat_history" }));
		} else {
			messages = [];
			unread = 0;
		}
	});

	async function toggle() {
		open = !open;
		if (open) {
			unread = 0;
			await tick();
			list?.scrollTo({ top: list.scrollHeight });
		}
	}

	function send() {
		const msg = text.trim();
		if (!msg) return;
		connection.sendChat({ type: "sa_chat", text: msg });
		text = "";
	}

	function time(at: number): string {
		return new Date(at * 1000).toLocaleTimeString(undefined, { hour: "2-digit", minute: "2-digit" });
	}
</script>

{#if inRoom}
	<div class="chat" class:open>
		{#if open}
			<div class="panel">
				<div class="head">
					<strong>{t("Chat")}</strong>
					<span class="hint">{t("Nur für die Teilnehmer, wird nicht dauerhaft gespeichert.")}</span>
					<button class="close" onclick={toggle} aria-label={t("Schließen")}>✕</button>
				</div>
				<ul bind:this={list}>
					{#each messages as m, i (i)}
						<li class:mine={m.u === session.user?.id}>
							<span class="meta">{m.n} · {time(m.at)}</span>
							<span class="text">{m.text}</span>
						</li>
					{:else}
						<li class="empty">{t("Noch keine Nachrichten.")}</li>
					{/each}
				</ul>
				<form onsubmit={(e) => { e.preventDefault(); send(); }}>
					<input maxlength="500" bind:value={text} placeholder={t("Nachricht…")} onkeydown={(e) => e.stopPropagation()} />
					<button disabled={!text.trim()}>{t("Senden")}</button>
				</form>
			</div>
		{:else}
			<button class="toggle" onclick={toggle}>💬 {t("Chat")}{#if unread > 0}<span class="badge">{unread}</span>{/if}</button>
		{/if}
	</div>
{/if}

<style lang="scss">
	.chat {
		position: fixed;
		/* left of the session status ("2 Users", bottom right of the page view, 10px above the pages bar) */
		right: 96px;
		bottom: 37px;
		z-index: 900;
	}
	.toggle {
		padding: 6px 12px;
		border-radius: 999px;
		background-color: var(--popup-background-color);
		border: 1px solid var(--primary);
		color: var(--text);
		box-shadow: var(--shadow-medium);
		cursor: pointer;
	}
	.badge {
		margin-left: 6px;
		padding: 0 6px;
		border-radius: 999px;
		background-color: var(--primary);
		color: var(--button-primary-text-color, #000);
		font-size: 0.8em;
		font-weight: 700;
	}
	.panel {
		width: min(340px, calc(100vw - 110px));
		height: 380px;
		display: flex;
		flex-direction: column;
		background-color: var(--popup-background-color);
		border: 1px solid var(--background-300, #444);
		border-radius: var(--rounded-border-radius-big);
		box-shadow: var(--shadow-medium);
		overflow: hidden;
	}
	.head {
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 8px 10px;
		border-bottom: 1px solid var(--background-300, #444);
		.hint {
			flex: 1;
			font-size: 0.72em;
			opacity: 0.6;
		}
		.close {
			background: none;
			border: none;
			color: inherit;
			cursor: pointer;
		}
	}
	ul {
		flex: 1;
		overflow-y: auto;
		list-style: none;
		margin: 0;
		padding: 8px 10px;
		display: flex;
		flex-direction: column;
		gap: 6px;
	}
	li {
		display: flex;
		flex-direction: column;
		max-width: 85%;
		&.mine {
			align-self: flex-end;
			text-align: right;
		}
		&.empty {
			opacity: 0.6;
			max-width: none;
			text-align: center;
			align-self: stretch;
		}
	}
	.meta {
		font-size: 0.72em;
		opacity: 0.6;
	}
	.text {
		white-space: pre-wrap;
		overflow-wrap: anywhere;
		padding: 4px 8px;
		border-radius: 8px;
		background-color: rgba(127, 127, 127, 0.15);
	}
	.mine .text {
		background-color: color-mix(in srgb, var(--primary) 30%, transparent);
	}
	form {
		display: flex;
		gap: 6px;
		padding: 8px;
		border-top: 1px solid var(--background-300, #444);
		input {
			flex: 1;
			min-width: 0;
			padding: 5px 8px;
			border-radius: 6px;
			border: 1px solid var(--background-300, #555);
			background: transparent;
			color: inherit;
		}
		button {
			padding: 5px 10px;
			border-radius: 6px;
			border: none;
			background-color: var(--primary);
			color: var(--button-primary-text-color, #000);
			cursor: pointer;
			&:disabled {
				opacity: 0.5;
			}
		}
	}
</style>
