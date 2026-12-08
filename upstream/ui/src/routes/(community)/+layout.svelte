<script lang="ts">
	import { IMPRINT_URL } from "$lib/community/site";
	import { page } from "$app/state";
	import { goto } from "$app/navigation";
	import { session } from "$lib/community/session.svelte";
	import { i18n, t } from "$lib/community/i18n.svelte";
	import { changelogSeen, latestChangelogId } from "$lib/community/changelog";
	import AnnouncementBanner from "$lib/community/AnnouncementBanner.svelte";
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
		menuOpen = false;
		await session.logout();
		goto("/factories");
	}

	// user menu (desktop) / full menu (mobile): closes on navigation, outside click and Escape
	let menuOpen = $state(false);
	let mobileOpen = $state(false);
	$effect(() => {
		void page.url.pathname;
		menuOpen = false;
		mobileOpen = false;
	});
	function onWindowClick(e: MouseEvent) {
		const el = e.target as HTMLElement;
		if (!el.closest(".user-menu")) menuOpen = false;
		if (!el.closest(".mobile-nav") && !el.closest(".burger")) mobileOpen = false;
	}
	function onKey(e: KeyboardEvent) {
		if (e.key === "Escape") {
			menuOpen = false;
			mobileOpen = false;
		}
	}

	const changelogNew = $derived(changelogSeen.value < latestChangelogId);
	const menuDot = $derived(changelogNew || session.feedUnread > 0);
	const count = (n: number) => (n > 99 ? "99+" : String(n));
</script>

<svelte:window onclick={onWindowClick} onkeydown={onKey} />

{#snippet mainLinks()}
	<a href="/factories" class:active={active("/factories") || active("/f") || active("/ansehen") || active("/bauliste") || active("/sammlung")}>{t("Factories")}</a>
	<a href="/challenges" class:active={active("/challenges")}>{t("Challenges")}</a>
	<a href="/bestenliste" class:active={active("/bestenliste")}>{t("Bestenliste")}</a>
{/snippet}

{#snippet personalLinks()}
	{#if session.user}
		<a href="/konto" class:active={active("/konto")}>{t("Meine Factories")}</a>
		<a href="/feed" class:active={active("/feed")}>{t("Feed")}{#if session.feedUnread > 0}<span class="badge">{count(session.feedUnread)}</span>{/if}</a>
		<a href={`/u/${encodeURIComponent(session.user.username)}`}>{t("Mein Profil")}</a>
		<a href="/konto?tab=settings">{t("Einstellungen")}</a>
		{#if session.user.is_admin}<a href="/admin" class:active={active("/admin")}>{t("Admin")}</a>{/if}
		<hr />
	{/if}
	<a href="/changelog" class:active={active("/changelog")}>{t("Changelog")}{#if changelogNew}<span class="dot" aria-label={t("neu")}></span>{/if}</a>
	<button onclick={() => session.setLang(i18n.lang === "de" ? "en" : "de")}>{i18n.lang === "de" ? "English" : "Deutsch"}</button>
	<button onclick={() => (darkTheme.value = !darkTheme.value)}>{darkTheme.value ? "☀ " + t("Helles Design") : "☾ " + t("Dunkles Design")}</button>
	{#if session.user}
		<hr />
		<button onclick={logout}>{t("Abmelden")}</button>
	{/if}
{/snippet}

<div class="community">
	<header>
		<div class="inner">
			<a class="brand" href="/" data-sveltekit-reload title={t("Zum Editor")}>
				<img src="/favicon.png" alt="" width="26" height="26" />
				<span>Satisfactory Architect</span>
			</a>
			<nav class="main-nav" aria-label={t("Hauptnavigation")}>
				{@render mainLinks()}
			</nav>
			<div class="actions">
				<a class="c-btn small primary editor-btn" href="/" data-sveltekit-reload>{t("Editor öffnen")}</a>
				{#if session.user}
					<a href="/benachrichtigungen" class="icon-btn" class:active={active("/benachrichtigungen")} title={t("Benachrichtigungen")} aria-label={t("Benachrichtigungen")}>
						🔔{#if session.notificationsUnread > 0}<span class="badge corner">{count(session.notificationsUnread)}</span>{/if}
					</a>
				{:else if session.loaded}
					<a class="login" href={`/anmelden?next=${encodeURIComponent(page.url.pathname + page.url.search)}`} class:active={active("/anmelden")}>{t("Anmelden")}</a>
				{/if}
				<div class="user-menu">
					<button class="menu-btn" aria-haspopup="menu" aria-expanded={menuOpen} onclick={() => (menuOpen = !menuOpen)}>
						{#if session.user}
							<span class="avatar">{session.user.username.slice(0, 1).toUpperCase()}</span>
							<span class="name">{session.user.username}</span>
						{:else}
							<span class="more">⋯</span>
						{/if}
						<span class="caret">▾</span>
						{#if menuDot}<span class="dot corner-dot"></span>{/if}
					</button>
					{#if menuOpen}
						<div class="dropdown" role="menu">
							{@render personalLinks()}
						</div>
					{/if}
				</div>
				<button class="burger" aria-label={t("Menü")} aria-expanded={mobileOpen} onclick={() => (mobileOpen = !mobileOpen)}>
					☰{#if menuDot || session.notificationsUnread > 0}<span class="dot corner-dot"></span>{/if}
				</button>
			</div>
		</div>
		{#if mobileOpen}
			<nav class="mobile-nav" aria-label={t("Menü")}>
				{@render mainLinks()}
				<hr />
				{#if session.user}
					<a href="/benachrichtigungen">🔔 {t("Benachrichtigungen")}{#if session.notificationsUnread > 0}<span class="badge">{count(session.notificationsUnread)}</span>{/if}</a>
				{:else if session.loaded}
					<a href={`/anmelden?next=${encodeURIComponent(page.url.pathname + page.url.search)}`}>{t("Anmelden")}</a>
				{/if}
				{@render personalLinks()}
			</nav>
		{/if}
	</header>
	<AnnouncementBanner />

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
			{#if IMPRINT_URL}<a href={IMPRINT_URL} target="_blank" rel="noopener">{t("Impressum")}</a>{/if}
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
		gap: 20px;
		min-height: 56px;
	}
	.brand {
		display: flex;
		align-items: center;
		gap: 10px;
		font-weight: 700;
		font-size: 1.1em;
		color: var(--text);
		text-decoration: none;
		white-space: nowrap;
	}
	.main-nav {
		display: flex;
		align-items: center;
		gap: 2px;
		flex: 1;
	}
	.main-nav a,
	.mobile-nav a,
	.mobile-nav button,
	.dropdown a,
	.dropdown button,
	.login,
	.icon-btn {
		padding: 6px 10px;
		border-radius: var(--rounded-border-radius);
		color: var(--text);
		text-decoration: none;
		white-space: nowrap;
		&:hover {
			background-color: var(--background-200);
		}
		&.active {
			color: var(--primary) !important;
			font-weight: 600;
		}
	}
	.actions {
		display: flex;
		align-items: center;
		gap: 6px;
		margin-left: auto;
	}
	.editor-btn {
		margin-right: 4px;
	}
	.icon-btn {
		position: relative;
		font-size: 1.05em;
	}
	.badge.corner {
		position: absolute;
		top: -2px;
		right: -4px;
		margin: 0;
		min-width: 17px;
		line-height: 17px;
		font-size: 0.68em;
	}
	.user-menu {
		position: relative;
	}
	.menu-btn {
		position: relative;
		display: flex;
		align-items: center;
		gap: 6px;
		padding: 4px 8px 4px 4px;
		border-radius: 999px;
		border: 1px solid var(--background-200);
		color: var(--text);
		&:hover {
			background-color: var(--background-200);
		}
		.more {
			padding: 0 4px 0 8px;
			font-weight: 700;
		}
		.caret {
			font-size: 0.75em;
			opacity: 0.7;
		}
	}
	.avatar {
		width: 26px;
		height: 26px;
		border-radius: 50%;
		display: flex;
		align-items: center;
		justify-content: center;
		font-weight: 700;
		font-size: 0.85em;
		background-color: var(--primary);
		color: var(--button-primary-text-color);
	}
	.name {
		max-width: 140px;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
	.corner-dot {
		position: absolute;
		top: 0;
		right: 0;
		margin: 0;
	}
	.dropdown {
		position: absolute;
		right: 0;
		top: calc(100% + 6px);
		min-width: 220px;
		display: flex;
		flex-direction: column;
		padding: 6px;
		border-radius: var(--rounded-border-radius-big);
		border: 1px solid var(--background-200);
		background-color: var(--background-100);
		box-shadow: var(--shadow-medium);
		z-index: 20;
		a,
		button {
			text-align: left;
			display: flex;
			align-items: center;
			justify-content: space-between;
		}
	}
	hr {
		border: none;
		border-top: 1px solid var(--background-200);
		margin: 4px 0;
	}
	.burger {
		display: none;
		position: relative;
		padding: 6px 10px;
		font-size: 1.2em;
		color: var(--text);
	}
	.mobile-nav {
		display: none;
	}
	@media (max-width: 820px) {
		.main-nav,
		.user-menu,
		.icon-btn,
		.login {
			display: none;
		}
		.burger {
			display: block;
		}
		.mobile-nav {
			display: flex;
			flex-direction: column;
			padding: 8px 20px 14px;
			border-top: 1px solid var(--background-200);
			a,
			button {
				text-align: left;
			}
		}
	}
	@media (max-width: 480px) {
		.brand span {
			display: none;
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
