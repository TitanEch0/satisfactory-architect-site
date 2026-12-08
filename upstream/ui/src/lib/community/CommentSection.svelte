<script lang="ts">
	// Comments under a public factory: write, edit (own), delete (own, factory owner, moderators), report.
	import { onMount } from "svelte";
	import { api, formatDate, type Comment } from "./api";
	import { session } from "./session.svelte";
	import { t, tn } from "./i18n.svelte";
	import type { ReportCategory } from "./api";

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
	let reportCategory: ReportCategory = $state("other");

	onMount(load);

	async function load() {
		loading = true;
		try {
			comments = (await api.comments(factoryId)).comments;
			onCount?.(comments.filter((c) => !c.removed).length);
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
		onCount?.(comments.filter((x) => !x.removed).length);
	});

	const saveEdit = (c: Comment) => guarded(async () => {
		const updated = (await api.editComment(c.id, editText.trim())).comment;
		comments = comments.map((x) => (x.id === c.id ? updated : x));
		editingId = null;
	});

	const remove = (c: Comment) => guarded(async () => {
		if (!confirm(t("Kommentar von {name} löschen?", { name: c.author ?? "" }))) return;
		await api.deleteComment(c.id);
		// a top-level comment with replies stays as a placeholder
		comments = comments.some((x) => x.parent_id === c.id && !x.removed)
			? comments.map((x) => (x.id === c.id ? { ...x, removed: true, body: "", author: null } : x))
			: comments.filter((x) => x.id !== c.id);
		onCount?.(comments.filter((x) => !x.removed).length);
	});

	// threads: top-level comments with their replies (one level)
	const threads = $derived.by(() => {
		const roots = comments.filter((c) => c.parent_id === null);
		return roots.map((root) => ({ root, replies: comments.filter((c) => c.parent_id === root.id) }));
	});
	const visibleCount = $derived(comments.filter((c) => !c.removed).length);

	let replyTo: number | null = $state(null);
	let replyText = $state("");

	function startReply(c: Comment) {
		replyTo = c.parent_id ?? c.id;
		replyText = c.author && c.author !== session.user?.username ? `@${c.author} ` : "";
	}

	const sendReply = (root: Comment) => guarded(async () => {
		const body = replyText.trim();
		if (!body) return;
		const c = (await api.addComment(factoryId, body, root.id)).comment;
		comments = [...comments, c];
		replyTo = null;
		replyText = "";
		onCount?.(comments.filter((x) => !x.removed).length);
	});

	/** text with @mentions as links */
	function parts(body: string): { text: string; mention?: string }[] {
		const out: { text: string; mention?: string }[] = [];
		const re = /(^|[^A-Za-z0-9_])@([A-Za-z0-9_-]{3,24})/g;
		let last = 0;
		let m: RegExpExecArray | null;
		while ((m = re.exec(body))) {
			const at = m.index + m[1].length;
			if (at > last) out.push({ text: body.slice(last, at) });
			out.push({ text: "@" + m[2], mention: m[2] });
			last = at + 1 + m[2].length;
		}
		if (last < body.length) out.push({ text: body.slice(last) });
		return out;
	}

	const report = (c: Comment) => guarded(async () => {
		if (!reportReason.trim()) return;
		await api.reportComment(c.id, reportReason.trim(), reportCategory);
		reportingId = null;
		reportReason = "";
		notice = t("Danke! Die Meldung wurde an die Moderation weitergeleitet.");
	});
</script>

<section class="comments" id="kommentare">
	<h2>{t("Kommentare")} {#if visibleCount > 0}<span class="c-muted">({visibleCount})</span>{/if}</h2>
	{#if error}<div class="c-error">{error}</div>{/if}
	{#if notice}<div class="c-success">{notice}</div>{/if}

	{#if loading}
		<p class="c-muted">{t("Lade…")}</p>
	{:else}
		{#snippet item(c: Comment)}
			<div class="c-card comment" class:reply={c.parent_id !== null}>
				{#if c.removed}
					<p class="c-muted">{t("Kommentar gelöscht")}</p>
				{:else}
					<div class="head">
						<a href={`/u/${encodeURIComponent(c.author ?? "")}`}><strong>{c.author}</strong></a>
						{#if c.is_factory_owner}<span class="c-chip owner">{t("Ersteller")}</span>{/if}
						<span class="c-muted">{formatDate(c.created_at, true)}{c.edited_at ? " · " + t("bearbeitet") : ""}</span>
						<span class="spacer"></span>
						{#if session.user?.email_verified}
							<button class="c-btn link small" onclick={() => startReply(c)}>{t("Antworten")}</button>
						{/if}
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
						<p class="c-pre body">{#each parts(c.body) as part, i (i)}{#if part.mention}<a class="mention" href={`/u/${encodeURIComponent(part.mention)}`}>@{part.mention}</a>{:else}{part.text}{/if}{/each}</p>
					{/if}
					{#if reportingId === c.id}
						<form class="report" onsubmit={(e) => { e.preventDefault(); report(c); }}>
							<select class="c-input cat" bind:value={reportCategory} aria-label={t("Grund")}>
								<option value="spam">{t("Spam oder Werbung")}</option>
								<option value="abuse">{t("Beleidigend oder unangemessen")}</option>
								<option value="copyright">{t("Ohne Erlaubnis kopiert")}</option>
								<option value="other">{t("Sonstiges")}</option>
							</select>
							<input class="c-input" maxlength="1000" bind:value={reportReason} placeholder={t("Warum meldest du diesen Kommentar?")} />
							<button type="button" class="c-btn small" onclick={() => (reportingId = null)}>{t("Abbrechen")}</button>
							<button type="submit" class="c-btn small danger" disabled={busy || !reportReason.trim()}>{t("Melden")}</button>
						</form>
					{/if}
				{/if}
			</div>
		{/snippet}

		<ul>
			{#each threads as thread (thread.root.id)}
				<li class="thread">
					{@render item(thread.root)}
					{#if thread.replies.length > 0 || replyTo === thread.root.id}
						<ul class="replies">
							{#each thread.replies as r (r.id)}
								<li>{@render item(r)}</li>
							{/each}
							{#if replyTo === thread.root.id}
								<li>
									<form class="reply-form" onsubmit={(e) => { e.preventDefault(); sendReply(thread.root); }}>
										<textarea class="c-input" maxlength={MAX} bind:value={replyText} placeholder={t("Antwort… (@Name erwähnt jemanden)")}></textarea>
										<div class="c-actions">
											<button type="button" class="c-btn small" onclick={() => (replyTo = null)}>{t("Abbrechen")}</button>
											<button type="submit" class="c-btn small primary" disabled={busy || !replyText.trim()}>{t("Antworten")}</button>
										</div>
									</form>
								</li>
							{/if}
						</ul>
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
				<textarea class="c-input" maxlength={MAX} bind:value={draft} placeholder={t("Frage, Tipp oder Lob zur Factory… (@Name erwähnt jemanden)")}></textarea>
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
	.replies {
		margin: 8px 0 0 28px;
		padding-left: 12px;
		border-left: 2px solid var(--background-300);
		gap: 8px;
	}
	.mention {
		font-weight: 600;
		text-decoration: none;
	}
	.reply-form textarea {
		min-height: 60px;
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
