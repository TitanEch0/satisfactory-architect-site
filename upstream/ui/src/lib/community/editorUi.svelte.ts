import type { AppState } from "$lib/datamodel/AppState.svelte";
import { api } from "./api";
import { linkedFactory, session } from "./session.svelte";
import { t } from "./i18n.svelte";
import { factoryExtras } from "./factoryInsights";

export type EditorDialog = "save" | "share" | null;

/** State of the community UI inside the editor (dialog + toast). */
class EditorUi {
	dialog: EditorDialog = $state(null);
	toastText = $state("");
	toastKind: "info" | "error" = $state("info");
	saving = $state(false);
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

	/** Saves the workspace into the linked factory (data only). */
	async quickSave(app: AppState) {
		const link = linkedFactory.value;
		if (!this.canQuickSave || !link || this.saving) {
			this.dialog = "save";
			return;
		}
		this.saving = true;
		try {
			const data = app.toJSON({ forceToJson: true });
			const res = await api.updateFactory(link.id, { data, ...(await factoryExtras(data, link.title)) });
			linkedFactory.value = { ...link, title: res.factory.title };
			this.toast(t("„{title}“ gespeichert", { title: res.factory.title }));
		} catch (e: any) {
			if (e.status === 404 || e.status === 403) {
				// deleted or no longer ours: save as new instead
				linkedFactory.value = null;
				this.dialog = "save";
			}
			this.toast(e.message, "error", 6000);
		} finally {
			this.saving = false;
		}
	}
}

export const editorUi = new EditorUi();
