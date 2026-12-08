<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	// Everything this site adds to the original Satisfactory Architect.
	import { onMount } from "svelte";
	import { BASE, CHANGELOG, changelogSeen, latestChangelogId } from "$lib/community/changelog";
	import { formatDate } from "$lib/community/api";
	import { i18n, t } from "$lib/community/i18n.svelte";

	const lang = $derived(i18n.lang === "en" ? "en" : "de");
	// entries that were new on this visit stay marked while the page is open
	const seenBefore = changelogSeen.value;

	onMount(() => {
		changelogSeen.value = latestChangelogId;
	});

	const ts = (iso: string) => Math.floor(new Date(iso + "T12:00:00").getTime() / 1000);
</script>

<svelte:head>
	<title>{t("Changelog")} · Satisfactory Architect</title>
</svelte:head>
<Seo description={t("Was diese Version von Satisfactory Architect gegenüber dem Original ergänzt – die neuesten Änderungen zuerst.")} />

<h1>{t("Changelog")}</h1>
<p class="c-muted intro">
	{t("Was diese Seite gegenüber dem Original verändert und ergänzt hat.")}
	{t("Basis:")} <a href={BASE.url} target="_blank" rel="noopener noreferrer">{BASE.name}</a> {t("von {author}", { author: BASE.author })}
	({t("Stand {date}", { date: formatDate(ts(BASE.date)) })}, <code>{BASE.commit}</code>).
</p>

<ol class="entries">
	{#each CHANGELOG as entry (entry.id)}
		<li class="c-card entry">
			<div class="head">
				<h2>{entry.title[lang]}</h2>
				{#if entry.id > seenBefore && seenBefore > 0}<span class="c-chip new">{t("neu")}</span>{/if}
				<span class="spacer"></span>
				<span class="c-muted">Update {entry.id} · {formatDate(ts(entry.date))}</span>
			</div>
			<ul>
				{#each entry.items as item, i (i)}
					<li>{item[lang]}</li>
				{/each}
			</ul>
		</li>
	{/each}
</ol>

<style lang="scss">
	h1 {
		margin-bottom: 4px;
	}
	.intro {
		margin-bottom: 18px;
		max-width: 820px;
	}
	.entries {
		list-style: none;
		display: flex;
		flex-direction: column;
		gap: 14px;
		max-width: 820px;
		padding: 0;
	}
	.head {
		display: flex;
		align-items: center;
		gap: 10px;
		flex-wrap: wrap;
		margin-bottom: 8px;
		h2 {
			margin: 0;
		}
	}
	.spacer {
		flex: 1;
	}
	.new {
		background-color: var(--primary);
		color: var(--button-primary-text-color);
		font-weight: 600;
	}
	ul {
		padding-left: 20px;
		display: flex;
		flex-direction: column;
		gap: 5px;
		line-height: 1.45;
	}
</style>
