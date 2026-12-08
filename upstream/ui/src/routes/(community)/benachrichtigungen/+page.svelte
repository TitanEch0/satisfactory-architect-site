<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// Notifications: comments, ratings, new followers, remixes, invitations, recommendations.
	import { goto } from "$app/navigation";
	import { onMount } from "svelte";
	import { api, formatDate, type Notification } from "$lib/community/api";
	import { session } from "$lib/community/session.svelte";
	import { i18n, t } from "$lib/community/i18n.svelte";

	let items: Notification[] = $state([]);
	let loading = $state(true);
	let error = $state("");

	onMount(async () => {
		await session.load();
		if (!session.user) {
			goto("/anmelden?next=%2Fbenachrichtigungen", { replaceState: true });
			return;
		}
		try {
			items = (await api.notifications()).notifications;
			// opening the page counts as read; the highlighting stays until the next visit
			if (items.some((n) => !n.read)) session.notificationsUnread = (await api.markNotificationsRead()).unread;
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	});

	function text(n: Notification): string {
		const actor = n.actor ?? "?";
		const title = n.factory?.title ?? n.data.factory_title ?? "";
		switch (n.type) {
			case "comment": return t("{name} hat „{title}“ kommentiert", { name: actor, title });
			case "rating": return t("{name} hat „{title}“ mit {n} Sternen bewertet", { name: actor, title, n: n.data.stars ?? 0 });
			case "follow": return t("{name} folgt dir jetzt", { name: actor });
			case "derivative": return t("{name} hat „{title}“ geteilt – basiert auf deiner Factory", { name: actor, title });
			case "invite": return title ? t("{name} lädt dich zur gemeinsamen Sitzung „{title}“ ein", { name: actor, title }) : t("{name} lädt dich zu einer gemeinsamen Sitzung ein", { name: actor });
			case "featured": return t("„{title}“ wird jetzt vom Team empfohlen", { title });
			case "coauthor": return t("{name} hat dich zum Co-Autor von „{title}“ gemacht", { name: actor, title });
			case "update": return t("{name} hat „{title}“ aktualisiert", { name: actor, title });
			case "reply": return t("{name} hat auf deinen Kommentar zu „{title}“ geantwortet", { name: actor, title });
			case "mention": return t("{name} hat dich bei „{title}“ erwähnt", { name: actor, title });
			case "warning": return t("Verwarnung vom Team: {reason}", { reason: n.data.reason ?? "" });
			case "challenge": {
				const challenge = (i18n.lang === "en" ? n.data.challenge_en : null) ?? n.data.challenge ?? "";
				return n.data.won
					? t("Deine Factory „{title}“ hat die Challenge „{challenge}“ gewonnen 🏆", { title, challenge })
					: t("Die Challenge „{challenge}“ ist entschieden: „{title}“ hat gewonnen", { title, challenge });
			}
			default: return n.type;
		}
	}

	const icons: Record<string, string> = { comment: "💬", reply: "↩", mention: "@", rating: "★", follow: "👤", derivative: "↳", invite: "🤝", featured: "🏆", challenge: "🏁", coauthor: "✍", update: "⟳", warning: "⚠" };

	function expired(n: Notification): boolean {
		return n.type === "invite" && !!n.data.expires_at && n.data.expires_at * 1000 < Date.now();
	}

	function href(n: Notification): string | null {
		switch (n.type) {
			case "comment":
			case "reply":
			case "mention": return n.factory ? `/f/${n.factory.id}#kommentare` : null;
			case "challenge": return n.data.challenge_id ? `/challenges/${n.data.challenge_id}` : n.factory ? `/f/${n.factory.id}` : null;
			case "follow": return n.actor ? `/u/${encodeURIComponent(n.actor)}` : null;
			case "invite": return n.data.room_id && !expired(n) ? `/?room=${encodeURIComponent(n.data.room_id)}` : null;
			default: return n.factory ? `/f/${n.factory.id}` : null;
		}
	}
</script>

<svelte:head>
	<title>{t("Benachrichtigungen")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

<div class="head">
	<h1>{t("Benachrichtigungen")}</h1>
	<a href="/konto?tab=settings" class="c-muted">{t("Wöchentliche E-Mail-Zusammenfassung einstellen")}</a>
</div>

{#if error}<div class="c-error">{error}</div>{/if}

{#if loading}
	<p class="c-muted">{t("Lade…")}</p>
{:else if items.length === 0}
	<div class="c-card empty">{t("Noch keine Benachrichtigungen. Hier erscheint, wenn jemand deine Factories kommentiert, bewertet, weiterentwickelt oder dir folgt.")}</div>
{:else}
	<ul class="list">
		{#each items as n (n.id)}
			{@const link = href(n)}
			<li class="c-card item" class:unread={!n.read}>
				<span class="icon">{icons[n.type] ?? "•"}</span>
				<div class="body">
					{#if link}
						<a href={link} data-sveltekit-reload={n.type === "invite" ? true : undefined}>{text(n)}</a>
					{:else}
						<span>{text(n)}</span>
					{/if}
					{#if (n.type === "comment" || n.type === "reply" || n.type === "mention") && n.data.excerpt}<div class="excerpt c-pre">„{n.data.excerpt}“</div>{/if}
					{#if (n.type === "featured" || n.type === "update") && n.data.note}<div class="excerpt">{n.data.note}</div>{/if}
					{#if n.type === "invite"}<div class="c-hint">{expired(n) ? t("Einladung abgelaufen") : t("Gilt 24 Stunden – öffnet den Editor in einem neuen Tab.")}</div>{/if}
					<div class="c-muted when">{formatDate(n.created_at, true)}</div>
				</div>
			</li>
		{/each}
	</ul>
{/if}

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: baseline;
		flex-wrap: wrap;
		gap: 10px;
		margin-bottom: 14px;
	}
	.list {
		list-style: none;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 8px;
		max-width: 760px;
	}
	.item {
		display: flex;
		gap: 12px;
		align-items: flex-start;
		&.unread {
			border-color: var(--primary);
		}
	}
	.icon {
		width: 24px;
		text-align: center;
		font-size: 1.1em;
	}
	.body {
		flex: 1;
		a {
			text-decoration: none;
			font-weight: 600;
		}
	}
	.excerpt {
		margin-top: 4px;
		opacity: 0.8;
	}
	.when {
		font-size: 0.85em;
		margin-top: 2px;
	}
	.empty {
		padding: 30px;
		text-align: center;
		max-width: 760px;
	}
</style>
