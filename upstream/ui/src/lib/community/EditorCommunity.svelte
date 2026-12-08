<script lang="ts">
	// Community features inside the editor: save/share dialog, toasts, and opening shared factories (/?open=<id>, /?import=<id>).
	import type { AppState } from "$lib/datamodel/AppState.svelte";
	import type { EventStream } from "$lib/EventStream.svelte";
	import { showConfirmationPrompt } from "$lib/utilties";
	import { onMount } from "svelte";
	import { api } from "./api";
	import { editorUi } from "./editorUi.svelte";
	import FactoryDialog from "./FactoryDialog.svelte";
	import { linkedFactory, session } from "./session.svelte";
	import { t } from "./i18n.svelte";
	import { collabAuth } from "./collab.svelte";
	import { editorTabs } from "./tabs.svelte";
	import ChatPanel from "./ChatPanel.svelte";
	import AnnouncementBanner from "./AnnouncementBanner.svelte";
	import PlannerDialog from "./PlannerDialog.svelte";
	import FollowMode from "./FollowMode.svelte";
	import TemplateDialog from "./TemplateDialog.svelte";
	import EditorTour from "./EditorTour.svelte";
	import StartHint from "./StartHint.svelte";

	interface Props {
		app: AppState;
		eventStream: EventStream;
	}
	const { app, eventStream }: Props = $props();

	onMount(() => {
		session.load().then(handleUrlParams);
		// keep the collaboration token fresh, so automatic reconnects keep working in long sessions
		const timer = setInterval(() => {
			if (session.user && session.collabUrl) collabAuth.ensureToken().catch(() => {});
		}, 30 * 60 * 1000);
		return () => clearInterval(timer);
	});

	/** /?room=<id>: invite link for a collaboration room – opens the dialog with the room prefilled */
	async function handleInvite(roomId: string) {
		if (!session.collabUrl) return;
		if (!session.user) {
			editorUi.toast(t("Du wurdest zu einer gemeinsamen Sitzung eingeladen. Melde dich an, um beizutreten."), "info", 7000);
			setTimeout(() => (location.href = "/anmelden?next=" + encodeURIComponent("/?room=" + roomId)), 1500);
			return;
		}
		try {
			await collabAuth.ensureToken();
			collabAuth.inviteRoomId = roomId;
			eventStream.emit({ type: "showConnectionOverlay" });
		} catch (e: any) {
			editorUi.toast(e?.message ?? t("Die Zusammenarbeit ist gerade nicht verfügbar."), "error", 7000);
		}
	}

	async function handleUrlParams() {
		const params = new URLSearchParams(location.search);
		const room = params.get("room");
		if (room && /^[A-Za-z0-9_-]{4,64}$/.test(room)) {
			history.replaceState(history.state, "", location.pathname);
			await handleInvite(room);
			return;
		}
		const openId = params.get("open");
		const importId = params.get("import");
		const id = openId ?? importId;
		if (!id || !/^[A-Za-z0-9]{10}$/.test(id)) return;
		history.replaceState(history.state, "", location.pathname);
		try {
			const meta = (await api.getFactory(id)).factory;
			if (openId) {
				// own factory that is already open: just switch to its tab (keeps unsaved changes there)
				const editable = meta.is_owner || meta.can_edit === true;
				const existing = editable ? editorTabs.findByFactory(meta.id) : undefined;
				if (editorTabs.inCollaboration(app)) {
					editorUi.toast(t("Während einer gemeinsamen Sitzung kannst du keine Tabs wechseln. Verlasse zuerst die Sitzung."), "error", 7000);
					return;
				}
				if (existing) {
					await editorTabs.switchTo(app, existing.id);
					editorUi.toast(t("„{title}“ war schon geöffnet", { title: meta.title }));
					return;
				}
				const data = await api.getFactoryData(id, true);
				data.name = meta.title;
				const link = editable && session.user ? { id: meta.id, title: meta.title, userId: session.user.id } : null;
				// a copy of someone else's public factory remembers its origin ("Basiert auf …" when saved)
				const basedOn = !editable && meta.visibility === "public" ? { id: meta.id, title: meta.title } : null;
				await editorTabs.open(app, { json: data, title: meta.title, link, saved: !!link, basedOn });
				editorUi.toast(editable ? t("„{title}“ in neuem Tab geöffnet", { title: meta.title }) : t("Kopie von „{title}“ in neuem Tab geöffnet – speichere sie in deinem Profil, um sie zu behalten", { title: meta.title }), "info", 6000);
			} else {
				const data = await api.getFactoryData(id, true);
				const pages = app.insertPagesFromJSON(data, "external");
				if (pages.length > 0) app.setCurrentPage(pages[0]);
				editorUi.toast(t("{n} Seite(n) aus „{title}“ importiert", { n: pages.length, title: meta.title }), "info", 5000);
			}
		} catch (e: any) {
			console.error(e);
			editorUi.toast(e?.message ?? t("Die Factory konnte nicht geladen werden."), "error", 7000);
		}
	}

	function onKeyDown(e: KeyboardEvent) {
		// Ctrl+S: save into the profile
		if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === "s") {
			e.preventDefault();
			if (editorUi.canQuickSave) {
				editorUi.quickSave(app);
			} else {
				editorUi.dialog = "save";
			}
		}
	}
</script>

<svelte:window onkeydown={onKeyDown} />

<ChatPanel {app} />
<EditorTour />
<StartHint {app} />
<AnnouncementBanner floating />
<FollowMode {app} />

{#if editorUi.templates}
	<TemplateDialog {app} />
{/if}

{#if editorUi.planner}
	<PlannerDialog {app} />
{/if}

{#if editorUi.dialog}
	<FactoryDialog {app} mode={editorUi.dialog} />
{/if}

{#if editorUi.toastText}
	<div class="toast" class:error={editorUi.toastKind === "error"} role="status">{editorUi.toastText}</div>
{/if}

<style lang="scss">
	.toast {
		position: fixed;
		left: 50%;
		bottom: 56px;
		transform: translateX(-50%);
		z-index: 1100;
		max-width: min(560px, calc(100vw - 32px));
		padding: 10px 16px;
		border-radius: var(--rounded-border-radius-big);
		background-color: var(--popup-background-color);
		border: 1px solid var(--primary);
		box-shadow: var(--shadow-medium);
		white-space: pre-line;
		pointer-events: none;

		&.error {
			border-color: var(--danger-color);
		}
	}
</style>
