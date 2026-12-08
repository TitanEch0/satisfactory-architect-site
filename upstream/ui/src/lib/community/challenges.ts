import type { ChallengePhase } from "./api";
import { t } from "./i18n.svelte";

export function phaseLabel(phase: ChallengePhase): string {
	switch (phase) {
		case "upcoming": return t("Demnächst");
		case "submission": return t("Einreichen läuft");
		case "voting": return t("Abstimmung läuft");
		case "ended": return t("Auszählung");
		case "closed": return t("Entschieden");
	}
}
