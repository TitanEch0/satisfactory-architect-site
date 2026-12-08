<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { page } from "$app/state";
	import { api, formatDate, type Collection, type FactoryMeta, type FollowInfo, type ProfileStats, type User } from "$lib/community/api";
	import CollectionCard from "$lib/community/CollectionCard.svelte";
	import FollowButton from "$lib/community/FollowButton.svelte";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";

	const name = $derived(page.params.name ?? "");
	let user: (User & FollowInfo & ProfileStats) | null = $state(null);
	let collections: Collection[] = $state([]);

	// automatic badges (computed by the server from the profile's activity)
	const badgeInfo = $derived<Record<string, { icon: string; label: string; hint: string }>>({
		first_share: { icon: "🌱", label: t("Erste Factory geteilt"), hint: t("Hat eine Factory öffentlich geteilt.") },
		five_shares: { icon: "🏭", label: t("Fleißiger Planer"), hint: t("Mindestens 5 öffentliche Factories.") },
		copied_10: { icon: "📋", label: t("10× kopiert"), hint: t("Factories wurden zusammen mindestens 10-mal kopiert.") },
		copied_100: { icon: "🚀", label: t("100× kopiert"), hint: t("Factories wurden zusammen mindestens 100-mal kopiert.") },
		well_rated: { icon: "⭐", label: t("Top bewertet"), hint: t("Durchschnitt ab 4,5 Sternen bei mindestens 5 Bewertungen.") },
		featured: { icon: "🏆", label: t("Vom Team empfohlen"), hint: t("Mindestens eine Factory wurde empfohlen.") },
		remixed: { icon: "↳", label: t("Weiterentwickelt"), hint: t("Andere haben eine Factory als Grundlage genommen.") },
		commenter: { icon: "💬", label: t("Gesprächig"), hint: t("Mindestens 10 Kommentare geschrieben.") },
		veteran: { icon: "🎖", label: t("Seit über einem Jahr dabei"), hint: t("Mitglied seit mehr als einem Jahr.") },
	});
	let factories: FactoryMeta[] = $state([]);
	let loading = $state(true);
	let error = $state("");

	$effect(() => {
		load(name);
	});

	async function load(username: string) {
		loading = true;
		error = "";
		try {
			const res = await api.userProfile(username);
			user = res.user;
			factories = res.factories;
			collections = res.collections;
		} catch (e: any) {
			error = e.message;
			user = null;
		} finally {
			loading = false;
		}
	}
</script>

<svelte:head>
	<title>{user ? user.username : t("Profil")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex={!user} description={user ? t("Profil von {name}: geteilte Satisfactory-Factories, Sammlungen und Bewertungen.", { name: user.username }) : ""} />

{#if loading && !user}
	<p class="c-muted">{t("Lade…")}</p>
{:else if !user}
	<div class="c-error">{error || t("Profil nicht gefunden.")}</div>
{:else}
	<div class="profile">
		<div class="avatar">{user.username.slice(0, 1).toUpperCase()}</div>
		<div>
			<h1>{user.username}</h1>
			<div class="c-muted">
				{t("Mitglied seit {date}", { date: formatDate(user.created_at) })} · {tn(factories.length, "{n} geteilte Factory", "{n} geteilte Factories")}
				· {tn(user.followers, "1 Follower", "{n} Follower")}
			</div>
			{#if session.user?.id === user.id}
				<a href="/konto">{t("Profil bearbeiten")}</a>
			{:else if session.user}
				<div class="follow">
					<FollowButton username={user.username} bind:followed={() => user?.followed ?? false, (v) => user && (user = { ...user, followed: v })} onChange={(info) => user && (user = { ...user, ...info })} />
				</div>
			{:else}
				<a href={`/anmelden?next=${encodeURIComponent("/u/" + user.username)}`}>{t("Anmelden, um zu folgen")}</a>
			{/if}
		</div>
	</div>
	{#if user.bio}
		<div class="c-card c-pre bio">{user.bio}</div>
	{/if}

	<div class="stats">
		<div class="c-card stat"><b>{user.stats.shared}</b><span>{t("geteilt")}</span></div>
		<div class="c-card stat"><b>{user.stats.rating_avg !== null ? user.stats.rating_avg.toLocaleString(undefined, { maximumFractionDigits: 1 }) + " ★" : "–"}</b><span>{tn(user.stats.ratings_received, "1 Bewertung", "{n} Bewertungen")}</span></div>
		<div class="c-card stat"><b>{user.stats.views}</b><span>{t("Aufrufe")}</span></div>
		<div class="c-card stat"><b>{user.stats.copies}</b><span>{t("Kopien")}</span></div>
		<div class="c-card stat"><b>{user.followers}</b><span>{t("Follower")}</span></div>
	</div>
	{#if user.badges.length > 0}
		<div class="badges">
			{#each user.badges as key (key)}
				{@const b = badgeInfo[key]}
				{#if b}<span class="c-chip badge" title={b.hint}>{b.icon} {b.label}</span>{/if}
			{/each}
		</div>
	{/if}

	{#if collections.length > 0}
		<h2>{t("Sammlungen")}</h2>
		<div class="grid coll">
			{#each collections as c (c.id)}
				<CollectionCard collection={c} />
			{/each}
		</div>
	{/if}

	<h2>{t("Geteilte Factories")}</h2>
	{#if factories.length === 0}
		<p class="c-muted">{t("{name} hat noch keine Factories geteilt.", { name: user.username })}</p>
	{:else}
		<div class="grid">
			{#each factories as factory (factory.id)}
				<FactoryCard {factory} showAuthor={false} />
			{/each}
		</div>
	{/if}
{/if}

<style lang="scss">
	.profile {
		display: flex;
		align-items: center;
		gap: 16px;
		margin-bottom: 16px;
		h1 { margin-bottom: 2px !important; }
	}
	.avatar {
		width: 64px;
		height: 64px;
		border-radius: 50%;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 1.8em;
		font-weight: 700;
		background-color: var(--primary);
		color: var(--button-primary-text-color);
		flex-shrink: 0;
	}
	.follow {
		margin-top: 6px;
	}
	.stats {
		display: flex;
		flex-wrap: wrap;
		gap: 10px;
		margin-bottom: 12px;
	}
	.stat {
		display: flex;
		flex-direction: column;
		align-items: center;
		min-width: 110px;
		padding: 10px 14px;
		b { font-size: 1.3em; }
		span { font-size: 0.85em; color: var(--background-600); }
	}
	.badges {
		display: flex;
		flex-wrap: wrap;
		gap: 6px;
		margin-bottom: 20px;
	}
	.badge {
		padding: 4px 10px;
		background-color: color-mix(in srgb, var(--primary) 16%, transparent);
	}
	.coll {
		margin-bottom: 24px;
	}
	.bio {
		margin-bottom: 24px;
		max-width: 800px;
	}
	.grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
		gap: 14px;
	}
</style>
