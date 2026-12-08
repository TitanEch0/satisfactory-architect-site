// Introduction tour of the editor: starts once for new visitors, can be restarted with "?" in the editor bar or /?tour=1.
import { LocalStorageState } from "$lib/localStorageState.svelte";

export const tourDone = new LocalStorageState<boolean>("tour-done", false);

class Tour {
	open = $state(false);
	step = $state(0);

	start() {
		this.step = 0;
		this.open = true;
	}

	finish() {
		this.open = false;
		tourDone.value = true;
	}
}

export const tour = new Tour();
