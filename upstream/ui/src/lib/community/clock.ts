// example.com: clock speed of machines (1–250 %, 100 % = normal, above 100 % needs power shards in the game).
// The node's `multiplier` stays the throughput factor the editor computes every item rate with (= machines × clock), so
// item flows and old saves are unchanged. The clock only decides how many machines that factor stands for and how much
// power they draw: power use per machine grows with clock^log2(2.5) (game version 1.0); generators scale linearly.

export const MIN_CLOCK = 1;
export const MAX_CLOCK = 250;
export const DEFAULT_CLOCK = 100;

const POWER_EXPONENT = Math.log2(2.5);

interface ProductionLike {
	type?: string;
	multiplier?: number;
	clockSpeed?: number;
	details?: { type?: string };
}

/** machines (recipes, miners, generators) can be over-/underclocked; factory nodes cannot */
export function supportsClock(p: ProductionLike | null | undefined): boolean {
	const d = p?.details?.type;
	return p?.type === "production" && (d === "recipe" || d === "extraction" || d === "power-production");
}

export function clampClock(percent: number): number {
	return Math.min(MAX_CLOCK, Math.max(MIN_CLOCK, percent));
}

/** clock speed in percent (100 when not set) */
export function clockPercent(p: ProductionLike | null | undefined): number {
	if (!supportsClock(p)) return DEFAULT_CLOCK;
	const v = Number(p?.clockSpeed);
	return Number.isFinite(v) && v > 0 ? clampClock(v) : DEFAULT_CLOCK;
}

/** number of machines (fractions = one machine runs slower) */
export function machineCount(p: ProductionLike | null | undefined): number {
	return (Number(p?.multiplier) || 0) / (clockPercent(p) / 100);
}

/**
 * Power use of a node relative to "base power × multiplier": machines × clock^1.32 = multiplier × clock^0.32.
 * 1 at 100 %, more when overclocked, less when underclocked.
 */
export function consumptionFactor(p: ProductionLike | null | undefined): number {
	const c = clockPercent(p) / 100;
	return Math.pow(c, POWER_EXPONENT - 1);
}

/** "150 %" */
export function formatClock(percent: number): string {
	return `${Math.round(percent * 100) / 100} %`;
}

/**
 * Whole machines for the same throughput: rounds the machine count up and lowers the clock to match
 * (e.g. 2.4 machines at 100 % → 3 machines at 80 %). Returns the new clock in percent.
 */
export function wholeMachinesClock(p: ProductionLike): number | null {
	const machines = machineCount(p);
	const whole = Math.ceil(machines - 1e-6);
	if (whole <= 0 || Math.abs(machines - whole) < 1e-6) return null;
	const clock = ((Number(p.multiplier) || 0) / whole) * 100;
	return clock >= MIN_CLOCK ? Math.round(clock * 10000) / 10000 : null;
}
