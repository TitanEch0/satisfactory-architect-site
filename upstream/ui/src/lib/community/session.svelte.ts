import { browser } from "$app/environment";
import { api, type ActiveAnnouncement, type Permission, type User } from "./api";
import { i18n, type Lang } from "./i18n.svelte";
import { LocalStorageState } from "$lib/localStorageState.svelte";

/** Logged-in user and site settings, shared by the editor and the community pages. */
class Session {
	user: User | null = $state(null);
	maps: Record<string, string> = $state({});
	registrationOpen = $state(true);
	/** WebSocket URL of our collaboration server, null when the feature is not set up */
	collabUrl: string | null = $state(null);
	/** how many people may be in one shared session (set in the admin panel) */
	collabMaxClients: number | null = $state(null);
	/** factory tags: key -> label (current language) */
	tags: Record<string, string> = $state({});
	gameVersions: string[] = $state([]);
	/** factories shared by followed users since the feed was opened last */
	feedUnread = $state(0);
	notificationsUnread = $state(0);
	/** Cloudflare Turnstile site key (registration, password reset); null = not set up */
	turnstileSitekey: string | null = $state(null);
	/** banner from the admin panel (Einstellungen → Ankündigung) */
	announcement: ActiveAnnouncement | null = $state(null);
	loaded = $state(false);
	private pending: Promise<void> | null = null;

	load(force = false): Promise<void> {
		if (!browser) return Promise.resolve();
		if (this.pending && !force) return this.pending;
		this.pending = api.me()
			.then((res) => {
				this.user = res.user;
				this.maps = res.maps;
				this.registrationOpen = res.registration_open;
				this.collabUrl = res.collab_url ?? null;
				this.collabMaxClients = res.collab_max_clients ?? null;
				this.tags = res.tags ?? {};
				this.gameVersions = res.game_versions ?? [];
				this.feedUnread = res.feed_unread ?? 0;
				this.notificationsUnread = res.notifications_unread ?? 0;
				this.turnstileSitekey = res.turnstile_sitekey ?? null;
				this.announcement = res.announcement ?? null;
			})
			.catch((e) => {
				console.error("Could not load session", e);
			})
			.finally(() => {
				this.loaded = true;
			});
		return this.pending;
	}

	/** switch language; the page reloads so that server-side labels (maps, permissions) come in the new language too */
	setLang(lang: Lang) {
		i18n.set(lang);
		location.reload();
	}

	can(permission: Permission): boolean {
		return this.user?.permissions?.includes(permission) ?? false;
	}

	async logout(): Promise<void> {
		try {
			await api.logout();
		} finally {
			this.user = null;
			linkedFactory.value = null;
		}
	}
}

export const session = new Session();

/** The saved factory the editor's workspace belongs to (so "Speichern" updates it). */
export interface LinkedFactory {
	id: string;
	title: string;
	userId: number;
}
export const linkedFactory = new LocalStorageState<LinkedFactory | null>("community-linked-factory", null);

/** Safe local redirect target from ?next= (only same-site paths). */
export function nextPath(fallback = "/konto"): string {
	if (!browser) return fallback;
	const next = new URLSearchParams(location.search).get("next");
	// browsers read "/\evil.example" or "/<tab>/evil.example" as another site: no backslashes or control characters,
	// and the result must stay on this origin
	if (!next || !next.startsWith("/") || next.includes("\\") || /[\u0000-\u001f\u007f]/.test(next)) return fallback;
	try {
		const url = new URL(next, location.origin);
		return url.origin === location.origin ? url.pathname + url.search + url.hash : fallback;
	} catch {
		return fallback;
	}
}
