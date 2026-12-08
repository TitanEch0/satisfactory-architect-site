// Factory tabs in the editor. The editor keeps one AppState; switching a tab stores the current workspace
// (IndexedDB – several factories do not fit into localStorage) and loads the other one into the same AppState.
// The active tab's content stays where upstream keeps it (localStorage "app-state").
import type { AppState } from "$lib/datamodel/AppState.svelte";
import { GraphPage } from "$lib/datamodel/GraphPage.svelte";
import { LocalStorageState } from "$lib/localStorageState.svelte";
import { ServerConnectionState } from "$lib/sync/ServerConnection.svelte";
import { linkedFactory, type LinkedFactory } from "./session.svelte";

/** most tabs at the same time */
export const MAX_TABS = 12;

/** a public factory of someone else that a tab was copied from ("Basiert auf …" when saved) */
export interface TabSource {
	id: string;
	title: string;
}

export interface EditorTab {
	id: string;
	title: string;
	link: LinkedFactory | null;
	basedOn?: TabSource | null;
	/** content hash of the last state saved to the profile (null = never saved) */
	savedHash: string | null;
	/** inactive tabs: had unsaved changes when they were left */
	unsaved?: boolean;
}

interface TabsState {
	tabs: EditorTab[];
	activeId: string;
}

const tabsStore = new LocalStorageState<TabsState | null>("editor-tabs", null);

// ------------------------------------------------------------------ IndexedDB for inactive tabs

const DB_NAME = "satisfactory-editor";
const STORE = "tabs";

function openDb(): Promise<IDBDatabase> {
	return new Promise((resolve, reject) => {
		const req = indexedDB.open(DB_NAME, 1);
		req.onupgradeneeded = () => req.result.createObjectStore(STORE);
		req.onsuccess = () => resolve(req.result);
		req.onerror = () => reject(req.error);
	});
}

async function idb<T>(mode: IDBTransactionMode, fn: (store: IDBObjectStore) => IDBRequest): Promise<T> {
	const db = await openDb();
	return new Promise((resolve, reject) => {
		const tx = db.transaction(STORE, mode);
		const req = fn(tx.objectStore(STORE));
		tx.oncomplete = () => resolve(req.result as T);
		tx.onerror = () => reject(tx.error);
	});
}

// stored as JSON text: the workspace contains Svelte state proxies, which IndexedDB cannot clone
const putTabData = (id: string, json: unknown) => idb<void>("readwrite", (s) => s.put(JSON.stringify(json), id));
const getTabData = async (id: string): Promise<any | null> => {
	const text = await idb<string | undefined>("readonly", (s) => s.get(id));
	return typeof text === "string" ? JSON.parse(text) : null;
};
const deleteTabData = (id: string) => idb<void>("readwrite", (s) => s.delete(id));

// ------------------------------------------------------------------ content hash (what autosave and "unsaved" compare)

/** Hash of the content only: camera position, selection and current page do not count as changes. */
export function contentHash(appJson: any): string {
	const content = JSON.stringify({
		n: appJson?.name ?? null,
		p: (appJson?.pages ?? []).map((p: any) => [p.id, p.name, p.icon, p.nodes, p.edges]),
	});
	// FNV-1a 32 bit, twice with different seeds to make collisions very unlikely
	let h1 = 0x811c9dc5;
	let h2 = 0x01000193 ^ content.length;
	for (let i = 0; i < content.length; i++) {
		const c = content.charCodeAt(i);
		h1 = Math.imul(h1 ^ c, 0x01000193);
		h2 = Math.imul(h2 ^ c, 0x5bd1e995);
	}
	return (h1 >>> 0).toString(36) + (h2 >>> 0).toString(36) + content.length.toString(36);
}

function newId(): string {
	return Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
}

// ------------------------------------------------------------------ tabs

class EditorTabs {
	tabs: EditorTab[] = $state([]);
	activeId = $state("");
	busy = $state(false);
	/** hash of the current workspace, updated (debounced) by FactoryTabs.svelte */
	currentHash: string | null = $state(null);

	get active(): EditorTab | undefined {
		return this.tabs.find((t) => t.id === this.activeId);
	}

	/** unsaved changes in the active tab */
	get dirty(): boolean {
		const tab = this.active;
		return !!tab && this.currentHash !== null && this.currentHash !== tab.savedHash;
	}

	private persist() {
		tabsStore.value = { tabs: $state.snapshot(this.tabs) as EditorTab[], activeId: this.activeId };
	}

	/** First start (or first start with tabs): one tab for the existing workspace. */
	init(app: AppState) {
		const stored = tabsStore.value;
		if (stored && stored.tabs.length > 0 && stored.tabs.some((t) => t.id === stored.activeId)) {
			this.tabs = stored.tabs;
			this.activeId = stored.activeId;
			// the profile link of the active tab is the global one (save dialog, quick save)
			linkedFactory.value = this.active?.link ?? null;
			return;
		}
		const link = linkedFactory.value;
		const hash = contentHash(app.toJSON({ forceToJson: true }));
		const tab: EditorTab = { id: newId(), title: this.titleOf(app), link, savedHash: link ? hash : null };
		this.tabs = [tab];
		this.activeId = tab.id;
		this.persist();
	}

	titleOf(app: AppState): string {
		return linkedFactory.value?.title || app.name || app.pages[0]?.name || "";
	}

	/** keeps the active tab's title/link in step with the workspace */
	syncActive(app: AppState) {
		const tab = this.active;
		if (!tab) return;
		const title = this.titleOf(app);
		const link = linkedFactory.value;
		if (tab.title !== title || JSON.stringify(tab.link) !== JSON.stringify(link)) {
			this.tabs = this.tabs.map((t) => (t.id === tab.id ? { ...t, title, link } : t));
			this.persist();
		}
	}

	/** sets where the active tab was copied from (used when it is saved as a new factory) */
	setBasedOn(source: TabSource | null) {
		this.tabs = this.tabs.map((t) => (t.id === this.activeId ? { ...t, basedOn: source } : t));
		this.persist();
	}

	/** the active tab has no profile link and no content worth keeping (a joined session can use it) */
	activeIsBlank(app: AppState): boolean {
		const tab = this.active;
		if (!tab || tab.link) return false;
		const json = app.toJSON({ forceToJson: true }) as any;
		return (json.pages ?? []).every((p: any) => (p.nodes ?? []).length === 0);
	}

	markSaved(hash: string) {
		this.tabs = this.tabs.map((t) => (t.id === this.activeId ? { ...t, savedHash: hash } : t));
		this.persist();
	}

	inCollaboration(app: AppState): boolean {
		return app.serverConnection.state !== ServerConnectionState.Disconnected && app.serverConnection.roomId !== null;
	}

	/** stores the active workspace, so another tab can be loaded */
	private async stashActive(app: AppState) {
		const tab = this.active;
		if (!tab) return;
		const json = app.toJSON({ forceToJson: true });
		await putTabData(tab.id, json);
		const unsaved = this.dirty || tab.savedHash === null;
		this.tabs = this.tabs.map((t) => (t.id === tab.id ? { ...t, title: this.titleOf(app), unsaved } : t));
	}

	private activate(app: AppState, tab: EditorTab, json: any | null) {
		if (json) {
			app.replaceFromJSON(json);
		} else {
			const page = GraphPage.newDefault(app, "Page 1");
			app.pages = [page];
			app.setCurrentPage(page);
			app.name = undefined;
		}
		this.activeId = tab.id;
		this.tabs = this.tabs.map((t) => (t.id === tab.id ? { ...t, unsaved: undefined } : t));
		linkedFactory.value = tab.link;
		this.currentHash = contentHash(app.toJSON({ forceToJson: true }));
		app.saveToLocalStorage(app.toJSON({ forceToJson: true }));
		this.persist();
	}

	async switchTo(app: AppState, id: string): Promise<void> {
		if (id === this.activeId || this.busy) return;
		const target = this.tabs.find((t) => t.id === id);
		if (!target) return;
		this.busy = true;
		try {
			await this.stashActive(app);
			const json = await getTabData(id);
			this.activate(app, target, json ?? null);
			await deleteTabData(id);
		} finally {
			this.busy = false;
		}
	}

	/** new empty tab, or a tab with the given content (opened factory) */
	async open(app: AppState, init?: { json: any; title: string; link: LinkedFactory | null; saved: boolean; basedOn?: TabSource | null }): Promise<void> {
		if (this.busy) return;
		this.busy = true;
		try {
			await this.stashActive(app);
			const tab: EditorTab = { id: newId(), title: init?.title ?? "", link: init?.link ?? null, savedHash: null, basedOn: init?.basedOn ?? null };
			this.tabs = [...this.tabs, tab];
			this.activate(app, tab, init?.json ?? null);
			if (init?.saved) {
				this.markSaved(this.currentHash!);
			}
		} finally {
			this.busy = false;
		}
	}

	findByFactory(factoryId: string): EditorTab | undefined {
		return this.tabs.find((t) => t.link?.id === factoryId);
	}

	async close(app: AppState, id: string): Promise<void> {
		if (this.busy) return;
		const index = this.tabs.findIndex((t) => t.id === id);
		if (index === -1) return;
		if (this.tabs.length === 1) {
			// last tab: start over with an empty workspace
			this.busy = true;
			try {
				const tab: EditorTab = { id: newId(), title: "", link: null, savedHash: null };
				this.tabs = [tab];
				this.activate(app, tab, null);
			} finally {
				this.busy = false;
			}
			return;
		}
		if (id === this.activeId) {
			const neighbour = this.tabs[index + 1] ?? this.tabs[index - 1];
			this.busy = true;
			try {
				const json = await getTabData(neighbour.id);
				this.tabs = this.tabs.filter((t) => t.id !== id);
				this.activate(app, neighbour, json ?? null);
				await deleteTabData(neighbour.id);
			} finally {
				this.busy = false;
			}
		} else {
			this.tabs = this.tabs.filter((t) => t.id !== id);
			this.persist();
			await deleteTabData(id);
		}
	}

	/** unsaved changes in a tab (inactive tabs: never saved to the profile) */
	tabHasUnsaved(tab: EditorTab): boolean {
		return tab.id === this.activeId ? this.dirty || tab.savedHash === null : (tab.unsaved ?? tab.savedHash === null);
	}
}

export const editorTabs = new EditorTabs();
