<script lang="ts">
	// Links on the right of the editor's pages bar: saved-factory status, community list, account.
	import { editorUi } from "./editorUi.svelte";
	import { linkedFactory, session } from "./session.svelte";
	import { i18n, t } from "./i18n.svelte";
</script>

<div class="community-links">
	{#if editorUi.canQuickSave && linkedFactory.value}
		<button class="link save" title={t("In deinem Profil speichern (Strg+S)")} onclick={() => editorUi.dialog = "save"}>
			☁ <span class="title">{linkedFactory.value.title}</span>
		</button>
	{/if}
	<a class="link" href="/factories" data-sveltekit-reload>{t("Community")}</a>
	{#if session.user}
		<a class="link" href="/konto" data-sveltekit-reload title={t("Meine Factories")}>{session.user.username}</a>
	{:else if session.loaded}
		<a class="link" href="/anmelden?next=%2F" data-sveltekit-reload>{t("Anmelden")}</a>
	{/if}
	<button class="link lang" title={t("Sprache wechseln")} onclick={() => session.setLang(i18n.lang === "de" ? "en" : "de")}>{i18n.lang === "de" ? "EN" : "DE"}</button>
</div>

<style lang="scss">
	.community-links {
		display: flex;
		align-items: center;
		gap: 2px;
		margin-right: 8px;
		flex-shrink: 0;
	}
	.link {
		padding: 3px 8px;
		border-radius: 4px;
		color: var(--text);
		text-decoration: none;
		font-size: 0.9em;
		white-space: nowrap;

		&:hover {
			background-color: var(--pages-bar-button-hover-background-color);
		}
	}
	.save {
		color: var(--background-600);
		display: flex;
		gap: 4px;
	}
	.title {
		max-width: 180px;
		overflow: hidden;
		text-overflow: ellipsis;
	}
</style>
