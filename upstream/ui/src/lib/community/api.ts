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
	| "settings.manage";

/** editable site settings (admin panel → Einstellungen) */
export type SettingKey = "collab_max_clients" | "collab_max_rooms" | "collab_max_rooms_per_user";
export type SiteSettings = Record<SettingKey, { value: number; default: number; min: number; max: number }>;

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
}

/** Editable fields of a factory, as used by the forms */
export interface FactoryFieldValues {
	title: string;
	description: string;
	map: string;
	map_custom: string;
	mods: ModRef[];
	visibility: Visibility;
}

export function fieldsFromMeta(f: FactoryMeta): FactoryFieldValues {
	return {
		title: f.title,
		description: f.description,
		map: f.map ?? "",
		map_custom: f.map_custom,
		mods: [...f.mods],
		visibility: f.visibility,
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
	if (body !== undefined) {
		headers["Content-Type"] = "application/json";
	}
	let res: Response;
	try {
		res = await fetch(`/api${path}`, {
			method,
			headers,
			body: body !== undefined ? JSON.stringify(body) : undefined,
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
	me: () => request<{ user: User | null; maps: Record<string, string>; registration_open: boolean; lang: string; collab_url: string | null; collab_max_clients?: number }>("GET", "/me"),
	register: (username: string, email: string, password: string, accept_privacy: boolean) =>
		request<{ user: User }>("POST", "/auth/register", { username, email, password, accept_privacy }),
	login: (login: string, password: string) => request<{ user: User }>("POST", "/auth/login", { login, password }),
	logout: () => request<{ ok: true }>("POST", "/auth/logout", {}),
	verify: (token: string) => request<{ ok: true }>("POST", "/auth/verify", { token }),
	resendVerification: () => request<{ ok: true }>("POST", "/auth/resend-verification", {}),
	forgot: (email: string) => request<{ ok: true }>("POST", "/auth/forgot", { email }),
	reset: (token: string, password: string) => request<{ ok: true }>("POST", "/auth/reset", { token, password }),

	updateProfile: (input: { bio?: string; autosave_seconds?: number }) => request<{ user: User }>("PATCH", "/account", input),
	changeEmail: (email: string, password: string) => request<{ user: User }>("POST", "/account/email", { email, password }),
	changePassword: (current: string, password: string) => request<{ ok: true }>("POST", "/account/password", { current, password }),
	deleteAccount: (password: string) => request<{ ok: true }>("POST", "/account/delete", { password }),

	myFactories: () => request<{ factories: FactoryMeta[] }>("GET", "/factories/mine"),
	createFactory: (input: FactoryInput) => request<{ factory: FactoryMeta }>("POST", "/factories", input),
	getFactory: (id: string) => request<{ factory: FactoryMeta }>("GET", `/factories/${id}`),
	getFactoryData: (id: string, open = false) => request<any>("GET", `/factories/${id}/data${open ? "?open=1" : ""}`),
	updateFactory: (id: string, input: FactoryInput) => request<{ factory: FactoryMeta }>("PUT", `/factories/${id}`, input),
	deleteFactory: (id: string) => request<{ ok: true }>("DELETE", `/factories/${id}`),
	reportFactory: (id: string, reason: string) => request<{ ok: true }>("POST", `/factories/${id}/report`, { reason }),
	rateFactory: (id: string, stars: number) => request<RatingSummary>("PUT", `/factories/${id}/rating`, { stars }),
	unrateFactory: (id: string) => request<RatingSummary>("DELETE", `/factories/${id}/rating`),
	factoryRatings: (id: string) => request<{ ratings: { user_id: number; username: string; stars: number; updated_at: number }[] }>("GET", `/factories/${id}/ratings`),

	shared: (params: { q?: string; map?: string; mod?: string; item?: string; sort?: string; page?: number; user?: string }) =>
		request<Paged<FactoryMeta>>("GET", `/shared${qs(params)}`),
	sharedMods: () => request<{ mods: (ModRef & { count: number })[] }>("GET", "/shared/mods"),
	sharedItems: () => request<{ items: (ProductRef & { count: number })[] }>("GET", "/shared/items"),
	userProfile: (username: string) => request<{ user: User; factories: FactoryMeta[] }>("GET", `/users/${encodeURIComponent(username)}`),
	collabToken: () => request<{ token: string; url: string; expires_at: number }>("GET", "/collab/token"),
	searchMods: (q: string, offset = 0) => request<{ count: number; mods: ModSearchResult[] }>("GET", `/mods/search${qs({ q, offset })}`),

	admin: {
		overview: () => request<{ stats: Record<string, number>; log: { action: string; target: string; detail: string; created_at: number; admin: string | null }[] }>("GET", "/admin/overview"),
		factories: (params: { status?: string; q?: string; page?: number }) => request<Paged<FactoryMeta>>("GET", `/admin/factories${qs(params)}`),
		removeFactory: (id: string, reason: string) => request<{ ok: true }>("POST", `/admin/factories/${id}/remove`, { reason }),
		restoreFactory: (id: string) => request<{ ok: true }>("POST", `/admin/factories/${id}/restore`, {}),
		deleteFactory: (id: string) => request<{ ok: true }>("DELETE", `/admin/factories/${id}`),
		reports: (status: "open" | "all") => request<{ reports: AdminReport[] }>("GET", `/admin/reports${qs({ status })}`),
		resolveReport: (id: number) => request<{ ok: true }>("POST", `/admin/reports/${id}/resolve`, {}),
		users: (q: string) => request<{ users: AdminUser[] }>("GET", `/admin/users${qs({ q })}`),
		banUser: (id: number, reason: string) => request<{ ok: true }>("POST", `/admin/users/${id}/ban`, { reason }),
		unbanUser: (id: number) => request<{ ok: true }>("POST", `/admin/users/${id}/unban`, {}),
		setUserRole: (id: number, role_id: number | null) => request<{ ok: true }>("POST", `/admin/users/${id}/role`, { role_id }),
		deleteRating: (factoryId: string, userId: number) => request<RatingSummary>("DELETE", `/admin/factories/${factoryId}/ratings/${userId}`),
		roles: () => request<{ roles: Role[]; permissions: Record<Permission, string> }>("GET", "/admin/roles"),
		createRole: (name: string, permissions: Permission[]) => request<{ role: Role }>("POST", "/admin/roles", { name, permissions }),
		updateRole: (id: number, name: string, permissions: Permission[]) => request<{ role: Role }>("PUT", `/admin/roles/${id}`, { name, permissions }),
		deleteRole: (id: number) => request<{ ok: true }>("DELETE", `/admin/roles/${id}`),
		settings: () => request<{ settings: SiteSettings }>("GET", "/admin/settings"),
		updateSettings: (values: Partial<Record<SettingKey, number>>) => request<{ settings: SiteSettings }>("PUT", "/admin/settings", values),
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
	created_at: number;
	last_login_at: number | null;
	factories: number;
	public_factories: number;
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
