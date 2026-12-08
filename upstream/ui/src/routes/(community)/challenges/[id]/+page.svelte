<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// One challenge: task, phases, entries; submit your own public factory, vote for one of the others.
	import { page } from "$app/state";
	import { api, formatDate, type Challenge, type FactoryMeta } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";
	import { phaseLabel } from "$lib/community/challenges";

	const id = $derived(Number(page.params.id ?? 0));
	let challenge: Challenge | null = $state(null);
	let entries: (FactoryMeta & { votes: number | null })[] = $state([]);
	let myVote: string | null = $state(null);
	let myEntry: string | null = $state(null);
	let mine: FactoryMeta[] = $state([]);
	let pick = $state("");
	let loading = $state(true);
	let busy = $state(false);
	let error = $state("");
	let notice = $state("");

	$effect(() => {
		load(id);
	});

	async function load(cid: number) {
		loading = true;
		error = "";
		try {
			await session.load();
			const res = await api.challenge(cid);
			challenge = res.challenge;
			entries = res.entries;
			myVote = res.my_vote;
			myEntry = res.my_entry;
			if (session.user && res.challenge.phase === "submission") {
				mine = (await api.myFactories()).factories.filter((f) => f.visibility === "public" && !f.removed);
				pick = myEntry ?? mine[0]?.id ?? "";
			}
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}

	async function guarded(action: () => Promise<void>) {
		busy = true;
		error = "";
		notice = "";
		try {
			await action();
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	const enter = () => guarded(async () => {
		if (!pick) return;
		await api.enterChallenge(id, pick);
		notice = t("Eingereicht. Bis zum Ende der Einreichung kannst du sie noch austauschen.");
		await load(id);
	});

	const withdraw = () => guarded(async () => {
		await api.withdrawChallenge(id);
		notice = t("Einreichung zurückgezogen.");
		await load(id);
	});

	const vote = (f: FactoryMeta) => guarded(async () => {
		myVote = (await api.voteChallenge(id, f.id)).my_vote;
		notice = t("Deine Stimme für „{title}“ ist gezählt. Du kannst sie bis zum Ende ändern.", { title: f.title });
	});
</script>

<svelte:head>
	<title>{challenge ? challenge.title : t("Challenge")} · Satisfactory Architect</title>
</svelte:head>
<Seo noindex={!challenge} description={challenge ? [challenge.title, challenge.description].filter(Boolean).join(" · ") : ""} />

<a class="back" href="/challenges">← {t("Alle Challenges")}</a>

{#if loading && !challenge}
	<p class="c-muted">{t("Lade…")}</p>
{:else if !challenge}
	<div class="c-error">{error || t("Challenge nicht gefunden.")}</div>
{:else}
	<div class="head">
		<h1>🏁 {challenge.title}</h1>
		<span class="c-chip">{phaseLabel(challenge.phase)}</span>
	</div>
	<ol class="timeline c-muted">
		<li class:now={challenge.phase === "submission"}>{t("Einreichen")}: {formatDate(challenge.starts_at, true)} – {formatDate(challenge.submit_until, true)}</li>
		<li class:now={challenge.phase === "voting"}>{t("Abstimmen")}: {t("bis {date}", { date: formatDate(challenge.vote_until, true) })}</li>
	</ol>
	{#if challenge.description}<div class="c-card c-pre desc">{challenge.description}</div>{/if}
	<div class="c-card how">
		<strong>{t("So läuft's")}</strong>
		<p>{t("Reiche eine eigene, öffentliche Factory ein – eine pro Person, bis zum Ende der Einreichung austauschbar. Danach stimmt die Community ab; die Factory mit den meisten Stimmen gewinnt und wird „Factory der Woche“.")}</p>
	</div>
	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if error}<div class="c-error">{error}</div>{/if}

	{#if challenge.winner}
		<div class="c-card winner">🏆 {t("Gewinner: „{title}“ von {author}", { title: challenge.winner.title, author: challenge.winner.author })} – <a href={`/f/${challenge.winner.id}`}>{t("ansehen")}</a></div>
	{/if}

	{#if challenge.phase === "submission"}
		<div class="c-card action">
			{#if !session.user}
				<a href={`/anmelden?next=${encodeURIComponent("/challenges/" + id)}`}>{t("Melde dich an")}</a>{t(", um mitzumachen.")}
			{:else if mine.length === 0}
				{t("Du brauchst eine eigene, öffentliche Factory, um mitzumachen.")}
			{:else}
				<label class="c-field">
					<span>{myEntry ? t("Deine Einreichung") : t("Factory einreichen")}</span>
					<select bind:value={pick}>
						{#each mine as f (f.id)}<option value={f.id}>{f.title}</option>{/each}
					</select>
				</label>
				<div class="c-actions">
					{#if myEntry}<button class="c-btn" disabled={busy} onclick={withdraw}>{t("Zurückziehen")}</button>{/if}
					<button class="c-btn primary" disabled={busy || !pick || pick === myEntry} onclick={enter}>{myEntry ? t("Austauschen") : t("Einreichen")}</button>
				</div>
			{/if}
		</div>
	{:else if challenge.phase === "voting"}
		<p class="c-notice">{session.user ? t("Stimme für deinen Favoriten – eine Stimme pro Person, änderbar bis zum Ende. Die Ergebnisse siehst du danach.") : t("Melde dich an, um abzustimmen.")}</p>
	{/if}

	<h2>{tn(entries.length, "1 Einreichung", "{n} Einreichungen")}</h2>
	{#if entries.length === 0}
		<p class="c-muted">{t("Noch keine Einreichungen.")}</p>
	{:else}
		<div class="c-grid">
			{#each entries as f, i (f.id)}
				<FactoryCard factory={f}>
					{#snippet actions()}
						{#if f.votes !== null}
							<span class="votes" class:first={i === 0 && (f.votes ?? 0) > 0}>{tn(f.votes ?? 0, "1 Stimme", "{n} Stimmen")}</span>
						{/if}
						{#if challenge?.phase === "voting" && session.user && f.id !== myEntry}
							<button class="c-btn small" class:primary={myVote === f.id} disabled={busy || myVote === f.id} onclick={() => vote(f)}>
								{myVote === f.id ? t("Deine Stimme ✓") : t("Dafür stimmen")}
							</button>
						{/if}
					{/snippet}
				</FactoryCard>
			{/each}
		</div>
	{/if}
{/if}

<style lang="scss">
	.back {
		display: inline-block;
		margin-bottom: 12px;
		text-decoration: none;
	}
	.head {
		display: flex;
		align-items: center;
		gap: 12px;
		flex-wrap: wrap;
		h1 {
			margin: 0;
		}
	}
	.timeline {
		padding-left: 18px;
		margin: 6px 0 12px;
		.now {
			color: var(--text);
			font-weight: 600;
		}
	}
	.how p {
		margin: 4px 0 0;
		line-height: 1.5;
	}
	.desc,
	.how,
	.action,
	.winner {
		margin-bottom: 14px;
		max-width: 860px;
	}
	.winner {
		font-weight: 600;
	}
	.votes {
		font-weight: 600;
		&.first {
			color: var(--primary);
		}
	}
</style>
