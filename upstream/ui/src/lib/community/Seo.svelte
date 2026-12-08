<script lang="ts">
	// community: search engine tags of a page – description, robots (noindex for private and duplicate pages) and the
	// canonical URL (without query). The defaults are in app.html (between <!-- seo:start --> and <!-- seo:end -->) for
	// crawlers without JavaScript and link previews; this component adjusts them while its page is shown.
	interface Props {
		description?: string;
		noindex?: boolean;
	}
	const { description = "", noindex = false }: Props = $props();

	function metaByName(name: string): HTMLMetaElement {
		let el = document.head.querySelector<HTMLMetaElement>(`meta[name="${name}"]`);
		if (!el) {
			el = document.createElement("meta");
			el.name = name;
			document.head.appendChild(el);
		}
		return el;
	}

	$effect(() => {
		const desc = metaByName("description");
		const before = desc.content;
		const text = description.replace(/\s+/g, " ").trim();
		if (text) desc.content = text.length > 160 ? text.slice(0, 157).trimEnd() + "…" : text;

		document.head.querySelector('meta[name="robots"]')?.remove();
		document.head.querySelector('link[rel="canonical"]')?.remove();
		if (noindex) {
			metaByName("robots").content = "noindex, nofollow";
		} else {
			const link = document.createElement("link");
			link.rel = "canonical";
			link.href = location.origin + location.pathname;
			document.head.appendChild(link);
		}
		return () => {
			desc.content = before;
			document.head.querySelector('meta[name="robots"]')?.remove();
			document.head.querySelector('link[rel="canonical"]')?.remove();
		};
	});
</script>
