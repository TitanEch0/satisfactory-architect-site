<script lang="ts">
	// "Angemeldete Geräte": every browser this account is signed in with; end single ones or all others.
	import { onMount } from "svelte";
	import { api, formatDate, type DeviceSession } from "./api";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	let sessions: DeviceSession[] | null = $state(null);
	let busy = $state(false);
	let error = $state("");
	let notice = $state("");

	async function guarded(action: () => Promise<void>) {
		busy = true;
		error = "";
		notice = "";
		try {
			await action();
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	const load = () => guarded(async () => {
		sessions = (await api.sessions()).sessions;
	});

	const end = (s: DeviceSession) => guarded(async () => {
		if (s.current && !confirm(t("Das ist dieses Gerät – du wirst hier abgemeldet. Fortfahren?"))) return;
		await api.endSession(s.id);
		if (s.current) {
			await session.logout();
			location.href = "/anmelden";
			return;
		}
		sessions = (await api.sessions()).sessions;
		notice = t("Abgemeldet.");
	});

	const endOthers = () => guarded(async () => {
		if (!confirm(t("Alle anderen Geräte abmelden? Dieses Gerät bleibt angemeldet."))) return;
		await api.endOtherSessions();
		sessions = (await api.sessions()).sessions;
		notice = t("Alle anderen Geräte wurden abgemeldet.");
	});

	onMount(load);

	const others = $derived(((sessions as DeviceSession[] | null) ?? []).filter((s) => !s.current).length);
</script>

<div class="c-card devices">
	<h2>{t("Angemeldete Geräte")}</h2>
	<p class="c-muted" style="margin-bottom: 10px;">{t("Hier bist du gerade angemeldet. Kennst du ein Gerät nicht, melde es ab und ändere dein Passwort.")}</p>
	{#if error}<div class="c-error">{error}</div>{/if}
	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if sessions === null}
		<p class="c-muted">{t("Lade…")}</p>
	{:else}
		<ul>
			{#each sessions as s (s.id)}
				<li>
					<div class="info">
						<strong>{s.device || t("Unbekanntes Gerät")}</strong>
						{#if s.current}<span class="c-chip public">{t("dieses Gerät")}</span>{/if}
						<div class="c-hint">
							{t("Angemeldet {date}", { date: formatDate(s.created_at, true) })} · {t("zuletzt aktiv {date}", { date: formatDate(s.last_seen_at, true) })}{#if s.ip} · {t("IP {ip}", { ip: s.ip })}{/if}
						</div>
					</div>
					<button class="c-btn small" disabled={busy} onclick={() => end(s)}>{t("Abmelden")}</button>
				</li>
			{/each}
		</ul>
		{#if others > 0}
			<div class="c-actions"><button class="c-btn" disabled={busy} onclick={endOthers}>{t("Alle anderen abmelden")}</button></div>
		{/if}
		<p class="c-hint">{t("Bei Anmeldungen vor diesem Update fehlen Gerät und IP-Adresse. Die Zeit „zuletzt aktiv“ wird höchstens stündlich aktualisiert.")}</p>
	{/if}
</div>

<style lang="scss">
	ul {
		list-style: none;
		margin: 0 0 12px;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 8px;
	}
	li {
		display: flex;
		align-items: center;
		gap: 12px;
		padding: 8px 10px;
		border: 1px solid var(--background-200);
		border-radius: var(--rounded-border-radius);
	}
	.info {
		flex: 1;
		min-width: 0;
		strong {
			margin-right: 6px;
		}
	}
</style>
