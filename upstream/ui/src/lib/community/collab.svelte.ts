// Access to our collaboration server (repo satisfactory-architect-collab; address from /api/me → collab_url): only logged-in users get a token.
// The token travels as a WebSocket subprotocol ("auth.<token>"), so it never shows up in URLs or access logs.
import { api } from "./api";
import { session } from "./session.svelte";

function normalize(url: string): string {
	return url.trim().replace(/\/+$/, "").toLowerCase();
}

class CollabAuth {
	private token: string | null = null;
	private url: string | null = null;
	private expiresAt = 0;
	/** room id from an invite link (/?room=…), prefilled in the connection dialog */
	inviteRoomId: string | null = $state(null);

	get available(): boolean {
		return !!session.collabUrl;
	}

	/** Fetches a token when there is none or it expires within the next hour. */
	async ensureToken(): Promise<void> {
		if (!session.user || !session.collabUrl) {
			this.token = null;
			return;
		}
		if (this.token && this.expiresAt - Date.now() / 1000 > 3600) {
			return;
		}
		const res = await api.collabToken();
		this.token = res.token;
		this.url = res.url;
		this.expiresAt = res.expires_at;
	}

	/** WebSocket subprotocols for a server URL; only our own server gets the token. */
	protocols(serverUrl: string): string[] | undefined {
		if (!this.token || !this.url || normalize(serverUrl) !== normalize(this.url)) {
			return undefined;
		}
		return ["satisfactory", `auth.${this.token}`];
	}

	/**
	 * HTTP API of our collaboration server (participants, removing someone, linking the room to a factory).
	 * Only works for rooms you are connected to.
	 */
	async roomApi<T>(method: "GET" | "POST" | "PUT", roomId: string, action?: "kick" | "factory", body?: unknown): Promise<T> {
		await this.ensureToken();
		if (!this.token) throw new Error("not logged in");
		const base = (this.url ?? session.collabUrl ?? "").replace(/^ws/, "http").replace(/\/+$/, "");
		const res = await fetch(`${base}/api/rooms/${encodeURIComponent(roomId)}${action ? "/" + action : ""}`, {
			method,
			headers: { Authorization: `Bearer ${this.token}`, ...(body !== undefined ? { "Content-Type": "application/json" } : {}) },
			body: body !== undefined ? JSON.stringify(body) : undefined,
		});
		if (!res.ok) throw Object.assign(new Error(`HTTP ${res.status}`), { status: res.status });
		return (await res.json()) as T;
	}

	inviteLink(roomId: string): string {
		return `${location.origin}/?room=${encodeURIComponent(roomId)}`;
	}
}

export const collabAuth = new CollabAuth();

/** what the collaboration server tells about the room you are in */
export interface RoomInfo {
	max_clients: number;
	connections: number;
	owner: { u: number; n: string } | null;
	is_owner: boolean;
	factory: { id: string; title: string } | null;
	participants: { u: number; n: string; connections: number; is_owner: boolean; is_me: boolean }[];
}
