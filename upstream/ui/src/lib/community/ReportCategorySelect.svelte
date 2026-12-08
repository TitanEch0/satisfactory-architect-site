<script lang="ts">
	// Reason category for a report (factory or comment); the moderators filter by it.
	import type { ReportCategory } from "./api";
	import { t } from "./i18n.svelte";

	let { value = $bindable() }: { value: ReportCategory } = $props();

	const options = $derived<{ value: ReportCategory; label: string }[]>([
		{ value: "spam", label: t("Spam oder Werbung") },
		{ value: "abuse", label: t("Beleidigend oder unangemessen") },
		{ value: "copyright", label: t("Ohne Erlaubnis kopiert") },
		{ value: "other", label: t("Sonstiges") },
	]);
</script>

<label class="c-field">
	<span>{t("Grund")}</span>
	<select bind:value>
		{#each options as o (o.value)}<option value={o.value}>{o.label}</option>{/each}
	</select>
</label>
