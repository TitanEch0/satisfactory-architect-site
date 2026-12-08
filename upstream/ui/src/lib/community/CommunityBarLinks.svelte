<script lang="ts">
	// Links on the right of the editor's pages bar: saved-factory status, community list, account.
	import { session } from "./session.svelte";
	import { i18n, t } from "./i18n.svelte";
	import { changelogSeen, latestChangelogId } from "./changelog";
	import { onMount } from "svelte";
	import { tour } from "./tour.svelte";

	// "App installieren": the browser offers it once the page qualifies as an installable app (manifest + service worker)
	let installPrompt: any = $state(null);
	onMount(() => {
		const onPrompt = (e: Event) => {
			e.preventDefault();
			installPrompt = e;
		};
		const onInstalled = () => (installPrompt = null);
		window.addEventListener("beforeinstallprompt", onPrompt);
		window.addEventListener("appinstalled", onInstalled);
		return () => {
			window.removeEventListener("beforeinstallprompt", onPrompt);
			window.removeEventListener("appinstalled", onInstalled);
		};
	});

	async function install() {
		if (!installPrompt) return;
		installPrompt.prompt();
		await installPrompt.userChoice.catch(() => null);
		installPrompt = null;
	}
</script>

<div class="community-links">
	{#if installPrompt}
		<button class="link" onclick={install} title={t("Als App installieren – startet schneller und der Editor funktioniert auch offline")}>⬇ {t("App installieren")}</button>
	{/if}
	<a class="link" href="/changelog" data-sveltekit-reload title={t("Was ist neu? Alle Änderungen gegenüber dem Original")}>
		{t("Changelog")}{#if changelogSeen.value < latestChangelogId}<span class="dot" aria-label={t("neu")}></span>{/if}
	</a>
	<a class="link" href="/factories" data-sveltekit-reload>{t("Community")}</a>
	{#if session.user}
		{#if session.feedUnread > 0}
			<a class="link" href="/feed" data-sveltekit-reload title={t("Neues von Leuten, denen du folgst")}>{t("Feed")} <span class="badge">{session.feedUnread > 99 ? "99+" : session.feedUnread}</span></a>
		{/if}
		<a class="link" href="/benachrichtigungen" data-sveltekit-reload title={t("Benachrichtigungen")} aria-label={t("Benachrichtigungen")}>
			🔔{#if session.notificationsUnread > 0}<span class="badge">{session.notificationsUnread > 99 ? "99+" : session.notificationsUnread}</span>{/if}
		</a>
		<a class="link" href="/konto" data-sveltekit-reload title={t("Meine Factories")}>{session.user.username}</a>
	{:else if session.loaded}
		<a class="link" href="/anmelden?next=%2F" data-sveltekit-reload>{t("Anmelden")}</a>
	{/if}
	<button class="link" title={t("Einführungstour starten")} aria-label={t("Einführungstour starten")} onclick={() => tour.start()}>?</button>
	<button class="link lang" title={t("Sprache wechseln")} onclick={() => session.setLang(i18n.lang === "de" ? "en" : "de")}>{i18n.lang === "de" ? "EN" : "DE"}</button>
</div>

<style lang="scss">
	.community-links {
		display: flex;
		align-items: center;
		gap: 2px;
		margin-right: 8px;
		flex-shrink: 0;
	}
	.dot {
		display: inline-block;
		width: 6px;
		height: 6px;
		margin-left: 3px;
		border-radius: 50%;
		background-color: var(--primary);
		vertical-align: super;
	}
	.badge {
		display: inline-block;
		min-width: 16px;
		padding: 0 4px;
		border-radius: 999px;
		background-color: var(--primary);
		color: var(--button-primary-text-color);
		font-size: 0.75em;
		font-weight: 700;
		text-align: center;
	}
	.link {
		padding: 3px 8px;
		border-radius: 4px;
		color: var(--text);
		text-decoration: none;
		font-size: 0.9em;
		white-space: nowrap;

		&:hover {
			background-color: var(--pages-bar-button-hover-background-color);
		}
	}
</style>
