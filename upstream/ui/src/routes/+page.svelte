<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { t } from "$lib/community/i18n.svelte";
	import { browser } from "$app/environment";
    import AppStateView from "./AppStateView.svelte";

	const isBrowserSupported = (() => {
		if (!browser) {
			return true;
		}
		const set = new Set();
		const setValues = set.values();
		const supportsSetIterMap = typeof setValues?.map === "function";

		return supportsSetIterMap;
	})();

</script>

<svelte:head>
	<title>{t("Satisfactory Architect – Fabrikplaner für Satisfactory")}</title>
</svelte:head>
<Seo description={t("Plane deine Satisfactory-Fabriken im Browser: Produktionsketten, Strom und Übertakten, fertige Vorlagen, gemeinsames Bearbeiten und Community-Factories.")} />

{#if isBrowserSupported}
	<AppStateView />
{:else}
	<div class="unsupported-browser">
		<p>
			This browser is not supported. Please update to a newer version.
		</p>
	</div>
{/if}

<style lang="scss">
	.unsupported-browser {
		width: 100%;
		height: 100dvh;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 2rem;
		font-weight: bold;
		text-align: center;
		background-color: var(--error-background-color);
		color: var(--error-text-color);
	}
</style>
