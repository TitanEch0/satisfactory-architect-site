<script lang="ts">
	import Seo from "$lib/community/Seo.svelte";
	import { goto } from "$app/navigation";
	import { page } from "$app/state";
	import { api, factoryUrl, fieldsFromMeta, fieldsToInput, formatDate, modUrl, type FactoryFieldValues, type FactoryMeta } from "$lib/community/api";
	import StarRating from "$lib/community/StarRating.svelte";
	import { t, tn } from "$lib/community/i18n.svelte";
	import FactoryFields from "$lib/community/FactoryFields.svelte";
	import { linkedFactory, session } from "$lib/community/session.svelte";
	import { saveFileToDisk } from "$lib/utilties";
	import CommentSection from "$lib/community/CommentSection.svelte";
	import RevisionList from "$lib/community/RevisionList.svelte";
	import FollowButton from "$lib/community/FollowButton.svelte";
	import FactoryCard from "$lib/community/FactoryCard.svelte";
	import ResourceBalance from "$lib/community/ResourceBalance.svelte";
	import CollectionPicker from "$lib/community/CollectionPicker.svelte";
	import { altRecipe } from "$lib/community/altRecipes";
	import CoauthorManager from "$lib/community/CoauthorManager.svelte";
	import ReportCategorySelect from "$lib/community/ReportCategorySelect.svelte";
	import FactoryViewStats from "$lib/community/FactoryViewStats.svelte";
	import FactoryScreens from "$lib/community/FactoryScreens.svelte";
	import { refName } from "$lib/community/gameNames";
	import type { ReportCategory } from "$lib/community/api";

	const id = $derived(page.params.id ?? "");

	let factory: FactoryMeta | null = $state(null);
	let loading = $state(true);
	let error = $state("");
	let notice = $state("");
	let editing = $state(false);
	let values: FactoryFieldValues | null = $state(null);
	let busy = $state(false);
	let copied = $state(false);
	let reporting = $state(false);
	let reportReason = $state("");
	let reportCategory: ReportCategory = $state("other");
	let subscribeBusy = $state(false);

	async function toggleSubscribe() {
		if (!factory) return;
		subscribeBusy = true;
		try {
			const res = factory.subscribed ? await api.unsubscribe(factory.id) : await api.subscribe(factory.id);
			factory = { ...factory, subscribed: res.subscribed };
		} catch (e: any) {
			error = e.message;
		} finally {
			subscribeBusy = false;
		}
	}
	let ratingBusy = $state(false);
	let ratings: { user_id: number; username: string; stars: number; updated_at: number }[] | null = $state(null);
	let showRevisions = $state(false);
	let bookmarkBusy = $state(false);

	// alternate recipes used, and which of them the viewer has not unlocked
	const alts = $derived.by(() => {
		const f = factory as FactoryMeta | null;
		const mine = new Set(session.user?.alt_recipes ?? []);
		return (f?.stats?.alts ?? []).map((c) => ({ c, recipe: altRecipe(c), have: mine.has(c) }));
	});
	const missingAlts = $derived(session.user ? alts.filter((a) => !a.have).length : 0);

	let similar: FactoryMeta[] = $state([]);
	$effect(() => {
		const fid = id;
		similar = [];
		api.similar(fid).then((r) => (similar = r.factories)).catch(() => {});
	});

	const canBookmark = $derived.by(() => {
		const f = factory as FactoryMeta | null;
		return !!f && !!session.user && !f.is_owner && f.visibility !== "private" && !f.removed;
	});

	async function toggleBookmark() {
		if (!factory) return;
		bookmarkBusy = true;
		error = "";
		try {
			const res = factory.bookmarked ? await api.unbookmark(factory.id) : await api.bookmark(factory.id);
			factory = { ...factory, bookmarked: res.bookmarked, bookmark_count: factory.bookmark_count + (res.bookmarked ? 1 : -1) };
		} catch (e: any) {
			error = e.message;
		} finally {
			bookmarkBusy = false;
		}
	}

	const canRate = $derived.by(() => {
		const f = factory as FactoryMeta | null;
		return !!f && !!session.user && !f.is_owner && f.visibility === "public" && !f.removed;
	});

	async function rate(stars: number) {
		if (!factory) return;
		if (!session.user?.email_verified) {
			error = t("Bitte bestätige zuerst deine E-Mail-Adresse, um zu bewerten.");
			return;
		}
		ratingBusy = true;
		error = "";
		try {
			const r = factory.my_rating === stars ? await api.unrateFactory(factory.id) : await api.rateFactory(factory.id, stars);
			factory = { ...factory, ...r };
			if (ratings) loadRatings();
		} catch (e: any) {
			error = e.message;
		} finally {
			ratingBusy = false;
		}
	}

	async function loadRatings() {
		if (!factory) return;
		try {
			ratings = (await api.factoryRatings(factory.id)).ratings;
		} catch (e: any) {
			error = e.message;
		}
	}

	async function deleteRating(userId: number, username: string) {
		if (!factory || !confirm(t("Bewertung von {name} löschen?", { name: username }))) return;
		try {
			const r = await api.admin.deleteRating(factory.id, userId);
			factory = { ...factory, rating_avg: r.rating_avg, rating_count: r.rating_count };
			await loadRatings();
		} catch (e: any) {
			error = e.message;
		}
	}

	$effect(() => {
		load(id);
	});

	async function load(factoryId: string) {
		loading = true;
		error = "";
		try {
			await session.load();
			factory = (await api.getFactory(factoryId)).factory;
			backfillExtras();
		} catch (e: any) {
			error = e.message;
			factory = null;
		} finally {
			loading = false;
		}
	}

	/** older saves have no preview/products yet: the owner's browser renders them once */
	let backfilling = false;
	async function backfillExtras() {
		const f = factory as FactoryMeta | null;
		if (!f || !f.is_owner || (f.thumb_url && f.stats && f.stats.v >= 2) || backfilling) return;
		backfilling = true;
		try {
			const [{ factoryExtras }, data] = await Promise.all([import("$lib/community/factoryInsights"), api.getFactoryData(f.id)]);
			const extras = await factoryExtras(data, f.title);
			if (extras.thumbnail || extras.stats) {
				const updated = (await api.updateFactory(f.id, extras)).factory;
				if (factory && factory.id === updated.id) factory = { ...factory, thumb_url: updated.thumb_url, products: updated.products, stats: updated.stats };
			}
		} catch (e) {
			console.warn("Preview could not be created", e);
		}
	}

	function startEdit() {
		if (!factory) return;
		values = fieldsFromMeta(factory);
		editing = true;
		notice = "";
	}

	async function saveEdit() {
		if (!factory || !values) return;
		busy = true;
		error = "";
		try {
			const input = fieldsToInput(values);
			if (factory.removed) delete input.visibility;
			factory = (await api.updateFactory(factory.id, input)).factory;
			if (linkedFactory.value?.id === factory.id) {
				linkedFactory.value = { ...linkedFactory.value, title: factory.title };
			}
			editing = false;
			notice = t("Änderungen gespeichert.");
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	async function remove() {
		if (!factory || !confirm(t("„{title}“ in den Papierkorb verschieben? Du kannst sie dort 30 Tage lang wiederherstellen.", { title: factory.title }))) return;
		try {
			await api.deleteFactory(factory.id);
			if (linkedFactory.value?.id === factory.id) linkedFactory.value = null;
			goto("/konto?tab=trash");
		} catch (e: any) {
			error = e.message;
		}
	}

	async function download() {
		if (!factory) return;
		try {
			const data = await api.getFactoryData(factory.id);
			const name = factory.title.replace(/[^\p{L}\p{N} _-]+/gu, "").trim() || "factory";
			saveFileToDisk(`${name}.json`, JSON.stringify(data));
		} catch (e: any) {
			error = e.message;
		}
	}

	async function copyLink() {
		if (!factory) return;
		try {
			await navigator.clipboard.writeText(factoryUrl(factory.id));
			copied = true;
			setTimeout(() => (copied = false), 2000);
		} catch {
			prompt(t("Link kopieren:"), factoryUrl(factory.id));
		}
	}

	async function sendReport() {
		if (!factory || !reportReason.trim()) return;
		busy = true;
		try {
			await api.reportFactory(factory.id, reportReason.trim(), reportCategory);
			reporting = false;
			reportReason = "";
			notice = t("Danke! Die Meldung wurde an die Moderation weitergeleitet.");
		} catch (e: any) {
			error = e.message;
		} finally {
			busy = false;
		}
	}

	async function adminRemove() {
		if (!factory) return;
		const reason = prompt(t("Grund für das Entfernen (sieht der Ersteller):"));
		if (!reason?.trim()) return;
		try {
			await api.admin.removeFactory(factory.id, reason.trim());
			await load(factory.id);
			notice = t("Factory entfernt.");
		} catch (e: any) {
			error = e.message;
		}
	}

	async function leaveCoauthor() {
		if (!factory || !session.user || !confirm(t("Als Co-Autor von „{title}“ austreten?", { title: factory.title }))) return;
		try {
			await api.removeCoauthor(factory.id, session.user.username);
			if (linkedFactory.value?.id === factory.id) linkedFactory.value = null;
			await load(factory.id);
		} catch (e: any) {
			error = e.message;
		}
	}

	async function feature() {
		if (!factory) return;
		const note = prompt(t("Warum empfehlt ihr diese Factory? (optional, sieht man auf der Startseite)"), "");
		if (note === null) return;
		try {
			factory = { ...factory, ...(await api.admin.feature(factory.id, note.trim())).factory };
			notice = t("Factory wird jetzt empfohlen.");
		} catch (e: any) {
			error = e.message;
		}
	}

	async function toggleTemplate() {
		if (!factory) return;
		try {
			const res = factory.template ? await api.admin.untemplate(factory.id) : await api.admin.template(factory.id);
			factory = { ...factory, ...res.factory };
			notice = factory.template ? t("Als Vorlage markiert – sie erscheint im Editor unter „Vorlage einfügen…“.") : t("Keine Vorlage mehr.");
		} catch (e: any) {
			error = e.message;
		}
	}

	async function unfeature() {
		if (!factory) return;
		try {
			factory = { ...factory, ...(await api.admin.unfeature(factory.id)).factory };
			notice = t("Empfehlung entfernt.");
		} catch (e: any) {
			error = e.message;
		}
	}

	async function adminRestore() {
		if (!factory) return;
		try {
			await api.admin.restoreFactory(factory.id);
			await load(factory.id);
			notice = t("Factory wiederhergestellt.");
		} catch (e: any) {
			error = e.message;
		}
	}
</script>

<svelte:head>
	<title>{factory ? factory.title : "Factory"} · Satisfactory Architect</title>
</svelte:head>
<Seo
	noindex={!factory || factory.visibility !== "public"}
	description={factory
		? [factory.title, factory.author ? t("von {author}", { author: factory.author }) : "", factory.products.length > 0 ? t("Produziert: {list}", { list: factory.products.slice(0, 5).map(refName).join(", ") }) : "", factory.description].filter(Boolean).join(" · ")
		: ""}
/>

{#if loading && !factory}
	<p class="c-muted">{t("Lade…")}</p>
{:else if !factory}
	<div class="c-error">{error || t("Factory nicht gefunden.")}</div>
	<a href="/factories">← {t("Zu den Community-Factories")}</a>
{:else}
	<a class="back" href={factory.is_owner ? "/konto" : "/factories"}>← {factory.is_owner ? t("Meine Factories") : t("Community-Factories")}</a>

	{#if factory.removed}
		<div class="c-error">
			{t("Von der Moderation entfernt")}{factory.removed_reason ? `: ${factory.removed_reason}` : "."}
			{#if factory.is_owner}{t("Sie ist nicht mehr öffentlich sichtbar, bleibt aber in deinem Profil.")}{/if}
		</div>
	{/if}
	{#if notice}<div class="c-success">{notice}</div>{/if}
	{#if error}<div class="c-error">{error}</div>{/if}

	{#if editing && values}
		<div class="c-card edit">
			<h2>{t("Factory bearbeiten")}</h2>
			<form onsubmit={(e) => { e.preventDefault(); saveEdit(); }}>
				<FactoryFields bind:values removed={factory.removed} />
				<p class="c-hint" style="margin-bottom: 10px;">{t("Den Inhalt (die Planung selbst) änderst du im Editor: öffnen, bearbeiten, „Speichern“.")}</p>
				<div class="c-actions">
					<button type="button" class="c-btn" onclick={() => (editing = false)}>{t("Abbrechen")}</button>
					<button type="submit" class="c-btn primary" disabled={busy}>{busy ? t("Speichere…") : t("Speichern")}</button>
				</div>
			</form>
		</div>
	{:else}
		<div class="layout">
			<section class="main">
				{#if factory.thumb_url}
					<a href={`/ansehen/${factory.id}`} title={t("Ansehen – nur lesen, ohne Editor-Tab")}>
						<img class="hero" src={factory.thumb_url} alt={factory.title} width="1200" height="630" />
					</a>
				{/if}
				{#if factory.featured}
					<div class="featured-banner">🏆 {t("Vom Team empfohlen")}{factory.featured_note ? ": " + factory.featured_note : ""}</div>
				{/if}
				<h1>{factory.title}</h1>
				<div class="byline">
					{#if factory.author}{t("von")} <a href={`/u/${encodeURIComponent(factory.author)}`}>{factory.author}</a>
						{#if !factory.is_owner && session.user}<FollowButton username={factory.author} small bind:followed={() => factory?.author_followed ?? false, (v) => factory && (factory = { ...factory, author_followed: v })} />{/if}
						· {/if}
					{#if factory.coauthors && factory.coauthors.length > 0}
						{t("mit")} {#each factory.coauthors as name, i (name)}{i > 0 ? ", " : ""}<a href={`/u/${encodeURIComponent(name)}`}>{name}</a>{/each} ·
					{/if}
					{factory.shared_at ? t("geteilt am {date}", { date: formatDate(factory.shared_at) }) : t("erstellt am {date}", { date: formatDate(factory.created_at) })}
					{#if factory.updated_at > (factory.shared_at ?? factory.created_at) + 60}
						· {t("aktualisiert {date}", { date: formatDate(factory.updated_at) })}{factory.updated_by && factory.coauthors?.length ? " " + t("von {author}", { author: factory.updated_by }) : ""}
					{/if}
				</div>
				{#if factory.based_on}
					<p class="based-on">
						↳ {t("Basiert auf")} <a href={`/f/${factory.based_on.id}`}>„{factory.based_on.title}“</a> {t("von {author}", { author: factory.based_on.author })}
					</p>
				{/if}

				<div class="buttons">
					<a class="c-btn primary" href={`/?open=${factory.id}`} data-sveltekit-reload>{t("Im Editor öffnen")}</a>
					<a class="c-btn" href={`/ansehen/${factory.id}`} title={t("Ansehen – nur lesen, ohne Editor-Tab")}>👁 {t("Ansehen")}</a>
					<a class="c-btn" href={`/bauliste/${factory.id}`} title={t("Alle Gebäude mit Anzahl zum Abhaken – auch zum Drucken")}>📋 {t("Bauliste")}</a>
					<a class="c-btn" href={`/vergleich?a=${factory.id}`} title={t("Mit einer anderen Factory vergleichen")}>⚖ {t("Vergleichen…")}</a>
					<a class="c-btn" href={`/?import=${factory.id}`} data-sveltekit-reload title={t("Fügt die Seiten dieser Factory zu deinem aktuellen Arbeitsbereich hinzu")}>{t("Seiten importieren")}</a>
					<button class="c-btn" onclick={download}>{t("JSON herunterladen")}</button>
					{#if factory.visibility !== "private" && !factory.removed}
						<button class="c-btn" onclick={copyLink}>{copied ? t("Kopiert ✓") : t("Link kopieren")}</button>
					{/if}
					{#if session.user && (factory.is_owner || (factory.visibility !== "private" && !factory.removed))}
						<CollectionPicker factoryId={factory.id} />
					{/if}
					{#if canBookmark}
						<button class="c-btn" disabled={subscribeBusy} onclick={toggleSubscribe} title={t("Benachrichtigung, wenn der Ersteller eine neue Version speichert")}>
							{factory.subscribed ? t("🔔 Abonniert ✓") : t("🔔 Updates abonnieren")}
						</button>
					{/if}
					{#if canBookmark}
						<button class="c-btn" class:primary={!factory.bookmarked} disabled={bookmarkBusy} onclick={toggleBookmark} title={t("Gemerkte Factories findest du unter „Meine Factories“ → „Gemerkt“")}>
							{factory.bookmarked ? t("🔖 Gemerkt ✓") : t("🔖 Merken")}
						</button>
					{/if}
				</div>

				{#if factory.visibility === "public" && !factory.removed}
					<div class="c-card rating-box">
						<div>
							<div class="c-label">{t("Bewertung")}</div>
							<StarRating value={factory.rating_avg} count={factory.rating_count} size={22} />
						</div>
						{#if canRate}
							<div>
								<div class="c-label">{factory.my_rating ? t("Deine Bewertung (nochmal klicken zum Zurücknehmen)") : t("Jetzt bewerten")}</div>
								<StarRating value={factory.my_rating ?? null} size={26} onRate={rate} disabled={ratingBusy} />
							</div>
						{:else if !session.user}
							<div class="c-hint"><a href={`/anmelden?next=${encodeURIComponent("/f/" + factory.id)}`}>{t("Melde dich an")}</a>{t(", um zu bewerten.")}</div>
						{/if}
					</div>
				{:else if factory.visibility === "link" && !factory.removed}
					<p class="c-notice">🔗 {t("Diese Factory ist nur per Link geteilt – sie erscheint nicht in der Community-Liste.")}</p>
				{/if}

				{#if factory.description}
					<div class="c-card description c-pre">{factory.description}</div>
				{:else}
					<p class="c-muted">{t("Keine Beschreibung.")}</p>
				{/if}

				{#if factory.changes && factory.changes.length > 0}
					<section class="changes">
						<h2>{t("Änderungen")}</h2>
						<ul>
							{#each factory.changes as c, i (i)}
								<li><span class="c-muted">{formatDate(c.created_at, true)}{c.author ? " · " + c.author : ""}</span> {c.note}</li>
							{/each}
						</ul>
					</section>
				{/if}

				{#if similar.length > 0}
					<section class="derivatives">
						<h2>{t("Ähnliche Factories")}</h2>
						<p class="c-hint">{t("Mit gleichen Produkten, Tags oder Rohstoffen.")}</p>
						<div class="c-grid">
							{#each similar as d (d.id)}
								<FactoryCard factory={d} />
							{/each}
						</div>
					</section>
				{/if}

				{#if factory.derivatives && factory.derivatives.length > 0}
					<section class="derivatives">
						<h2>{t("Weiterentwicklungen")} <span class="c-muted">({factory.derivatives.length})</span></h2>
						<p class="c-hint">{t("Öffentliche Factories, die auf dieser aufbauen.")}</p>
						<div class="c-grid">
							{#each factory.derivatives as d (d.id)}
								<FactoryCard factory={d} />
							{/each}
						</div>
					</section>
				{/if}

				{#key factory.id}
					<FactoryScreens factoryId={factory.id} canEdit={!!factory.can_edit} />
				{/key}

				{#if factory.visibility === "public" && !factory.removed}
					{#key factory.id}
						<CommentSection factoryId={factory.id} onCount={(n) => factory && factory.comment_count !== n && (factory = { ...factory, comment_count: n })} />
					{/key}
				{/if}
			</section>

			<aside class="side">
				<div class="c-card">
					<h2>{t("Details")}</h2>
					<dl>
						<dt>{t("Karte / Startgebiet")}</dt>
						<dd>{factory.map_label ?? t("keine Angabe")}</dd>
						<dt>{t("Spielversion")}</dt>
						<dd>{factory.game_version || t("keine Angabe")}</dd>
						{#if factory.tags.length > 0}
							<dt>{t("Tags")}</dt>
							<dd class="tag-list">
								{#each factory.tags as tag (tag)}
									<a class="c-chip" href={`/factories?tag=${encodeURIComponent(tag)}`}>#{session.tags[tag] ?? tag}</a>
								{/each}
							</dd>
						{/if}
						<dt>{t("Status")}</dt>
						<dd>{factory.removed ? t("entfernt") : factory.visibility === "public" ? "🌍 " + t("öffentlich") : factory.visibility === "link" ? "🔗 " + t("per Link geteilt") : "🔒 " + t("privat")}</dd>
						<dt>{t("Umfang")}</dt>
						<dd>{tn(factory.page_count, "{n} Seite", "{n} Seiten")}, {tn(factory.building_count, "1 Gebäude", "{n} Gebäude")}, {tn(factory.node_count, "1 Knoten", "{n} Knoten")}</dd>
						{#if factory.visibility !== "private"}
							<dt>{t("Aufrufe / Kopien")}</dt>
							<dd>{factory.views} / {factory.copies}</dd>
							<dt>{t("Gemerkt")}</dt>
							<dd>{tn(factory.bookmark_count, "1-mal", "{n}-mal")}</dd>
						{/if}
					</dl>
				</div>

				{#if factory.stats}
					<div class="c-card">
						<h2>{t("Strom & Rohstoffe")}</h2>
						<ResourceBalance stats={factory.stats} />
					</div>
				{/if}

				{#if factory.stats && factory.stats.v >= 2}
					<div class="c-card">
						<h2>{t("Alternativrezepte")} ({alts.length})</h2>
						{#if alts.length === 0}
							<p class="c-muted">{t("Nur Standardrezepte.")}</p>
						{:else}
							{#if session.user && !factory.is_owner}
								<p class={missingAlts > 0 ? "c-error" : "c-success"} style="margin-bottom: 8px;">
									{missingAlts > 0 ? t("Dir fehlen {n} davon.", { n: missingAlts }) : t("Du hast alle freigeschaltet ✓")}
									<a href="/konto?tab=recipes">{t("Meine Alternativrezepte")}</a>
								</p>
							{/if}
							<ul class="alts">
								{#each alts as a (a.c)}
									<li class:missing={session.user && !factory.is_owner && !a.have}>
										{#if a.recipe?.icon}<img src={a.recipe.icon} alt="" loading="lazy" />{/if}
										<span>{a.recipe?.name ?? a.c}</span>
										{#if session.user && !factory.is_owner}<span class="mark">{a.have ? "✓" : "✗"}</span>{/if}
									</li>
								{/each}
							</ul>
						{/if}
					</div>
				{/if}

				{#if factory.products.length > 0}
					<div class="c-card">
						<h2>{t("Produziert")}</h2>
						<ul class="products">
							{#each factory.products as p (p.c)}
								<li>
									<a href={`/factories?item=${encodeURIComponent(p.c)}`} title={t("Weitere Factories, die {item} herstellen", { item: refName(p) })}>
										{#if p.i}<img src={p.i} alt="" loading="lazy" />{/if}
										<span>{refName(p)}</span>
									</a>
								</li>
							{/each}
						</ul>
					</div>
				{/if}

				<div class="c-card">
					<h2>{t("Mods")} ({factory.mods.length})</h2>
					{#if factory.mods.length === 0}
						<p class="c-muted">{t("Keine – Vanilla.")}</p>
					{:else}
						<ul class="mods">
							{#each factory.mods as mod (mod.id)}
								<li>
									<a href={modUrl(mod)} target="_blank" rel="noopener noreferrer">
										{#if mod.logo}<img src={mod.logo} alt="" loading="lazy" />{:else}<span class="no-logo"></span>{/if}
										<span>{mod.name}</span>
									</a>
								</li>
							{/each}
						</ul>
					{/if}
				</div>

				{#if !factory.is_owner && factory.can_edit}
					<div class="c-card owner">
						<h2>{t("Du bist Co-Autor")}</h2>
						<p class="c-hint">{t("Du kannst diese Factory im Editor öffnen und speichern.")}</p>
						<div class="c-row">
							<button class="c-btn" onclick={() => (showRevisions = true)}>{t("Versionen")}</button>
							<button class="c-btn" onclick={leaveCoauthor}>{t("Als Co-Autor austreten")}</button>
						</div>
					</div>
				{/if}
				{#if factory.is_owner}
					<div class="c-card owner">
						<h2>{t("Deine Factory")}</h2>
						<div class="c-row">
							<button class="c-btn" onclick={startEdit}>{t("Details bearbeiten")}</button>
							<button class="c-btn" onclick={() => (showRevisions = !showRevisions)}>{t("Versionen")}</button>
							<button class="c-btn danger" onclick={remove}>{t("Löschen")}</button>
						</div>
						<CoauthorManager factoryId={factory.id} onChange={(list) => factory && (factory = { ...factory, coauthors: list })} />

					</div>
				{:else if session.user && factory.visibility !== "private" && !factory.removed}
					<div class="report">
						{#if reporting}
							<div class="c-card">
								<ReportCategorySelect bind:value={reportCategory} />
								<label class="c-field">
									<span>{t("Warum meldest du diese Factory?")}</span>
									<textarea maxlength="1000" bind:value={reportReason} placeholder={t("z. B. beleidigender Inhalt, Spam, kopiert ohne Erlaubnis…")}></textarea>
								</label>
								<div class="c-actions">
									<button class="c-btn" onclick={() => (reporting = false)}>{t("Abbrechen")}</button>
									<button class="c-btn danger" disabled={busy || !reportReason.trim()} onclick={sendReport}>{t("Melden")}</button>
								</div>
							</div>
						{:else}
							<button class="c-btn link small" onclick={() => (reporting = true)}>{t("Factory melden")}</button>
						{/if}
					</div>
				{/if}

				{#if factory.can_edit}
					{#key factory.id}<FactoryViewStats factoryId={factory.id} />{/key}
				{/if}

				{#if session.can("factories.remove") || session.can("ratings.manage") || session.can("factories.feature")}
					<div class="c-card">
						<h2>{t("Moderation")}</h2>
						<div class="c-row">
							{#if session.can("factories.remove")}
								{#if factory.removed}
									<button class="c-btn" onclick={adminRestore}>{t("Wiederherstellen")}</button>
								{:else}
									<button class="c-btn danger" onclick={adminRemove}>{t("Entfernen")}</button>
								{/if}
							{/if}
							{#if session.can("ratings.manage") && factory.rating_count > 0 && !ratings}
								<button class="c-btn" onclick={loadRatings}>{t("Bewertungen")} ({factory.rating_count})</button>
							{/if}
							{#if session.can("factories.feature") && factory.visibility === "public" && !factory.removed}
								{#if factory.featured}
									<button class="c-btn" onclick={unfeature}>{t("Empfehlung entfernen")}</button>
								{:else}
									<button class="c-btn" onclick={feature}>🏆 {t("Empfehlen")}</button>
								{/if}
								<button class="c-btn" onclick={toggleTemplate}>{factory.template ? t("Keine Vorlage mehr") : "📋 " + t("Als Vorlage")}</button>
							{/if}
							<a class="c-btn" href="/admin">{t("Admin-Übersicht")}</a>
						</div>
						{#if ratings}
							<ul class="ratings">
								{#each ratings as r (r.user_id)}
									<li>
										<span>{r.username}</span>
										<StarRating value={r.stars} size={13} />
										<button class="c-btn small danger" onclick={() => deleteRating(r.user_id, r.username)}>{t("Löschen")}</button>
									</li>
								{:else}
									<li class="c-muted">{t("Keine Bewertungen.")}</li>
								{/each}
							</ul>
						{/if}
					</div>
				{/if}
			</aside>
		</div>
	{/if}
{/if}

{#if showRevisions && factory}
	<!-- svelte-ignore a11y_no_static_element_interactions -->
	<div class="c-modal-backdrop" onmousedown={(e) => e.target === e.currentTarget && (showRevisions = false)}>
		<div class="c-modal" role="dialog" aria-modal="true">
			<h2>{t("Versionen von „{title}“", { title: factory.title })}</h2>
			<RevisionList factoryId={factory.id} title={factory.title} onRestored={(f) => factory && (factory = { ...factory, ...f })} />
			<div class="c-actions" style="margin-top: 14px;"><button class="c-btn" onclick={() => (showRevisions = false)}>{t("Schließen")}</button></div>
		</div>
	</div>
{/if}

<style lang="scss">
	.back {
		display: inline-block;
		margin-bottom: 14px;
		text-decoration: none;
	}
	.layout {
		display: grid;
		grid-template-columns: minmax(0, 1fr) 340px;
		gap: 24px;
		@media (max-width: 860px) {
			grid-template-columns: 1fr;
		}
	}
	h1 {
		margin-bottom: 4px !important;
		overflow-wrap: anywhere;
	}
	.byline {
		color: var(--background-600);
		margin-bottom: 16px;
	}
	.buttons {
		display: flex;
		gap: 8px;
		flex-wrap: wrap;
		margin-bottom: 20px;
	}
	.description {
		line-height: 1.6;
	}
	.hero {
		display: block;
		width: 100%;
		height: auto;
		aspect-ratio: 1200 / 630;
		border-radius: var(--rounded-border-radius-big);
		border: 1px solid var(--background-200);
		margin-bottom: 16px;
		background-color: #0f0f0f;
	}
	.products {
		list-style: none;
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 6px 10px;
		a {
			display: flex;
			align-items: center;
			gap: 8px;
			color: var(--text) !important;
			text-decoration: none;
			font-size: 0.92em;
			&:hover span { text-decoration: underline; }
		}
		img {
			width: 28px;
			height: 28px;
			object-fit: contain;
			flex-shrink: 0;
		}
	}
	.rating-box {
		display: flex;
		gap: 16px 40px;
		flex-wrap: wrap;
		align-items: center;
		margin-bottom: 16px;
		.c-label {
			display: block;
			margin-bottom: 4px;
		}
	}
	.ratings {
		list-style: none;
		margin-top: 12px;
		display: flex;
		flex-direction: column;
		gap: 6px;
		li {
			display: flex;
			align-items: center;
			gap: 10px;
			span:first-child {
				flex: 1;
			}
		}
	}
	.side {
		display: flex;
		flex-direction: column;
		gap: 14px;
	}
	dl {
		display: grid;
		gap: 2px;
	}
	dt {
		font-size: 0.85em;
		color: var(--background-600);
		margin-top: 6px;
	}
	.mods {
		list-style: none;
		display: flex;
		flex-direction: column;
		gap: 6px;
		a {
			display: flex;
			align-items: center;
			gap: 10px;
			color: var(--text);
			text-decoration: none;
			&:hover span { text-decoration: underline; }
		}
		img, .no-logo {
			width: 32px;
			height: 32px;
			border-radius: 4px;
			object-fit: cover;
			background-color: var(--background-200);
			flex-shrink: 0;
		}
	}
	.edit {
		max-width: 720px;
	}
	.report {
		text-align: right;
	}
	.changes {
		margin-top: 24px;
		ul {
			padding-left: 18px;
			display: flex;
			flex-direction: column;
			gap: 4px;
		}
	}
	.alts {
		list-style: none;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 4px;
		li {
			display: flex;
			align-items: center;
			gap: 8px;
			font-size: 0.92em;
			span:nth-child(2) {
				flex: 1;
			}
			&.missing {
				color: var(--danger-color);
			}
		}
		img {
			width: 24px;
			height: 24px;
			object-fit: contain;
		}
	}
	.featured-banner {
		display: inline-block;
		margin-bottom: 8px;
		padding: 4px 10px;
		border-radius: 999px;
		background-color: color-mix(in srgb, var(--primary) 22%, transparent);
		font-weight: 600;
	}
	.based-on {
		margin: -8px 0 14px;
		color: var(--background-600);
	}
	.derivatives {
		margin-top: 24px;
		h2 {
			margin-bottom: 4px;
		}
		.c-grid {
			margin-top: 10px;
		}
	}
	.tag-list {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		a {
			text-decoration: none;
			color: var(--text);
		}
	}
</style>
