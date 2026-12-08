<script lang="ts">
	// Banner from the admin panel (Einstellungen → Ankündigung). Each announcement can be closed once per browser.
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";
	import { LocalStorageState } from "$lib/localStorageState.svelte";

	const { floating = false }: { floating?: boolean } = $props();

	const dismissed = new LocalStorageState<number>("announcement-dismissed", 0);
	const a = $derived(session.announcement);
	const external = $derived(!!a?.link_url && a.link_url.startsWith("https://"));
</script>

{#if a && dismissed.value !== a.id}
	<div class="banner" class:floating class:warning={a.level === "warning"} role="status">
		<span class="icon" aria-hidden="true">{a.level === "warning" ? "⚠" : "ℹ"}</span>
		<span class="text">
			{a.text}
			{#if a.link_url}
				<a href={a.link_url} target={external ? "_blank" : undefined} rel={external ? "noopener noreferrer" : undefined}>{t("Mehr erfahren")}</a>
			{/if}
		</span>
		<button type="button" class="close" title={t("Ausblenden")} aria-label={t("Ausblenden")} onclick={() => (dismissed.value = a.id)}>×</button>
	</div>
{/if}

<style lang="scss">
	.banner {
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 8px 14px;
		background-color: color-mix(in srgb, var(--primary) 16%, var(--background-100, transparent));
		border-bottom: 1px solid var(--primary);
		font-size: 0.95em;
		line-height: 1.4;

		&.warning {
			background-color: color-mix(in srgb, var(--danger-color) 16%, var(--background-100, transparent));
			border-color: var(--danger-color);
		}

		&.floating {
			position: fixed;
			left: 50%;
			bottom: 52px;   /* above the editor's page bar */
			transform: translateX(-50%);
			z-index: 1050;
			width: max-content;
			max-width: min(720px, calc(100vw - 32px));
			border: 1px solid var(--primary);
			border-radius: var(--rounded-border-radius-big);
			background-color: var(--popup-background-color);
			box-shadow: var(--shadow-medium);

			&.warning {
				border-color: var(--danger-color);
			}
		}
	}
	.icon {
		flex: none;
	}
	.text {
		flex: 1;
		min-width: 0;
		a {
			margin-left: 6px;
			white-space: nowrap;
		}
	}
	.close {
		flex: none;
		border: none;
		background: none;
		color: inherit;
		font-size: 1.3em;
		line-height: 1;
		cursor: pointer;
		padding: 0 4px;
		opacity: 0.7;
		&:hover {
			opacity: 1;
		}
	}
</style>
