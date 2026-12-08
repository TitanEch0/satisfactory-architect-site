<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// A collection: several factories bundled, e.g. all sections of a megabase. The owner edits and orders it here.
	import { goto } from "$app/navigation";
	import { page } from "$app/state";
	import { api, visibilities, visibilityLabel, type Collection, type FactoryMeta, type Visibility } from "$lib/community/api";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import { session } from "$lib/community/session.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";

	const id = $derived(page.params.id ?? "");
	let collection: Collection | null = $state(null);
	let factories: FactoryMeta[] = $state([]);
	let hidden = $state(0);
	let loading = $state(true);
	let error = $state("");
	let notice = $state("");
	let editing = $state(false);
	let draft = $state({ title: "", description: "", visibility: "private" as Visibility });
	let busy = $state(false);
	let copied = $state(false);

	$effect(() => {
		load(id);
	});

	async function load(cid: string) {
		loading = true;
		error = "";
		try {
			await session.load();
			const res = await api.getCollection(cid);
			collection = res.collection;
			factories = res.factories;
			hidden = res.hidden;
		} catch (e: any) {
			error = e.message;
			collection = null;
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

	function startEdit() {
		if (!collection) return;
		draft = { title: collection.title, description: collection.description, visibility: collection.visibility };
		editing = true;
	}

	const save = () => guarded(async () => {
		if (!collection) return;
		collection = (await api.updateCollection(collection.id, { ...draft, title: draft.title.trim() })).collection;
		editing = false;
		notice = t("Sammlung gespeichert.");
	});

	const remove = () => guarded(async () => {
		if (!collection || !confirm(t("Sammlung „{title}“ löschen? Die Factories selbst bleiben erhalten.", { title: collection.title }))) return;
		await api.deleteCollection(collection.id);
		goto("/konto?tab=collections");
	});

	const removeItem = (f: FactoryMeta) => guarded(async () => {
		if (!collection) return;
		collection = (await api.removeFromCollection(collection.id, f.id)).collection;
		factories = factories.filter((x) => x.id !== f.id);
	});

	const move = (index: number, delta: number) => guarded(async () => {
		if (!collection) return;
		const next = [...factories];
		const [item] = next.splice(index, 1);
		next.splice(index + delta, 0, item);
		factories = next;
		await api.orderCollection(collection.id, next.map((f) => f.id));
	});

	async function copyLink() {
		try {
			await navigator.clipboard.writeText(`${location.origin}/sammlung/${id}`);
			copied = true;
			setTimeout(() => (copied = false), 2000);
		} catch {
			prompt(t("Link kopieren:"), `${location.origin}/sammlung/${id}`);
		}
	}

</script>

<svelte:head>
	<title>{collection ? collection.title : t("Sammlung")} · Satisfactory Architect</title>
</svelte:head>
<Seo
	noindex={!collection || collection.visibility !== "public"}
	description={collection ? [collection.title, collection.author ? t("Sammlung von {author}", { author: collection.author }) : "", collection.description].filter(Boolean).join(" · ") : ""}
/>

{#if loading && !collection}
	<p class="c-muted">{t("Lade…")}</p>
{:else if !collection}
	<div class="c-error">{error || t("Sammlung nicht gefunden.")}</div>
{:else}
	<a class="back" href={collection.is_owner ? "/konto?tab=collections" : collection.author ? `/u/${encodeURIComponent(collection.author)}` : "/factories"}>
		← {collection.is_owner ? t("Meine Sammlungen") : collection.author ?? t("Zurück")}
	</a>
	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if error}<div class="c-error">{error}</div>{/if}

	{#if editing}
		<form class="c-card edit" onsubmit={(e) => { e.preventDefault(); save(); }}>
			<label class="c-field"><span>{t("Titel")}</span><input type="text" required maxlength="100" bind:value={draft.title} /></label>
			<label class="c-field"><span>{t("Beschreibung")}</span><textarea maxlength="2000" bind:value={draft.description}></textarea></label>
			<label class="c-field">
				<span>{t("Sichtbarkeit")}</span>
				<select bind:value={draft.visibility}>
					{#each visibilities as v (v)}
						<option value={v} disabled={v !== "private" && !session.user?.email_verified}>{visibilityLabel(v)}</option>
					{/each}
				</select>
				<span class="c-hint">{t("Öffentliche Sammlungen erscheinen auf deinem Profil. Andere sehen darin nur Factories, die sie öffnen dürfen.")}</span>
			</label>
			<div class="c-actions">
				<button type="button" class="c-btn" onclick={() => (editing = false)}>{t("Abbrechen")}</button>
				<button type="submit" class="c-btn primary" disabled={busy}>{t("Speichern")}</button>
			</div>
		</form>
	{:else}
		<div class="head">
			<div>
				<h1>📚 {collection.title}</h1>
				<div class="c-muted">
					{tn(factories.length, "1 Factory", "{n} Factories")}
					{#if collection.author} · {t("von {author}", { author: collection.author })}{/if}
					· {visibilityLabel(collection.visibility)}
				</div>
			</div>
			<div class="c-row">
				{#if collection.visibility !== "private"}
					<button class="c-btn" onclick={copyLink}>{copied ? t("Kopiert ✓") : t("Link kopieren")}</button>
				{/if}
				{#if collection.is_owner}
					<button class="c-btn" onclick={startEdit}>{t("Bearbeiten")}</button>
					<button class="c-btn danger" disabled={busy} onclick={remove}>{t("Löschen")}</button>
				{/if}
			</div>
		</div>
		{#if collection.description}<div class="c-card c-pre desc">{collection.description}</div>{/if}
	{/if}

	{#if factories.length === 0}
		<div class="c-card empty">
			{collection.is_owner ? t("Noch leer. Füge Factories über „📚 Sammlung“ auf ihrer Seite hinzu.") : t("Diese Sammlung enthält keine Factories, die du sehen kannst.")}
		</div>
	{:else}
		<div class="c-grid">
			{#each factories as factory, i (factory.id)}
				<FactoryCard {factory} showStatus={collection.is_owner}>
					{#snippet actions()}
						{#if collection?.is_owner}
							<button class="c-btn small" disabled={busy || i === 0} onclick={() => move(i, -1)} title={t("Nach vorne")}>↑</button>
							<button class="c-btn small" disabled={busy || i === factories.length - 1} onclick={() => move(i, 1)} title={t("Nach hinten")}>↓</button>
							<button class="c-btn small" disabled={busy} onclick={() => removeItem(factory)}>{t("Entfernen")}</button>
						{/if}
					{/snippet}
				</FactoryCard>
			{/each}
		</div>
	{/if}
	{#if hidden > 0 && collection.is_owner}
		<p class="c-hint" style="margin-top: 10px;">{tn(hidden, "1 Factory ist nicht mehr sichtbar (gelöscht, privat oder entfernt).", "{n} Factories sind nicht mehr sichtbar (gelöscht, privat oder entfernt).")}</p>
	{/if}
{/if}

<style lang="scss">
	.back {
		display: inline-block;
		margin-bottom: 14px;
		text-decoration: none;
	}
	.head {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		gap: 12px;
		flex-wrap: wrap;
		margin-bottom: 14px;
		h1 {
			margin-bottom: 2px;
		}
	}
	.desc {
		margin-bottom: 16px;
		max-width: 820px;
	}
	.edit {
		max-width: 640px;
		margin-bottom: 16px;
	}
	.empty {
		padding: 30px;
		text-align: center;
	}
</style>
