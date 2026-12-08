<script lang="ts">
	// Which notifications appear under 🔔 and in the weekly e-mail, per kind.
	import { api, type NotificationType } from "./api";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	const kinds = $derived<{ type: NotificationType; label: string }[]>([
		{ type: "comment", label: t("Kommentare zu deinen Factories") },
		{ type: "reply", label: t("Antworten auf deine Kommentare") },
		{ type: "mention", label: t("Erwähnungen (@Name)") },
		{ type: "rating", label: t("Bewertungen") },
		{ type: "follow", label: t("Neue Follower") },
		{ type: "derivative", label: t("Weiterentwicklungen deiner Factories") },
		{ type: "invite", label: t("Einladungen zu Sitzungen") },
		{ type: "featured", label: t("Empfehlungen durch das Team") },
		{ type: "challenge", label: t("Challenge-Ergebnisse") },
		{ type: "coauthor", label: t("Als Co-Autor hinzugefügt") },
		{ type: "update", label: t("Updates abonnierter Factories") },
	]);

	const initial = () => {
		const p = session.user?.notify_prefs ?? {};
		return Object.fromEntries(kinds.map((k) => [k.type, { bell: p[k.type]?.bell ?? true, mail: p[k.type]?.mail ?? true, push: p[k.type]?.push ?? true }])) as Record<string, { bell: boolean; mail: boolean; push: boolean }>;
	};
	let prefs = $state(initial());
	let busy = $state(false);
	let message = $state("");

	async function save() {
		busy = true;
		message = "";
		try {
			session.user = (await api.setNotifyPrefs(prefs)).user;
			message = t("Gespeichert.");
		} catch (e: any) {
			message = e.message;
		} finally {
			busy = false;
		}
	}
</script>

<table class="prefs">
	<thead><tr><th></th><th>🔔</th><th>{t("Wochen-Mail")}</th><th>{t("Push")}</th></tr></thead>
	<tbody>
		{#each kinds as k (k.type)}
			<tr>
				<td>{k.label}</td>
				<td><input type="checkbox" bind:checked={prefs[k.type].bell} onchange={() => { if (!prefs[k.type].bell) { prefs[k.type].mail = false; prefs[k.type].push = false; } }} /></td>
				<td><input type="checkbox" bind:checked={prefs[k.type].mail} disabled={!prefs[k.type].bell} /></td>
				<td><input type="checkbox" bind:checked={prefs[k.type].push} disabled={!prefs[k.type].bell} /></td>
			</tr>
		{/each}
	</tbody>
</table>
<div class="c-actions">
	{#if message}<span class="c-hint">{message}</span>{/if}
	<button class="c-btn" type="button" disabled={busy} onclick={save}>{t("Auswahl speichern")}</button>
</div>

<style lang="scss">
	.prefs {
		width: 100%;
		border-collapse: collapse;
		margin: 6px 0;
		font-size: 0.92em;
		th,
		td {
			padding: 3px 4px;
			text-align: center;
		}
		th:first-child,
		td:first-child {
			text-align: left;
		}
	}
</style>
