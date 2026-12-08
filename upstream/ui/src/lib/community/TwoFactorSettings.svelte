<script lang="ts">
	// Two-factor login (authenticator app, TOTP): set up, show recovery codes once, switch off.
	import { api } from "./api";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";
	import qrcode from "qrcode-generator";

	let setup: { secret: string; uri: string } | null = $state(null);
	let code = $state("");
	let password = $state("");
	let recovery: string[] | null = $state(null);
	let busy = $state(false);
	let error = $state("");

	const enabled = $derived(session.user?.two_factor === true);
	const grouped = $derived.by(() => {
		const s = setup as { secret: string } | null;
		return s ? s.secret.replace(/(.{4})/g, "$1 ").trim() : "";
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

	const start = () => guarded(async () => {
		setup = await api.twoFactorSetup();
		code = "";
	});

	const enable = () => guarded(async () => {
		const res = await api.twoFactorEnable(code.trim());
		session.user = res.user;
		recovery = res.recovery_codes;
		setup = null;
	});

	const disable = () => guarded(async () => {
		if (!confirm(t("Zwei-Faktor-Anmeldung wirklich ausschalten?"))) return;
		session.user = (await api.twoFactorDisable(password)).user;
		password = "";
		recovery = null;
	});

	// QR code of the otpauth:// link (error correction M, automatic size); drawn as an SVG path, 4 modules quiet zone
	const qr = $derived.by(() => {
		const s = setup as { uri: string } | null;
		if (!s) return null;
		const code = qrcode(0, "M");
		code.addData(s.uri);
		code.make();
		const n = code.getModuleCount();
		let d = "";
		for (let r = 0; r < n; r++) {
			for (let c = 0; c < n; c++) {
				if (code.isDark(r, c)) d += `M${c + 4},${r + 4}h1v1h-1z`;
			}
		}
		return { size: n + 8, d };
	});

	async function copySecret() {
		try {
			await navigator.clipboard.writeText(setup?.secret ?? "");
		} catch {
			// selectable anyway
		}
	}
</script>

<div class="c-card twofactor">
	<h2>{t("Zwei-Faktor-Anmeldung")}</h2>
	{#if error}<div class="c-error">{error}</div>{/if}

	{#if recovery}
		<div class="c-success">{t("Eingeschaltet. Ab jetzt fragt die Anmeldung nach einem Code aus deiner App.")}</div>
		<p><strong>{t("Wiederherstellungscodes – jetzt sichern, sie werden nur einmal angezeigt:")}</strong></p>
		<ul class="codes">
			{#each recovery as c (c)}<li><code>{c}</code></li>{/each}
		</ul>
		<p class="c-hint">{t("Jeder Code funktioniert einmal, falls du dein Handy nicht hast.")}</p>
		<button class="c-btn" onclick={() => (recovery = null)}>{t("Ich habe sie gesichert")}</button>
	{:else if enabled}
		<p class="c-muted">✓ {t("Eingeschaltet – bei der Anmeldung brauchst du zusätzlich einen Code aus deiner Authenticator-App.")}</p>
		<form onsubmit={(e) => { e.preventDefault(); disable(); }}>
			<label class="c-field">
				<span>{t("Passwort zum Ausschalten")}</span>
				<input type="password" required autocomplete="current-password" bind:value={password} />
			</label>
			<div class="c-actions"><button class="c-btn danger" disabled={busy}>{t("Ausschalten")}</button></div>
		</form>
	{:else if setup}
		<p>{t("Scanne den QR-Code mit deiner Authenticator-App (z. B. Aegis, Google Authenticator, Microsoft Authenticator, 1Password):")}</p>
		{#if qr}
			<svg class="qr" viewBox={`0 0 ${qr.size} ${qr.size}`} role="img" aria-label={t("QR-Code für die Authenticator-App")} shape-rendering="crispEdges">
				<rect width={qr.size} height={qr.size} fill="#ffffff" />
				<path d={qr.d} fill="#000000" />
			</svg>
		{/if}
		<p class="c-hint">{t("Oder füge das Konto mit diesem Schlüssel von Hand hinzu:")}</p>
		<div class="secret">
			<code>{grouped}</code>
			<button class="c-btn small" type="button" onclick={copySecret}>{t("Kopieren")}</button>
		</div>
		<p class="c-hint">{t("Am Handy kannst du stattdessen direkt diesen Link öffnen:")} <a href={setup.uri}>{t("In Authenticator-App öffnen")}</a></p>
		<form onsubmit={(e) => { e.preventDefault(); enable(); }}>
			<label class="c-field">
				<span>{t("Den 6-stelligen Code aus der App eingeben")}</span>
				<input type="text" inputmode="numeric" autocomplete="one-time-code" required maxlength="7" bind:value={code} />
			</label>
			<div class="c-actions">
				<button type="button" class="c-btn" onclick={() => (setup = null)}>{t("Abbrechen")}</button>
				<button class="c-btn primary" disabled={busy}>{t("Einschalten")}</button>
			</div>
		</form>
	{:else}
		<p class="c-muted" style="margin-bottom: 12px;">{t("Schützt dein Konto zusätzlich zum Passwort mit einem Code aus einer Authenticator-App.")}</p>
		<div class="c-actions"><button class="c-btn primary" disabled={busy || !session.user?.email_verified} onclick={start}>{t("Einrichten")}</button></div>
	{/if}
</div>

<style lang="scss">
	.qr {
		display: block;
		width: 200px;
		height: 200px;
		margin: 8px 0 12px;
		border-radius: 6px;
	}
	.secret {
		display: flex;
		align-items: center;
		gap: 10px;
		flex-wrap: wrap;
		margin: 8px 0;
		code {
			font-size: 1.05em;
			letter-spacing: 0.04em;
			padding: 6px 10px;
			border-radius: 6px;
			background-color: var(--background-200);
			user-select: all;
		}
	}
	.steps {
		padding-left: 18px;
	}
	.codes {
		list-style: none;
		padding: 0;
		display: grid;
		grid-template-columns: repeat(2, max-content);
		gap: 4px 20px;
		margin: 8px 0;
		code {
			user-select: all;
		}
	}
</style>
