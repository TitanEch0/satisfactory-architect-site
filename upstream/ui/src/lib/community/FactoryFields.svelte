<script lang="ts">
	import type { FactoryFieldValues, Visibility } from "./api";
	import ModPicker from "./ModPicker.svelte";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	interface Props {
		values: FactoryFieldValues;
		/** Moderation removed it: it cannot be shared again */
		removed?: boolean;
		/** false for co-authors: only the creator decides who sees the factory */
		canShare?: boolean;
	}
	let { values = $bindable(), removed = false, canShare = true }: Props = $props();

	const verified = $derived(session.user?.email_verified === true);

	const MAX_TAGS = 5;
	// a factory keeps its version even when the admins removed it from the list since
	const versionOptions = $derived(values.game_version && !session.gameVersions.includes(values.game_version) ? [...session.gameVersions, values.game_version] : session.gameVersions);

	function toggleTag(key: string) {
		values.tags = values.tags.includes(key) ? values.tags.filter((x) => x !== key) : [...values.tags, key];
	}

	const visibilityOptions = $derived<{ value: Visibility; label: string; icon: string; hint: string }[]>([
		{ value: "private", label: t("Privat"), icon: "🔒", hint: t("Nur du siehst sie.") },
		{ value: "link", label: t("Per Link"), icon: "🔗", hint: t("Jeder mit dem Link kann sie öffnen; nicht in Listen.") },
		{ value: "public", label: t("Öffentlich"), icon: "🌍", hint: t("In der Community-Liste und auf deinem Profil, bewertbar.") },
	]);
</script>

<label class="c-field">
	<span>{t("Titel")}</span>
	<input type="text" maxlength="100" required bind:value={values.title} placeholder={t("z. B. Schwere Modulrahmen – Felsige Wüste")} />
</label>

<label class="c-field">
	<span>{t("Beschreibung")} <span class="c-muted">({t("optional")})</span></span>
	<textarea maxlength="5000" bind:value={values.description} placeholder={t("Was produziert die Factory, welche Alternativrezepte, Tipps…")}></textarea>
</label>

<label class="c-field">
	<span>{t("Karte / Startgebiet")}</span>
	<select bind:value={values.map}>
		<option value="">– {t("keine Angabe")} –</option>
		{#each Object.entries(session.maps) as [key, label] (key)}
			<option value={key}>{label}</option>
		{/each}
	</select>
</label>
{#if values.map === "custom"}
	<label class="c-field">
		<span>{t("Name der Karte")}</span>
		<input type="text" maxlength="80" required bind:value={values.map_custom} placeholder={t("z. B. Name der Map-Mod oder des Gebiets")} />
	</label>
{/if}

<div class="c-field">
	<span>{t("Verwendete Mods")}</span>
	<ModPicker bind:selected={values.mods} />
</div>

<label class="c-field">
	<span>{t("Spielversion")}</span>
	<select bind:value={values.game_version}>
		<option value="">– {t("keine Angabe")} –</option>
		{#each versionOptions as v (v)}
			<option value={v}>{v}</option>
		{/each}
	</select>
</label>

<div class="c-field">
	<span>{t("Tags")} <span class="c-muted">({t("bis zu {n}, für die Suche in der Community", { n: MAX_TAGS })})</span></span>
	<div class="tag-picker">
		{#each Object.entries(session.tags) as [key, label] (key)}
			{@const on = values.tags.includes(key)}
			<button type="button" class="tag" class:on aria-pressed={on} disabled={!on && values.tags.length >= MAX_TAGS} onclick={() => toggleTag(key)}>
				{on ? "✓ " : ""}{label}
			</button>
		{/each}
	</div>
</div>

<div class="c-field">
	<span>{t("Sichtbarkeit")}</span>
	<div class="visibility">
		{#each visibilityOptions as opt (opt.value)}
			{@const locked = (!canShare && values.visibility !== opt.value) || (opt.value !== "private" && (removed || (!verified && values.visibility !== opt.value)))}
			<label class="option" class:selected={values.visibility === opt.value} class:locked>
				<input type="radio" name="visibility" value={opt.value} bind:group={values.visibility} disabled={locked} />
				<span class="text">
					<strong>{opt.icon} {opt.label}</strong>
					<span class="c-hint">{opt.hint}</span>
				</span>
			</label>
		{/each}
	</div>
	{#if !canShare}
		<span class="c-hint">{t("Die Sichtbarkeit legt der Ersteller fest.")}</span>
	{:else if removed}
		<span class="c-hint">{t("Von der Moderation entfernt – kann nicht erneut geteilt werden.")}</span>
	{:else if !verified}
		<span class="c-hint">{t("Bestätige zuerst deine E-Mail-Adresse (Link in der Registrierungs-Mail), um Factories zu teilen.")}</span>
	{/if}
</div>

<style lang="scss">
	.tag-picker {
		display: flex;
		flex-wrap: wrap;
		gap: 6px;
	}
	.tag {
		padding: 3px 10px;
		border-radius: 999px;
		border: 1px solid var(--background-300);
		background: transparent;
		color: inherit;
		font: inherit;
		font-size: 0.85em;
		cursor: pointer;
		&.on {
			border-color: var(--primary);
			background-color: color-mix(in srgb, var(--primary) 18%, transparent);
		}
		&:disabled {
			opacity: 0.4;
			cursor: not-allowed;
		}
	}

	.visibility {
		display: grid;
		grid-template-columns: repeat(3, 1fr);
		gap: 8px;
		@media (max-width: 560px) {
			grid-template-columns: 1fr;
		}
	}
	.option {
		display: flex;
		gap: 8px;
		align-items: flex-start;
		padding: 8px 10px;
		border: 1px solid var(--background-300);
		border-radius: var(--rounded-border-radius);
		cursor: pointer;
		&.selected {
			border-color: var(--primary);
			background-color: color-mix(in srgb, var(--primary) 12%, transparent);
		}
		&.locked {
			opacity: 0.5;
			cursor: not-allowed;
		}
		input {
			margin-top: 4px;
			accent-color: var(--primary);
		}
	}
	.text {
		display: flex;
		flex-direction: column;
		line-height: 1.3;
		gap: 2px;
	}
</style>
