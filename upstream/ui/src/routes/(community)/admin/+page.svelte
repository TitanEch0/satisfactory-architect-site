<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { goto } from "$app/navigation";
	import { api, formatDate, type AdminReport, type AdminUser, type AdminUserDetails, type Announcement, type AnnouncementInput, type SystemStatus, type FactoryMeta, type Permission, type Role, type SettingKey, type SiteSettings, type AdminSession, type Challenge, type ChallengeInput } from "$lib/community/api";
	import WeeklyBars from "$lib/community/WeeklyBars.svelte";
	import { phaseLabel } from "$lib/community/challenges";
	import { session } from "$lib/community/session.svelte";
	import { onMount } from "svelte";
	import { t, tn } from "$lib/community/i18n.svelte";

	type Tab = "overview" | "stats" | "factories" | "reports" | "users" | "sessions" | "challenges" | "roles" | "settings" | "system";

	// each tab needs one of these permissions
	const tabPerms: Record<Tab, Permission[]> = {
		overview: ["log.view"],
		stats: ["log.view"],
		factories: ["factories.remove", "factories.delete", "factories.view_private"],
		reports: ["reports.manage", "comments.manage"],
		users: ["users.view", "users.ban", "roles.manage", "users.edit"],
		sessions: ["sessions.manage"],
		challenges: ["challenges.manage"],
		roles: ["roles.manage"],
		settings: ["settings.manage"],
		system: ["settings.manage"],
	};
	const tabLabels = $derived<Record<Tab, string>>({ overview: t("Übersicht"), stats: t("Statistik"), challenges: t("Challenges"), factories: t("Factories"), reports: t("Meldungen"), users: t("Nutzer"), sessions: t("Sitzungen"), roles: t("Rollen & Rechte"), settings: t("Einstellungen"), system: t("System") });
	const allowedTabs = $derived((Object.keys(tabPerms) as Tab[]).filter((t) => tabPerms[t].some((p) => session.can(p))));
	let tab: Tab = $state("overview");
	let error = $state("");
	let notice = $state("");
	let busy = $state(false);

	let stats: Record<string, number> = $state({});
	let log: { action: string; target: string; detail: string; created_at: number; admin: string | null }[] = $state([]);

	let fStatus = $state("public");
	let fQuery = $state("");
	let fPage = $state(1);
	let factories: FactoryMeta[] = $state([]);
	let fTotal = $state(0);
	let fPages = $state(1);

	let rStatus: "open" | "all" = $state("open");
	let rCategory = $state("");
	const categoryLabels = $derived<Record<string, string>>({ spam: t("Spam oder Werbung"), abuse: t("Beleidigend oder unangemessen"), copyright: t("Ohne Erlaubnis kopiert"), other: t("Sonstiges") });
	let reports: AdminReport[] = $state([]);

	let uQuery = $state("");
	let users: AdminUser[] = $state([]);

	// edit dialog (users.edit)
	let editUser: AdminUserDetails | null = $state(null);
	let editDraft = $state({ username: "", email: "", email_verified: false, bio: "", admin_note: "" });

	// ban dialog (users.ban): reason + duration in days, 0 = until lifted
	const banChoices = [1, 3, 7, 14, 30, 90, 365, 0];
	let banDraft: { user: AdminUser; reason: string; days: number } | null = $state(null);

	// bulk actions: selected factory ids / report ids on the current page
	let selF: string[] = $state([]);
	let selR: number[] = $state([]);

	// announcement banner (Einstellungen) and system status
	let announcements: Announcement[] = $state([]);
	let annDraft: { id: number | null; text_de: string; text_en: string; link_url: string; level: "info" | "warning"; startsLocal: string; endsLocal: string } | null = $state(null);
	let system: SystemStatus | null = $state(null);
	let editNotice = $state("");

	let roles: Role[] = $state([]);
	let permissionLabels: Record<string, string> = $state({});
	let roleDraft: { id: number | null; name: string; permissions: Permission[] } | null = $state(null);

	let settings: SiteSettings | null = $state(null);
	let settingsDraft: Partial<Record<SettingKey, number | string>> = $state({});
	const settingGroups = $derived<{ title: string; note: string; fields: { key: SettingKey; label: string; hint: string }[] }[]>([
		{
			title: t("Gemeinsame Sitzungen"),
			note: t("Änderungen gelten innerhalb einer Minute für neue Beitritte; wer schon verbunden ist, bleibt verbunden."),
			fields: [
				{ key: "collab_max_clients", label: t("Personen pro gemeinsamer Sitzung"), hint: t("So viele Personen können gleichzeitig in einem Raum sein. Wer darüber hinaus beitreten will, bekommt eine Meldung.") },
				{ key: "collab_max_rooms", label: t("Gemeinsame Sitzungen gleichzeitig (gesamt)"), hint: t("Höchstzahl aktiver Räume auf dem Server.") },
				{ key: "collab_max_rooms_per_user", label: t("Gemeinsame Sitzungen pro Nutzer"), hint: t("So viele Räume kann eine Person gleichzeitig starten.") },
			],
		},
		{
			title: t("Factories"),
			note: "",
			fields: [
				{ key: "game_versions", label: t("Spielversionen zur Auswahl"), hint: t("Kommagetrennt, neueste zuerst – die erste ist beim Speichern vorausgewählt. Factories behalten ihre Version, auch wenn sie hier entfernt wird.") },
				{ key: "revisions_keep", label: t("Gespeicherte Versionen pro Factory"), hint: t("So viele ältere Stände bleiben je Factory erhalten (höchstens einer alle 10 Minuten).") },
			],
		},
		{
			title: t("Spam-Schutz"),
			note: t("Registrierung und „Passwort vergessen“ sind zusätzlich durch Cloudflare Turnstile geschützt, sobald es eingerichtet ist."),
			fields: [
				{ key: "comment_blocklist", label: t("Gesperrte Wörter in Kommentaren"), hint: t("Kommagetrennt; Kommentare mit einem dieser Wörter werden abgelehnt (ganzes Wort, Groß-/Kleinschreibung egal).") },
				{ key: "new_account_comments", label: t("Kommentare pro Stunde für neue Konten"), hint: t("Gilt in den ersten 24 Stunden nach der Registrierung.") },
			],
		},
	]);

	// ------------------------------------------------------------------ statistics (weekly, last 12 weeks)
	let stats12: { week_starts: number[]; series: Record<string, number[] | null> } | null = $state(null);
	let statsTable = $state(false);
	const statLabels = $derived<[string, string][]>([
		["users", t("Neue Nutzer")],
		["factories", t("Gespeicherte Factories")],
		["shared", t("Öffentlich geteilt")],
		["comments", t("Kommentare")],
		["ratings", t("Bewertungen")],
		["sessions", t("Gemeinsame Sitzungen")],
	]);
	const loadStats = () => guarded(async () => {
		stats12 = await api.admin.stats();
	});

	// ------------------------------------------------------------------ challenges
	let challengeList: Challenge[] = $state([]);
	let challengeDraft: (ChallengeInput & { id: number | null; startsLocal: string; submitLocal: string; voteLocal: string }) | null = $state(null);
	const toLocal = (ts: number) => {
		const d = new Date(ts * 1000);
		d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
		return d.toISOString().slice(0, 16);
	};
	const fromLocal = (v: string) => Math.floor(new Date(v).getTime() / 1000);
	const loadChallenges = () => guarded(async () => {
		challengeList = (await api.challenges()).challenges;
	});
	function newChallenge() {
		const now = Math.floor(Date.now() / 1000);
		challengeDraft = { id: null, title: "", title_en: "", description: "", description_en: "", starts_at: now, submit_until: now + 7 * 86400, vote_until: now + 10 * 86400,
			startsLocal: toLocal(now), submitLocal: toLocal(now + 7 * 86400), voteLocal: toLocal(now + 10 * 86400) };
	}
	function editChallenge(c: Challenge) {
		challengeDraft = { id: c.id, title: c.title_de ?? c.title, title_en: c.title_en ?? "", description: c.description_de ?? c.description, description_en: c.description_en ?? "", starts_at: c.starts_at, submit_until: c.submit_until, vote_until: c.vote_until,
			startsLocal: toLocal(c.starts_at), submitLocal: toLocal(c.submit_until), voteLocal: toLocal(c.vote_until) };
	}
	const saveChallenge = () => guarded(async () => {
		if (!challengeDraft) return;
		const input: ChallengeInput = { title: challengeDraft.title.trim(), title_en: challengeDraft.title_en.trim(), description: challengeDraft.description, description_en: challengeDraft.description_en,
			starts_at: fromLocal(challengeDraft.startsLocal), submit_until: fromLocal(challengeDraft.submitLocal), vote_until: fromLocal(challengeDraft.voteLocal) };
		if (challengeDraft.id === null) await api.admin.createChallenge(input);
		else await api.admin.updateChallenge(challengeDraft.id, input);
		notice = t("Challenge gespeichert.");
		challengeDraft = null;
		challengeList = (await api.challenges()).challenges;
	});
	const deleteChallenge = (c: Challenge) => guarded(async () => {
		if (!confirm(t("Challenge „{title}“ mit allen Einreichungen und Stimmen löschen?", { title: c.title }))) return;
		await api.admin.deleteChallenge(c.id);
		challengeList = (await api.challenges()).challenges;
	});
	const closeChallenge = (c: Challenge) => guarded(async () => {
		if (!confirm(t("Challenge „{title}“ entscheiden? Die Einreichung mit den meisten Stimmen gewinnt und wird empfohlen.", { title: c.title }))) return;
		const res = await api.admin.closeChallenge(c.id);
		notice = res.challenge.winner ? t("Gewinner: „{title}“ von {author}", { title: res.challenge.winner.title, author: res.challenge.winner.author }) : t("Entschieden – es gab keine Einreichungen.");
		challengeList = (await api.challenges()).challenges;
	});

	let sessions: AdminSession[] | null = $state(null);
	let sessionLimits = $state({ max_clients: 0, max_rooms: 0 });

	const loadSessions = () => guarded(async () => {
		const res = await api.admin.sessions();
		sessions = res.rooms;
		sessionLimits = res.limits;
	});

	const closeSession = (r: AdminSession) => guarded(async () => {
		if (!confirm(t("Sitzung von {owner} beenden? Alle {n} Verbindungen werden getrennt, der Raum kann nicht mehr betreten werden.", { owner: r.owner ?? "?", n: r.connections }))) return;
		await api.admin.closeSession(r.key);
		notice = t("Sitzung beendet.");
		const res = await api.admin.sessions();
		sessions = res.rooms;
	});

	const removeComment = (r: AdminReport) => guarded(async () => {
		if (!r.comment_id || !confirm(t("Kommentar von {name} entfernen?", { name: r.comment_author ?? "?" }))) return;
		await api.deleteComment(r.comment_id);
		notice = t("Kommentar entfernt.");
		reports = (await api.admin.reports(rStatus)).reports;
	});

	onMount(async () => {
		await session.load();
		if (!session.user) {
			goto("/anmelden?next=%2Fadmin", { replaceState: true });
			return;
		}
		const wanted = new URLSearchParams(location.search).get("tab") as Tab | null;
		if (wanted && allowedTabs.includes(wanted)) open(wanted);
		else if (allowedTabs.length > 0) open(allowedTabs[0]);
	});

	async function guarded(action: () => Promise<void>) {
		busy = true;
		error = "";
		try {
			await action();
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	const loadOverview = () => guarded(async () => {
		const res = await api.admin.overview();
		stats = res.stats;
		log = res.log;
	});

	const loadFactories = () => guarded(async () => {
		const res = await api.admin.factories({ status: fStatus, q: fQuery.trim(), page: fPage });
		factories = res.factories;
		selF = [];
		fTotal = res.total;
		fPages = res.pages;
	});

	const loadReports = () => guarded(async () => {
		reports = (await api.admin.reports(rStatus, rCategory)).reports;
		selR = [];
	});

	const loadUsers = () => guarded(async () => {
		users = (await api.admin.users(uQuery.trim())).users;
		if (session.can("roles.manage") && roles.length === 0) {
			const r = await api.admin.roles();
			roles = r.roles;
			permissionLabels = r.permissions;
		}
	});

	function takeSettings(s: SiteSettings) {
		settings = s;
		settingsDraft = Object.fromEntries(Object.entries(s).map(([k, v]) => [k, v.value]));
	}

	const loadSettings = () => guarded(async () => {
		takeSettings((await api.admin.settings()).settings);
		announcements = (await api.admin.announcements()).announcements;
	});

	/* ---------- announcement banner */
	function editAnnouncement(a: Announcement | null) {
		const now = Math.floor(Date.now() / 1000);
		annDraft = a
			? { id: a.id, text_de: a.text_de, text_en: a.text_en, link_url: a.link_url ?? "", level: a.level, startsLocal: toLocal(a.starts_at), endsLocal: a.ends_at ? toLocal(a.ends_at) : "" }
			: { id: null, text_de: "", text_en: "", link_url: "", level: "info", startsLocal: toLocal(now), endsLocal: toLocal(now + 7 * 86400) };
	}

	const saveAnnouncement = () => guarded(async () => {
		if (!annDraft) return;
		const input: AnnouncementInput = {
			text_de: annDraft.text_de.trim(), text_en: annDraft.text_en.trim(), link_url: annDraft.link_url.trim(), level: annDraft.level,
			starts_at: annDraft.startsLocal ? fromLocal(annDraft.startsLocal) : null, ends_at: annDraft.endsLocal ? fromLocal(annDraft.endsLocal) : null,
		};
		if (annDraft.id === null) await api.admin.createAnnouncement(input);
		else await api.admin.updateAnnouncement(annDraft.id, input);
		annDraft = null;
		notice = t("Ankündigung gespeichert. Besucher sehen sie beim nächsten Laden der Seite.");
		announcements = (await api.admin.announcements()).announcements;
		await session.load(true);
	});

	const endAnnouncement = (a: Announcement) => guarded(async () => {
		await api.admin.endAnnouncement(a.id);
		notice = t("Ankündigung beendet.");
		announcements = (await api.admin.announcements()).announcements;
		await session.load(true);
	});

	const deleteAnnouncement = (a: Announcement) => guarded(async () => {
		if (!confirm(t("Ankündigung löschen?"))) return;
		await api.admin.deleteAnnouncement(a.id);
		announcements = (await api.admin.announcements()).announcements;
		await session.load(true);
	});

	function announcementRunning(a: Announcement): boolean {
		const now = Date.now() / 1000;
		return a.starts_at <= now && (a.ends_at === null || a.ends_at > now);
	}

	function announcementState(a: Announcement): string {
		const now = Date.now() / 1000;
		if (a.starts_at > now) return t("geplant");
		if (a.ends_at !== null && a.ends_at <= now) return t("beendet");
		return t("läuft");
	}

	/* ---------- system status */
	const loadSystem = () => guarded(async () => {
		system = await api.admin.system();
	});

	const sendTestMail = () => guarded(async () => {
		const res = await api.admin.testMail();
		if (res.ok) notice = t("Test-Mail an {email} verschickt.", { email: session.user?.email ?? "" });
		else error = t("Die Test-Mail konnte nicht verschickt werden – Details unter „Fehler“.");
		system = await api.admin.system();
	});

	const clearErrors = () => guarded(async () => {
		if (!confirm(t("Fehlerprotokoll leeren?"))) return;
		await api.admin.clearErrors();
		system = await api.admin.system();
	});

	function bytes(n: number | null): string {
		if (n === null) return "–";
		const units = ["B", "KB", "MB", "GB", "TB"];
		let i = 0;
		while (n >= 1024 && i < units.length - 1) {
			n /= 1024;
			i++;
		}
		return `${n.toLocaleString(undefined, { maximumFractionDigits: i ? 1 : 0 })} ${units[i]}`;
	}

	/* ---------- bulk actions: one request per item, so every step is checked and logged like a single action */
	async function runBulk<T>(items: T[], label: (x: T) => string, run: (x: T) => Promise<unknown>): Promise<void> {
		let ok = 0;
		const failed: string[] = [];
		for (const x of items) {
			try {
				await run(x);
				ok++;
			} catch (e: any) {
				failed.push(`${label(x)}: ${e.message}`);
			}
		}
		notice = t("{n} erledigt.", { n: ok });
		if (failed.length) error = failed.join("\n");
	}

	const selectedFactories = $derived(factories.filter((f) => selF.includes(f.id)));
	const canBulkF = $derived(session.can("factories.remove") || session.can("factories.delete"));
	const openReportIds = $derived(reports.filter((r) => !r.resolved_at).map((r) => r.id));

	const bulkRemove = () => guarded(async () => {
		const list = selectedFactories.filter((f) => !f.removed);
		if (!list.length) return;
		const reason = prompt(t("Grund für das Entfernen von {n} Factories (sieht jeweils der Ersteller):", { n: list.length }));
		if (!reason?.trim()) return;
		await runBulk(list, (f) => f.title, (f) => api.admin.removeFactory(f.id, reason.trim()));
		await reloadKeepMessages();
	});

	const bulkRestore = () => guarded(async () => {
		const list = selectedFactories.filter((f) => f.removed);
		if (!list.length) return;
		await runBulk(list, (f) => f.title, (f) => api.admin.restoreFactory(f.id));
		await reloadKeepMessages();
	});

	const bulkDelete = () => guarded(async () => {
		const list = selectedFactories;
		if (!list.length || !confirm(t("{n} Factories ENDGÜLTIG löschen? Das kann nicht rückgängig gemacht werden.", { n: list.length }))) return;
		await runBulk(list, (f) => f.title, (f) => api.admin.deleteFactory(f.id));
		await reloadKeepMessages();
	});

	const bulkDismiss = () => guarded(async () => {
		const list = reports.filter((r) => selR.includes(r.id) && !r.resolved_at);
		if (!list.length) return;
		await runBulk(list, (r) => "#" + r.id, (r) => api.admin.resolveReport(r.id));
		await reloadKeepMessages();
	});

	/** reloads the list of the current tab without clearing notice/error */
	async function reloadKeepMessages() {
		if (tab === "factories") {
			const res = await api.admin.factories({ status: fStatus, q: fQuery.trim(), page: fPage });
			factories = res.factories;
			fTotal = res.total;
			fPages = res.pages;
			selF = [];
		}
		if (tab === "reports") {
			reports = (await api.admin.reports(rStatus, rCategory)).reports;
			selR = [];
		}
	}

	function toggleAll<T>(all: T[], selected: T[]): T[] {
		return all.length > 0 && all.every((x) => selected.includes(x)) ? [] : [...all];
	}

	const saveSettings = () => guarded(async () => {
		const values = Object.fromEntries(Object.entries(settingsDraft).map(([k, v]) => [k, settings?.[k as SettingKey]?.type === "int" ? Number(v) : String(v)]));
		takeSettings((await api.admin.updateSettings(values)).settings);
		notice = t("Einstellungen gespeichert. Der Server für gemeinsame Sitzungen übernimmt sie innerhalb einer Minute.");
		await session.load(true);
	});

	const loadRoles = () => guarded(async () => {
		const r = await api.admin.roles();
		roles = r.roles;
		permissionLabels = r.permissions;
	});

	const saveRole = () => guarded(async () => {
		if (!roleDraft) return;
		const name = roleDraft.name.trim();
		if (roleDraft.id === null) {
			await api.admin.createRole(name, roleDraft.permissions);
			notice = t("Rolle „{name}“ angelegt.", { name });
		} else {
			await api.admin.updateRole(roleDraft.id, name, roleDraft.permissions);
			notice = t("Rolle „{name}“ gespeichert.", { name });
		}
		roleDraft = null;
		await session.load(true);   // own permissions may have changed
		const r = await api.admin.roles();
		roles = r.roles;
	});

	const deleteRole = (role: Role) => guarded(async () => {
		if (!confirm(t("Rolle „{name}“ löschen?", { name: role.name }) + (role.members ? " " + t("{n} Nutzer verlieren damit ihre Rechte.", { n: role.members }) : ""))) return;
		await api.admin.deleteRole(role.id);
		notice = t("Rolle „{name}“ gelöscht.", { name: role.name });
		const r = await api.admin.roles();
		roles = r.roles;
	});

	const setRole = (u: AdminUser, value: string) => guarded(async () => {
		const roleId = value === "" ? null : Number(value);
		await api.admin.setUserRole(u.id, roleId);
		notice = roleId === null ? t("{name}: Rolle entfernt.", { name: u.username }) : t("{name}: Rolle „{role}“ zugewiesen.", { name: u.username, role: roles.find((r) => r.id === roleId)?.name ?? "" });
		users = (await api.admin.users(uQuery.trim())).users;
	});

	function togglePerm(p: Permission) {
		if (!roleDraft) return;
		roleDraft.permissions = roleDraft.permissions.includes(p) ? roleDraft.permissions.filter((x) => x !== p) : [...roleDraft.permissions, p];
	}

	/** what the current user may do with this account (mirrors the server rules) */
	function canModerateUser(u: AdminUser): boolean {
		if (u.id === session.user?.id || u.is_superadmin) return false;
		return u.role_id === null || session.can("roles.manage");
	}

	function open(next: Tab) {
		tab = next;
		notice = "";
		error = "";
		if (next === "overview") loadOverview();
		if (next === "factories") loadFactories();
		if (next === "reports") loadReports();
		if (next === "users") loadUsers();
		if (next === "roles") loadRoles();
		if (next === "settings") loadSettings();
		if (next === "sessions") loadSessions();
		if (next === "stats") loadStats();
		if (next === "challenges") loadChallenges();
		if (next === "system") loadSystem();
	}

	function reload() {
		open(tab);
	}

	const removeFactory = (id: string, title: string) => guarded(async () => {
		const reason = prompt(t("Grund für das Entfernen von „{title}“ (sieht der Ersteller):", { title }));
		if (!reason?.trim()) return;
		await api.admin.removeFactory(id, reason.trim());
		notice = t("„{title}“ wurde entfernt.", { title });
		reload();
	});

	const restoreFactory = (id: string, title: string) => guarded(async () => {
		await api.admin.restoreFactory(id);
		notice = t("„{title}“ wurde wiederhergestellt.", { title });
		reload();
	});

	const deleteFactory = (id: string, title: string) => guarded(async () => {
		if (!confirm(t("„{title}“ ENDGÜLTIG löschen? Auch der Ersteller verliert sie. Das kann nicht rückgängig gemacht werden.", { title }))) return;
		await api.admin.deleteFactory(id);
		notice = t("„{title}“ wurde gelöscht.", { title });
		reload();
	});

	const dismissReport = (r: AdminReport) => guarded(async () => {
		await api.admin.resolveReport(r.id);
		notice = t("Meldung #{id} verworfen.", { id: r.id });
		reload();
	});

	function banUser(u: AdminUser) {
		error = "";
		banDraft = { user: u, reason: "", days: 7 };
	}

	const saveBan = () => guarded(async () => {
		if (!banDraft) return;
		const { user, reason, days } = banDraft;
		await api.admin.banUser(user.id, reason.trim(), days);
		banDraft = null;
		notice = days > 0
			? t("{name} ist für {n} Tage gesperrt. Seine Factories sind so lange nicht öffentlich sichtbar.", { name: user.username, n: days })
			: t("{name} wurde gesperrt. Seine Factories sind nicht mehr öffentlich sichtbar.", { name: user.username });
		users = (await api.admin.users(uQuery.trim())).users;
	});

	const warnUser = (u: AdminUser) => guarded(async () => {
		const reason = prompt(t("Verwarnung an {name} – Grund (sieht der Nutzer als Benachrichtigung und per E-Mail):", { name: u.username }));
		if (!reason?.trim()) return;
		const res = await api.admin.warnUser(u.id, reason.trim());
		notice = t("{name} wurde verwarnt ({n}. Verwarnung).", { name: u.username, n: res.warnings });
		users = (await api.admin.users(uQuery.trim())).users;
	});

	const deleteWarning = (id: number) => guarded(async () => {
		if (!editUser || !confirm(t("Verwarnung löschen?"))) return;
		await api.admin.deleteWarning(id);
		takeEditUser((await api.admin.userDetails(editUser.id)).user);
		editNotice = t("Verwarnung gelöscht.");
		users = (await api.admin.users(uQuery.trim())).users;
	});

	function takeEditUser(d: AdminUserDetails) {
		editUser = d;
		editDraft = { username: d.username, email: d.email, email_verified: d.email_verified, bio: d.bio, admin_note: d.admin_note };
	}

	const openEditUser = (u: AdminUser) => guarded(async () => {
		editNotice = "";
		takeEditUser((await api.admin.userDetails(u.id)).user);
	});

	const saveEditUser = () => guarded(async () => {
		if (!editUser) return;
		const data: { username?: string; email?: string; email_verified?: boolean; bio?: string; admin_note?: string } = {};
		const name = editDraft.username.trim();
		const email = editDraft.email.trim();
		if (name !== editUser.username) data.username = name;
		if (email !== editUser.email) data.email = email;
		if (editDraft.email_verified !== editUser.email_verified || data.email !== undefined) data.email_verified = editDraft.email_verified;
		if (editDraft.bio !== editUser.bio) data.bio = editDraft.bio;
		if (editDraft.admin_note !== editUser.admin_note) data.admin_note = editDraft.admin_note;
		if (Object.keys(data).length > 0) await api.admin.updateUser(editUser.id, data);
		notice = t("{name}: Konto gespeichert.", { name });
		editUser = null;
		users = (await api.admin.users(uQuery.trim())).users;
	});

	/** one of the account actions in the dialog; reloads the details afterwards */
	const editAction = (question: string, run: (id: number) => Promise<{ user: AdminUserDetails }>, done: string) => guarded(async () => {
		if (!editUser || !confirm(question)) return;
		takeEditUser((await run(editUser.id)).user);
		editNotice = done;
	});

	const sendPasswordLink = () => guarded(async () => {
		if (!editUser || !confirm(t("{name} einen Link zum Festlegen eines neuen Passworts an {email} schicken?", { name: editUser.username, email: editUser.email }))) return;
		const res = await api.admin.sendPasswordLink(editUser.id);
		editNotice = res.ok ? t("Link verschickt (1 Stunde gültig).") : t("Die E-Mail konnte nicht verschickt werden.");
	});

	const deleteEditUser = () => guarded(async () => {
		if (!editUser) return;
		const typed = prompt(t("Konto „{name}“ endgültig löschen – mit allen {n} Factories, Kommentaren und Bewertungen? Das kann nicht rückgängig gemacht werden. Zur Bestätigung den Benutzernamen eingeben:", { name: editUser.username, n: editUser.factories }));
		if (typed === null) return;
		await api.admin.deleteUser(editUser.id, typed.trim());
		notice = t("Konto „{name}“ gelöscht.", { name: editUser.username });
		editUser = null;
		users = (await api.admin.users(uQuery.trim())).users;
	});

	const unbanUser = (u: AdminUser) => guarded(async () => {
		await api.admin.unbanUser(u.id);
		notice = t("{name} wurde entsperrt.", { name: u.username });
		reload();
	});

	const actionLabels = $derived<Record<string, string>>({
		"factory.remove": t("Factory entfernt"),
		"factory.restore": t("Factory wiederhergestellt"),
		"factory.delete": t("Factory gelöscht"),
		"report.dismiss": t("Meldung verworfen"),
		"user.ban": t("Nutzer gesperrt"),
		"user.unban": t("Nutzer entsperrt"),
		"user.role": t("Rolle geändert"),
		"user.edit": t("Konto bearbeitet"),
		"user.reset_mail": t("Passwort-Link gesendet"),
		"user.disable_2fa": t("Zwei-Faktor zurückgesetzt"),
		"user.unlink_steam": t("Steam gelöst"),
		"user.logout": t("Überall abgemeldet"),
		"user.delete": t("Konto gelöscht"),
		"user.warn": t("Nutzer verwarnt"),
		"user.warning_delete": t("Verwarnung gelöscht"),
		"announcement.create": t("Ankündigung angelegt"),
		"announcement.update": t("Ankündigung geändert"),
		"announcement.end": t("Ankündigung beendet"),
		"announcement.delete": t("Ankündigung gelöscht"),
		"system.clear_errors": t("Fehlerprotokoll geleert"),
		"role.create": t("Rolle angelegt"),
		"role.update": t("Rolle geändert"),
		"role.delete": t("Rolle gelöscht"),
		"rating.delete": t("Bewertung gelöscht"),
		"settings.update": t("Einstellungen geändert"),
		"comment.remove": t("Kommentar entfernt"),
		"session.close": t("Sitzung beendet"),
		"factory.feature": t("Factory empfohlen"),
		"factory.template": t("Als Vorlage markiert"),
		"factory.untemplate": t("Vorlage entfernt"),
		"factory.screen_delete": t("Bild einer Factory gelöscht"),
		"challenge.create": t("Challenge angelegt"),
		"challenge.update": t("Challenge geändert"),
		"challenge.delete": t("Challenge gelöscht"),
		"challenge.close": t("Challenge entschieden"),
		"factory.unfeature": t("Empfehlung entfernt"),
	});
</script>

<svelte:head>
	<title>Admin · Satisfactory Architect</title>
</svelte:head>
<Seo noindex />

{#if !session.loaded}
	<p class="c-muted">{t("Lade…")}</p>
{:else if allowedTabs.length === 0}
	<div class="c-error">{t("Diese Seite ist nur für das Team (Admins und Moderatoren).")}</div>
{:else}
	<h1>{t("Admin-Übersicht")}</h1>
	<p class="c-muted role-line">
		{t("Angemeldet als {name}", { name: session.user?.username ?? "" })} ·
		{session.user?.is_superadmin ? t("Hauptadministrator (alle Rechte)") : t("Rolle: {role}", { role: session.user?.role ?? "–" })}
	</p>

	<div class="tabs">
		{#each allowedTabs as tb (tb)}
			<button class:active={tab === tb} onclick={() => open(tb)}>
				{tabLabels[tb]}
				{#if tb === "reports" && stats.open_reports}<span class="badge">{stats.open_reports}</span>{/if}
			</button>
		{/each}
	</div>

	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if error}<div class="c-error">{error}</div>{/if}

	{#if tab === "overview"}
		<div class="stats">
			<div class="c-card stat"><b>{stats.users ?? "–"}</b><span>{t("Nutzer")}</span></div>
			<div class="c-card stat"><b>{stats.factories ?? "–"}</b><span>{t("Factories gesamt")}</span></div>
			<div class="c-card stat"><b>{stats.public ?? "–"}</b><span>{t("öffentlich")}</span></div>
			<div class="c-card stat"><b>{stats.link ?? "–"}</b><span>{t("per Link geteilt")}</span></div>
			<div class="c-card stat"><b>{stats.ratings ?? "–"}</b><span>{t("Bewertungen")}</span></div>
			<div class="c-card stat"><b>{stats.comments ?? "–"}</b><span>{t("Kommentare")}</span></div>
			<div class="c-card stat"><b>{stats.bookmarks ?? "–"}</b><span>{t("Gemerkt")}</span></div>
			<div class="c-card stat"><b>{stats.follows ?? "–"}</b><span>{t("Folgen")}</span></div>
			<div class="c-card stat"><b>{stats.removed ?? "–"}</b><span>{t("entfernt")}</span></div>
			<button class="c-card stat" disabled={!session.can("reports.manage")} onclick={() => open("reports")}><b class:warn={stats.open_reports > 0}>{stats.open_reports ?? "–"}</b><span>{t("offene Meldungen")}</span></button>
			<div class="c-card stat"><b>{stats.users_banned ?? "–"}</b><span>{t("gesperrte Nutzer")}</span></div>
		</div>
		<h2>{t("Letzte Moderations-Aktionen")}</h2>
		{#if log.length === 0}
			<p class="c-muted">{t("Noch keine.")}</p>
		{:else}
			<div class="table-wrap">
				<table>
					<thead><tr><th>{t("Zeit")}</th><th>{t("Admin")}</th><th>{t("Aktion")}</th><th>{t("Ziel")}</th><th>{t("Grund")}</th></tr></thead>
					<tbody>
						{#each log as entry, i (i)}
							<tr>
								<td>{formatDate(entry.created_at, true)}</td>
								<td>{entry.admin ?? "–"}</td>
								<td>{actionLabels[entry.action] ?? entry.action}</td>
								<td>{entry.target}</td>
								<td>{entry.detail}</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{/if}
	{:else if tab === "factories"}
		<form class="filters" onsubmit={(e) => { e.preventDefault(); fPage = 1; loadFactories(); }}>
			<select class="c-input" bind:value={fStatus} onchange={() => { fPage = 1; loadFactories(); }}>
				<option value="public">{t("Öffentlich")}</option>
				<option value="link">{t("Per Link geteilt")}</option>
				<option value="reported">{t("Gemeldet")}</option>
				<option value="removed">{t("Entfernt")}</option>
				{#if session.can("factories.view_private")}
					<option value="private">{t("Privat")}</option>
				{/if}
				<option value="all">{t("Alle")}{session.can("factories.view_private") ? "" : " (" + t("ohne private") + ")"}</option>
			</select>
			<input class="c-input" type="search" placeholder={t("Titel, Nutzer oder ID")} bind:value={fQuery} />
			<button class="c-btn" type="submit">{t("Suchen")}</button>
			<span class="c-muted">{tn(fTotal, "1 Treffer", "{n} Treffer")}</span>
		</form>
		<div class="table-wrap">
			<table>
				<thead><tr>
					{#if canBulkF}<th class="sel"><input type="checkbox" aria-label={t("Alle auswählen")} checked={factories.length > 0 && selF.length === factories.length} onchange={() => (selF = toggleAll(factories.map((f) => f.id), selF))} /></th>{/if}
					<th>Factory</th><th>{t("Von")}</th><th>{t("Status")}</th><th>{t("Karte / Mods")}</th><th>{t("Aktualisiert")}</th><th>{t("Aufrufe")}</th><th></th>
				</tr></thead>
				<tbody>
					{#each factories as f (f.id)}
						<tr class:selected={selF.includes(f.id)}>
							{#if canBulkF}<td class="sel"><input type="checkbox" aria-label={t("Auswählen")} bind:group={selF} value={f.id} /></td>{/if}
							<td><a href={`/f/${f.id}`} target="_blank">{f.title}</a><div class="c-hint">{f.id}</div></td>
							<td><a href={`/u/${encodeURIComponent(f.author ?? "")}`} target="_blank">{f.author}</a></td>
							<td>
								{#if f.removed}
									<span class="c-chip removed" title={f.removed_reason ?? ""}>{t("entfernt")}</span>
								{:else if f.visibility === "public"}
									<span class="c-chip public">{t("öffentlich")}</span>
								{:else if f.visibility === "link"}
									<span class="c-chip link">{t("per Link")}</span>
								{:else}
									<span class="c-chip">{t("privat")}</span>
								{/if}
								{#if f.open_reports}<span class="c-chip removed">{t("{n} Meldung(en)", { n: f.open_reports })}</span>{/if}
							</td>
							<td>{f.map_label ?? "–"}<div class="c-hint">{f.mods.length ? f.mods.map((m) => m.name).join(", ") : t("Vanilla")}</div></td>
							<td>{formatDate(f.updated_at)}</td>
							<td>{f.views}</td>
							<td class="row-actions">
								{#if session.can("factories.remove")}
									{#if f.removed}
										<button class="c-btn small" disabled={busy} onclick={() => restoreFactory(f.id, f.title)}>{t("Wiederherstellen")}</button>
									{:else}
										<button class="c-btn small" disabled={busy} onclick={() => removeFactory(f.id, f.title)}>{t("Entfernen")}</button>
									{/if}
								{/if}
								{#if session.can("factories.delete")}
									<button class="c-btn small danger" disabled={busy} onclick={() => deleteFactory(f.id, f.title)}>{t("Löschen")}</button>
								{/if}
							</td>
						</tr>
					{:else}
						<tr><td colspan="8" class="c-muted">{t("Keine Factories.")}</td></tr>
					{/each}
				</tbody>
			</table>
		</div>
		{#if selF.length > 0}
			<div class="bulk-bar">
				<span>{tn(selF.length, "1 ausgewählt", "{n} ausgewählt")}</span>
				{#if session.can("factories.remove")}
					<button class="c-btn small" disabled={busy || !selectedFactories.some((f) => !f.removed)} onclick={bulkRemove}>{t("Entfernen")}</button>
					<button class="c-btn small" disabled={busy || !selectedFactories.some((f) => f.removed)} onclick={bulkRestore}>{t("Wiederherstellen")}</button>
				{/if}
				{#if session.can("factories.delete")}
					<button class="c-btn small danger" disabled={busy} onclick={bulkDelete}>{t("Löschen")}</button>
				{/if}
				<button class="c-btn small link" onclick={() => (selF = [])}>{t("Auswahl aufheben")}</button>
			</div>
		{/if}
		{#if fPages > 1}
			<div class="pager">
				<button class="c-btn small" disabled={fPage <= 1} onclick={() => { fPage--; loadFactories(); }}>←</button>
				<span>{t("Seite {n} von {total}", { n: fPage, total: fPages })}</span>
				<button class="c-btn small" disabled={fPage >= fPages} onclick={() => { fPage++; loadFactories(); }}>→</button>
			</div>
		{/if}
		<p class="c-hint">{t("„Entfernen“ blendet eine Factory aus der Community aus (der Ersteller sieht den Grund und behält sie privat, kann sie aber nicht erneut teilen). „Löschen“ entfernt sie endgültig.")}</p>
	{:else if tab === "reports"}
		<div class="filters">
			<select class="c-input" bind:value={rCategory} onchange={loadReports}>
				<option value="">{t("Alle Gründe")}</option>
				{#each Object.entries(categoryLabels) as [key, label] (key)}<option value={key}>{label}</option>{/each}
			</select>
			<select class="c-input" bind:value={rStatus} onchange={loadReports}>
				<option value="open">{t("Offen")}</option>
				<option value="all">{t("Alle")}</option>
			</select>
		</div>
		<div class="table-wrap">
			<table>
				<thead><tr>
					<th class="sel"><input type="checkbox" aria-label={t("Alle auswählen")} checked={openReportIds.length > 0 && openReportIds.every((id) => selR.includes(id))} onchange={() => (selR = toggleAll(openReportIds, selR))} /></th>
					<th>#</th><th>Factory</th><th>{t("Grund")}</th><th>{t("Gemeldet von")}</th><th>{t("Zeit")}</th><th></th>
				</tr></thead>
				<tbody>
					{#each reports as r (r.id)}
						<tr class:selected={selR.includes(r.id)}>
							<td class="sel">{#if !r.resolved_at}<input type="checkbox" aria-label={t("Auswählen")} bind:group={selR} value={r.id} />{/if}</td>
							<td>{r.id}</td>
							<td>
								<a href={`/f/${r.factory_id}`} target="_blank">{r.factory_title}</a><div class="c-hint">{t("von {author}", { author: r.owner })}{r.factory_removed ? " · " + t("entfernt") : ""}</div>
								{#if r.comment_id}
									<div class="reported-comment">
										<span class="c-chip">💬 {t("Kommentar von {name}", { name: r.comment_author ?? "?" })}{r.comment_removed ? " · " + t("entfernt") : ""}</span>
										<div class="c-pre">{r.comment_body}</div>
									</div>
								{/if}
							</td>
							<td class="c-pre"><span class="c-chip">{categoryLabels[r.category] ?? r.category}</span> {r.reason}</td>
							<td>{r.reporter ?? "–"}</td>
							<td>{formatDate(r.created_at, true)}</td>
							<td class="row-actions">
								{#if !r.resolved_at}
									{#if r.comment_id && !r.comment_removed && session.can("comments.manage")}
										<button class="c-btn small danger" disabled={busy} onclick={() => removeComment(r)}>{t("Kommentar entfernen")}</button>
									{:else if !r.comment_id && !r.factory_removed && session.can("factories.remove")}
										<button class="c-btn small danger" disabled={busy} onclick={() => removeFactory(r.factory_id, r.factory_title)}>{t("Factory entfernen")}</button>
									{/if}
									<button class="c-btn small" disabled={busy} onclick={() => dismissReport(r)}>{t("Verwerfen")}</button>
								{:else}
									<span class="c-muted">{t("erledigt {date}", { date: formatDate(r.resolved_at) })}</span>
								{/if}
							</td>
						</tr>
					{:else}
						<tr><td colspan="7" class="c-muted">{t("Keine Meldungen.")}</td></tr>
					{/each}
				</tbody>
			</table>
		</div>
		{#if selR.length > 0}
			<div class="bulk-bar">
				<span>{tn(selR.length, "1 ausgewählt", "{n} ausgewählt")}</span>
				<button class="c-btn small" disabled={busy} onclick={bulkDismiss}>{t("Verwerfen")}</button>
				<button class="c-btn small link" onclick={() => (selR = [])}>{t("Auswahl aufheben")}</button>
			</div>
		{/if}
	{:else if tab === "users"}
		<form class="filters" onsubmit={(e) => { e.preventDefault(); loadUsers(); }}>
			<input class="c-input" type="search" placeholder={session.can("users.view") ? t("Benutzername oder E-Mail") : t("Benutzername")} bind:value={uQuery} />
			<button class="c-btn" type="submit">{t("Suchen")}</button>
		</form>
		<div class="table-wrap">
			<table>
				<thead><tr><th>{t("Nutzer")}</th>{#if session.can("users.view") || session.can("users.edit")}<th>{t("E-Mail")}</th>{/if}<th>{t("Rolle")}</th><th>Factories</th><th>{t("Registriert")}</th><th>{t("Letzter Login")}</th><th></th></tr></thead>
				<tbody>
					{#each users as u (u.id)}
						<tr>
							<td>
								<a href={`/u/${encodeURIComponent(u.username)}`} target="_blank">{u.username}</a>
								{#if u.banned}<span class="c-chip removed" title={u.ban_reason ?? ""}>{u.banned_until ? t("gesperrt bis {date}", { date: formatDate(u.banned_until) }) : t("gesperrt")}</span>{/if}
								{#if u.warnings > 0}<span class="c-chip" title={t("Verwarnungen")}>⚠ {u.warnings}</span>{/if}
								{#if u.admin_note}<span class="c-chip note" title={u.admin_note}>📝 {t("Notiz")}</span>{/if}
							</td>
							{#if session.can("users.view") || session.can("users.edit")}
								<td>{u.email} {u.email_verified ? "✓" : ""}</td>
							{/if}
							<td>
								{#if u.is_superadmin}
									<span class="c-chip public" title={t("über config.php festgelegt")}>{t("Hauptadmin")}</span>
								{:else if session.can("roles.manage") && u.id !== session.user?.id}
									<select class="c-input role-select" value={u.role_id ?? ""} disabled={busy} onchange={(e) => setRole(u, (e.target as HTMLSelectElement).value)}>
										<option value="">– {t("keine")} –</option>
										{#each roles as r (r.id)}
											<option value={r.id}>{r.name}</option>
										{/each}
									</select>
								{:else}
									{u.role ?? "–"}
								{/if}
							</td>
							<td>{u.factories} ({t("{n} öffentl.", { n: u.public_factories })})</td>
							<td>{formatDate(u.created_at)}</td>
							<td>{formatDate(u.last_login_at)}</td>
							<td class="row-actions">
								{#if session.can("users.edit") && canModerateUser(u)}
									<button class="c-btn small" disabled={busy} onclick={() => openEditUser(u)}>{t("Bearbeiten")}</button>
								{/if}
								{#if session.can("users.ban") && canModerateUser(u)}
									{#if u.banned}
										<button class="c-btn small" disabled={busy} onclick={() => unbanUser(u)}>{t("Entsperren")}</button>
									{:else}
										<button class="c-btn small" disabled={busy} onclick={() => warnUser(u)}>{t("Verwarnen")}</button>
										<button class="c-btn small danger" disabled={busy} onclick={() => banUser(u)}>{t("Sperren")}</button>
									{/if}
								{/if}
								{#if u.public_factories > 0}
									<button class="c-btn small" onclick={() => { fQuery = u.username; fStatus = "all"; open("factories"); }}>Factories</button>
								{/if}
							</td>
						</tr>
					{:else}
						<tr><td colspan="7" class="c-muted">{t("Keine Nutzer.")}</td></tr>
					{/each}
				</tbody>
			</table>
		</div>
	{:else if tab === "roles"}
		<p class="c-muted" style="margin-bottom: 14px;">
			{t("Rollen bündeln Rechte. Weise sie im Tab „Nutzer“ zu. Rechte gelten nur mit bestätigter E-Mail-Adresse.")}
			{t("Hauptadministratoren (in config.php) haben immer alle Rechte und können hier nicht geändert werden.")}
		</p>
		<div class="roles">
			{#each roles as role (role.id)}
				<div class="c-card role">
					<div class="role-head">
						<h2>{role.name}</h2>
						<span class="c-muted">{tn(role.members, "{n} Mitglied", "{n} Mitglieder")}</span>
					</div>
					<ul>
						{#each Object.entries(permissionLabels) as [key, label] (key)}
							<li class:off={!role.permissions.includes(key as Permission)}>{role.permissions.includes(key as Permission) ? "✓" : "–"} {label}</li>
						{/each}
					</ul>
					<div class="c-row">
						<button class="c-btn small" onclick={() => (roleDraft = { id: role.id, name: role.name, permissions: [...role.permissions] })}>{t("Bearbeiten")}</button>
						<button class="c-btn small danger" disabled={busy} onclick={() => deleteRole(role)}>{t("Löschen")}</button>
					</div>
				</div>
			{/each}
			<button class="c-card role new" onclick={() => (roleDraft = { id: null, name: "", permissions: [] })}>+ {t("Neue Rolle")}</button>
		</div>
	{/if}

	{#if tab === "settings"}
		<div class="c-card announcements">
			<h2>{t("Ankündigung")}</h2>
			<p class="c-hint">{t("Ein Hinweis oben auf allen Seiten (im Editor unten), z. B. für Wartung oder eine neue Challenge. Besucher können ihn wegklicken. Es läuft immer nur die neueste.")}</p>
			{#if announcements.length}
				<ul>
					{#each announcements as a (a.id)}
						<li>
							<span class="c-chip" class:public={announcementRunning(a)}>{announcementState(a)}</span>
							<span class="text">{a.level === "warning" ? "⚠ " : ""}{a.text_de}</span>
							<span class="c-hint">{formatDate(a.starts_at, true)} – {a.ends_at ? formatDate(a.ends_at, true) : t("offen")}</span>
							<span class="row-actions">
								<button class="c-btn small" disabled={busy} onclick={() => editAnnouncement(a)}>{t("Bearbeiten")}</button>
								{#if announcementRunning(a)}<button class="c-btn small" disabled={busy} onclick={() => endAnnouncement(a)}>{t("Beenden")}</button>{/if}
								<button class="c-btn small danger" disabled={busy} onclick={() => deleteAnnouncement(a)}>{t("Löschen")}</button>
							</span>
						</li>
					{/each}
				</ul>
			{/if}
			<button class="c-btn primary" onclick={() => editAnnouncement(null)}>+ {t("Neue Ankündigung")}</button>
		</div>
	{/if}

	{#if tab === "settings" && settings}
		{@const all = settings}
		<form class="settings" onsubmit={(e) => { e.preventDefault(); saveSettings(); }}>
			{#each settingGroups as g (g.title)}
				<div class="c-card">
					<h2>{g.title}</h2>
					{#each g.fields as f (f.key)}
						{@const def = all[f.key]}
						<label class="c-field">
							<span>{f.label}</span>
							{#if def.type === "int"}
								<input type="number" required min={def.min} max={def.max} step="1" bind:value={settingsDraft[f.key]} />
								<span class="c-hint">{f.hint} {t("Erlaubt: {min}–{max}, Standard: {def}.", { min: def.min, max: def.max, def: def.default })}</span>
							{:else}
								<input type="text" bind:value={settingsDraft[f.key]} placeholder={def.default} />
								<span class="c-hint">{f.hint} {t("Standard: {def}.", { def: def.default })}</span>
							{/if}
						</label>
					{/each}
					{#if g.note}<p class="c-hint">{g.note}</p>{/if}
				</div>
			{/each}
			<button class="c-btn primary" disabled={busy}>{t("Speichern")}</button>
		</form>
	{/if}

	{#if tab === "stats" && stats12}
		{@const s = stats12}
		<div class="stats-head">
			<p class="c-muted">{t("Pro Woche, letzte 12 Wochen (Wochenbeginn Montag). Zahl rechts oben: Summe.")}</p>
			<button class="c-btn small" onclick={() => (statsTable = !statsTable)}>{statsTable ? t("Diagramme") : t("Als Tabelle")}</button>
		</div>
		{#if statsTable}
			<div class="table-wrap">
				<table>
					<thead><tr><th>{t("Woche ab")}</th>{#each statLabels as [, label] (label)}<th>{label}</th>{/each}</tr></thead>
					<tbody>
						{#each s.week_starts as ws, i (ws)}
							<tr><td>{formatDate(ws)}</td>{#each statLabels as [key] (key)}<td>{s.series[key]?.[i] ?? "–"}</td>{/each}</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{:else}
			<div class="charts">
				{#each statLabels as [key, label] (key)}
					{#if s.series[key]}
						<div class="c-card"><WeeklyBars title={label} values={s.series[key] ?? []} weekStarts={s.week_starts} /></div>
					{:else}
						<div class="c-card c-muted">{label}: {t("Server für gemeinsame Sitzungen nicht erreichbar.")}</div>
					{/if}
				{/each}
			</div>
		{/if}
	{/if}

	{#if tab === "challenges"}
		<div class="c-row" style="margin-bottom: 12px;">
			<button class="c-btn primary" onclick={newChallenge}>+ {t("Neue Challenge")}</button>
			<a class="c-btn" href="/challenges">{t("Öffentliche Seite")}</a>
		</div>
		<div class="table-wrap">
			<table>
				<thead><tr><th>{t("Titel")}</th><th>{t("Status")}</th><th>{t("Zeitraum")}</th><th>{t("Einreichungen")}</th><th></th></tr></thead>
				<tbody>
					{#each challengeList as c (c.id)}
						<tr>
							<td><a href={`/challenges/${c.id}`}>{c.title}</a>{#if c.winner}<div class="c-hint">🏆 {c.winner.title}</div>{/if}</td>
							<td>{phaseLabel(c.phase)}</td>
							<td>{formatDate(c.starts_at)} – {formatDate(c.vote_until)}</td>
							<td>{c.entries}</td>
							<td class="row-actions">
								{#if c.phase === "ended"}<button class="c-btn small primary" disabled={busy} onclick={() => closeChallenge(c)}>{t("Entscheiden")}</button>{/if}
								{#if c.phase !== "closed"}<button class="c-btn small" onclick={() => editChallenge(c)}>{t("Bearbeiten")}</button>{/if}
								<button class="c-btn small danger" disabled={busy} onclick={() => deleteChallenge(c)}>{t("Löschen")}</button>
							</td>
						</tr>
					{:else}
						<tr><td colspan="5" class="c-muted">{t("Noch keine Challenges.")}</td></tr>
					{/each}
				</tbody>
			</table>
		</div>
	{/if}

	{#if challengeDraft}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (challengeDraft = null)}>
			<form class="c-modal" onsubmit={(e) => { e.preventDefault(); saveChallenge(); }}>
				<h2>{challengeDraft.id === null ? t("Neue Challenge") : t("Challenge bearbeiten")}</h2>
				{#if error}<div class="c-error">{error}</div>{/if}
				<p class="c-hint">{t("Titel und Aufgabe auf Deutsch und Englisch – angezeigt wird jeweils die Sprache, die der Besucher gewählt hat.")}</p>
				<div class="lang-pair">
					<label class="c-field"><span>{t("Titel (Deutsch)")}</span><input type="text" required maxlength="120" bind:value={challengeDraft.title} placeholder="z. B. Kompakteste Fabrik für 10 Schwere Modulrahmen/min" /></label>
					<label class="c-field"><span>{t("Titel (Englisch)")}</span><input type="text" required maxlength="120" bind:value={challengeDraft.title_en} placeholder="e.g. Most compact factory for 10 Heavy Modular Frames/min" /></label>
					<label class="c-field"><span>{t("Aufgabe (Deutsch)")}</span><textarea required maxlength="5000" bind:value={challengeDraft.description}></textarea></label>
					<label class="c-field"><span>{t("Aufgabe (Englisch)")}</span><textarea required maxlength="5000" bind:value={challengeDraft.description_en}></textarea></label>
				</div>
				<p class="c-hint">{t("Den Ablauf (Einreichen, Abstimmen, Gewinner) zeigt die Challenge-Seite automatisch an – hier nur die Aufgabe beschreiben.")}</p>
				<label class="c-field"><span>{t("Start")}</span><input type="datetime-local" required bind:value={challengeDraft.startsLocal} /></label>
				<label class="c-field"><span>{t("Einreichen bis")}</span><input type="datetime-local" required bind:value={challengeDraft.submitLocal} /></label>
				<label class="c-field"><span>{t("Abstimmen bis")}</span><input type="datetime-local" required bind:value={challengeDraft.voteLocal} /></label>
				<p class="c-hint">{t("Danach entscheidest du hier mit „Entscheiden“: Die Einreichung mit den meisten Stimmen gewinnt und wird automatisch empfohlen.")}</p>
				<div class="c-actions">
					<button type="button" class="c-btn" onclick={() => (challengeDraft = null)}>{t("Abbrechen")}</button>
					<button type="submit" class="c-btn primary" disabled={busy}>{t("Speichern")}</button>
				</div>
			</form>
		</div>
	{/if}

	{#if tab === "sessions"}
		<p class="c-muted" style="margin-bottom: 12px;">
			{t("Aktive gemeinsame Sitzungen auf dem Server ({n} von höchstens {max}). Raum-IDs werden nicht angezeigt – sie sind die Einladung.", { n: sessions?.length ?? 0, max: sessionLimits.max_rooms })}
			<button class="c-btn link small" disabled={busy} onclick={loadSessions}>{t("Aktualisieren")}</button>
		</p>
		<div class="table-wrap">
			<table>
				<thead><tr><th>{t("Erstellt von")}</th><th>{t("Gekoppelte Factory")}</th><th>{t("Teilnehmer")}</th><th>{t("Seit")}</th><th></th></tr></thead>
				<tbody>
					{#each sessions ?? [] as r (r.key)}
						<tr>
							<td>{r.owner ?? "–"}</td>
							<td>{#if r.factory}<a href={`/f/${r.factory.id}`} target="_blank">{r.factory.title}</a>{:else}–{/if}</td>
							<td>{r.connections}/{sessionLimits.max_clients}<div class="c-hint">{r.participants.join(", ") || "–"}</div></td>
							<td>{formatDate(r.created_at, true)}</td>
							<td class="row-actions"><button class="c-btn small danger" disabled={busy} onclick={() => closeSession(r)}>{t("Beenden")}</button></td>
						</tr>
					{:else}
						<tr><td colspan="5" class="c-muted">{sessions === null ? t("Lade…") : t("Gerade keine aktiven Sitzungen.")}</td></tr>
					{/each}
				</tbody>
			</table>
		</div>
	{/if}

	{#if editUser}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (editUser = null)}>
			<form class="c-modal" onsubmit={(e) => { e.preventDefault(); saveEditUser(); }}>
				<h2>{t("Nutzer „{name}“ bearbeiten", { name: editUser.username })}</h2>
				{#if error}<div class="c-error">{error}</div>{/if}
				{#if editNotice}<div class="c-success">{editNotice}</div>{/if}
				<p class="c-hint">
					{t("Registriert {date}", { date: formatDate(editUser.created_at) })} · {t("Letzter Login")}: {formatDate(editUser.last_login_at, true)} ·
					{tn(editUser.factories, "{n} Factory", "{n} Factories")} · {tn(editUser.comments, "{n} Kommentar", "{n} Kommentare")} · {tn(editUser.ratings, "{n} Bewertung", "{n} Bewertungen")}
				</p>
				<label class="c-field">
					<span>{t("Benutzername")}</span>
					<input type="text" required minlength="3" maxlength="24" bind:value={editDraft.username} />
				</label>
				<label class="c-field">
					<span>{t("E-Mail")}</span>
					<input type="email" required maxlength="190" bind:value={editDraft.email} />
				</label>
				<label class="c-check">
					<input type="checkbox" bind:checked={editDraft.email_verified} />
					<span>{t("E-Mail-Adresse bestätigt")}</span>
				</label>
				{#if editDraft.email.trim() !== editUser.email && !editDraft.email_verified}
					<p class="c-hint">{t("Die neue Adresse muss der Nutzer erst bestätigen; bis dahin gelten Rollenrechte nicht.")}</p>
				{/if}
				<label class="c-field">
					<span>{t("Profiltext")}</span>
					<textarea maxlength="1000" bind:value={editDraft.bio}></textarea>
				</label>
				<label class="c-field">
					<span>{t("Interne Notiz")}</span>
					<textarea maxlength="2000" bind:value={editDraft.admin_note} placeholder={t("z. B. zweimal wegen Spam gemeldet")}></textarea>
					<span class="c-hint">{t("Sieht nur das Team, nicht der Nutzer. Änderungen an der Notiz lösen keine E-Mail aus.")}</span>
				</label>
				{#if editUser.banned}
					<p class="c-hint">{editUser.banned_until ? t("Gesperrt bis {date}: {reason}", { date: formatDate(editUser.banned_until, true), reason: editUser.ban_reason ?? "" }) : t("Gesperrt: {reason}", { reason: editUser.ban_reason ?? "" })}</p>
				{/if}
				<div class="c-field">
					<span>{t("Verwarnungen")} ({editUser.warnings.length})</span>
					{#if editUser.warnings.length === 0}
						<span class="c-hint">{t("Keine.")}</span>
					{:else}
						<ul class="warnings">
							{#each editUser.warnings as w (w.id)}
								<li>
									<span class="c-pre">{w.reason}</span>
									<span class="c-hint">{formatDate(w.created_at, true)}{w.admin ? " · " + w.admin : ""}</span>
									{#if session.can("users.ban")}<button type="button" class="c-btn small link" disabled={busy} onclick={() => deleteWarning(w.id)}>{t("Löschen")}</button>{/if}
								</li>
							{/each}
						</ul>
					{/if}
				</div>
				<p class="c-hint">{t("Ändert sich Name, E-Mail oder Profiltext, bekommt der Nutzer eine Sicherheits-E-Mail.")}</p>

				<div class="c-field">
					<span>{t("Konto")}</span>
					<div class="account-actions">
						<button type="button" class="c-btn small" disabled={busy} onclick={sendPasswordLink}>{t("Passwort-Link senden")}</button>
						<button type="button" class="c-btn small" disabled={busy || editUser.sessions === 0}
							onclick={() => editAction(t("{name} auf allen Geräten abmelden?", { name: editUser!.username }), api.admin.logoutUser, t("Auf allen Geräten abgemeldet."))}>
							{t("Überall abmelden")} ({editUser.sessions})
						</button>
						{#if editUser.two_factor}
							<button type="button" class="c-btn small" disabled={busy}
								onclick={() => editAction(t("Zwei-Faktor-Anmeldung für {name} ausschalten? Danach reicht wieder das Passwort.", { name: editUser!.username }), api.admin.disableTwoFactor, t("Zwei-Faktor-Anmeldung ausgeschaltet."))}>
								{t("Zwei-Faktor zurücksetzen")}
							</button>
						{/if}
						{#if editUser.steam_linked}
							<button type="button" class="c-btn small" disabled={busy}
								onclick={() => editAction(t("Steam-Verknüpfung von {name} lösen?", { name: editUser!.username }), api.admin.unlinkSteam, t("Steam-Verknüpfung gelöst."))}>
								{t("Steam lösen")}
							</button>
						{/if}
						<button type="button" class="c-btn small danger" disabled={busy} onclick={deleteEditUser}>{t("Konto löschen")}</button>
					</div>
				</div>
				<div class="c-actions">
					<button type="button" class="c-btn" onclick={() => (editUser = null)}>{t("Abbrechen")}</button>
					<button type="submit" class="c-btn primary" disabled={busy}>{t("Speichern")}</button>
				</div>
			</form>
		</div>
	{/if}

	{#if banDraft}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (banDraft = null)}>
			<form class="c-modal" onsubmit={(e) => { e.preventDefault(); saveBan(); }}>
				<h2>{t("{name} sperren", { name: banDraft.user.username })}</h2>
				{#if error}<div class="c-error">{error}</div>{/if}
				<label class="c-field">
					<span>{t("Grund")}</span>
					<textarea required maxlength="500" bind:value={banDraft.reason}></textarea>
					<span class="c-hint">{t("Sieht der Nutzer beim Anmelden.")}</span>
				</label>
				<label class="c-field">
					<span>{t("Dauer")}</span>
					<select class="c-input" bind:value={banDraft.days}>
						{#each banChoices as d (d)}
							<option value={d}>{d === 0 ? t("Bis zum Entsperren") : tn(d, "1 Tag", "{n} Tage")}</option>
						{/each}
					</select>
					<span class="c-hint">{t("Der Nutzer wird sofort abgemeldet; seine Factories sind während der Sperre nicht öffentlich. Eine befristete Sperre endet von selbst.")}</span>
				</label>
				<div class="c-actions">
					<button type="button" class="c-btn" onclick={() => (banDraft = null)}>{t("Abbrechen")}</button>
					<button type="submit" class="c-btn danger" disabled={busy || !banDraft.reason.trim()}>{t("Sperren")}</button>
				</div>
			</form>
		</div>
	{/if}

	{#if annDraft}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (annDraft = null)}>
			<form class="c-modal" onsubmit={(e) => { e.preventDefault(); saveAnnouncement(); }}>
				<h2>{annDraft.id === null ? t("Neue Ankündigung") : t("Ankündigung bearbeiten")}</h2>
				{#if error}<div class="c-error">{error}</div>{/if}
				<label class="c-field"><span>{t("Text (Deutsch)")}</span><textarea required maxlength="300" bind:value={annDraft.text_de}></textarea></label>
				<label class="c-field"><span>{t("Text (Englisch)")}</span><textarea required maxlength="300" bind:value={annDraft.text_en}></textarea></label>
				<label class="c-field">
					<span>{t("Link (optional)")}</span>
					<input type="text" maxlength="300" bind:value={annDraft.link_url} placeholder="/challenges/3 · https://…" />
					<span class="c-hint">{t("Erscheint als „Mehr erfahren“.")}</span>
				</label>
				<label class="c-field">
					<span>{t("Art")}</span>
					<select class="c-input" bind:value={annDraft.level}>
						<option value="info">{t("Hinweis")}</option>
						<option value="warning">{t("Warnung (z. B. Wartung)")}</option>
					</select>
				</label>
				<label class="c-field"><span>{t("Start")}</span><input type="datetime-local" required bind:value={annDraft.startsLocal} /></label>
				<label class="c-field">
					<span>{t("Ende (optional)")}</span>
					<input type="datetime-local" bind:value={annDraft.endsLocal} />
					<span class="c-hint">{t("Leer = läuft, bis du sie beendest.")}</span>
				</label>
				<div class="c-actions">
					<button type="button" class="c-btn" onclick={() => (annDraft = null)}>{t("Abbrechen")}</button>
					<button type="submit" class="c-btn primary" disabled={busy}>{t("Speichern")}</button>
				</div>
			</form>
		</div>
	{/if}

	{#if tab === "system"}
		<div class="system-head">
			<p class="c-muted">{t("Zustand der Seite und der Dienste, die sie braucht.")}</p>
			<button class="c-btn small" disabled={busy} onclick={loadSystem}>{t("Aktualisieren")}</button>
		</div>
		{#if system}
			{@const s = system}
			<div class="system">
				<div class="c-card">
					<h2>{t("Dienste")}</h2>
					<dl>
						<dt>{t("Gemeinsame Sitzungen")}</dt>
						<dd>
							{#if !s.collab.enabled}<span class="c-chip">{t("nicht eingerichtet")}</span>
							{:else if s.collab.ok}<span class="c-chip public">✓ {t("erreichbar")}</span> <span class="c-hint">{t("{ms} ms · {n} Räume offen", { ms: s.collab.ms ?? 0, n: s.collab.rooms ?? 0 })}</span>
							{:else}<span class="c-chip removed">✗ {t("nicht erreichbar")}</span> <span class="c-hint">{s.collab.error}</span>{/if}
						</dd>
						<dt>{t("E-Mail-Versand")}</dt>
						<dd>
							{#if !s.mail.smtp}<span class="c-chip removed">{t("kein SMTP-Passwort")}</span>
							{:else if s.mail.last_fail && (!s.mail.last_ok || s.mail.last_fail > s.mail.last_ok)}<span class="c-chip removed">✗ {t("letzter Versuch fehlgeschlagen")}</span>
							{:else}<span class="c-chip public">✓ {t("funktioniert")}</span>{/if}
							<span class="c-hint">
								{t("Zuletzt erfolgreich: {date}", { date: formatDate(s.mail.last_ok, true) })} · {t("zuletzt fehlgeschlagen: {date}", { date: formatDate(s.mail.last_fail, true) })}
								{#if s.mail.last_error && s.mail.last_fail}<br />{s.mail.last_error}{/if}
							</span>
							<button class="c-btn small" disabled={busy} onclick={sendTestMail}>{t("Test-Mail an mich")}</button>
						</dd>
						<dt>{t("Wochen-Zusammenfassung")}</dt>
						<dd>{t("Zuletzt geprüft: {date}", { date: formatDate(s.jobs.digest_last_run, true) })}</dd>
					</dl>
				</div>
				<div class="c-card">
					<h2>{t("Server")}</h2>
					<dl>
						<dt>{t("Version")}</dt><dd>{s.version ?? "–"} · {t("Schema {n}", { n: s.schema })}</dd>
						<dt>PHP / SQLite</dt><dd>{s.php} / {s.sqlite}</dd>
						<dt>{t("Datenbank")}</dt><dd>{bytes(s.db_bytes)}</dd>
						<dt>{t("Freier Speicher")}</dt><dd>{bytes(s.disk_free_bytes)}</dd>
						<dt>{t("Bestand")}</dt><dd>{t("{users} Nutzer · {factories} Factories · {sessions} Anmeldungen", { users: s.counts.users, factories: s.counts.factories, sessions: s.counts.sessions })}</dd>
						<dt>{t("Backups")}</dt>
						<dd>
							{#if s.backups.length === 0}–{:else}
								{#each s.backups as b (b.name)}<span>{formatDate(b.created_at, true)} · {bytes(b.bytes)}</span>{/each}
								<span class="c-hint">{t("Vor jedem Deploy automatisch, die letzten 5 bleiben.")}</span>
							{/if}
						</dd>
					</dl>
				</div>
				<div class="c-card errors">
					<div class="errors-head">
						<h2>{t("Fehler")} ({s.errors.length})</h2>
						{#if s.errors.length}<button class="c-btn small" disabled={busy} onclick={clearErrors}>{t("Leeren")}</button>{/if}
					</div>
					{#if s.errors.length === 0}
						<p class="c-muted">{t("Keine Fehler protokolliert.")}</p>
					{:else}
						<ul>
							{#each s.errors as e, i (i)}
								<li><span class="c-hint">{formatDate(Math.floor(Date.parse(e.at) / 1000), true)}</span> <code>{e.message}</code></li>
							{/each}
						</ul>
					{/if}
				</div>
			</div>
		{:else}
			<p class="c-muted">{t("Lade…")}</p>
		{/if}
	{/if}

	{#if roleDraft}
		<!-- svelte-ignore a11y_no_static_element_interactions -->
		<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (roleDraft = null)}>
			<form class="c-modal" onsubmit={(e) => { e.preventDefault(); saveRole(); }}>
				<h2>{roleDraft.id === null ? t("Neue Rolle") : t("Rolle „{name}“ bearbeiten", { name: roleDraft.name })}</h2>
				{#if error}<div class="c-error">{error}</div>{/if}
				<label class="c-field">
					<span>{t("Name")}</span>
					<input type="text" required maxlength="40" bind:value={roleDraft.name} />
				</label>
				<div class="c-field">
					<span>{t("Rechte")}</span>
					{#each Object.entries(permissionLabels) as [key, label] (key)}
						<label class="c-check perm">
							<input type="checkbox" checked={roleDraft.permissions.includes(key as Permission)} onchange={() => togglePerm(key as Permission)} />
							<span>{label} <code class="c-hint">{key}</code></span>
						</label>
					{/each}
				</div>
				<div class="c-actions">
					<button type="button" class="c-btn" onclick={() => (roleDraft = null)}>{t("Abbrechen")}</button>
					<button type="submit" class="c-btn primary" disabled={busy}>{t("Speichern")}</button>
				</div>
			</form>
		</div>
	{/if}
{/if}

<style lang="scss">
	.sel {
		width: 28px;
		text-align: center;
	}
	tr.selected td {
		background-color: color-mix(in srgb, var(--primary) 10%, transparent);
	}
	.bulk-bar {
		position: sticky;
		bottom: 10px;
		display: flex;
		align-items: center;
		flex-wrap: wrap;
		gap: 8px;
		margin-top: 10px;
		padding: 8px 12px;
		border: 1px solid var(--primary);
		border-radius: var(--rounded-border-radius-big);
		background-color: var(--popup-background-color);
		box-shadow: var(--shadow-medium);
	}
	.warnings {
		list-style: none;
		margin: 0;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 6px;
		li {
			display: flex;
			flex-wrap: wrap;
			align-items: baseline;
			gap: 8px;
			padding: 6px 8px;
			border: 1px solid var(--background-200);
			border-radius: var(--rounded-border-radius);
		}
	}
	.announcements {
		max-width: 620px;
		margin-bottom: 16px;
		ul {
			list-style: none;
			margin: 10px 0 12px;
			padding: 0;
			display: flex;
			flex-direction: column;
			gap: 8px;
		}
		li {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: 8px;
			.text {
				flex: 1;
				min-width: 180px;
			}
		}
	}
	.system-head {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 12px;
		margin-bottom: 12px;
	}
	.system {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
		gap: 14px;
		dl {
			display: grid;
			grid-template-columns: max-content 1fr;
			gap: 10px 14px;
			margin: 0;
		}
		dt {
			opacity: 0.75;
		}
		dd {
			margin: 0;
			display: flex;
			flex-direction: column;
			align-items: flex-start;
			gap: 4px;
		}
		.errors {
			grid-column: 1 / -1;
			ul {
				list-style: none;
				margin: 0;
				padding: 0;
				max-height: 360px;
				overflow: auto;
				font-size: 0.85em;
			}
			li {
				padding: 4px 0;
				border-bottom: 1px solid var(--background-200);
				word-break: break-word;
			}
		}
		.errors-head {
			display: flex;
			align-items: center;
			justify-content: space-between;
		}
	}
	.account-actions {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}
	.settings {
		max-width: 620px;
		display: flex;
		flex-direction: column;
		gap: 14px;
		align-items: flex-start;
		.c-card {
			width: 100%;
		}
		h2 {
			margin: 0 0 14px;
		}
	}
	.lang-pair {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 0 12px;
		@media (max-width: 640px) {
			grid-template-columns: 1fr;
		}
		textarea {
			min-height: 140px;
		}
	}
	.stats-head {
		display: flex;
		justify-content: space-between;
		align-items: center;
		gap: 10px;
		margin-bottom: 12px;
	}
	.charts {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
		gap: 14px;
	}
	.reported-comment {
		margin-top: 6px;
		padding: 6px 8px;
		border-left: 3px solid var(--background-300);
		max-width: 420px;
	}

	.role-line {
		margin: -8px 0 14px;
		font-size: 0.9em;
	}
	.role-select {
		width: auto;
		padding: 3px 6px;
	}
	.roles {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
		gap: 14px;
	}
	.role {
		display: flex;
		flex-direction: column;
		gap: 10px;
		ul {
			list-style: none;
			font-size: 0.9em;
		}
		li.off {
			color: var(--background-500);
		}
		&.new {
			align-items: center;
			justify-content: center;
			min-height: 120px;
			font-weight: 600;
			color: var(--primary);
			border-style: dashed;
		}
	}
	.role-head {
		display: flex;
		justify-content: space-between;
		align-items: baseline;
		h2 {
			margin-bottom: 0 !important;
		}
	}
	.perm {
		margin-bottom: 6px;
	}
	.tabs {
		display: flex;
		gap: 4px;
		margin-bottom: 18px;
		border-bottom: 1px solid var(--background-200);
		flex-wrap: wrap;
		button {
			padding: 8px 14px;
			font-weight: 600;
			color: var(--background-600);
			border-bottom: 2px solid transparent;
			margin-bottom: -1px;
			&.active {
				color: var(--text);
				border-bottom-color: var(--primary);
			}
		}
	}
	.badge {
		display: inline-block;
		min-width: 20px;
		padding: 0 6px;
		border-radius: 999px;
		background-color: var(--danger-color);
		color: white;
		font-size: 0.8em;
	}
	.stats {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
		gap: 12px;
		margin-bottom: 24px;
	}
	.stat {
		display: flex;
		flex-direction: column;
		align-items: flex-start;
		text-align: left;
		b {
			font-size: 1.8em;
			line-height: 1.2;
		}
		.warn {
			color: var(--danger-color);
		}
		span {
			color: var(--background-600);
			font-size: 0.9em;
		}
	}
	.filters {
		display: flex;
		gap: 8px;
		align-items: center;
		flex-wrap: wrap;
		margin-bottom: 12px;
		.c-input {
			width: auto;
			min-width: 200px;
		}
	}
	.table-wrap {
		overflow-x: auto;
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius-big);
		margin-bottom: 12px;
	}
	table {
		width: 100%;
		border-collapse: collapse;
		font-size: 0.92em;
	}
	th, td {
		padding: 8px 10px;
		text-align: left;
		vertical-align: top;
		border-bottom: 1px solid var(--background-200);
	}
	th {
		background-color: var(--background-100);
		font-weight: 600;
		white-space: nowrap;
	}
	tbody tr:hover {
		background-color: var(--background-100);
	}
	.row-actions {
		white-space: nowrap;
		text-align: right;
		.c-btn + .c-btn {
			margin-left: 4px;
		}
	}
	.pager {
		display: flex;
		gap: 12px;
		align-items: center;
		justify-content: center;
		margin-bottom: 12px;
	}
</style>
