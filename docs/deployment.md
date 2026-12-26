# Deployment

> Source of truth for CI/CD, environments, and deploy process.

---

## Installing Plugins and Themes

All free plugins and themes are installed via Composer using [WPackagist](https://wpackagist.org). Never install plugins manually through the WP admin.

```bash
# Add a plugin
composer require wpackagist-plugin/plugin-slug

# Add a theme
composer require wpackagist-theme/theme-slug

# Install everything (after cloning or after editing composer.json)
composer install
```

WPackagist is already configured as a repository in `composer.json`. The `composer/installers` package routes plugins to `wp-content/plugins/` and themes to `wp-content/themes/` automatically.

Currently installed via Composer:

| Package | Type | Notes |
|---|---|---|
| `wpackagist-plugin/safe-svg` | Plugin | Safe SVG uploads |
| `wpackagist-plugin/polylang` | Plugin | Multilingual — see `docs/i18n.md` |
| `wpackagist-plugin/webp-converter-for-media` | Plugin | Serves WebP instead of JPG/PNG — see *Image conversion (WebP)* below |
| `wpackagist-theme/ipsum` | Theme | Fallback theme, see [decision 0031](decisions/0031-ipsum-fallback-theme.md) |

### Bundled core plugins & themes are stripped from the image seed

The official `wordpress` Docker image ships extras we don't use — the **Hello
Dolly** (`hello.php`) and **Akismet** plugins, plus the **twentytwentythree**,
**twentytwentyfour** and **twentytwentyfive** default themes — inside the image
at `/usr/src/wordpress`.
On every container start, the image's entrypoint copies anything missing from
that pristine copy into the bind-mounted `wp-content/` folders. That's why
deleting them from wp-admin or disk never stuck: the next `./start.sh` copied
them right back. None of them are managed by Composer and all are gitignored.

The fix lives in the `Dockerfile`: we `rm` them from the seed source at
`/usr/src/wordpress` when building the image, so the entrypoint has nothing to
copy and they never reappear:

```dockerfile
RUN rm -f /usr/src/wordpress/wp-content/plugins/hello.php \
 && rm -rf /usr/src/wordpress/wp-content/plugins/akismet
RUN rm -rf /usr/src/wordpress/wp-content/themes/twentytwentythree \
 && rm -rf /usr/src/wordpress/wp-content/themes/twentytwentyfour \
 && rm -rf /usr/src/wordpress/wp-content/themes/twentytwentyfive
```

The container command is left as the image default (`apache2-foreground`) so the
entrypoint's core-copy still runs and repopulates `/var/www/html` after a
`docker compose down`. The Composer `remove-default-themes` script deletes the
same three themes at install/update time, covering non-Docker checkouts.

**Because the strip happens at build time, it only applies after the image is
rebuilt.** This is why `start.sh` runs `docker compose up --build` rather than
plain `up`: a cached image would silently keep the old seed, so a Dockerfile
edit (or a refreshed base image) would never take effect until someone rebuilt
by hand. A fully-cached `--build` adds ~1s to startup; only changed layers
actually rebuild.

Two gotchas when changing what gets stripped:

- **Rebuild is required** — `docker compose build` (or `up --build`, which
  `start.sh` now does). Recreate the container afterwards so the new seed runs:
  `docker compose up -d --force-recreate wordpress`.
- **Files already on the host bind-mount are not removed by the rebuild.** The
  entrypoint only *adds* missing files, it never deletes. Anything already sitting
  in `wp-content/themes/` or `wp-content/plugins/` must be deleted from disk once:
  `rm -rf wp-content/themes/twentytwentythree wp-content/themes/twentytwentyfour wp-content/themes/twentytwentyfive`.

---

## Environments

| Environment | URL | How to deploy |
|---|---|---|
| Local | http://localhost:${WORDPRESS_PORT} | `./start.sh` |
| Staging | https://staging.allevandreture.dk | Push to `main` → GitHub Actions auto-deploys |
| Production | https://allevandreture.dk | GitHub Actions → workflow_dispatch → choose `production` |

The old `vandrekalender.dk` and `staging.vandrekalender.dk` answer `301` to the new domains and are not environments any more. The move is described in [history/migration-to-allevandreture.md](history/migration-to-allevandreture.md).

---

## Image conversion (WebP)

`webp-converter-for-media` ("Converter for Media") serves WebP versions of
uploaded JPG/PNG images. Bulk convert and settings live under **Settings →
Converter for Media** in wp-admin.

### How it delivers WebP — the URL stays `.jpg`

The plugin runs in **Pass Thru** mode. It does *not* rewrite `src`/`srcset` in
the HTML. Converted files are written to a parallel tree:

```
wp-content/uploads/2026/05/photo.jpg           ← original
wp-content/uploads-webpc/uploads/2026/05/photo.jpg.webp   ← converted
```

Rewrite rules in `wp-content/uploads/.htaccess` intercept the request: if the
browser sends `Accept: image/webp` and a converted file exists, Apache serves
the WebP with `Content-Type: image/webp` under the original `.jpg` URL.
Otherwise the original is served untouched.

**This means the DevTools *Elements* panel will always show `.jpg`. That is
correct and expected — it is not a sign conversion failed.** To verify, use the
**Network** tab (tick *Disable cache*, hard-reload) and check the response
`Content-Type`, or from the terminal:

```bash
curl -sI -H 'Accept: image/webp' 'http://localhost:8080/wp-content/uploads/2026/05/your-image.jpg'
```

A working response returns `Content-Type: image/webp` and `Vary: Accept`.

Requires `mod_rewrite` and `AllowOverride` on the uploads directory — both are
already satisfied locally and on Nordicway.

### Converted files are per-environment

`uploads-webpc/` is **never** transferred between environments and is not in git:

- Not built into the Docker image — the Dockerfile only layers wp-cli and
  utilities onto `wordpress:php8.4-apache`; the directory is created at runtime.
- Not deployed — `deploy-to-nordicway.yml` only rsyncs `wp-content/themes/` and
  `wp-content/plugins/`.
- Not tracked — excluded by the `/wp-content/*` rule in `.gitignore`.

Each environment converts its own media from its own uploads. New uploads are
converted on the fly; a bulk convert is only needed for images that predate the
plugin. On production the directory persists on disk indefinitely — note it is
excluded from backups that target `uploads/` only, which is harmless since it is
fully regenerable.

### Local persistence

`uploads-webpc/` is bind-mounted in `docker-compose.yml`:

```yaml
- "./wp-content/uploads-webpc:/var/www/html/wp-content/uploads-webpc"
```

Without this mount the directory lives in the container's writable layer and is
lost on `docker compose down`, forcing a full re-convert on every rebuild. The
trade-off is that the files (~124 MB, roughly 50–60% of `uploads/`) now sit in
the project folder rather than Docker's VM disk, so Time Machine and Spotlight
will see them. Harmless at this scale.

> **If you ever remove or re-add this mount:** copy the existing files out of the
> container *first*, or mounting an empty host directory will mask them and you
> will lose the bulk convert.
>
> ```bash
> docker compose cp wordpress:/var/www/html/wp-content/uploads-webpc ./wp-content/uploads-webpc
> ```

---

## Email

The site sends real email from three places: WordPress core (registration, password
reset), the join flow (sign-up and cancellation confirmations to both the
attendee and the organiser — see `docs/authentication.md`), and the nightly
scraper run, which emails `kontakt@allevandreture.dk` when a source breaks or
works again (see `docs/scrapers.md` → Alerts when a source breaks). Everything goes
through `wp_mail()`, so the transport is configured once, per environment, and
nothing in the plugin needs to know about it.

### Local — Mailpit catches everything

Nothing is delivered locally. The `mailpit` service in `docker-compose.yml` runs
an SMTP sink, and the Dockerfile points PHP's `sendmail_path` at Mailpit's
sendmail-compatible binary:

```
sendmail_path = "/usr/local/bin/mailpit sendmail -S mailpit:1025 -t -i"
```

Read the caught mail — subject, headers, full body — at
`http://localhost:${MAILPIT_PORT}` (default **8025**).

Deliberately configured in PHP rather than in WordPress:

- **No SMTP plugin to activate**, and no settings in the database, so a
  `mysql-import.sh` of the production database cannot replace the local mail
  config with the production one and start firing real email at real people from
  a dev machine.
- **It cannot reach production.** `deploy-to-nordicway.yml` only rsyncs
  `wp-content/themes/` and `wp-content/plugins/`; the Dockerfile and
  `docker-compose.yml` are local-only files.
- It catches *every* `wp_mail()`, including core's password resets — not only the
  plugin's own mail.

`MAILPIT_PORT` is in `.env.example`; add it to your `.env` and re-run
`./start.sh` (the WordPress image rebuilds).

> **Known local wrinkle, unrelated to Mailpit:** mail sent with WordPress's
> *default* From address fails locally, because that address is derived from the
> site host and becomes `wordpress@localhost` — no TLD, which PHPMailer rejects
> as invalid. The join emails and the scraper alerts are unaffected: they set their own valid From
> (the admin email; for the join emails via `vandrekalender_join_email_from`). Core's
> password-reset mail does hit it.

### Production — FluentSMTP

FluentSMTP is active on production (set up 5 Sep 2026, see
`docs/history/migration-to-allevandreture.md`). It sends over SMTP as the
`kontakt@allevandreture.dk` mailbox, with "Force From Email" and "Force Sender
Name" on, so every `wp_mail()` (core, join emails, scraper alerts) goes out as
"Alle Vandreture" <kontakt@allevandreture.dk>, whatever From the code sets. Its
settings live in the database (`fluentmail-settings`), not in the repo.

Staging has no working outbound mail: there is no SMTP connection there, and
PHP `mail()` is not delivered.

---

## Scraper cron (production only)

The event scrapers run daily at **02:12 site time (Europe/Copenhagen)**, but only
on production. Two things enable it: a wp-config flag (turns on the WP-Cron
schedule) and a real system cron (actually fires it, since WP-Cron alone is
traffic-triggered). See `docs/scrapers.md` → *Running & scheduling* for the
application side.

**1. Production `wp-config.php`** — add both constants (above the "stop editing"
line):

```php
define( 'VK_ENABLE_SCRAPING', true );  // schedules the daily 02:12 scrape (prod only)
define( 'DISABLE_WP_CRON', true );     // stop traffic-triggered cron; the system cron drives it
```

`wp-config.php` lives in the **WordPress root** — one level **above**
`NORDICWAY_DEST_PATH` (that secret points at `wp-content`). So if the secret is
`/home/vandreka/public_html/wp-content`, the file is
`/home/vandreka/public_html/wp-config.php`. It is server-only (never in git, never
touched by deploys), so edits persist.

Local and staging omit `VK_ENABLE_SCRAPING`, so they never auto-run — locally the
pipeline is triggered by hand with `./scrape.sh`.

**2. System crontab** (Nordicway is cPanel; use `crontab -e` or cPanel → Cron Jobs).
The server clock is on Copenhagen time, so cron times equal site times — **no UTC
conversion needed**:

```cron
*/15 * * * * cd <wordpress-root> && /usr/local/bin/wp cron event run --due-now >> ~/logs/wp-cron.log 2>&1
```

Runs the WP-Cron catcher every 15 min; the 02:12 job fires within ~15 min and is
recorded in **Events → Scraper Log** as a `cron` run. The every-15-min cadence
also keeps any other scheduled jobs (scheduled posts, core update checks) working.
`<wordpress-root>` is the directory holding `wp-config.php` — the **parent** of
`NORDICWAY_DEST_PATH` (which points at `wp-content`), e.g.
`/home/vandreka/public_html`. Ensure the `~/logs/` directory exists.

**Verify:**

```bash
wp cron event list                              # 'vandrekalender_run_scrapers' shows next run 02:12
wp cron event run vandrekalender_run_scrapers   # force one run, then check Events → Scraper Log
```

---

## Google login credentials (all environments)

The `login-with-google` plugin (rtCamp) reads its credentials from **wp-config
constants**, never from the database. When the constants are defined, the plugin
disables its own fields in Settings → Log in with Google, so wp-admin can never
silently override the deployed config.

```php
define( 'WP_GOOGLE_LOGIN_CLIENT_ID', '…apps.googleusercontent.com' );
define( 'WP_GOOGLE_LOGIN_SECRET', '…' );
define( 'WP_GOOGLE_LOGIN_USER_REGISTRATION', true );
```

`WP_GOOGLE_LOGIN_USER_REGISTRATION` is **required for new users**. Without it the
plugin only logs in people who already have a WordPress account and rejects
everyone else. New accounts are created with the site's `default_role`, which is
`event_author`.

| Environment | Where the values come from |
|---|---|
| Local | `.env` → interpolated into `WORDPRESS_CONFIG_EXTRA` in `docker-compose.yml` |
| Staging | GitHub Environment secrets → generated mu-plugin (automatic) |
| Production | GitHub Environment secrets → generated mu-plugin (automatic) |

On the servers the constants are **not** in `wp-config.php`. The deploy workflow
writes `wp-content/mu-plugins/00-vk-google-login.php` from the `staging` /
`production` environment secrets `GOOGLE_LOGIN_CLIENT_ID` and
`GOOGLE_LOGIN_SECRET`. Must-plugins load before regular plugins, so the
constants exist by the time `login-with-google` reads them.

Consequences worth knowing:

- The file is **regenerated on every deploy** — editing it on the server is
  pointless. Change the value in GitHub → Settings → Environments, then re-deploy.
- If either secret is missing for the target environment the deploy **fails
  loudly** rather than shipping a half-configured login.
- Rebuilding or migrating a server restores the config on the next deploy; there
  is nothing hand-placed to remember.
- Unlike the scraper constants below, no SSH session is needed.

**One OAuth client covers all three environments** — the same Client ID and
Secret everywhere. What separates the environments is the redirect URI list on
the client (Google Cloud console → Clients), which must contain at least (the old vandrekalender.dk entries may stay until that domain is dropped):

```
http://localhost:8080/wp-login.php
https://staging.allevandreture.dk/wp-login.php
https://allevandreture.dk/wp-login.php
```

Plus the matching **Authorized JavaScript origins** (scheme + host only, no
path) if Google One Tap is enabled.

A missing or mistyped entry fails at login with Google's `redirect_uri_mismatch`
error rather than anything visible in WordPress — check the client's URI list
first when Google login breaks on one environment only.

> **Never commit the secret.** `.env` is gitignored; `.env.example` documents the
> two keys without values.

---

## Address search token (all environments)

The event editor's address field searches **Adressevælger** (`adressevaelger.dk`),
which needs a token on every call. The plugin reads it **only** from the constant
`VANDREKALENDER_ADRESSEVAELGER_TOKEN` and passes it to the editor script with
`wp_add_inline_script()`. There is no fallback value in the code: if the constant
is missing or empty, the Location panel shows "Address search is not configured".

```php
define( 'VANDREKALENDER_ADRESSEVAELGER_TOKEN', '…' );
```

| Environment | Where the value comes from |
|---|---|
| Local | `.env` (`ADRESSEVAELGER_TOKEN=…`) → interpolated into `WORDPRESS_CONFIG_EXTRA` in `docker-compose.yml` |
| Staging | GitHub Environment secret `ADRESSEVAELGER_TOKEN` → generated `mu-plugins/00-vk-address-search.php` (automatic) |
| Production | GitHub Environment secret `ADRESSEVAELGER_TOKEN` → generated `mu-plugins/00-vk-address-search.php` (automatic) |

Same mechanics as the Google login config above: the mu-plugin is rewritten on
every deploy, and the deploy **fails loudly** if the secret is missing for the
target environment, or if it contains anything other than letters, digits and
`. _ ~ + / = -` (a quote, backslash or newline would break the generated PHP file).

Until Klimadatastyrelsen launches real user management (expected late 2026 or
early 2027) any string of 10 or more characters works, and KDS recommends
`adressevaelger123`. When real tokens arrive, change the secret and `.env` and
re-deploy; no code change. Sign up for their Notifikationsservice (linked from
https://confluence.kds.dk/display/ADV/Brugerstyring) to hear when it happens.

**It is not a secret.** The token reaches the browser of logged-in editors (the
editor script calls Adressevælger directly), so it is hidden from the repo and
from visitors but not from anyone with wp-admin dev tools open. Keeping it out of
the repo is about being able to change it per environment without a code change,
not about hiding it. Do not reuse it for anything else. Whether a future personal
KDS token may stay browser-side is an open decision, see
`docs/history/dawa-migration-plan.md` → Token.

---

## Datafordeler API key (all environments)

The server-side reverse lookup (municipality and nearest address from
coordinates, used for DVL events and pasted coordinates in the editor) and the
geocoder's postcode fallback (the centre of a postcode area, when a scraped
street is not in the register) call Datafordeler's GraphQL API. The plugin
reads the key **only** from the constant `VANDREKALENDER_DATAFORDELER_API_KEY`;
there is no fallback in the code.

```php
define( 'VANDREKALENDER_DATAFORDELER_API_KEY', '…' );
```

**This one is a real secret.** It is only used server-side (the editor reaches
it through our own REST endpoint), so it never reaches a browser. Never paste it
into code, docs, issues or chats.

| Environment | Where the value comes from |
|---|---|
| Local | `.env` (`DATAFORDELER_API_KEY=…`) → interpolated into `WORDPRESS_CONFIG_EXTRA` in `docker-compose.yml` |
| Staging | GitHub Environment secret `DATAFORDELER_API_KEY` → generated `mu-plugins/00-vk-datafordeler.php` (automatic) |
| Production | GitHub Environment secret `DATAFORDELER_API_KEY` → generated `mu-plugins/00-vk-datafordeler.php` (automatic) |

Same mechanics as the address search token: rewritten on every deploy, and the
deploy fails if the secret is missing or has characters outside
`A-Z a-z 0-9 . _ ~ + / = -`.

**Where the key comes from.** Datafordelerens Administration
(https://portal.datafordeler.dk, production environment) → IT system
"allevandreture" → API key "allevandreture". It belongs to Petya's private
(MitID) user; Alle Vandreture has no CVR, so there is no MitID Erhverv account.
One key serves all three of our environments.

- A new key needs about **15 minutes** before it works; until then every call
  returns 401 `DAF-AUTH-0005` ("Unrecognized Authentication key").
- Keys must be **renewed about every 2 years**. When it expires, reverse lookups
  fail and the Scraper Log says so: create a new key on the same IT system,
  update `.env` and both GitHub environment secrets, and re-deploy.

---

## GitHub Actions Workflows

- `ci.yml` — on every push and pull request, the Validate job runs `./validate.sh` (PHPCS, Prettier, unit tests, theme + plugin build). On push to `main` (or a manual run) it also calls the reusable deploy workflow targeting staging, but only after Validate passes (`needs: validate`).
- `deploy-to-nordicway.yml` — reusable workflow: builds assets, rsyncs, SCPs to Nordicway
- `site-test.yml` — on every pull request and every Monday: checks a temporary WordPress in a real browser ([site-test.md](contributing/site-test.md)). Needs no secrets and deploys nothing; the staging deploy does not wait for it.
- `check-slider.yml` — daily (and by hand): opens the production front page in headless Chrome with `check-slider.mjs` and fails when a slider does not start or the marquee stands still, for example after a WordPress update. GitHub emails about a failed run. By hand against any site: `node check-slider.mjs http://localhost:8080/`

### Deploy Steps

1. Checkout code
2. PHP 8.4 setup, then `composer install --no-dev` ([decision 0011](decisions/0011-php-84-everywhere.md))
3. Node setup, version from `.nvmrc` ([decision 0012](decisions/0012-node-24-everywhere.md))
4. `npm ci && npm run build` in `wp-content/themes/vandrekalender-theme`
5. `npm ci && npm run build` in `wp-content/plugins/vandrekalender-events`
6. rsync theme + plugin into staging dir (excludes node_modules, src, resources, webpack configs)
7. Write SSH key + known_hosts
8. SCP to `NORDICWAY_DEST_PATH`
9. Write `mu-plugins/00-vk-google-login.php` from the environment's Google secrets
10. Write `mu-plugins/00-vk-address-search.php` from the environment's `ADRESSEVAELGER_TOKEN` secret
11. Write `mu-plugins/00-vk-datafordeler.php` from the environment's `DATAFORDELER_API_KEY` secret
12. Post-deploy SSH sanity check

---

## Permalinks / rewrite rules

Rewrite rules flush **automatically** when any custom slug changes. The `vandrekalender-events` plugin bootstrap (`vandrekalender_events_maybe_flush_rewrite_rules` in `vandrekalender-events.php`, on `init` priority 99) builds a signature from every non-core post type and taxonomy's rewrite config plus the plugin version, and calls `flush_rewrite_rules()` once whenever that signature changes. After a deploy that touches a slug, the flush happens on the first request, so there is **no need** to manually open Settings → Permalinks and Save.

Because the signature is computed from all registered post types and taxonomies, new CPTs or taxonomies (e.g. the planned organiser taxonomy) are covered automatically with no code change. It only flushes when something changes, so normal requests pay nothing. Bumping `VANDREKALENDER_EVENTS_VERSION` also forces a one-time flush.

---

## Required GitHub Secrets

Set in repo Settings → Environments (`staging`, `production`):

- `NORDICWAY_SSH_KEY`
- `NORDICWAY_SSH_HOST`
- `NORDICWAY_SSH_PORT`
- `NORDICWAY_SSH_USERNAME`
- `GOOGLE_LOGIN_CLIENT_ID`
- `GOOGLE_LOGIN_SECRET`
- `ADRESSEVAELGER_TOKEN`
- `DATAFORDELER_API_KEY`
- `NORDICWAY_DEST_PATH`

---

## Local Dev Commands

```bash
./start.sh                        # start Docker stack
./wp.sh plugin list               # WP-CLI inside container
./mysql-export.sh                 # export DB to timestamped .sql
./mysql-import.sh backup.sql      # import DB from file
```
