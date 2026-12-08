<script lang="ts">
	import { formatDate, visibilityLabel, type Collection } from "./api";
	import { t, tn } from "./i18n.svelte";

	interface Props {
		collection: Collection;
		showStatus?: boolean;
	}
	const { collection, showStatus = false }: Props = $props();
</script>

<a class="c-card card" href={`/sammlung/${collection.id}`}>
	{#if collection.cover_url}
		<img class="cover" src={collection.cover_url} alt="" loading="lazy" width="1200" height="630" />
	{:else}
		<div class="cover empty">📚</div>
	{/if}
	<h3>{collection.title}</h3>
	<div class="meta c-muted">
		{tn(collection.count, "1 Factory", "{n} Factories")}
		{#if collection.author && !collection.is_owner} · {t("von {author}", { author: collection.author })}{/if}
		{#if showStatus} · {visibilityLabel(collection.visibility)}{/if}
		· {formatDate(collection.updated_at)}
	</div>
	{#if collection.description}<p class="desc">{collection.description}</p>{/if}
</a>

<style lang="scss">
	.card {
		display: flex;
		flex-direction: column;
		gap: 4px;
		color: var(--text);
		text-decoration: none;
		&:hover h3 {
			text-decoration: underline;
		}
	}
	.cover {
		width: 100%;
		height: auto;
		aspect-ratio: 1200 / 630;
		object-fit: cover;
		border-radius: var(--rounded-border-radius);
		background-color: #0f0f0f;
		margin-bottom: 6px;
		&.empty {
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 2.5em;
		}
	}
	h3 {
		margin: 0;
	}
	.meta {
		font-size: 0.85em;
	}
	.desc {
		font-size: 0.9em;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		line-clamp: 2;
		-webkit-box-orient: vertical;
		overflow: hidden;
	}
</style>
