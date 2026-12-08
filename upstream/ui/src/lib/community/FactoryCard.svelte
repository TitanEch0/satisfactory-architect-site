<script lang="ts">
	import { formatDate, type FactoryMeta } from "./api";
	import { session } from "./session.svelte";
	import StarRating from "./StarRating.svelte";
	import { t, tn } from "./i18n.svelte";
	import { refName } from "./gameNames";
	import type { Snippet } from "svelte";

	interface Props {
		factory: FactoryMeta;
		showAuthor?: boolean;
		showStatus?: boolean;
		actions?: Snippet;
	}
	const { factory, showAuthor = true, showStatus = false, actions }: Props = $props();

	const shownMods = $derived(factory.mods.slice(0, 4));
	const shownProducts = $derived(factory.products.slice(0, 6));
</script>

<article class="card">
	<a class="main" href={`/f/${factory.id}`}>
		{#if factory.thumb_url}
			<img class="thumb" src={factory.thumb_url} alt="" loading="lazy" width="1200" height="630" />
		{/if}
		<div class="top">
			<h3>{#if factory.featured}<span title={t("Vom Team empfohlen")}>🏆 </span>{/if}{factory.title}</h3>
			{#if showStatus}
				{#if factory.removed}
					<span class="c-chip removed">{t("entfernt")}</span>
				{:else if factory.visibility === "public"}
					<span class="c-chip public">🌍 {t("öffentlich")}</span>
				{:else if factory.visibility === "link"}
					<span class="c-chip link">🔗 {t("per Link")}</span>
				{:else}
					<span class="c-chip">🔒 {t("privat")}</span>
				{/if}
			{/if}
		</div>
		{#if showAuthor && factory.author}
			<div class="author">{t("von {author}", { author: factory.author })}</div>
		{/if}
		{#if factory.description}
			<p class="desc">{factory.description}</p>
		{/if}
		<div class="tags">
			<span class="c-chip" title={t("Karte / Startgebiet")}>🗺 {factory.map_label ?? t("keine Angabe")}</span>
			{#if factory.game_version}
				<span class="c-chip" title={t("Spielversion")}>v{factory.game_version}</span>
			{/if}
			{#if factory.mods.length === 0}
				<span class="c-chip">{t("Vanilla")}</span>
			{:else}
				{#each shownMods as mod (mod.id)}
					<span class="c-chip" title={mod.name}>
						{#if mod.logo}<img src={mod.logo} alt="" loading="lazy" />{/if}
						<span class="mod-name">{mod.name}</span>
					</span>
				{/each}
				{#if factory.mods.length > shownMods.length}
					<span class="c-chip">{t("+{n} Mods", { n: factory.mods.length - shownMods.length })}</span>
				{/if}
			{/if}
		</div>
		{#if factory.tags?.length}
			<div class="tags">
				{#each factory.tags as tag (tag)}
					<span class="c-chip tag">#{session.tags[tag] ?? tag}</span>
				{/each}
			</div>
		{/if}
		{#if factory.is_new}
			<span class="c-chip new">{t("neu")}</span>
		{/if}
		{#if shownProducts.length > 0}
			<div class="products" title={factory.products.map((p) => refName(p)).join(", ")}>
				<span class="label">{t("Produziert")}:</span>
				{#each shownProducts as p (p.c)}
					{#if p.i}<img src={p.i} alt={refName(p)} title={refName(p)} loading="lazy" />{:else}<span class="c-chip">{refName(p)}</span>{/if}
				{/each}
				{#if factory.products.length > shownProducts.length}<span class="more">+{factory.products.length - shownProducts.length}</span>{/if}
			</div>
		{/if}
		{#if factory.visibility === "public"}
			<div class="rating"><StarRating value={factory.rating_avg} count={factory.rating_count} size={15} /></div>
		{/if}
		<div class="stats">
			<span>{tn(factory.page_count, "{n} Seite", "{n} Seiten")}</span>
			<span title={t("Produktionsgebäude (Summe der Multiplikatoren)")}>{tn(factory.building_count, "1 Gebäude", "{n} Gebäude")}</span>
			{#if factory.visibility !== "private"}
				<span>{tn(factory.views, "{n} Aufruf", "{n} Aufrufe")}</span>
			{/if}
			{#if factory.comment_count > 0}
				<span title={t("Kommentare")}>💬 {factory.comment_count}</span>
			{/if}
			{#if factory.bookmark_count > 0}
				<span title={t("So oft gemerkt")}>🔖 {factory.bookmark_count}</span>
			{/if}
			{#if factory.stats && factory.stats.power_use > 0}
				<span title={t("Stromverbrauch")}>⚡ {Math.round(factory.stats.power_use).toLocaleString()} MW</span>
			{/if}
			<span title={t("Zuletzt geändert")}>{formatDate(factory.visibility === "public" && !showStatus ? factory.shared_at : factory.updated_at)}</span>
		</div>
	</a>
	{#if actions}
		<div class="actions">{@render actions()}</div>
	{/if}
</article>

<style lang="scss">
	.card {
		display: flex;
		flex-direction: column;
		background-color: var(--background-100);
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius-big);
		overflow: hidden;
		transition: border-color 0.15s;

		&:hover {
			border-color: var(--primary);
		}
	}
	.thumb {
		display: block;
		width: calc(100% + 32px);
		height: auto;
		aspect-ratio: 1200 / 630;
		object-fit: cover;
		margin: -14px -16px 4px;
		background-color: #0f0f0f;
		border-bottom: 1px solid var(--background-200);
	}
	.products {
		display: flex;
		align-items: center;
		flex-wrap: wrap;
		gap: 4px;
		font-size: 0.82em;
		color: var(--background-600);
		img {
			width: 24px;
			height: 24px;
			object-fit: contain;
		}
		.label {
			margin-right: 2px;
		}
	}
	.main {
		display: flex;
		flex-direction: column;
		gap: 8px;
		padding: 14px 16px;
		color: var(--text) !important;
		text-decoration: none;
		flex: 1;
	}
	.top {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		gap: 8px;
	}
	h3 {
		font-size: 1.1em;
		font-weight: 700;
		line-height: 1.3;
		overflow-wrap: anywhere;
	}
	.author {
		font-size: 0.9em;
		color: var(--background-600);
		margin-top: -6px;
	}
	.desc {
		font-size: 0.9em;
		color: var(--background-700);
		display: -webkit-box;
		-webkit-line-clamp: 3;
		line-clamp: 3;
		-webkit-box-orient: vertical;
		overflow: hidden;
		white-space: pre-line;
		overflow-wrap: anywhere;
	}
	.c-chip.tag {
		background-color: color-mix(in srgb, var(--primary) 14%, transparent);
	}
	.c-chip.new {
		align-self: flex-start;
		background-color: var(--primary);
		color: var(--background-100, #000);
		font-weight: 600;
	}
	.tags {
		display: flex;
		flex-wrap: wrap;
		gap: 5px;
	}
	.mod-name {
		max-width: 140px;
		overflow: hidden;
		text-overflow: ellipsis;
	}
	.stats {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 14px;
		font-size: 0.82em;
		color: var(--background-600);
		margin-top: auto;
	}
	.actions {
		display: flex;
		gap: 6px;
		flex-wrap: wrap;
		padding: 10px 16px;
		border-top: 1px solid var(--background-200);
	}
</style>
