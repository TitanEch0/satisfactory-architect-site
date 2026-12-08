// Client for the community backend (PHP, /api/*): accounts, saved and shared factories, admin.
import { i18n, t } from "./i18n.svelte";

export interface User {
	id: number;
	username: string;
	bio: string;
	created_at: number;
	email?: string;
	email_verified?: boolean;
	/** true when the user has any staff permission */
	is_admin?: boolean;
	is_superadmin?: boolean;
	role?: string | null;
	permissions?: Permission[];
	/** 0 = off */
	autosave_seconds?: number;
	digest_weekly?: boolean;
	/** alternate recipes unlocked in the game */
	alt_recipes?: string[];
	/** per notification type: shown under 🔔 / in the weekly e-mail (missing = both on) */
	notify_prefs?: Partial<Record<NotificationType, { bell: boolean; mail: boolean; push?: boolean }>>;
	two_factor?: boolean;
	steam_linked?: boolean;
}

export type Permission =
	| "log.view"
	| "factories.remove"
	| "factories.delete"
	| "factories.view_private"
	| "reports.manage"
	| "ratings.manage"
	| "users.view"
	| "users.ban"
	| "roles.manage"
	| "settings.manage"
	| "comments.manage"
	| "sessions.manage"
	| "factories.feature"
	| "challenges.manage"
	| "users.edit";

/** editable site settings (admin panel → Einstellungen) */
export type SettingKey = "collab_max_clients" | "collab_max_rooms" | "collab_max_rooms_per_user" | "revisions_keep" | "game_versions" | "comment_blocklist" | "new_account_comments";
export type SiteSetting =
	| { type: "int"; value: number; default: number; min: number; max: number }
	| { type: "list"; value: string; default: string; max_items: number; max_length: number };
export type SiteSettings = Record<SettingKey, SiteSetting>;

/** private = only you, link = anyone with the link, public = listed in the community and on your profile */
export type Visibility = "private" | "link" | "public";

export function visibilityLabel(v: Visibility): string {
	return t(v === "private" ? "Privat" : v === "link" ? "Per Link" : "Öffentlich");
}
export const visibilities: Visibility[] = ["private", "link", "public"];

export interface ModRef {
	id: string;
	ref: string;
	name: string;
	logo: string;
}

/** an end product of a factory: item class, display name, icon path */
export interface ProductRef {
	c: string;
	n: string;
	i: string;
}

export interface ModSearchResult extends ModRef {
	description: string;
	downloads: number;
}

export interface FactoryMeta {
	id: string;
	title: string;
	description: string;
	map: string | null;
	map_label: string | null;
	map_custom: string;
	mods: ModRef[];
	page_count: number;
	node_count: number;
	building_count: number;
	data_size: number;
	visibility: Visibility;
	is_public: boolean;
	rating_avg: number | null;
	rating_count: number;
	my_rating?: number | null;
	views: number;
	copies: number;
	created_at: number;
	updated_at: number;
	shared_at: number | null;
	author: string | null;
	is_owner: boolean;
	removed: boolean;
	thumb_url: string | null;
	products: ProductRef[];
	removed_reason?: string | null;
	open_reports?: number;
	game_version: string;
	/** tag keys, labels in session.tags */
	tags: string[];
	comment_count: number;
	bookmark_count: number;
	/** detail view only */
	bookmarked?: boolean;
	author_followed?: boolean;
	based_on?: { id: string; title: string; author: string } | null;
	derivatives?: FactoryMeta[];
	/** feed only: shared since the feed was last opened */
	is_new?: boolean;
	/** power and raw resources, computed in the browser when saving (null for older saves) */
	stats: FactoryStats | null;
	/** recommended by the team */
	featured: boolean;
	/** example.com: offered in the editor under "Vorlage einfügen" */
	template?: boolean;
	featured_note: string;
	/** detail view: owner or co-author (may open and save) */
	can_edit?: boolean;
	coauthors?: string[];
	changes?: { note: string; author: string | null; created_at: number }[];
	updated_by?: string | null;
	subscribed?: boolean;
	/** trash only */
	deleted_at?: number;
	purge_at?: number;
}

export type ReportCategory = "spam" | "abuse" | "copyright" | "other";

export interface FactoryStats {
	v: number;
	/** MW */
	power_use: number;
	power_prod: number;
	/** raw resources per minute */
	resources: (ProductRef & { r: number })[];
	/** alternate recipes used (v2) */
	alts?: string[];
}

export type NotificationType = "comment" | "reply" | "mention" | "rating" | "follow" | "derivative" | "invite" | "featured" | "challenge" | "coauthor" | "update" | "warning";

export interface Notification {
	id: number;
	type: NotificationType;
	actor: string | null;
	factory: { id: string; title: string } | null;
	data: { stars?: number; excerpt?: string; comment_id?: number; room_id?: string; factory_title?: string | null; expires_at?: number; note?: string; challenge?: string; challenge_en?: string; challenge_id?: number; won?: boolean; reason?: string };
	created_at: number;
	read: boolean;
}

export interface Collection {
	id: string;
	title: string;
	description: string;
	visibility: Visibility;
	author: string | null;
	is_owner: boolean;
	count: number;
	cover_url: string | null;
	created_at: number;
	updated_at: number;
	/** only in "mine" with ?factory= */
	contains?: boolean;
}

export type ChallengePhase = "upcoming" | "submission" | "voting" | "ended" | "closed";

export interface Challenge {
	id: number;
	title: string;
	description: string;
	starts_at: number;
	submit_until: number;
	vote_until: number;
	phase: ChallengePhase;
	entries: number;
	winner: { id: string; title: string; author: string } | null;
	can_manage: boolean;
	/** both languages, only for people who manage challenges */
	title_de?: string;
	title_en?: string;
	description_de?: string;
	description_en?: string;
}

export interface ChallengeInput {
	/** German */
	title: string;
	title_en: string;
	/** German */
	description: string;
	description_en: string;
	starts_at: number;
	submit_until: number;
	vote_until: number;
}

export interface ProfileStats {
	stats: { shared: number; views: number; copies: number; ratings_received: number; rating_avg: number | null; featured: number; comments: number; remixed: number };
	badges: string[];
}

export interface Comment {
	id: number;
	parent_id: number | null;
	/** removed comment that still has replies (placeholder) */
	removed: boolean;
	author: string | null;
	is_factory_owner: boolean;
	body: string;
	created_at: number;
	edited_at: number | null;
	can_edit: boolean;
	can_delete: boolean;
}

export interface Revision {
	id: number;
	data_size: number;
	page_count: number;
	building_count: number;
	/** when this state was saved */
	saved_at: number;
	created_at: number;
	/** change note of this state */
	note?: string | null;
}

export interface FollowInfo {
	followers: number;
	following_count: number;
	followed: boolean;
}

export interface AdminSession {
	key: string;
	owner: string | null;
	factory: { id: string; title: string } | null;
	created_at: number | null;
	connections: number;
	participants: string[];
}

export interface FactoryInput {
	title?: string;
	description?: string;
	map?: string | null;
	map_custom?: string;
	mods?: ModRef[];
	visibility?: Visibility;
	data?: unknown;
	/** JPEG data URL, rendered in the browser */
	thumbnail?: string;
	products?: ProductRef[];
	tags?: string[];
	game_version?: string;
	/** public id of the factory this one was copied from (only new factories) */
	based_on?: string | null;
	/** restoring an older version: the current state always goes into the history */
	restore?: boolean;
	stats?: FactoryStats;
	/** what changed (only with data) */
	note?: string;
}

/** Editable fields of a factory, as used by the forms */
export interface FactoryFieldValues {
	title: string;
	description: string;
	map: string;
	map_custom: string;
	mods: ModRef[];
	visibility: Visibility;
	tags: string[];
	game_version: string;
}

export function fieldsFromMeta(f: FactoryMeta): FactoryFieldValues {
	return {
		title: f.title,
		description: f.description,
		map: f.map ?? "",
		map_custom: f.map_custom,
		mods: [...f.mods],
		visibility: f.visibility,
		tags: [...(f.tags ?? [])],
		game_version: f.game_version ?? "",
	};
}

export function fieldsToInput(v: FactoryFieldValues): FactoryInput {
	return {
		title: v.title.trim(),
		description: v.description,
		map: v.map || null,
		map_custom: v.map === "custom" ? v.map_custom.trim() : "",
		mods: v.mods,
		visibility: v.visibility,
		tags: v.tags,
		game_version: v.game_version,
	};
}

export interface Paged<T> {
	total: number;
	page: number;
	pages: number;
	factories: T[];
}

export class ApiError extends Error {
	constructor(public status: number, message: string, public code?: string) {
		super(message);
	}
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
	const headers: Record<string, string> = { Accept: "application/json", "X-Lang": i18n.lang };
	if (method !== "GET") {
		headers["X-Requested-With"] = "satisfactory";
	}
	// FormData (file uploads): the browser sets the multipart content type itself
	const isForm = typeof FormData !== "undefined" && body instanceof FormData;
	if (body !== undefined && !isForm) {
		headers["Content-Type"] = "application/json";
	}
	let res: Response;
	try {
		res = await fetch(`/api${path}`, {
			method,
			headers,
			body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body),
			credentials: "same-origin",
		});
	} catch {
		throw new ApiError(0, t("Keine Verbindung zum Server."));
	}
	let data: any = null;
	try {
		data = await res.json();
	} catch {
		// non-JSON answer
	}
	if (!res.ok) {
		throw new ApiError(res.status, data?.error ?? t("Fehler {status}", { status: res.status }), data?.code);
	}
	return data as T;
}

function qs(params: Record<string, string | number | undefined | null>): string {
	const p = new URLSearchParams();
	for (const [k, v] of Object.entries(params)) {
		if (v !== undefined && v !== null && v !== "") p.set(k, String(v));
	}
	const s = p.toString();
	return s ? `?${s}` : "";
}

export const api = {
	me: () => request<{ user: User | null; maps: Record<string, string>; registration_open: boolean; lang: string; collab_url: string | null; collab_max_clients?: number; tags?: Record<string, string>; game_versions?: string[]; feed_unread?: number; notifications_unread?: number; turnstile_sitekey?: string | null; announcement?: ActiveAnnouncement | null }>("GET", "/me"),
	sessions: () => request<{ sessions: DeviceSession[] }>("GET", "/account/sessions"),
	endSession: (id: string) => request<{ ok: true }>("DELETE", `/account/sessions/${id}`),
	endOtherSessions: () => request<{ ok: true }>("POST", "/account/sessions/others", {}),
	factoryStats: (id: string) => request<FactoryTraffic>("GET", `/factories/${id}/stats`),
	templates: () => request<{ factories: FactoryMeta[] }>("GET", "/templates"),
	screens: (id: string) => request<{ screens: FactoryScreen[]; max: number }>("GET", `/factories/${id}/screens`),
	uploadScreen: (id: string, image: Blob, caption: string) => {
		const form = new FormData();
		form.append("image", image, "screen.webp");
		form.append("caption", caption);
		return request<{ screens: FactoryScreen[]; max: number }>("POST", `/factories/${id}/screens`, form);
	},
	updateScreen: (id: string, screenId: number, caption: string) => request<{ screens: FactoryScreen[]; max: number }>("PUT", `/factories/${id}/screens/${screenId}`, { caption }),
	deleteScreen: (id: string, screenId: number) => request<{ screens: FactoryScreen[]; max: number }>("DELETE", `/factories/${id}/screens/${screenId}`),
	pushKey: () => request<{ key: string }>("GET", "/push/key"),
	pushSubscribe: (sub: PushSubscriptionJSON) => request<{ ok: true }>("POST", "/account/push", sub),
	pushUnsubscribe: (endpoint: string) => request<{ ok: true }>("DELETE", "/account/push", { endpoint }),
	register: (username: string, email: string, password: string, accept_privacy: boolean, turnstile?: string) =>
		request<{ user: User }>("POST", "/auth/register", { username, email, password, accept_privacy, turnstile }),
	login: (login: string, password: string) => request<{ user?: User; two_factor?: boolean; ticket?: string }>("POST", "/auth/login", { login, password }),
	logout: () => request<{ ok: true }>("POST", "/auth/logout", {}),
	verify: (token: string) => request<{ ok: true }>("POST", "/auth/verify", { token }),
	resendVerification: () => request<{ ok: true }>("POST", "/auth/resend-verification", {}),
	forgot: (email: string, turnstile?: string) => request<{ ok: true }>("POST", "/auth/forgot", { email, turnstile }),
	reset: (token: string, password: string) => request<{ ok: true; login_required?: boolean }>("POST", "/auth/reset", { token, password }),

	updateProfileSettings: (input: { digest_weekly?: boolean }) => request<{ user: User }>("PATCH", "/account", input),
	updateProfile: (input: { bio?: string; autosave_seconds?: number }) => request<{ user: User }>("PATCH", "/account", input),
	changeEmail: (email: string, password: string) => request<{ user: User }>("POST", "/account/email", { email, password }),
	changePassword: (current: string, password: string) => request<{ ok: true }>("POST", "/account/password", { current, password }),
	deleteAccount: (password: string) => request<{ ok: true }>("POST", "/account/delete", { password }),

	myFactories: () => request<{ factories: FactoryMeta[]; coauthored: FactoryMeta[] }>("GET", "/factories/mine"),
	trash: () => request<{ factories: FactoryMeta[]; days: number }>("GET", "/factories/trash"),
	restoreFactory: (id: string) => request<{ factory: FactoryMeta }>("POST", `/factories/${id}/restore`, {}),
	purgeFactory: (id: string) => request<{ ok: true }>("DELETE", `/factories/${id}/purge`),
	coauthors: (id: string) => request<{ coauthors: string[]; owner: string }>("GET", `/factories/${id}/coauthors`),
	addCoauthor: (id: string, username: string) => request<{ coauthors: string[] }>("POST", `/factories/${id}/coauthors`, { username }),
	removeCoauthor: (id: string, username: string) => request<{ coauthors: string[] }>("DELETE", `/factories/${id}/coauthors/${encodeURIComponent(username)}`),
	subscribe: (id: string) => request<{ subscribed: boolean }>("PUT", `/factories/${id}/subscribe`, {}),
	unsubscribe: (id: string) => request<{ subscribed: boolean }>("DELETE", `/factories/${id}/subscribe`),
	leaderboard: (month?: string) => request<{ month: string; factories: (FactoryMeta & { score: number })[]; creators: { username: string; score: number; shared: number; wins: number }[] }>("GET", `/leaderboard${qs({ month })}`),
	steamRegister: (input: { ticket: string; username: string; email: string; password: string; accept_privacy: boolean; turnstile?: string }) => request<{ user: User }>("POST", "/auth/steam/register", input),
	/** Steam name of a pending Steam registration and a free user name made from it ("" when none fits) */
	steamPending: (ticket: string) => request<{ persona: string; username: string }>("POST", "/auth/steam/pending", { ticket }),
	steamUnlink: () => request<{ user: User }>("POST", "/account/steam/unlink", {}),
	createFactory: (input: FactoryInput) => request<{ factory: FactoryMeta }>("POST", "/factories", input),
	getFactory: (id: string) => request<{ factory: FactoryMeta }>("GET", `/factories/${id}`),
	getFactoryData: (id: string, open = false) => request<any>("GET", `/factories/${id}/data${open ? "?open=1" : ""}`),
	updateFactory: (id: string, input: FactoryInput) => request<{ factory: FactoryMeta }>("PUT", `/factories/${id}`, input),
	deleteFactory: (id: string) => request<{ ok: true }>("DELETE", `/factories/${id}`),
	reportFactory: (id: string, reason: string, category: ReportCategory = "other") => request<{ ok: true }>("POST", `/factories/${id}/report`, { reason, category }),
	rateFactory: (id: string, stars: number) => request<RatingSummary>("PUT", `/factories/${id}/rating`, { stars }),
	unrateFactory: (id: string) => request<RatingSummary>("DELETE", `/factories/${id}/rating`),
	factoryRatings: (id: string) => request<{ ratings: { user_id: number; username: string; stars: number; updated_at: number }[] }>("GET", `/factories/${id}/ratings`),

	shared: (params: { q?: string; map?: string; mod?: string; item?: string; resource?: string; tag?: string; version?: string; sort?: string; page?: number; user?: string; buildable?: string }) =>
		request<Paged<FactoryMeta>>("GET", `/shared${qs(params)}`),
	sharedMods: () => request<{ mods: (ModRef & { count: number })[] }>("GET", "/shared/mods"),
	sharedItems: () => request<{ items: (ProductRef & { count: number })[] }>("GET", "/shared/items"),
	userProfile: (username: string) => request<{ user: User & FollowInfo & ProfileStats; factories: FactoryMeta[]; collections: Collection[] }>("GET", `/users/${encodeURIComponent(username)}`),
	notifications: () => request<{ notifications: Notification[]; unread: number }>("GET", "/notifications"),
	markNotificationsRead: (ids?: number[]) => request<{ unread: number }>("POST", "/notifications/read", ids ? { ids } : {}),
	highlights: () => request<{ featured: FactoryMeta[]; trending: FactoryMeta[]; challenge: Challenge | null }>("GET", "/shared/highlights"),
	similar: (id: string) => request<{ factories: FactoryMeta[] }>("GET", `/factories/${id}/similar`),
	setAltRecipes: (recipes: string[]) => request<{ user: User }>("PUT", "/account/alt-recipes", { recipes }),
	setNotifyPrefs: (prefs: Record<string, { bell: boolean; mail: boolean; push?: boolean }>) => request<{ user: User }>("PUT", "/account/notify-prefs", { prefs }),
	twoFactorSetup: () => request<{ secret: string; uri: string }>("POST", "/account/2fa/setup", {}),
	twoFactorEnable: (code: string) => request<{ recovery_codes: string[]; user: User }>("POST", "/account/2fa/enable", { code }),
	twoFactorDisable: (password: string) => request<{ user: User }>("POST", "/account/2fa/disable", { password }),
	twoFactorLogin: (ticket: string, code: string) => request<{ user: User }>("POST", "/auth/2fa", { ticket, code }),
	challenges: () => request<{ challenges: Challenge[] }>("GET", "/challenges"),
	challenge: (id: number) => request<{ challenge: Challenge; entries: (FactoryMeta & { votes: number | null })[]; my_vote: string | null; my_entry: string | null }>("GET", `/challenges/${id}`),
	enterChallenge: (id: number, factoryId: string) => request<{ ok: true }>("POST", `/challenges/${id}/entry`, { factory_id: factoryId }),
	withdrawChallenge: (id: number) => request<{ ok: true }>("DELETE", `/challenges/${id}/entry`),
	voteChallenge: (id: number, factoryId: string) => request<{ my_vote: string }>("PUT", `/challenges/${id}/vote`, { factory_id: factoryId }),
	sharedResources: () => request<{ resources: (ProductRef & { count: number })[] }>("GET", "/shared/resources"),
	myContacts: () => request<{ contacts: { username: string; following: boolean; follower: boolean }[] }>("GET", "/account/contacts"),
	invite: (room_id: string, usernames: string[]) => request<{ sent: number }>("POST", "/collab/invite", { room_id, usernames }),
	myCollections: (factoryId?: string) => request<{ collections: Collection[] }>("GET", `/collections/mine${qs({ factory: factoryId })}`),
	createCollection: (input: { title: string; description?: string; visibility?: Visibility }) => request<{ collection: Collection }>("POST", "/collections", input),
	getCollection: (id: string) => request<{ collection: Collection; factories: FactoryMeta[]; hidden: number }>("GET", `/collections/${id}`),
	updateCollection: (id: string, input: { title?: string; description?: string; visibility?: Visibility }) => request<{ collection: Collection }>("PUT", `/collections/${id}`, input),
	deleteCollection: (id: string) => request<{ ok: true }>("DELETE", `/collections/${id}`),
	addToCollection: (id: string, factoryId: string) => request<{ collection: Collection }>("POST", `/collections/${id}/items`, { factory_id: factoryId }),
	removeFromCollection: (id: string, factoryId: string) => request<{ collection: Collection }>("DELETE", `/collections/${id}/items/${factoryId}`),
	orderCollection: (id: string, ids: string[]) => request<{ ok: true }>("PUT", `/collections/${id}/order`, { ids }),
	follow: (username: string) => request<FollowInfo>("PUT", `/users/${encodeURIComponent(username)}/follow`, {}),
	unfollow: (username: string) => request<FollowInfo>("DELETE", `/users/${encodeURIComponent(username)}/follow`),
	myFollowing: () => request<{ users: { username: string; since: number; public_factories: number }[] }>("GET", "/account/following"),
	feed: (page = 1) => request<Paged<FactoryMeta> & { following: number }>("GET", `/feed${qs({ page })}`),
	bookmark: (id: string) => request<{ bookmarked: boolean }>("PUT", `/factories/${id}/bookmark`, {}),
	unbookmark: (id: string) => request<{ bookmarked: boolean }>("DELETE", `/factories/${id}/bookmark`),
	myBookmarks: () => request<{ factories: FactoryMeta[] }>("GET", "/account/bookmarks"),
	comments: (id: string) => request<{ comments: Comment[] }>("GET", `/factories/${id}/comments`),
	addComment: (id: string, body: string, parentId?: number) => request<{ comment: Comment }>("POST", `/factories/${id}/comments`, { body, ...(parentId ? { parent_id: parentId } : {}) }),
	editComment: (commentId: number, body: string) => request<{ comment: Comment }>("PUT", `/comments/${commentId}`, { body }),
	deleteComment: (commentId: number) => request<{ ok: true }>("DELETE", `/comments/${commentId}`),
	reportComment: (commentId: number, reason: string, category: ReportCategory = "other") => request<{ ok: true }>("POST", `/comments/${commentId}/report`, { reason, category }),
	revisions: (id: string) => request<{ revisions: Revision[]; keep: number }>("GET", `/factories/${id}/revisions`),
	revisionData: (id: string, revisionId: number) => request<any>("GET", `/factories/${id}/revisions/${revisionId}/data`),
	/** ZIP download (plain link, the browser saves it) */
	exportUrl: "/api/account/export",
	collabToken: () => request<{ token: string; url: string; expires_at: number }>("GET", "/collab/token"),
	searchMods: (q: string, offset = 0) => request<{ count: number; mods: ModSearchResult[] }>("GET", `/mods/search${qs({ q, offset })}`),

	admin: {
		overview: () => request<{ stats: Record<string, number>; log: { action: string; target: string; detail: string; created_at: number; admin: string | null }[] }>("GET", "/admin/overview"),
		factories: (params: { status?: string; q?: string; page?: number }) => request<Paged<FactoryMeta>>("GET", `/admin/factories${qs(params)}`),
		removeFactory: (id: string, reason: string) => request<{ ok: true }>("POST", `/admin/factories/${id}/remove`, { reason }),
		restoreFactory: (id: string) => request<{ ok: true }>("POST", `/admin/factories/${id}/restore`, {}),
		deleteFactory: (id: string) => request<{ ok: true }>("DELETE", `/admin/factories/${id}`),
		reports: (status: "open" | "all", category = "") => request<{ reports: AdminReport[] }>("GET", `/admin/reports${qs({ status, category })}`),
		resolveReport: (id: number) => request<{ ok: true }>("POST", `/admin/reports/${id}/resolve`, {}),
		users: (q: string) => request<{ users: AdminUser[] }>("GET", `/admin/users${qs({ q })}`),
		banUser: (id: number, reason: string, days = 0) => request<{ ok: true }>("POST", `/admin/users/${id}/ban`, { reason, days }),
		warnUser: (id: number, reason: string) => request<{ ok: true; warnings: number }>("POST", `/admin/users/${id}/warn`, { reason }),
		deleteWarning: (id: number) => request<{ ok: true }>("DELETE", `/admin/warnings/${id}`),
		announcements: () => request<{ announcements: Announcement[]; now: number }>("GET", "/admin/announcements"),
		createAnnouncement: (input: AnnouncementInput) => request<{ ok: true }>("POST", "/admin/announcements", input),
		updateAnnouncement: (id: number, input: AnnouncementInput) => request<{ ok: true }>("PUT", `/admin/announcements/${id}`, input),
		endAnnouncement: (id: number) => request<{ ok: true }>("POST", `/admin/announcements/${id}/end`, {}),
		deleteAnnouncement: (id: number) => request<{ ok: true }>("DELETE", `/admin/announcements/${id}`),
		system: () => request<SystemStatus>("GET", "/admin/system"),
		testMail: () => request<{ ok: boolean }>("POST", "/admin/system/test-mail", {}),
		clearErrors: () => request<{ ok: true }>("POST", "/admin/system/clear-errors", {}),
		unbanUser: (id: number) => request<{ ok: true }>("POST", `/admin/users/${id}/unban`, {}),
		setUserRole: (id: number, role_id: number | null) => request<{ ok: true }>("POST", `/admin/users/${id}/role`, { role_id }),
		userDetails: (id: number) => request<{ user: AdminUserDetails }>("GET", `/admin/users/${id}`),
		updateUser: (id: number, data: { username?: string; email?: string; email_verified?: boolean; bio?: string; admin_note?: string }) =>
			request<{ user: AdminUserDetails }>("PUT", `/admin/users/${id}`, data),
		sendPasswordLink: (id: number) => request<{ ok: boolean }>("POST", `/admin/users/${id}/reset-mail`, {}),
		disableTwoFactor: (id: number) => request<{ user: AdminUserDetails }>("POST", `/admin/users/${id}/disable-2fa`, {}),
		unlinkSteam: (id: number) => request<{ user: AdminUserDetails }>("POST", `/admin/users/${id}/unlink-steam`, {}),
		logoutUser: (id: number) => request<{ user: AdminUserDetails }>("POST", `/admin/users/${id}/logout`, {}),
		deleteUser: (id: number, confirm: string) => request<{ ok: true }>("DELETE", `/admin/users/${id}`, { confirm }),
		deleteRating: (factoryId: string, userId: number) => request<RatingSummary>("DELETE", `/admin/factories/${factoryId}/ratings/${userId}`),
		roles: () => request<{ roles: Role[]; permissions: Record<Permission, string> }>("GET", "/admin/roles"),
		createRole: (name: string, permissions: Permission[]) => request<{ role: Role }>("POST", "/admin/roles", { name, permissions }),
		updateRole: (id: number, name: string, permissions: Permission[]) => request<{ role: Role }>("PUT", `/admin/roles/${id}`, { name, permissions }),
		deleteRole: (id: number) => request<{ ok: true }>("DELETE", `/admin/roles/${id}`),
		settings: () => request<{ settings: SiteSettings }>("GET", "/admin/settings"),
		updateSettings: (values: Partial<Record<SettingKey, number | string>>) => request<{ settings: SiteSettings }>("PUT", "/admin/settings", values),
		sessions: () => request<{ rooms: AdminSession[]; limits: { max_clients: number; max_rooms: number } }>("GET", "/admin/sessions"),
		closeSession: (key: string) => request<{ ok: true }>("POST", `/admin/sessions/${key}/close`, {}),
		createChallenge: (input: ChallengeInput) => request<{ challenge: Challenge }>("POST", "/admin/challenges", input),
		updateChallenge: (id: number, input: Partial<ChallengeInput>) => request<{ challenge: Challenge }>("PUT", `/admin/challenges/${id}`, input),
		deleteChallenge: (id: number) => request<{ ok: true }>("DELETE", `/admin/challenges/${id}`),
		closeChallenge: (id: number) => request<{ challenge: Challenge }>("POST", `/admin/challenges/${id}/close`, {}),
		stats: () => request<{ week_starts: number[]; series: Record<"users" | "factories" | "shared" | "comments" | "ratings", number[]> & { sessions: number[] | null } }>("GET", "/admin/stats"),
		feature: (id: string, note: string) => request<{ factory: FactoryMeta }>("POST", `/admin/factories/${id}/feature`, { note }),
		unfeature: (id: string) => request<{ factory: FactoryMeta }>("DELETE", `/admin/factories/${id}/feature`),
		template: (id: string) => request<{ factory: FactoryMeta }>("POST", `/admin/factories/${id}/template`, {}),
		untemplate: (id: string) => request<{ factory: FactoryMeta }>("DELETE", `/admin/factories/${id}/template`),
	},
};

export interface AdminReport {
	id: number;
	reason: string;
	created_at: number;
	resolved_at: number | null;
	factory_id: string;
	factory_title: string;
	factory_removed: boolean;
	owner: string;
	reporter: string | null;
	category: ReportCategory;
	/** reports about a comment */
	comment_id: number | null;
	comment_body: string | null;
	comment_author: string | null;
	comment_removed: boolean;
}

export interface RatingSummary {
	rating_avg: number | null;
	rating_count: number;
	my_rating: number | null;
}

export interface Role {
	id: number;
	name: string;
	permissions: Permission[];
	members: number;
}

export interface AdminUser {
	id: number;
	username: string;
	/** only with the users.view permission */
	email: string | null;
	email_verified: boolean;
	is_superadmin: boolean;
	role_id: number | null;
	role: string | null;
	banned: boolean;
	ban_reason: string | null;
	/** timed ban: lifted automatically at this time */
	banned_until: number | null;
	warnings: number;
	/** internal note, only for the team (users.edit / users.ban) */
	admin_note: string | null;
	created_at: number;
	last_login_at: number | null;
	factories: number;
	public_factories: number;
}

export interface UserWarning {
	id: number;
	reason: string;
	created_at: number;
	admin: string | null;
}

/** a signed-in browser of the current user (Konto → Angemeldete Geräte) */
export interface DeviceSession {
	id: string;
	current: boolean;
	/** "Firefox · Windows", empty when unknown */
	device: string;
	/** shortened, e.g. 203.0.113.x */
	ip: string;
	created_at: number;
	last_seen_at: number;
}

/** the banner shown to everybody (from /me, already in the visitor's language) */
export interface ActiveAnnouncement {
	id: number;
	text: string;
	link_url: string | null;
	level: "info" | "warning";
}

export interface AnnouncementInput {
	text_de: string;
	text_en: string;
	link_url: string;
	level: "info" | "warning";
	starts_at: number | null;
	ends_at: number | null;
}

export interface Announcement {
	id: number;
	text_de: string;
	text_en: string;
	link_url: string | null;
	level: "info" | "warning";
	starts_at: number;
	ends_at: number | null;
	created_at: number;
	author: string | null;
}

export interface SystemStatus {
	version: string | null;
	php: string;
	sqlite: string;
	schema: number;
	db_bytes: number;
	disk_free_bytes: number | null;
	backups: { name: string; bytes: number; created_at: number }[];
	collab: { enabled: boolean; ok: boolean; ms: number | null; rooms: number | null; error: string | null };
	mail: { smtp: boolean; last_ok: number | null; last_fail: number | null; last_error: string | null };
	jobs: { digest_last_run: number | null };
	counts: { sessions: number; users: number; factories: number };
	errors: { at: string; message: string }[];
}

/** picture of a factory from the game (uploaded by the creator or co-authors) */
export interface FactoryScreen {
	id: number;
	url: string;
	thumb: string;
	caption: string;
	width: number;
	height: number;
	author: string | null;
	created_at: number;
}

/** weekly views/copies of one factory for its creator */
export interface FactoryTraffic {
	week_starts: number[];
	views: number[];
	copies: number[];
	total_views: number;
	total_copies: number;
	tracked_since: number | null;
}

/** admin panel → Nutzer → Bearbeiten (users.edit) */
export interface AdminUserDetails {
	id: number;
	username: string;
	email: string;
	email_verified: boolean;
	bio: string;
	created_at: number;
	last_login_at: number | null;
	is_superadmin: boolean;
	role_id: number | null;
	banned: boolean;
	ban_reason: string | null;
	banned_until: number | null;
	admin_note: string;
	warnings: UserWarning[];
	two_factor: boolean;
	steam_linked: boolean;
	lang: string;
	sessions: number;
	factories: number;
	comments: number;
	ratings: number;
}

export function formatDate(ts: number | null | undefined, withTime = false): string {
	if (!ts) return "–";
	const d = new Date(ts * 1000);
	return withTime
		? d.toLocaleString(i18n.locale, { dateStyle: "medium", timeStyle: "short" })
		: d.toLocaleDateString(i18n.locale, { dateStyle: "medium" });
}

export function modUrl(mod: ModRef): string {
	return `https://ficsit.app/mod/${encodeURIComponent(mod.ref)}`;
}

export function factoryUrl(id: string): string {
	return `${location.origin}/f/${id}`;
}
