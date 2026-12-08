<script lang="ts">
	// "Folgen" / "Entfolgen" for a creator; shared factories then show up in the feed.
	import { api, type FollowInfo } from "./api";
	import { session } from "./session.svelte";
	import { t } from "./i18n.svelte";

	interface Props {
		username: string;
		followed: boolean;
		small?: boolean;
		onChange?: (info: FollowInfo) => void;
	}
	let { username, followed = $bindable(), small = false, onChange }: Props = $props();
	let busy = $state(false);

	async function toggle() {
		busy = true;
		try {
			const info = followed ? await api.unfollow(username) : await api.follow(username);
			followed = info.followed;
			onChange?.(info);
		} catch (e: any) {
			alert(e.message);
		} finally {
			busy = false;
		}
	}
</script>

{#if session.user && session.user.username !== username}
	<button class="c-btn" class:small class:primary={!followed} disabled={busy} onclick={toggle} title={followed ? t("Nicht mehr folgen") : t("Neue Factories von {name} erscheinen in deinem Feed", { name: username })}>
		{followed ? t("Folgst du ✓") : t("+ Folgen")}
	</button>
{/if}
