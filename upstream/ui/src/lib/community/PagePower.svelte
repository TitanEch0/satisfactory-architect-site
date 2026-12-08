<script lang="ts">
	// example.com: power of the whole page (bottom left of the editor) – consumption, production, power from pages used
	// as factories, power this page exports through its "Strom-Ausgang" nodes, and the generators missing on a deficit.
	import type { GraphPage } from "$lib/datamodel/GraphPage.svelte";
	import { satisfactoryDatabase as db } from "$lib/satisfactoryDatabase";
	import SfIconView from "$lib/components/SFIconView.svelte";
	import { floatToString, formatPower } from "$lib/utilties";
	import { t } from "./i18n.svelte";
	import { buildingName } from "./gameNames";
	import { createOutputFor, isGenerator, outputOfGenerator, pagePower, POWER_ICON } from "./power";

	const { page }: { page: GraphPage } = $props();

	const power = $derived(pagePower(page));
	const balance = $derived(power.surplus - power.exported);

	// generators that could cover a deficit
	const generators = Object.keys(db.powerProducers)
		.map((c) => db.buildings[c])
		.filter((b) => b && b.powerProduction > 0)
		.sort((a, b) => a.powerProduction - b.powerProduction);

	let open = $state(false);

	// generators that do not feed a power output yet
	const freeGenerators = $derived([...page.nodes.values()].filter((n) => isGenerator(n) && !outputOfGenerator(page, n.id)));

	function addOutput() {
		createOutputFor(page, freeGenerators, page.name);
		open = false;
	}

	const mwText = (mw: number) => (mw >= 0 ? "+" : "−") + formatPower(Math.abs(mw));
</script>

{#if power.use > 0 || power.prod > 0 || power.exports.length > 0}
	<div class="page-power" class:deficit={balance < -0.01}>
		<button class="badge" onclick={() => (open = !open)} title={t("Strom dieser Seite")}>
			⚡ {power.prod > 0 ? `${formatPower(power.prod)} / ` : ""}{formatPower(power.use)}
			{#if balance < -0.01}<span class="warn">(−{formatPower(-balance)})</span>{/if}
			{#if power.exported > 0}<span class="out">→ {formatPower(power.exported)}</span>{/if}
		</button>
		{#if open}
			<div class="panel">
				<div class="head">
					<b>{t("Strom dieser Seite")}</b>
					<button class="close" onclick={() => (open = false)} aria-label={t("Schließen")}>✕</button>
				</div>
				<dl>
					<dt>{t("Verbrauch")}</dt><dd>{formatPower(power.use)}</dd>
					<dt>{t("Erzeugung")}</dt><dd>{formatPower(power.prod)}</dd>
					{#if power.exports.length > 0}
						<dt>{t("Strom-Ausgänge")}</dt><dd>−{formatPower(power.exported)}</dd>
					{/if}
					<dt>{t("Bilanz")}</dt><dd class:neg={balance < -0.01} class:pos={balance >= -0.01}>{mwText(balance)}</dd>
				</dl>
				<ul class="rows">
					{#each power.imports as imp, i (i)}
						<li>
							<span class="icon power-icon"><SfIconView icon={POWER_ICON} size={20} quality="min" /></span>
							<span class="name">{imp.name || t("Strom")} <span class="muted">({imp.page})</span></span>
							<span class="pos">{mwText(imp.mw)}</span>
						</li>
					{/each}
					{#each power.rows as r (r.c)}
						<li>
							<SfIconView icon={r.icon} size={20} quality="min" />
							<span class="name">{floatToString(r.count, 2)} × {r.name}</span>
							<span class:neg={r.mw < 0} class:pos={r.mw > 0}>{mwText(r.mw)}</span>
						</li>
					{/each}
					{#each power.exports as e (e.nodeId)}
						<li>
							<span class="icon power-icon"><SfIconView icon={POWER_ICON} size={20} quality="min" /></span>
							<span class="name">{t("Ausgang „{name}“", { name: e.name || t("ohne Namen") })}</span>
							<span>−{formatPower(e.mw)}</span>
						</li>
					{/each}
				</ul>
				{#if balance < -0.01}
					<p class="hint">{t("Es fehlen {mw}. Das würde reichen (jeweils eine Sorte):", { mw: formatPower(-balance) })}</p>
					<ul class="rows">
						{#each generators as g (g.className)}
							<li>
								<SfIconView icon={g.icon} size={20} quality="min" />
								<span class="name">{Math.ceil(-balance / g.powerProduction)} × {buildingName(g.className, g.displayName)}</span>
								<span class="muted">{formatPower(g.powerProduction)}</span>
							</li>
						{/each}
					</ul>
				{/if}
				{#if freeGenerators.length > 0}
					<p class="hint">{t("Kraftwerke an einen Strom-Ausgang anschließen, damit andere Seiten ihren Strom nutzen können, die diese Seite als Factory einbinden. Einzeln: Rechtsklick auf ein Kraftwerk.")}</p>
					<button class="add" onclick={addOutput}>⚡ {t("Strom-Ausgang für alle freien Kraftwerke ({n})", { n: freeGenerators.length })}</button>
				{/if}
				<p class="hint">{t("Werte bei 100 % Takt; Maschinen mit schwankendem Verbrauch mit ihrem Durchschnitt.")}</p>
			</div>
		{/if}
	</div>
{/if}

<style lang="scss">
	.page-power {
		position: absolute;
		left: 10px;
		bottom: 10px;
		z-index: 5;
		font-size: 12px;
	}
	.badge {
		padding: 4px 8px;
		background-color: var(--toolbar-background-color);
		border: 2px solid var(--toolbar-border-color);
		border-radius: var(--rounded-border-radius);
		color: inherit;
		cursor: pointer;
		font: inherit;
		.warn {
			color: var(--danger-color);
			margin-left: 4px;
		}
		.out {
			color: #e5b93a;
			margin-left: 4px;
		}
	}
	.deficit .badge {
		border-color: var(--danger-color);
	}
	.panel {
		position: absolute;
		left: 0;
		bottom: calc(100% + 6px);
		width: 320px;
		max-height: 60vh;
		overflow: auto;
		padding: 10px 12px;
		background-color: var(--popup-background-color);
		border: 1px solid var(--toolbar-border-color);
		border-radius: var(--rounded-border-radius-big);
		box-shadow: var(--shadow-medium);
	}
	.head {
		display: flex;
		justify-content: space-between;
		align-items: center;
		margin-bottom: 6px;
		.close {
			border: none;
			background: none;
			color: inherit;
			cursor: pointer;
		}
	}
	dl {
		display: grid;
		grid-template-columns: auto 1fr;
		gap: 2px 12px;
		margin: 0 0 8px;
		dd {
			margin: 0;
			text-align: right;
		}
	}
	.rows {
		list-style: none;
		margin: 0 0 8px;
		padding: 0;
		li {
			display: flex;
			align-items: center;
			gap: 6px;
			padding: 2px 0;
		}
		.icon {
			width: 20px;
			display: flex;
			justify-content: center;
		}
		.power-icon {
			filter: brightness(0) saturate(100%) invert(78%) sepia(43%) saturate(756%) hue-rotate(358deg) brightness(95%) contrast(88%);
		}
		.name {
			flex: 1;
		}
	}
	.add {
		margin: 4px 0 8px;
		padding: 4px 10px;
		border: 1px solid #e5b93a;
		border-radius: var(--rounded-border-radius);
		background: transparent;
		color: inherit;
		cursor: pointer;
	}
	.neg {
		color: var(--danger-color);
	}
	.pos {
		color: var(--success-color);
	}
	.muted,
	.hint {
		opacity: 0.7;
	}
	.hint {
		margin: 4px 0;
	}
</style>
