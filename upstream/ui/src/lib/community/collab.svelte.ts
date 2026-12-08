// Access to our collaboration server (collab.example.com, see satisfactory/collab): only logged-in users get a token.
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

	inviteLink(roomId: string): string {
		return `${location.origin}/?room=${encodeURIComponent(roomId)}`;
	}
}

export const collabAuth = new CollabAuth();
