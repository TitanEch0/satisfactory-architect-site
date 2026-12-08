<script lang="ts">
	import { page } from "$app/state";
	import { goto } from "$app/navigation";
	import { session } from "$lib/community/session.svelte";
	import { i18n, t } from "$lib/community/i18n.svelte";
	import { changelogSeen, latestChangelogId } from "$lib/community/changelog";
	import { darkTheme } from "$lib/datamodel/globals.svelte";
	import { onMount, type Snippet } from "svelte";

	const { children }: { children: Snippet } = $props();

	onMount(() => {
		session.load();
	});

	$effect(() => {
		document.documentElement.classList.toggle("dark-theme", darkTheme.value);
		document.documentElement.classList.toggle("light-theme", !darkTheme.value);
	});

	function active(path: string) {
		return page.url.pathname === path || page.url.pathname.startsWith(path + "/");
	}

	async function logout() {
		await session.logout();
		goto("/factories");
	}
</script>

<div class="community">
	<header>
		<div class="inner">
			<a class="brand" href="/" data-sveltekit-reload title={t("Zum Editor")}>
				<img src="/favicon.png" alt="" width="26" height="26" />
				<span>Satisfactory Architect</span>
			</a>
			<nav>
				<a href="/" data-sveltekit-reload>{t("Editor")}</a>
				<a href="/factories" class:active={active("/factories") || active("/f")}>{t("Community-Factories")}</a>
				<a href="/challenges" class:active={active("/challenges")}>{t("Challenges")}</a>
				{#if session.user}
					<a href="/feed" class:active={active("/feed")} title={t("Neues von Leuten, denen du folgst")}>
						{t("Feed")}{#if session.feedUnread > 0}<span class="badge">{session.feedUnread > 99 ? "99+" : session.feedUnread}</span>{/if}
					</a>
					<a href="/konto" class:active={active("/konto")}>{t("Meine Factories")}</a>
					<a href="/benachrichtigungen" class="bell" class:active={active("/benachrichtigungen")} title={t("Benachrichtigungen")} aria-label={t("Benachrichtigungen")}>
						🔔{#if session.notificationsUnread > 0}<span class="badge">{session.notificationsUnread > 99 ? "99+" : session.notificationsUnread}</span>{/if}
					</a>
					{#if session.user.is_admin}
						<a href="/admin" class:active={active("/admin")}>{t("Admin")}</a>
					{/if}
					<button class="logout" onclick={logout} title="{t("Abmelden")} ({session.user.username})">{t("Abmelden")}</button>
				{:else if session.loaded}
					<a href={`/anmelden?next=${encodeURIComponent(page.url.pathname + page.url.search)}`} class:active={active("/anmelden")}>{t("Anmelden")}</a>
				{/if}
				<a href="/changelog" class="changelog" class:active={active("/changelog")} title={t("Was ist neu? Alle Änderungen gegenüber dem Original")}>
					{t("Changelog")}{#if changelogSeen.value < latestChangelogId}<span class="dot" aria-label={t("neu")}></span>{/if}
				</a>
				<button class="lang" title={t("Sprache wechseln")} onclick={() => session.setLang(i18n.lang === "de" ? "en" : "de")}>{i18n.lang === "de" ? "EN" : "DE"}</button>
				<button class="theme" title={t("Hell/Dunkel")} onclick={() => (darkTheme.value = !darkTheme.value)}>{darkTheme.value ? "☀" : "☾"}</button>
			</nav>
		</div>
	</header>

	<main>
		{@render children()}
	</main>

	<footer>
		<span>
			{t("Basierend auf")} <a href="https://github.com/ArthurHeitmann/satisfactory-architect" target="_blank" rel="noopener noreferrer">Satisfactory Architect</a> {t("von Arthur Heitmann")} ·
			{t("Mod-Daten von")} <a href="https://ficsit.app" target="_blank" rel="noopener noreferrer">ficsit.app</a> ·
			{t("Satisfactory ist eine Marke von Coffee Stain Studios; keine offizielle Seite.")}
		</span>
		<span>
			<a href="/datenschutz">{t("Datenschutz")}</a> ·
			<a href="https://example.com/impressum/" target="_blank" rel="noopener">{t("Impressum")}</a>
		</span>
	</footer>
</div>

<style lang="scss">
	.dot {
		display: inline-block;
		width: 7px;
		height: 7px;
		margin-left: 4px;
		border-radius: 50%;
		background-color: var(--primary);
		vertical-align: super;
	}
	.badge {
		display: inline-block;
		min-width: 18px;
		margin-left: 5px;
		padding: 0 5px;
		border-radius: 999px;
		background-color: var(--primary);
		color: var(--button-primary-text-color);
		font-size: 0.75em;
		font-weight: 700;
		line-height: 18px;
		text-align: center;
	}
	.community {
		min-height: 100dvh;
		display: flex;
		flex-direction: column;
	}
	header {
		position: sticky;
		top: 0;
		z-index: 10;
		background-color: var(--background-100);
		border-bottom: 1px solid var(--background-200);
	}
	.inner, main, footer {
		width: min(1200px, 100%);
		margin: 0 auto;
		padding-left: 20px;
		padding-right: 20px;
	}
	.inner {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 16px;
		min-height: 56px;
		flex-wrap: wrap;
	}
	.brand {
		display: flex;
		align-items: center;
		gap: 10px;
		font-weight: 700;
		font-size: 1.1em;
		color: var(--text);
		text-decoration: none;
	}
	nav {
		display: flex;
		align-items: center;
		gap: 4px;
		flex-wrap: wrap;

		a, button {
			padding: 6px 10px;
			border-radius: var(--rounded-border-radius);
			color: var(--text);
			text-decoration: none;

			&:hover {
				background-color: var(--background-200);
			}
			&.active {
				color: var(--primary) !important;
				font-weight: 600;
			}
		}
	}
	main {
		flex: 1;
		padding-top: 24px;
		padding-bottom: 40px;
	}
	footer {
		display: flex;
		justify-content: space-between;
		gap: 10px 20px;
		flex-wrap: wrap;
		padding-top: 16px;
		padding-bottom: 20px;
		border-top: 1px solid var(--background-200);
		font-size: 0.85em;
		color: var(--background-600);

		a {
			color: inherit;
		}
	}
	:global(.community h1) {
		font-size: 1.8em;
		font-weight: 700;
		margin-bottom: 16px;
		line-height: 1.2;
	}
	:global(.community h2) {
		font-size: 1.3em;
		font-weight: 700;
		margin-bottom: 12px;
	}
	:global(.community main a:not(.c-btn)) {
		color: var(--primary);
	}
</style>
