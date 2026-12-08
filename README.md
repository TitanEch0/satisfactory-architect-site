# satisfactory.example.com

Self-hosted [Satisfactory Architect](https://github.com/ArthurHeitmann/satisfactory-architect) (upstream commit `c008042`, branch `jfab` in `upstream/`)
plus community features: accounts, factories saved in the profile, sharing with map/mods (mods from ficsit.app), public lists and profiles, admin moderation.

## Layout

| Path | What |
|---|---|
| `upstream/` | Clone of the upstream repo. Our changes are on branch `jfab` (not committed yet): `ui/src/lib/community/*`, `ui/src/routes/(community)/*`, small hooks in `PropertiesToolbar.svelte`, `PagesBar.svelte`, `AppStateInitializedView.svelte`, `app.html`, `static/community.css`, `static/fonts/*` |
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
Multi-user collaboration (upstream Deno server) is not hosted; the menu entry is hidden (`ui/src/lib/community/features.ts`).

## Languages (DE/EN)

All community parts are German and English; the language follows the browser and can be switched (DE/EN in the header and the
pages bar, "Sprache/Language" in the editor menu). With English, the editor is fully English (upstream text); with German, only our
additions are German.

- Frontend: `t("German text", {params})` from `ui/src/lib/community/i18n.svelte.ts`; English texts in `ui/src/lib/community/en.json`.
  `npm run check-i18n` (in `upstream/ui`) lists texts without English. Run it before every build.
- Backend: `backend/app/i18n.php` – `t()` translates the German messages via `I18N_EN`, maps and permission labels are bilingual.
  The site sends `X-Lang`; without it `Accept-Language` decides. E-mails go out in the language of the request.

## Multi-user collaboration (collab/)

The upstream Deno collaboration server, run on Node 24 (`collab/src/main.ts` swaps the Deno parts: http+ws, node:sqlite,
node:zlib zstd, env config). Bundle: `cd collab && npm install && node build.mjs` -> `collab/dist/` (app.mjs, keepalive.sh, htaccess).

- Host: `collab.example.com` (Plesk domain 54, DNS A record at Cloudflare). Plesk's Node.js Toolkit (Passenger) cannot be used:
  Passenger under Apache breaks WebSockets. Instead the app runs as a plain process on 127.0.0.1:38471 and Apache forwards
  HTTP + WebSockets via `public/.htaccess` (mod_proxy_wstunnel).
- Server files: `app/app.mjs`, `config.env` (0600: COLLAB_SECRET, ALLOWED_ORIGINS, DATABASE_PATH, PORT), `data/rooms.sqlite`,
  `logs/app.log`, `run/app.pid`, `keepalive.sh` (starts the process when it is not running).
- Access: only logged-in users. The site's `GET /api/collab/token` signs `{u, n, exp}` (12 h) with HMAC-SHA256; the browser sends
  it as WebSocket subprotocol `auth.<token>`, the server checks it plus the Origin. The site's secret is in
  `config.collab.php` (0600, next to config.php) – the same value as COLLAB_SECRET.
- The upstream welcome message lists every room id; main.ts turns that off (room id = invite secret).
- Deploy: upload `dist/app.mjs` to `app/app.mjs`; the running server notices the new file within 20 s and exits, keepalive.sh starts
  the new version (needs the scheduled task, see below).
- Keepalive: Plesk scheduled task #151 (subscription example.com, type "PHP script", PHP 8.3.37, every minute): `collab.example.com/keepalive.php`,
  which runs keepalive.sh. "Run a command" tasks are chrooted (no Node, no absolute paths), so a PHP task is used. Recovery takes up to ~1 min.
- Client: menu "Gemeinsam bearbeiten (Multi-User)" when `/api/me` returns `collab_url`; invite links `/?room=<id>`.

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

## Deploy

1. `bash build-release.sh` -> `release.zip`, `release.sha256`
2. Upload `release.zip` to `/var/www/vhosts/example.com/satisfactory.example.com/deploy/release.zip` (Plesk `put_domains_by_id_fs_content`, id 53)
3. Copy `tools/deploy-runner.php`, replace `__TOKEN__` (random) and `__SHA256__`, upload as `public/_deploy-<random>.php`
4. `curl https://satisfactory.example.com/_deploy-<random>.php?token=<token>` -> JSON log; the script deletes itself.
   It first writes a consistent DB backup (`VACUUM INTO`) to `deploy/community-<date>.sqlite` (keeps 5); schema migrations run right after the swap.

## Updating from upstream

`cd upstream && git fetch --unshallow origin master && git merge origin/master` on branch `jfab`, then rebuild.
The editor files we touched are small hooks; conflicts should be limited to those.
