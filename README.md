# satisfactory.example.com

Self-hosted [Satisfactory Architect](https://github.com/ArthurHeitmann/satisfactory-architect) plus community features:
accounts, factories saved in the profile, sharing (private / by link / public) with map and mods (from ficsit.app), ratings,
preview images and link previews, roles for admins/moderators, German/English, multi-user collaboration.

The collaboration server lives in its own repo: **satisfactory-architect-collab** (Node.js port of the upstream server).

## License / Lizenz

Code written for this project: MIT (`LICENSE`). The original Satisfactory Architect code by Arthur Heitmann in `upstream/`
is **not** covered by it – he allowed its use and publication, but his repository has no license. Game data and icons
belong to Coffee Stain Studios. Details: `NOTICE.md`.

## Layout

| Path | What |
|---|---|
| `upstream/` | The upstream repo as a **git subtree** (history included, base `c008042`). Our changes: `ui/src/lib/community/*`, `ui/src/routes/(community)/*`, `ui/scripts/check-i18n.mjs`, `ui/static/community.css`, `ui/static/fonts/*` and small hooks in `PropertiesToolbar.svelte`, `PagesBar.svelte`, `AppStateInitializedView.svelte`, `ServerConnection.svelte.ts`, `ConnectionOverlay.svelte`, `ReconnectOverlay.svelte`, `app.html` |
| `backend/app/` | PHP 8.3 + SQLite API (`bootstrap.php` = config/db/auth/schema, `api.php` = routes + handlers) |
| `backend/public/` | `.htaccess` (API routing, SPA fallback, headers) and `api/index.php` |
| `backend/config.example.php` | Template for the server's `config.php` |
| `build-release.sh` | Builds the UI and packs `release.zip` (`public/` + `app/`) |
| `tools/deploy-runner.php` | One-shot deploy script (the subscription has no shell) |

## Server (Plesk, domain id 53, subscription example.com)

```
/var/www/vhosts/example.com/satisfactory.example.com/
  public/      web root (Svelte build + api/)
  app/         PHP code
  data/        community.sqlite (WAL)  <- the only state, include in backups
  config.php   admins, mail sender      <- never overwritten by deploys
  deploy/      release.zip, app-prev/ (previous app for rollback)
```

DNS: A record `satisfactory` -> 203.0.113.10 at Cloudflare (not proxied). TLS: Let's Encrypt via Plesk.
Admins: accounts whose e-mail is in `config.php` `admin_emails` and confirmed are superadmins (all permissions, cannot be changed in the UI).
Everyone else gets staff rights through roles (Admin → "Rollen & Rechte"); permissions are listed in `PERMISSIONS` in `backend/app/bootstrap.php`
and only apply with a confirmed e-mail. Seeded roles: Administrator, Moderator.
Factory visibility: `private`, `link` (anyone with the URL, not listed), `public` (listed, can be rated 1–5 stars by other confirmed users).
Mail: Plesk refuses sendmail for PHP scripts on this server ("Linux Sendmail für PHP-Skripte" is off), so the site sends
through the mailbox noreply@example.com via SMTP (localhost:587, STARTTLS). The password lives only in the server's `config.php` (`smtp_password`).

## Languages (DE/EN)

All community parts are German and English; the language follows the browser and can be switched (DE/EN in the header and the
pages bar, "Sprache/Language" in the editor menu). With English, the editor is fully English (upstream text); with German, only our
additions are German.

- Frontend: `t("German text", {params})` from `ui/src/lib/community/i18n.svelte.ts`; English texts in `ui/src/lib/community/en.json`.
  `npm run check-i18n` (in `upstream/ui`) lists texts without English. Run it before every build.
- Backend: `backend/app/i18n.php` – `t()` translates the German messages via `I18N_EN`, maps and permission labels are bilingual.
  The site sends `X-Lang`; without it `Accept-Language` decides. E-mails go out in the language of the request.
- **Game names** (items, buildings, recipes): German names come from the game itself – `npx tsx scripts/GameNamesDe.ts
  --json="…\Satisfactory\CommunityResources\Docs\de.json" --ts-save="src/lib/community/gameNamesDe.ts"` (run again after a game update).
  `lib/community/gameNames.ts` (`partName`, `buildingName`, `recipeName`, `refName`, `categoryName`) translates only what is shown; the
  editor database and the stats stored on the server stay English, so visitors of both languages read the same data. The recipe search
  also finds the English name; long German words get soft hyphens in the recipe tiles (`softHyphens`).
- **Game data check** (2026-12-08, game data of 03.12.2026): names, references and icons of all 168 items, 21 buildings and 291 recipes
  match the game. Fixed: the smelter was called "Foundry" (the game's build recipe `Recipe_SmelterMk1_C` carries that name;
  `DocsJsonProcessor.ts` now prefers the buildable's own name) and the missing "Raw Materials" category.

## Multi-user collaboration

Server: separate repo **satisfactory-architect-collab**, running on `collab.example.com` (details and deploy there).
Site side:

- `GET /api/collab/token` (logged-in users) signs `{u, n, l, exp}` (12 h) with HMAC-SHA256. The secret is in the server's
  `config.collab.php` (0600, next to config.php, never in the release). It has the same value as `COLLAB_SECRET` of the collaboration server.
- `/api/me` returns `collab_url` when collaboration is set up. Only then does the editor menu show "Gemeinsam bearbeiten (Multi-User)".
- The browser sends the token as WebSocket subprotocol `auth.<token>` (`ui/src/lib/community/collab.svelte.ts`).
- Invite links: `/?room=<id>`.
- Limits: admin panel → **Einstellungen** (permission `settings.manage`, schema v5 table `settings`): people per session (default 4),
  sessions in total (20) and per user (3). The collaboration server reads them from the public `GET /api/collab/limits` every minute.
  `/api/me` returns `collab_max_clients` for the hint in the connection dialog.
- The connection dialog has no server settings: the editor uses the server from `collab_url` in the site's config (`/api/me`).

- The connection dialog shows the participants (`n/max`); the room's creator can remove someone (they cannot rejoin). Joining opens the
  room in a new editor tab unless the current tab is empty and unlinked, so a factory in the current tab is never overwritten or autosaved
  with the room's state. The creator's room is linked to the factory of their tab (saving writes the shared state there); others can save
  their own copy ("Basiert auf" the room's factory). This talks to the collab server's HTTP API (`collab.svelte.ts` → `roomApi`).
- Admin panel → **Sitzungen** (permission `sessions.manage`): active rooms with creator, linked factory and participants (no room ids),
  "Beenden" closes a room for good. PHP calls the collab server's `/internal/rooms` (`social.php` → `collab_internal()`, header
  `X-Internal-Auth` = HMAC("internal-api", collab_secret); optional `collab_internal_url` in config, default `http://127.0.0.1:38471`).

- **Sync safety** (`lib/sync/ServerConnection.svelte.ts`): incoming and outgoing WebSocket messages keep their order (promise chains;
  compression is async). Heartbeats from our server carry the room's page ids (`sa_pages`); when they differ from the editor's pages for
  3 heartbeats while nothing of ours is in flight, `ConnectionStatus.svelte` shows "Neu synchronisieren" (`resync()` = rejoin with download).

## Community extras (schema v6, `backend/app/social.php`)

- **Version history**: every data save keeps the overwritten state in `factory_revisions` (at most one per 10 min, always on restore,
  the last `revisions_keep` = 20 by default). Owners list, download and restore them ("Versionen" on the factory page and in
  "Meine Factories"); a restore saves the old data through the normal update with `restore: true`, so preview/products are recomputed.
- **Game version + tags**: `game_version` (admin setting `game_versions`, comma list, newest first) and up to 5 tags from `TAGS`
  (`i18n.php`, DE/EN); filters `?tag=` / `?version=` in `/api/shared` and the community list.
- **Based on**: opening someone else's public factory in a new tab remembers it (`EditorTab.basedOn`); saving that tab as a new factory
  sends `based_on`. Shown while the original is public; the original lists public derivatives ("Weiterentwicklungen").
- **Comments** under public factories (verified e-mail, 2000 chars, 20/h); author edits/deletes, the factory owner and `comments.manage`
  delete (soft, logged for staff), anyone logged in can report (`reports.comment_id`).
- **Bookmarks** ("Merken", private, `bookmark_count` public) and **follows** with a feed (`/feed`, badge from `/api/me` `feed_unread`,
  `users.feed_seen_at`). No e-mail notifications.
- **Data export**: `GET /api/account/export` → ZIP (account.json + one editor file per factory; JSON when ZipArchive is missing).

## More extras (schema v7, `backend/app/extras.php`)

- **Notifications** (`notifications`, 🔔 in the menus, `/benachrichtigungen`): comment, rating (one per person, replaced),
  follow, derivative (once per factory), invite (24 h), featured. Max 200 per user.
- **Weekly e-mail digest** (opt-in, `users.digest_weekly`, verified e-mail only). No cron: `/api/me` starts a run at most once an hour
  (`settings.digest_last_run`), after the response (`fastcgi_finish_request`), for up to 10 users. Mail language = `users.lang`
  (updated by `/api/me`).
- **Power and resources**: computed in the browser (`factoryInsights.computeStats`: buildings = multiplier, miners base rate × purity,
  variable-power recipes count their max) and stored as `stats_json` + `factory_resources`; filter `?resource=`, sorts `power_low/high`.
  Older saves get it when the owner opens the factory page (like thumbnails).
- **Compare versions** (`RevisionCompare.svelte`, client-side `summarize()`), **collections** (`/sammlung/<id>`, private/link/public,
  max 50 × 100 items; viewers only see factories they may open), **highlights** (`/api/shared/highlights`: featured by
  `factories.feature`, trending = 7-day ratings/comments/bookmarks), **profile stats + badges** (`profile_stats()`),
  **read-only viewer** (`/ansehen/<id>`, `drawPage()` shared with the thumbnail).
- **Session chat** (`ChatPanel.svelte`; messages `sa_chat` through the collab server, memory only) and **direct invitations**
  (`POST /api/collab/invite`: only follows in either direction, membership checked via the collab server's `/internal/rooms/members`).
- **PWA**: `static/manifest.webmanifest`, icons `static/icon-*.png`, `src/service-worker.ts` (shell precached, `/img/` cached on use,
  navigations network-first, `/api/` never cached); "App installieren" in the editor bar when the browser offers it.

## Extras, schema v8 (`backend/app/more.php`)

- **Alternate recipes**: users mark unlocked ones (`users.alt_recipes_json`, "Meine Factories → Alternativrezepte"); factories store
  the alternates they use (`stats.alts`, stats v2, `factory_alt_recipes`). `/api/shared?buildable=1` = no alternate the user lacks
  (only factories with v2 stats). Older saves get v2 when the owner opens the factory page.
- **Similar factories** (`/api/factories/<id>/similar`): shared products ×3, tags ×2, resources ×1, same map ×1, score ≥ 3.
- **Image export** in the viewer (`/ansehen/<id>` → PNG up to ~4000 px, drawn with `drawPage()`).
- **Comment replies** (`comments.parent_id`, one level) and **@mentions** (notification types `reply`, `mention`; each person once).
- **Notification settings** per type (`users.notify_prefs_json`: `bell` off = not stored, `mail` off = not in the digest).
- **Challenges** (`challenges`, `challenge_entries`, `challenge_votes`; permission `challenges.manage`): phases upcoming → submission
  → voting → ended → closed. One entry per user (own public factory), one vote per user (not own), totals shown after the vote.
  "Entscheiden" picks the most votes (tie: earliest entry), features it and notifies all entrants (`challenge`).
- **Two-factor login** (TOTP, RFC 6238): secret AES-256-GCM-encrypted with `data/app.key` (created on first use, 0600), 10 hashed
  recovery codes, replay protection (`totp_last_step`). Login returns `{two_factor, ticket}` (5 min) → `POST /api/auth/2fa`.
  A password reset does not log in when 2FA is on. The setup shows a QR code (npm `qrcode-generator` 2.0.4, MIT, drawn as SVG in `TwoFactorSettings.svelte`), the key and an `otpauth://` link.
- **Admin statistics** (`/api/admin/stats`, tab "Statistik"): 12 weekly series; sessions from the collab server's `/internal/stats`.

## Extras, schema v9 (`backend/app/team.php`)

- **Trash**: deleting moves a factory to the trash (`deleted_at`; it becomes private, `deleted_visibility` keeps the old value).
  `find_factory()`/`can_view()` ignore trashed factories; restore or purge in "Meine Factories → Papierkorb"; older than 30 days
  are purged by the hourly job (`maybe_send_digests`). Admin "delete" stays a hard delete.
- **Co-authors** (`factory_coauthors`, max 10, only follows in either direction): can open/save content and see versions; only the
  owner shares, deletes and manages co-authors. `updated_by` shows who saved last.
- **Subscriptions** (`factory_subscriptions`) + **change notes** (`factory_changes`, `note` in the update request): subscribers,
  co-authors and the owner get an `update` notification (one unread per factory).
- **Building list** `/bauliste/<id>` (`buildingList()` in factoryInsights, print CSS in community.css). Note: the game data names the
  smelter "Foundry"; `BUILDING_NAME_FIXES` corrects it there.
- **Tour** (`EditorTour.svelte`, `tour.svelte.ts`; once per browser, "?" or `/?tour=1`), **leaderboard** (`/api/leaderboard?month=`).
- **Steam login** (OpenID 2.0, no API key): `/api/auth/steam?mode=login|link` → Steam → `/api/auth/steam/callback` (state cookie,
  `check_authentication` with Steam). Unknown SteamID → `/anmelden?steam_ticket=` → `POST /api/auth/steam/register`
  (user name, e-mail and password, see below). 2FA accounts continue with `/anmelden?twofa=`.
- **Steam registration** (schema v13): the callback reads the public profile name (`steamcommunity.com/profiles/<id>/?xml=1`, no key) into
  `steam_pending.persona`; `POST /api/auth/steam/pending {ticket}` returns it plus a free user name (`username_from_persona`: umlauts →
  ae/oe/ue, ASCII, `_` for spaces, `_2`… when taken). Steam never shares the e-mail address, so it is entered by hand; the password is set
  in the same form (`password` in `/api/auth/steam/register`). Expired pending rows are pruned in the background job.
- **Spam protection**: Cloudflare Turnstile on registration (+ Steam registration) and "Passwort vergessen" when
  `config.turnstile.php` exists (`turnstile_sitekey`, `turnstile_secret`, `turnstile_hostnames`; 0600, next to config.php, never in the
  release). Fails closed; action (`signup`/`forgot`) and hostname are checked. Word filter `comment_blocklist` and
  `new_account_comments` (first 24 h) in the admin settings. **Report categories** (`reports.category`) with a filter in the admin tab.

## Admin: edit user accounts (schema v10/v11, `backend/app/useradmin.php`)

- v10: challenges carry `title_en` / `description_en`; both languages are required in the admin form.
- v11: permission `users.edit` (given to the Administrator role). The users tab shows "Bearbeiten" for accounts the admin may
  moderate (not yourself, not superadmins, staff only with `roles.manage` – `guard_staff_target`).
- The dialog changes name, e-mail, the confirmation state and the profile text. A new address must be confirmed again unless the
  box stays ticked. Actions: send a password link (user's language, 1 hour), log out everywhere, reset two-factor, unlink Steam,
  delete the account (type the user name; recounts ratings, comments and bookmarks on other people's factories).
- Every change is written to the admin log (`user.edit`, `user.reset_mail`, `user.logout`, `user.disable_2fa`, `user.unlink_steam`, `user.delete`).

## Operations, schema v12 (`backend/app/ops.php`)

- **Signed-in devices**: `sessions.user_agent` + `sessions.ip` (shortened: last IPv4 octet / IPv6 after 4 groups removed), stored at login.
  "Meine Factories → Einstellungen → Angemeldete Geräte" (`DeviceSessions.svelte`): `/api/account/sessions`, end one (id = first 16 hex
  of the token hash) or all others. Mentioned on the privacy page.
- **Security e-mails** (`security_mail()`, sent after the response, only to confirmed addresses, in the user's language): password changed
  (also via reset link), e-mail changed (to the old address, new one masked), two-factor on/off, Steam linked/unlinked, and admin changes
  (name, e-mail, profile text, two-factor reset, Steam unlinked, logged out everywhere – not the internal note).
- **Timed bans**: `users.banned_until`; ban dialog with 1–365 days or "until lifted". `lift_expired_bans()` runs at the start of every API
  request (indexed query) and logs `user.unban` "Sperre abgelaufen" with no admin. The login message names the end date.
- **Warnings** (`user_warnings`, permission `users.ban`): notification type `warning` (no actor, not switchable) + e-mail; count in the users
  list, list with delete in the edit dialog.
- **Internal note** `users.admin_note` (edit dialog, `users.edit`; shown as 📝 chip to `users.edit`/`users.ban`).
- **Bulk actions** in the admin factories/reports tabs: checkboxes + bar; runs the single endpoints one by one (each logged).
- **Announcement banner** (`announcements`, Einstellungen tab, `settings.manage`): DE/EN text, optional link (`/…` or `https://`), info/warning,
  start/end. `/api/me` → `announcement` (newest running one). `AnnouncementBanner.svelte` under the community header and floating in the
  editor; closed per browser in localStorage `announcement-dismissed`.
- **System tab** (`/api/admin/system`, `settings.manage`): version/schema/PHP/SQLite, DB size, free disk, deploy backups, collab server
  reachability, mail status (`settings` keys `mail_last_ok/_fail/_error`, recipient never stored), digest run, last 40 entries of
  `data/errors.log` (written by `app_error()`, rotated at 256 KB), test mail, clear log.
- **Views per week** (`factory_daily`, day = unix day; pruned after 400 days in the background job): counted with the existing view/copy
  counters; `/api/factories/<id>/stats` for owner and co-authors, card "Aufrufe" on the factory page (`FactoryViewStats.svelte`).

## Planner, templates, pictures, comparison, push (schema v14, `backend/app/content.php`)

- **Editor in German**: the remaining upstream texts (menu, context menus, tool modes, properties toolbar, page buttons, recipe selector
  tabs) use `t()`; the files are listed in `scripts/check-i18n.mjs`.
- **Production chain planner** (`lib/community/planner.ts`, `PlannerDialog.svelte`, editor menu): target item + rate → recipe per item
  (standard recipe, or unlocked alternates when preferred; changeable per step, or "supply as input"), machines, raw inputs (ores, water,
  oil … = extraction outputs), by-products (not reused, become outputs), loops are cut (input). `createPlanPage()` builds the page with
  `makeNewNode` + edges between the joints before adding it, so a shared session receives it complete.
- **Power per page** (`PagePower.svelte`, bottom left of the page view): consumption, production, balance per building; on a deficit the
  number of generators of each kind. (Upstream's toolbar value covers only the selection.)
- **Power outputs** (node type `power-output` {name, sources}, `PowerOutputNodeView.svelte`): fed by the power-production nodes listed in
  `sources` – right-click a generator: "Neuer Strom-Ausgang …", "Strom an „…“ liefern", "Vom Strom-Ausgang trennen" (also for all selected
  generators); canvas menu / power panel: output for all free generators. A generator feeds one output; dashed lines show the links;
  `afterPaste` remaps `sources` when pages are copied or imported. Icon: the game's `IconDesc_PowerStencil` tinted yellow (`POWER_ICON`,
  CSS filter `.power-icon`); on factory nodes the outputs appear as round connectors right of the item outputs. Pages that use this page as a factory
  (`factory-reference`) show "⚡ +MW · name" above the node, count it in their power overview (× copies) and list it in the node selector's
  "Factories" tab. Calculation in `lib/community/power.ts` (`pagePower`, guards against pages using each other).
- **Templates**: `factories.is_template`, toggled on the factory page ("Als Vorlage", permission `factories.feature`); `GET /api/templates`;
  editor menu "Vorlage einfügen…" (`TemplateDialog.svelte`) inserts the pages via `insertPagesFromJSON`.
- **Follow mode**: our collab server adds `sa_names` (upstream user id → site user name) to heartbeats; cursors show names; the session
  status row has one chip per participant to follow (`FollowMode.svelte`: same page, cursor kept in view; Esc / canvas click ends it).
- **Pictures** (`factory_screens`, files in `data/screens/<random>.img` + `_t` thumbnail, WebP): max. 8 per factory, owner/co-authors
  upload (browser shrinks to 1920 px first – the server allows only 2 MB uploads), caption, delete (also staff with `factories.remove`);
  `GET /api/factories/<id>/screens/<n>[?size=thumb]` checks visibility; orphaned files are pruned in the background job.
- **Compare** `/vergleich?a=<id>&b=<id>` (link "Vergleichen…" on factory pages): products, raw resources, power, size, alternate recipes.
- **Web push** (`push_subscriptions`): VAPID key pair in `data/vapid.pem` (created on first use, 0600). Pushes carry no payload (no
  encryption needed): the service worker fetches `/api/push/latest` (newest unread notification, text in the user's language) and shows it.
  Per kind switchable (`notify_prefs[type].push`); at most one push per user per 20 s; 404/410 subscriptions are removed.

## Previews, products, link previews

- The browser computes both when saving (`ui/src/lib/community/factoryInsights.ts`, the server has no game data):
  - a 1200×630 JPEG of the first page with machines (canvas drawing, not a screenshot);
  - the end products: factory outputs plus recipe outputs that are connected nowhere.
- Stored in `data/thumbs/<id>.jpg`, `factories.thumb_version` / `products_json` and the `factory_products` table (schema v3).
  Served by `GET /api/factories/<id>/thumb`, which checks access like the factory itself.
- Older saves get both once the owner opens the detail page, or on the next save.
- List filter `?item=<ItemClass>`, facet `GET /api/shared/items`.
- `/f/<id>` is rewritten to the API (`h_og_factory`), which serves index.html with Open Graph/Twitter tags for Discord & co.
  Only public and link-shared factories get details.

## Editor tabs and autosave

- Tabs (`ui/src/lib/community/tabs.svelte.ts`, `FactoryTabs.svelte`):
  - The editor keeps one AppState. Switching a tab stores the workspace as JSON text in IndexedDB (`satisfactory-editor` / `tabs`) and loads the other one.
  - The active tab stays in upstream's localStorage `app-state`; the tab list is in localStorage `editor-tabs`.
  - "Im Editor öffnen" opens a new tab; an own factory that is already open is switched to.
  - Tabs are locked during a collaboration session. The maximum is 12 tabs.
- Unsaved changes are detected with a content hash. Camera, selection and current page do not count.
- Autosave:
  - per user, `users.autosave_seconds` (schema v4: 0/30/60/120/300/600), set under Konto → Einstellungen → Editor;
  - only for tabs linked to an own factory; saves once a change has been unsaved for that long;
  - the save rate limit is 300/h.

## Changelog

`/changelog` lists what this site adds to the original (base `c008042`), newest first, in German and English. The entries live in
`upstream/ui/src/lib/community/changelog.ts` (texts in both languages there, not in en.json). For a user-visible change, add an entry with
the next `id`: the "Changelog" buttons (editor bar, community menu) show a dot until the visitor has opened the page.

## Deploy

Once: copy `upstream/ui/.env.example` to `upstream/ui/.env` and set `VITE_IMPRINT_URL` (legal notice / privacy policy of
the operator, linked in the footer and on /datenschutz) and `PUBLIC_SITE_URL` (the site's address, for link previews). `.env` is not committed; the build stops without it.


1. `bash build-release.sh` -> `release.zip`, `release.sha256`
2. Upload `release.zip` to `/var/www/vhosts/example.com/satisfactory.example.com/deploy/release.zip` (Plesk `put_domains_by_id_fs_content`, id 53)
3. Copy `tools/deploy-runner.php`, replace `__TOKEN__` (random) and `__SHA256__`, upload as `public/_deploy-<random>.php`
4. `curl https://satisfactory.example.com/_deploy-<random>.php?token=<token>` -> JSON log; the script deletes itself.
   It first writes a consistent DB backup (`VACUUM INTO`) to `deploy/community-<date>.sqlite` (keeps 5); schema migrations run right after the swap.

## Updating from upstream

```
git subtree pull --prefix upstream https://github.com/ArthurHeitmann/satisfactory-architect.git master
```

Then `cd upstream/ui && npm install && npm run check-i18n && npm run check`, rebuild and test.
The editor files we touched are small hooks; conflicts should be limited to those.
After upstream server changes, also update the submodule in the collab repo.
