<script lang="ts">
	// Co-authors of a factory: people you follow or who follow you can open and save it (without a shared session).
	import { onMount } from "svelte";
	import { api } from "./api";
	import { t } from "./i18n.svelte";

	interface Props {
		factoryId: string;
		onChange?: (coauthors: string[]) => void;
	}
	const { factoryId, onChange }: Props = $props();

	let coauthors: string[] = $state([]);
	let contacts: string[] = $state([]);
	let pick = $state("");
	let busy = $state(false);
	let error = $state("");

	onMount(async () => {
		try {
			const [c, k] = await Promise.all([api.coauthors(factoryId), api.myContacts()]);
			coauthors = c.coauthors;
			contacts = k.contacts.map((x) => x.username);
		} catch (e: any) {
			error = e.message;
		}
	});

	const candidates = $derived(contacts.filter((n) => !coauthors.includes(n)));

	async function run(action: () => Promise<{ coauthors: string[] }>) {
		busy = true;
		error = "";
		try {
			coauthors = (await action()).coauthors;
			onChange?.(coauthors);
			pick = "";
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}
</script>

<div class="coauthors">
	<div class="c-label">{t("Co-Autoren")}</div>
	<p class="c-hint">{t("Co-Autoren können die Factory im Editor öffnen und speichern. Teilen, löschen und Co-Autoren verwalten kannst nur du.")}</p>
	{#if error}<div class="c-error">{error}</div>{/if}
	<ul>
		{#each coauthors as name (name)}
			<li>
				<a href={`/u/${encodeURIComponent(name)}`}>{name}</a>
				<button class="c-btn link small" disabled={busy} onclick={() => run(() => api.removeCoauthor(factoryId, name))}>{t("Entfernen")}</button>
			</li>
		{:else}
			<li class="c-muted">{t("Noch keine.")}</li>
		{/each}
	</ul>
	{#if candidates.length > 0}
		<div class="add">
			<select class="c-input" bind:value={pick}>
				<option value="">{t("Person wählen…")}</option>
				{#each candidates as name (name)}<option value={name}>{name}</option>{/each}
			</select>
			<button class="c-btn small" disabled={busy || !pick} onclick={() => run(() => api.addCoauthor(factoryId, pick))}>{t("Hinzufügen")}</button>
		</div>
	{:else}
		<p class="c-hint">{t("Hinzufügen kannst du Leute, denen du folgst oder die dir folgen.")}</p>
	{/if}
</div>

<style lang="scss">
	.coauthors {
		margin-top: 12px;
	}
	ul {
		list-style: none;
		padding: 0;
		margin: 6px 0;
		display: flex;
		flex-direction: column;
		gap: 2px;
		li {
			display: flex;
			justify-content: space-between;
			align-items: center;
		}
	}
	.add {
		display: flex;
		gap: 6px;
		select {
			flex: 1;
		}
	}
</style>
