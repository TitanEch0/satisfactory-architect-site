<script lang="ts">
	// Comments under a public factory: write, edit (own), delete (own, factory owner, moderators), report.
	import { onMount } from "svelte";
	import { api, formatDate, type Comment } from "./api";
	import { session } from "./session.svelte";
	import { t, tn } from "./i18n.svelte";

	interface Props {
		factoryId: string;
		onCount?: (n: number) => void;
	}
	const { factoryId, onCount }: Props = $props();

	const MAX = 2000;
	let comments: Comment[] = $state([]);
	let loading = $state(true);
	let error = $state("");
	let notice = $state("");
	let draft = $state("");
	let busy = $state(false);
	let editingId: number | null = $state(null);
	let editText = $state("");
	let reportingId: number | null = $state(null);
	let reportReason = $state("");

	onMount(load);

	async function load() {
		loading = true;
		try {
			comments = (await api.comments(factoryId)).comments;
			onCount?.(comments.length);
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

	const send = () => guarded(async () => {
		const body = draft.trim();
		if (!body) return;
		const c = (await api.addComment(factoryId, body)).comment;
		comments = [...comments, c];
		draft = "";
		onCount?.(comments.length);
	});

	const saveEdit = (c: Comment) => guarded(async () => {
		const updated = (await api.editComment(c.id, editText.trim())).comment;
		comments = comments.map((x) => (x.id === c.id ? updated : x));
		editingId = null;
	});

	const remove = (c: Comment) => guarded(async () => {
		if (!confirm(t("Kommentar von {name} löschen?", { name: c.author }))) return;
		await api.deleteComment(c.id);
		comments = comments.filter((x) => x.id !== c.id);
		onCount?.(comments.length);
	});

	const report = (c: Comment) => guarded(async () => {
		if (!reportReason.trim()) return;
		await api.reportComment(c.id, reportReason.trim());
		reportingId = null;
		reportReason = "";
		notice = t("Danke! Die Meldung wurde an die Moderation weitergeleitet.");
	});
</script>

<section class="comments" id="kommentare">
	<h2>{t("Kommentare")} {#if comments.length > 0}<span class="c-muted">({comments.length})</span>{/if}</h2>
	{#if error}<div class="c-error">{error}</div>{/if}
	{#if notice}<div class="c-success">{notice}</div>{/if}

	{#if loading}
		<p class="c-muted">{t("Lade…")}</p>
	{:else}
		<ul>
			{#each comments as c (c.id)}
				<li class="c-card comment">
					<div class="head">
						<a href={`/u/${encodeURIComponent(c.author)}`}><strong>{c.author}</strong></a>
						{#if c.is_factory_owner}<span class="c-chip owner">{t("Ersteller")}</span>{/if}
						<span class="c-muted">{formatDate(c.created_at, true)}{c.edited_at ? " · " + t("bearbeitet") : ""}</span>
						<span class="spacer"></span>
						{#if c.can_edit && editingId !== c.id}
							<button class="c-btn link small" onclick={() => { editingId = c.id; editText = c.body; }}>{t("Bearbeiten")}</button>
						{/if}
						{#if c.can_delete}
							<button class="c-btn link small" disabled={busy} onclick={() => remove(c)}>{t("Löschen")}</button>
						{/if}
						{#if session.user && !c.can_edit && reportingId !== c.id}
							<button class="c-btn link small" onclick={() => { reportingId = c.id; reportReason = ""; }}>{t("Melden")}</button>
						{/if}
					</div>
					{#if editingId === c.id}
						<form onsubmit={(e) => { e.preventDefault(); saveEdit(c); }}>
							<textarea class="c-input" maxlength={MAX} bind:value={editText}></textarea>
							<div class="c-actions">
								<button type="button" class="c-btn small" onclick={() => (editingId = null)}>{t("Abbrechen")}</button>
								<button type="submit" class="c-btn small primary" disabled={busy || !editText.trim()}>{t("Speichern")}</button>
							</div>
						</form>
					{:else}
						<p class="c-pre body">{c.body}</p>
					{/if}
					{#if reportingId === c.id}
						<form class="report" onsubmit={(e) => { e.preventDefault(); report(c); }}>
							<input class="c-input" maxlength="1000" bind:value={reportReason} placeholder={t("Warum meldest du diesen Kommentar?")} />
							<button type="button" class="c-btn small" onclick={() => (reportingId = null)}>{t("Abbrechen")}</button>
							<button type="submit" class="c-btn small danger" disabled={busy || !reportReason.trim()}>{t("Melden")}</button>
						</form>
					{/if}
				</li>
			{:else}
				<li class="c-muted">{t("Noch keine Kommentare.")}</li>
			{/each}
		</ul>

		{#if !session.user}
			<p class="c-hint"><a href={`/anmelden?next=${encodeURIComponent("/f/" + factoryId)}`}>{t("Melde dich an")}</a>{t(", um zu kommentieren.")}</p>
		{:else if !session.user.email_verified}
			<p class="c-hint">{t("Bestätige zuerst deine E-Mail-Adresse, um zu kommentieren.")}</p>
		{:else}
			<form class="new" onsubmit={(e) => { e.preventDefault(); send(); }}>
				<textarea class="c-input" maxlength={MAX} bind:value={draft} placeholder={t("Frage, Tipp oder Lob zur Factory…")}></textarea>
				<div class="c-actions">
					<span class="c-hint">{tn(MAX - draft.length, "noch 1 Zeichen", "noch {n} Zeichen")}</span>
					<button type="submit" class="c-btn primary" disabled={busy || !draft.trim()}>{t("Kommentieren")}</button>
				</div>
			</form>
		{/if}
	{/if}
</section>

<style lang="scss">
	.comments {
		margin-top: 24px;
		h2 {
			margin-bottom: 10px;
		}
	}
	ul {
		list-style: none;
		display: flex;
		flex-direction: column;
		gap: 10px;
		margin-bottom: 14px;
	}
	.head {
		display: flex;
		align-items: center;
		gap: 8px;
		flex-wrap: wrap;
		margin-bottom: 6px;
		a {
			text-decoration: none;
		}
	}
	.spacer {
		flex: 1;
	}
	.body {
		line-height: 1.5;
		overflow-wrap: anywhere;
	}
	.owner {
		background-color: color-mix(in srgb, var(--primary) 20%, transparent);
	}
	textarea {
		width: 100%;
		min-height: 80px;
		resize: vertical;
	}
	.new .c-actions,
	form .c-actions {
		align-items: center;
		margin-top: 6px;
	}
	.report {
		display: flex;
		gap: 6px;
		margin-top: 8px;
		input {
			flex: 1;
		}
	}
</style>
