<script lang="ts">
	// example.com: push notifications on this device (browser or installed app). Which kinds come as push is set per
	// kind in NotifySettings (column "Push").
	import { onMount } from "svelte";
	import { api } from "./api";
	import { t } from "./i18n.svelte";

	let supported = $state(false);
	let enabled = $state(false);
	let busy = $state(false);
	let error = $state("");
	let denied = $state(false);
	const ios = typeof navigator !== "undefined" && /iPhone|iPad|iPod/.test(navigator.userAgent);
	const standalone = typeof window !== "undefined" && window.matchMedia?.("(display-mode: standalone)").matches;

	async function registration(): Promise<ServiceWorkerRegistration | null> {
		if (!("serviceWorker" in navigator)) return null;
		return (await navigator.serviceWorker.getRegistration()) ?? null;
	}

	onMount(async () => {
		supported = "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
		if (!supported) return;
		denied = Notification.permission === "denied";
		const reg = await registration();
		enabled = !!(await reg?.pushManager.getSubscription());
	});

	function keyBytes(base64url: string): Uint8Array {
		const pad = "=".repeat((4 - (base64url.length % 4)) % 4);
		const raw = atob((base64url + pad).replace(/-/g, "+").replace(/_/g, "/"));
		return Uint8Array.from(raw, (c) => c.charCodeAt(0));
	}

	async function enable() {
		busy = true;
		error = "";
		try {
			const permission = await Notification.requestPermission();
			if (permission !== "granted") {
				denied = permission === "denied";
				error = t("Benachrichtigungen wurden im Browser nicht erlaubt.");
				return;
			}
			const reg = (await registration()) ?? (await navigator.serviceWorker.ready);
			const { key } = await api.pushKey();
			const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) as BufferSource });
			await api.pushSubscribe(sub.toJSON());
			enabled = true;
		} catch (e: any) {
			error = e?.message ?? String(e);
		} finally {
			busy = false;
		}
	}

	async function disable() {
		busy = true;
		error = "";
		try {
			const sub = await (await registration())?.pushManager.getSubscription();
			if (sub) {
				await api.pushUnsubscribe(sub.endpoint).catch(() => null);
				await sub.unsubscribe();
			}
			enabled = false;
		} catch (e: any) {
			error = e?.message ?? String(e);
		} finally {
			busy = false;
		}
	}
</script>

<div class="push">
	<b>{t("Push-Benachrichtigungen auf diesem Gerät")}</b>
	{#if !supported}
		<p class="c-hint">
			{ios && !standalone
				? t("Auf iPhone und iPad gehen Push-Benachrichtigungen nur in der installierten App: im Teilen-Menü „Zum Home-Bildschirm“.")
				: t("Dieser Browser unterstützt keine Push-Benachrichtigungen.")}
		</p>
	{:else}
		<p class="c-hint">{t("Neue Kommentare, Einladungen usw. erscheinen als Mitteilung, auch wenn die Seite nicht offen ist. Welche Arten, stellst du unter „Einzeln einstellen“ in der Spalte „Push“ ein.")}</p>
		{#if denied}<p class="c-hint">{t("Mitteilungen sind für diese Seite im Browser blockiert – erlaube sie in den Website-Einstellungen.")}</p>{/if}
		{#if error}<div class="c-error">{error}</div>{/if}
		{#if enabled}
			<span class="c-chip public">✓ {t("Eingeschaltet")}</span>
			<button class="c-btn small" type="button" disabled={busy} onclick={disable}>{t("Ausschalten")}</button>
		{:else}
			<button class="c-btn small primary" type="button" disabled={busy || denied} onclick={enable}>{t("Einschalten")}</button>
		{/if}
	{/if}
</div>

<style lang="scss">
	.push {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px;
		margin: 10px 0;
		padding: 10px;
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius);
		b {
			width: 100%;
		}
		p {
			width: 100%;
			margin: 0;
		}
	}
</style>
