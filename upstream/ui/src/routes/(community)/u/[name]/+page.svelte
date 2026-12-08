<script lang="ts">
	import { page } from "$app/state";
	import { api, formatDate, type FactoryMeta, type FollowInfo, type User } from "$lib/community/api";
	import FollowButton from "$lib/community/FollowButton.svelte";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";

	const name = $derived(page.params.name ?? "");
	let user: (User & FollowInfo) | null = $state(null);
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
