<script lang="ts">
	// Cloudflare Turnstile (bot check) for registration and password reset. Renders explicitly, hands the token to
	// the form (bind:token) and is reset after every attempt (tokens are single-use). Nothing is shown when the
	// site has no Turnstile key configured (session.turnstileSitekey = null).
	import { onDestroy, onMount } from "svelte";
	import { session } from "./session.svelte";
	import { i18n } from "./i18n.svelte";

	interface Props {
		action: "signup" | "forgot";
		token: string;
	}
	let { action, token = $bindable() }: Props = $props();

	let container: HTMLDivElement | undefined = $state();
	let widgetId: string | undefined;
	const w = window as any;

	export function reset() {
		token = "";
		if (widgetId !== undefined) w.turnstile?.reset(widgetId);
	}

	function render() {
		if (!container || !session.turnstileSitekey || widgetId !== undefined) return;
		widgetId = w.turnstile.render(container, {
			sitekey: session.turnstileSitekey,
			action,
			language: i18n.lang,
			theme: "auto",
			callback: (t: string) => (token = t),
			"expired-callback": () => (token = ""),
			"error-callback": () => (token = ""),
		});
	}

	onMount(async () => {
		await session.load();
		if (!session.turnstileSitekey) return;
		if (w.turnstile) {
			render();
			return;
		}
		const cbName = `onTurnstileLoad_${action}`;
		w[cbName] = () => {
			render();
			delete w[cbName];
		};
		if (!document.querySelector("script[data-turnstile]")) {
			const script = document.createElement("script");
			script.src = `https://challenges.cloudflare.com/turnstile/v0/api.js?onload=${cbName}&render=explicit`;
			script.async = true;
			script.dataset.turnstile = "1";
			document.head.appendChild(script);
		}
	});

	onDestroy(() => {
		if (widgetId !== undefined) w.turnstile?.remove(widgetId);
	});
</script>

{#if session.turnstileSitekey}
	<div class="turnstile" bind:this={container}></div>
{/if}

<style>
	.turnstile {
		margin: 4px 0 12px;
		min-height: 65px;
	}
</style>
