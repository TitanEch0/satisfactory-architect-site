<script lang="ts">
	// Short introduction to the editor and the community features. Each step is a speech bubble near the
	// part of the screen it explains (fixed corners, so it works without touching the editor's markup).
	import { onMount } from "svelte";
	import { tour, tourDone } from "./tour.svelte";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	type Spot = "center" | "top-left" | "top" | "top-right" | "bottom-right" | "bottom-left";

	const steps = $derived<{ spot: Spot; title: string; text: string }[]>([
		{ spot: "center", title: t("Willkommen bei Satisfactory Architect!"), text: t("Hier planst du deine Fabriken: Maschinen, Förderbänder und Mengen pro Minute. In einer Minute zeigen wir dir das Wichtigste.") },
		{ spot: "top-left", title: t("Menü ☰"), text: t("Oben links: neue Seiten, Import/Export, in deinem Profil speichern, teilen und gemeinsam mit anderen bearbeiten.") },
		{ spot: "top", title: t("Tabs"), text: t("Ganz oben hast du mehrere Factories gleichzeitig offen – mit + öffnest du einen neuen Tab. Ein Punkt zeigt ungespeicherte Änderungen.") },
		{ spot: "top-right", title: t("Speichern"), text: session.user ? t("Strg+S speichert in deinem Profil. Automatisches Speichern stellst du unter „Meine Factories → Einstellungen“ ein.") : t("Melde dich an, um Factories in deinem Profil zu speichern – bis dahin bleibt alles in diesem Browser.") },
		{ spot: "bottom-left", title: t("Seiten"), text: t("Unten wechselst du zwischen den Seiten einer Factory, z. B. Abschnitte deiner Fabrik.") },
		{ spot: "bottom-right", title: t("Community"), text: t("Unten rechts: geteilte Factories anderer, 🔔 Benachrichtigungen, dein Profil, Sprache und der Changelog mit allen Neuerungen.") },
		{ spot: "center", title: t("Viel Spaß beim Planen!"), text: t("Die Tour kannst du jederzeit mit „?“ unten rechts neu starten.") },
	]);
	const current = $derived(steps[tour.step] ?? steps[0]);

	onMount(() => {
		const params = new URLSearchParams(location.search);
		if (params.get("tour") === "1") {
			history.replaceState(history.state, "", location.pathname);
			tour.start();
		} else if (!tourDone.value && !params.has("room") && !params.has("open") && !params.has("import")) {
			// first visit: start after the editor has settled
			setTimeout(() => tour.start(), 1200);
		}
	});

	function next() {
		if (tour.step >= steps.length - 1) tour.finish();
		else tour.step++;
	}

	function onKey(e: KeyboardEvent) {
		if (!tour.open) return;
		if (e.key === "Escape") tour.finish();
		if (e.key === "ArrowRight" || e.key === "Enter") next();
		if (e.key === "ArrowLeft" && tour.step > 0) tour.step--;
	}
</script>

<svelte:window onkeydown={onKey} />

{#if tour.open}
	<div class="backdrop" class:dim={current.spot === "center"}></div>
	<div class="bubble {current.spot}" role="dialog" aria-modal="true" aria-label={current.title}>
		<div class="progress">{tour.step + 1}/{steps.length}</div>
		<h3>{current.title}</h3>
		<p>{current.text}</p>
		<div class="actions">
			<button class="skip" onclick={() => tour.finish()}>{tour.step < steps.length - 1 ? t("Überspringen") : ""}</button>
			<span class="spacer"></span>
			{#if tour.step > 0}<button class="btn" onclick={() => tour.step--}>{t("Zurück")}</button>{/if}
			<button class="btn primary" onclick={next}>{tour.step < steps.length - 1 ? t("Weiter") : t("Los geht's")}</button>
		</div>
	</div>
{/if}

<style lang="scss">
	.backdrop {
		position: fixed;
		inset: 0;
		z-index: 1200;
		background: rgba(0, 0, 0, 0.15);
		&.dim {
			background: rgba(0, 0, 0, 0.45);
		}
	}
	.bubble {
		position: fixed;
		z-index: 1201;
		width: min(340px, calc(100vw - 32px));
		padding: 14px 16px;
		border-radius: var(--rounded-border-radius-big);
		background-color: var(--popup-background-color);
		border: 2px solid var(--primary);
		box-shadow: var(--shadow-medium);
		h3 {
			margin: 0 0 6px;
		}
		p {
			margin: 0 0 12px;
			line-height: 1.45;
		}
		&.center {
			top: 50%;
			left: 50%;
			transform: translate(-50%, -50%);
		}
		&.top-left {
			top: 70px;
			left: 16px;
		}
		&.top {
			top: 40px;
			left: 50%;
			transform: translateX(-50%);
		}
		&.top-right {
			top: 40px;
			right: 16px;
		}
		&.bottom-left {
			bottom: 50px;
			left: 16px;
		}
		&.bottom-right {
			bottom: 50px;
			right: 16px;
		}
	}
	.progress {
		float: right;
		font-size: 0.8em;
		opacity: 0.6;
	}
	.actions {
		display: flex;
		align-items: center;
		gap: 6px;
		.spacer {
			flex: 1;
		}
	}
	.skip {
		background: none;
		border: none;
		color: inherit;
		opacity: 0.7;
		cursor: pointer;
		padding: 0;
	}
	.btn {
		padding: 5px 12px;
		border-radius: 6px;
		border: 1px solid var(--background-300, #555);
		background: transparent;
		color: inherit;
		cursor: pointer;
		&.primary {
			background-color: var(--primary);
			border-color: var(--primary);
			color: var(--button-primary-text-color, #000);
		}
	}
</style>
