<script lang="ts">
	// Version history of an own factory: older saved states, download or restore.
	import { onMount } from "svelte";
	import { api, formatDate, type FactoryMeta, type Revision } from "./api";
	import { t, tn } from "./i18n.svelte";
	import { saveFileToDisk } from "$lib/utilties";

	interface Props {
		factoryId: string;
		title: string;
		onRestored?: (factory: FactoryMeta) => void;
	}
	const { factoryId, title, onRestored }: Props = $props();

	let revisions: Revision[] = $state([]);
	let keep = $state(20);
	let loading = $state(true);
	let busyId: number | null = $state(null);
	let error = $state("");
	let notice = $state("");

	onMount(load);

	async function load() {
		loading = true;
		try {
			const res = await api.revisions(factoryId);
			revisions = res.revisions;
			keep = res.keep;
		} catch (e: any) {
			error = e.message;
		} finally {
			loading = false;
		}
	}

	async function restore(r: Revision) {
		if (!confirm(t("Den Stand vom {date} wiederherstellen? Der aktuelle Stand bleibt als Version erhalten.", { date: formatDate(r.saved_at, true) }))) return;
		busyId = r.id;
		error = "";
		notice = "";
		try {
			const data = await api.revisionData(factoryId, r.id);
			const { factoryExtras } = await import("./factoryInsights");
			const res = await api.updateFactory(factoryId, { data, ...(await factoryExtras(data, title)), restore: true });
			notice = t("Stand vom {date} wiederhergestellt. Ist die Factory in einem Editor-Tab offen, schließe den Tab und öffne sie neu.", { date: formatDate(r.saved_at, true) });
			onRestored?.(res.factory);
			await load();
		} catch (e: any) {
			error = e.message;
		} finally {
			busyId = null;
		}
	}

	async function download(r: Revision) {
		busyId = r.id;
		try {
			const data = await api.revisionData(factoryId, r.id);
			const name = title.replace(/[^\p{L}\p{N} _-]+/gu, "").trim() || "factory";
			const stamp = new Date(r.saved_at * 1000).toISOString().slice(0, 16).replace(/[:T]/g, "-");
			saveFileToDisk(`${name}-${stamp}.json`, JSON.stringify(data));
		} catch (e: any) {
			error = e.message;
		} finally {
			busyId = null;
		}
	}
</script>

<div class="revisions">
	<p class="c-hint">
		{t("Beim Speichern wird der vorherige Stand aufbewahrt – höchstens alle 10 Minuten einer, die letzten {n}.", { n: keep })}
	</p>
	{#if error}<div class="c-error">{error}</div>{/if}
	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if loading}
		<p class="c-muted">{t("Lade…")}</p>
	{:else}
		<ul>
			{#each revisions as r (r.id)}
				<li>
					<span class="when">{formatDate(r.saved_at, true)}</span>
					<span class="c-muted">{tn(r.page_count, "{n} Seite", "{n} Seiten")}, {tn(r.building_count, "1 Gebäude", "{n} Gebäude")}</span>
					<span class="spacer"></span>
					<button class="c-btn small" disabled={busyId !== null} onclick={() => download(r)}>{t("Herunterladen")}</button>
					<button class="c-btn small primary" disabled={busyId !== null} onclick={() => restore(r)}>{busyId === r.id ? t("Lade…") : t("Wiederherstellen")}</button>
				</li>
			{:else}
				<li class="c-muted">{t("Noch keine älteren Versionen – sie entstehen, wenn du die Factory erneut speicherst.")}</li>
			{/each}
		</ul>
	{/if}
</div>

<style lang="scss">
	ul {
		list-style: none;
		display: flex;
		flex-direction: column;
		gap: 6px;
		margin-top: 8px;
	}
	li {
		display: flex;
		align-items: center;
		gap: 8px;
		flex-wrap: wrap;
	}
	.when {
		font-weight: 600;
	}
	.spacer {
		flex: 1;
	}
</style>
