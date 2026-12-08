import type { AppState } from "$lib/datamodel/AppState.svelte";
import { api } from "./api";
import { linkedFactory, session } from "./session.svelte";
import { t } from "./i18n.svelte";
import { factoryExtras } from "./factoryInsights";
import { contentHash, editorTabs } from "./tabs.svelte";

export type EditorDialog = "save" | "share" | null;

/** State of the community UI inside the editor (dialog + toast). */
class EditorUi {
	dialog: EditorDialog = $state(null);
	/** production chain planner (PlannerDialog) */
	planner = $state(false);
	/** template picker (TemplateDialog) */
	templates = $state(false);
	toastText = $state("");
	toastKind: "info" | "error" = $state("info");
	saving = $state(false);
	/** time of the last successful save to the profile (ms) */
	lastSavedAt: number | null = $state(null);
	private toastTimer: ReturnType<typeof setTimeout> | null = null;

	toast(text: string, kind: "info" | "error" = "info", ms = 3500) {
		this.toastText = text;
		this.toastKind = kind;
		if (this.toastTimer) clearTimeout(this.toastTimer);
		this.toastTimer = setTimeout(() => (this.toastText = ""), ms);
	}

	/** True when the workspace belongs to a factory of the logged-in user */
	get canQuickSave(): boolean {
		const link = linkedFactory.value;
		return !!link && !!session.user && link.userId === session.user.id;
	}

	/** Marks the workspace as saved (status, autosave, tab dot). */
	savedNow(data: unknown) {
		this.lastSavedAt = Date.now();
		editorTabs.markSaved(contentHash(data));
	}

	/** Saves the workspace into the linked factory (data only). silent: autosave, no toast on success. */
	async quickSave(app: AppState, opts: { silent?: boolean } = {}): Promise<boolean> {
		const link = linkedFactory.value;
		if (this.saving) return false;
		if (!this.canQuickSave || !link) {
			if (!opts.silent) this.dialog = "save";
			return false;
		}
		this.saving = true;
		try {
			const data = app.toJSON({ forceToJson: true });
			const res = await api.updateFactory(link.id, { data, ...(await factoryExtras(data, link.title)) });
			linkedFactory.value = { ...link, title: res.factory.title };
			this.savedNow(data);
			if (!opts.silent) this.toast(t("„{title}“ gespeichert", { title: res.factory.title }));
			return true;
		} catch (e: any) {
			if (e.status === 404 || e.status === 403) {
				// deleted or no longer ours: save as new instead
				linkedFactory.value = null;
				this.dialog = "save";
			}
			this.toast(opts.silent ? t("Automatisches Speichern fehlgeschlagen: {error}", { error: e.message }) : e.message, "error", 6000);
			return false;
		} finally {
			this.saving = false;
		}
	}
}

export const editorUi = new EditorUi();
