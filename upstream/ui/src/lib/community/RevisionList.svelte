<script lang="ts">
	// Version history of an own factory: older saved states, download or restore.
	import { onMount } from "svelte";
	import { api, formatDate, type FactoryMeta, type Revision } from "./api";
	import { t, tn } from "./i18n.svelte";
	import { saveFileToDisk } from "$lib/utilties";
	import RevisionCompare from "./RevisionCompare.svelte";
	import type { SaveSummary } from "./factoryInsights";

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
			dataCache.clear();
			compareA = null;
		} catch (e: any) {
			error = e.message;
		} finally {
			busyId = null;
		}
	}

	// compare: version A (older) with B (current state or another version)
	let compareA: Revision | null = $state(null);
	let compareB: number | "current" = $state("current");
	let summaries: { a: SaveSummary; b: SaveSummary } | null = $state(null);
	const dataCache = new Map<string, any>();

	async function loadData(key: number | "current"): Promise<any> {
		const k = String(key);
		if (!dataCache.has(k)) dataCache.set(k, key === "current" ? await api.getFactoryData(factoryId) : await api.revisionData(factoryId, key));
		return dataCache.get(k);
	}

	async function runCompare() {
		if (!compareA) return;
		error = "";
		summaries = null;
		try {
			const { summarize } = await import("./factoryInsights");
			const [da, db] = await Promise.all([loadData(compareA.id), loadData(compareB)]);
			summaries = { a: summarize(da), b: summarize(db) };
		} catch (e: any) {
			error = e.message;
		}
	}

	function startCompare(r: Revision) {
		compareA = compareA?.id === r.id ? null : r;
		compareB = "current";
		summaries = null;
		if (compareA) runCompare();
	}

	const labelOf = (key: number | "current") => key === "current" ? t("Aktuell") : formatDate(revisions.find((x) => x.id === key)?.saved_at, true);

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
					{#if r.note}<span class="note">„{r.note}“</span>{/if}
					<span class="c-muted">{tn(r.page_count, "{n} Seite", "{n} Seiten")}, {tn(r.building_count, "1 Gebäude", "{n} Gebäude")}</span>
					<span class="spacer"></span>
					<button class="c-btn small" class:primary={compareA?.id === r.id} onclick={() => startCompare(r)}>{t("Vergleichen")}</button>
					<button class="c-btn small" disabled={busyId !== null} onclick={() => download(r)}>{t("Herunterladen")}</button>
					<button class="c-btn small primary" disabled={busyId !== null} onclick={() => restore(r)}>{busyId === r.id ? t("Lade…") : t("Wiederherstellen")}</button>
				</li>
				{#if compareA?.id === r.id}
					<li class="compare-row">
						<label class="c-hint">
							{t("Vergleichen mit")}
							<select class="c-input" bind:value={compareB} onchange={runCompare}>
								<option value="current">{t("Aktueller Stand")}</option>
								{#each revisions.filter((x) => x.id !== r.id) as o (o.id)}
									<option value={o.id}>{formatDate(o.saved_at, true)}</option>
								{/each}
							</select>
						</label>
						{#if summaries}
							<RevisionCompare a={summaries.a} b={summaries.b} labelA={formatDate(r.saved_at, true)} labelB={labelOf(compareB)} />
						{:else}
							<p class="c-muted">{t("Lade…")}</p>
						{/if}
					</li>
				{/if}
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
	.compare-row {
		display: block;
		select {
			width: auto;
			margin-left: 6px;
		}
	}
	.note {
		font-style: italic;
		opacity: 0.85;
	}
	.when {
		font-weight: 600;
	}
	.spacer {
		flex: 1;
	}
</style>
