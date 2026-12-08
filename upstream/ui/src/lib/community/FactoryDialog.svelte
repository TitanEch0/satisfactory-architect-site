<script lang="ts">
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import { api, factoryUrl, fieldsFromMeta, fieldsToInput, type FactoryFieldValues, type FactoryMeta } from "./api";
	import { editorUi } from "./editorUi.svelte";
	import FactoryFields from "./FactoryFields.svelte";
	import { factoryExtras } from "./factoryInsights";
	import { linkedFactory, session } from "./session.svelte";
	import { onMount } from "svelte";
	import { t } from "./i18n.svelte";
	import { editorTabs } from "./tabs.svelte";

	interface Props {
		app: AppState;
		mode: "save" | "share";
	}
	const { app, mode }: Props = $props();

	let values: FactoryFieldValues = $state({
		title: app.name || app.pages[0]?.name || t("Meine Factory"),
		description: "",
		map: "",
		map_custom: "",
		mods: [],
		visibility: "private",
		tags: [],
		game_version: session.gameVersions[0] ?? "",
	});
	const basedOn = $derived(editorTabs.active?.basedOn ?? null);
	let existing: FactoryMeta | null = $state(null);
	let note = $state("");
	let loading = $state(true);
	let busy = $state(false);
	let error = $state("");
	let sharedLink = $state("");
	let copied = $state(false);

	const loggedIn = $derived(session.user !== null);

	onMount(async () => {
		await session.load(true);   // fresh: the e-mail may have been confirmed in another tab
		const link = linkedFactory.value;
		if (session.user && link && link.userId === session.user.id) {
			try {
				existing = (await api.getFactory(link.id)).factory;
				values = fieldsFromMeta(existing);
			} catch {
				linkedFactory.value = null;
			}
		}
		if (mode === "share" && session.user?.email_verified && !existing?.removed && values.visibility === "private") {
			values.visibility = "link";
		}
		if (existing === null && !values.game_version) values.game_version = session.gameVersions[0] ?? "";
		loading = false;
	});

	function close() {
		editorUi.dialog = null;
	}

	async function submit(asNew: boolean) {
		error = "";
		if (!values.title.trim()) {
			error = t("Bitte gib einen Titel ein.");
			return;
		}
		busy = true;
		try {
			const data = app.toJSON({ forceToJson: true });
			const input = { ...fieldsToInput(values), data, ...(await factoryExtras(data, values.title)) };
			if (existing && existing.removed) {
				delete input.visibility;
			}
			if (existing && !existing.is_owner) {
				delete input.visibility;   // co-author: sharing stays with the creator
			}
			if (existing && !asNew && note.trim()) {
				(input as { note?: string }).note = note.trim();
			}
			const res = existing && !asNew
				? await api.updateFactory(existing.id, input)
				: await api.createFactory({ ...input, based_on: basedOn?.id ?? null });
			linkedFactory.value = { id: res.factory.id, title: res.factory.title, userId: session.user!.id };
			editorUi.savedNow(data);
			app.name = res.factory.title;
			if (res.factory.visibility !== "private" && !res.factory.removed) {
				existing = res.factory;
				sharedLink = factoryUrl(res.factory.id);
			} else {
				editorUi.toast(t("„{title}“ in deinem Profil gespeichert", { title: res.factory.title }));
				close();
			}
		} catch (e: any) {
			error = e.message;
			if (e.code === "email_unverified") {
				values.visibility = "private";
			}
		} finally {
			busy = false;
		}
	}

	async function copyLink() {
		try {
			await navigator.clipboard.writeText(sharedLink);
			copied = true;
			setTimeout(() => (copied = false), 2000);
		} catch {
			// clipboard not available: the link is selectable
		}
	}

	function onKeyDown(e: KeyboardEvent) {
		if (e.key === "Escape") {
			e.stopPropagation();
			close();
		}
	}
</script>

<!-- svelte-ignore a11y_no_static_element_interactions -->
<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && close()} onkeydown={onKeyDown}>
	<div class="c-modal" role="dialog" aria-modal="true">
		{#if !loggedIn && !loading}
			<h2>{mode === "share" ? t("Factory teilen") : t("Factory speichern")}</h2>
			<p class="c-notice">
				{t("Melde dich an oder registriere dich, um Factories in deinem Profil zu speichern und zu teilen. Dein Arbeitsbereich bleibt in diesem Browser erhalten.")}
			</p>
			<div class="c-actions">
				<button class="c-btn" onclick={close}>{t("Abbrechen")}</button>
				<a class="c-btn primary" href="/anmelden?next=%2F" data-sveltekit-reload>{t("Anmelden / Registrieren")}</a>
			</div>
		{:else if sharedLink}
			<h2>{t("Factory geteilt")} 🎉</h2>
			<p style="margin-bottom: 10px;">
				{#if existing?.visibility === "public"}
					{t("„{title}“ ist öffentlich: in der Community-Liste und auf deinem Profil. Direkter Link:", { title: existing?.title ?? "" })}
				{:else}
					{t("„{title}“ ist per Link geteilt: nur wer diesen Link hat, kann sie öffnen.", { title: existing?.title ?? "" })}
				{/if}
			</p>
			<div class="c-row" style="margin-bottom: 14px;">
				<input class="c-input" style="flex: 1; min-width: 200px;" readonly value={sharedLink} onfocus={(e) => (e.target as HTMLInputElement).select()} />
				<button class="c-btn primary" onclick={copyLink}>{copied ? t("Kopiert ✓") : t("Link kopieren")}</button>
			</div>
			<div class="c-actions">
				<a class="c-btn" href={sharedLink} target="_blank" rel="noopener">{t("Ansehen")}</a>
				<button class="c-btn" onclick={close}>{t("Schließen")}</button>
			</div>
		{:else}
			<h2>
				{#if existing}
					{mode === "share" ? t("Factory teilen") : t("Factory speichern")}
				{:else}
					{mode === "share" ? t("Factory speichern & teilen") : t("In Profil speichern")}
				{/if}
			</h2>
			{#if loading}
				<p class="c-muted">{t("Lade…")}</p>
			{:else}
				{#if existing}
					<p class="c-hint" style="margin-bottom: 12px;">
						{t("Dieser Arbeitsbereich gehört zu deiner Factory „{title}“. „Aktualisieren“ überschreibt sie mit dem aktuellen Stand.", { title: existing.title })}
					</p>
				{/if}
				{#if basedOn && !existing}
					<p class="c-hint" style="margin-bottom: 12px;">
						{t("Basiert auf „{title}“ – beim Teilen wird das Original verlinkt.", { title: basedOn.title })}
					</p>
				{/if}
				{#if existing?.removed}
					<p class="c-error">{t("Diese Factory wurde von der Moderation entfernt")}{existing.removed_reason ? `: ${existing.removed_reason}` : "."}</p>
				{/if}
				{#if error}<div class="c-error">{error}</div>{/if}
				<form onsubmit={(e) => { e.preventDefault(); submit(false); }}>
					<FactoryFields bind:values removed={existing?.removed ?? false} canShare={!existing || existing.is_owner} />
					{#if existing}
						<label class="c-field">
							<span>{t("Was hast du geändert?")} <span class="c-muted">({t("optional, erscheint im Versionsverlauf und bei Abonnenten")})</span></span>
							<input type="text" maxlength="300" bind:value={note} placeholder={t("z. B. Strom auf Kohle umgestellt")} />
						</label>
					{/if}
					<div class="c-actions">
						<button type="button" class="c-btn" onclick={close}>{t("Abbrechen")}</button>
						{#if existing}
							<button type="button" class="c-btn" disabled={busy} onclick={() => submit(true)}>{t("Als neue Factory speichern")}</button>
						{/if}
						<button type="submit" class="c-btn primary" disabled={busy}>
							{busy ? t("Speichere…") : existing ? t("Aktualisieren") : values.visibility !== "private" ? t("Speichern & teilen") : t("Speichern")}
						</button>
					</div>
				</form>
			{/if}
		{/if}
	</div>
</div>
