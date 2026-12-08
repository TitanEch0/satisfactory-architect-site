<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// Community challenges: a task from the team, entries, vote, winner.
	import { onMount } from "svelte";
	import { api, formatDate, type Challenge } from "$lib/community/api";
	import { session } from "$lib/community/session.svelte";
	import { t } from "$lib/community/i18n.svelte";
	import { phaseLabel } from "$lib/community/challenges";

	let challenges: Challenge[] = $state([]);
	let loading = $state(true);
	let error = $state("");

	onMount(async () => {
		await session.load();
		try {
			challenges = (await api.challenges()).challenges;
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	});
</script>

<svelte:head>
	<title>{t("Challenges")} · Satisfactory Architect</title>
</svelte:head>
<Seo description={t("Challenges der Community: Aufgaben für Satisfactory-Fabriken, eingereichte Lösungen und Gewinner.")} />

<div class="head">
	<div>
		<h1>🏁 {t("Challenges")}</h1>
		<p class="c-muted">{t("Das Team stellt eine Aufgabe, ihr reicht eure Factories ein und stimmt ab. Der Gewinner wird „Factory der Woche“.")}</p>
	</div>
	{#if session.can("challenges.manage")}
		<a class="c-btn" href="/admin?tab=challenges">{t("Challenges verwalten")}</a>
	{/if}
</div>

{#if error}<div class="c-error">{error}</div>{/if}
{#if loading}
	<p class="c-muted">{t("Lade…")}</p>
{:else if challenges.length === 0}
	<div class="c-card empty">{t("Noch keine Challenges – schau bald wieder vorbei.")}</div>
{:else}
	<ul class="list">
		{#each challenges as c (c.id)}
			<li>
				<a class="c-card item" href={`/challenges/${c.id}`}>
					<div class="row">
						<h2>{c.title}</h2>
						<span class="c-chip phase {c.phase}">{phaseLabel(c.phase)}</span>
					</div>
					<div class="c-muted">
						{t("Einreichen bis {date}", { date: formatDate(c.submit_until, true) })} · {t("Abstimmen bis {date}", { date: formatDate(c.vote_until, true) })} · {t("{n} Einreichungen", { n: c.entries })}
					</div>
					{#if c.winner}<div class="winner">🏆 {t("Gewinner: „{title}“ von {author}", { title: c.winner.title, author: c.winner.author })}</div>{/if}
				</a>
			</li>
		{/each}
	</ul>
{/if}

<style lang="scss">
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		gap: 12px;
		flex-wrap: wrap;
		margin-bottom: 16px;
		h1 {
			margin-bottom: 4px;
		}
	}
	.list {
		list-style: none;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 10px;
		max-width: 860px;
	}
	.item {
		display: block;
		color: var(--text);
		text-decoration: none;
		&:hover h2 {
			text-decoration: underline;
		}
	}
	.row {
		display: flex;
		align-items: center;
		gap: 10px;
		justify-content: space-between;
		h2 {
			margin: 0;
		}
	}
	.winner {
		margin-top: 6px;
		font-weight: 600;
	}
	.empty {
		padding: 30px;
		text-align: center;
	}
</style>
