# Vandrekalender

Walking events calendar for Denmark — [allevandreture.dk](https://allevandreture.dk)

## After every `git pull`

Including after merging Dependabot PRs:

```bash
./update.sh    # install from the lockfiles, build theme and plugin
```

## Quick Start

```bash
cp .env.example .env          # configure ports and DB credentials
composer install               # install PHP tools + set up git hooks
./start.sh                     # start Docker stack (WP + MariaDB + phpMyAdmin)
```

WordPress runs at `http://localhost:${WORDPRESS_PORT}` (default 8080).

## Build Assets

```bash
# Theme
cd wp-content/themes/vandrekalender-theme && npm install && npm run build

# Plugin blocks
cd wp-content/plugins/vandrekalender-events && npm install && npm run build
```

`npm run start` in either directory watches and rebuilds on save while you work.

## After every `git pull`

Including after merging Dependabot PRs:

```bash
nvm use        # Node version from .nvmrc
./update.sh    # install from the lockfiles, build theme and plugin
```

Merging a Dependabot PR changes the lockfiles on GitHub, not what is installed on your machine. Until you run this, the site keeps using the old plugin versions and the old bundled libraries (Leaflet is bundled into the map blocks). The script runs `composer install`, then `npm ci` in the root, theme and plugin, then both builds. It installs exactly what the lockfiles say and never updates anything to a newer version. Stop any `npm run start` watcher first, and open wp-admin once after plugin updates (some plugins update their database tables on the first admin page load). Details: [docs/contributing/local-dev.md](docs/contributing/local-dev.md#after-every-git-pull).

## Plugins & Themes

WordPress plugins and themes are managed via Composer using [WPackagist](https://wpackagist.org).
Composer-managed packages are **not committed** — they are installed fresh on every CI deploy.

**Add a plugin or theme:**

```bash
composer require wpackagist-plugin/akismet        # plugin from wordpress.org
composer require wpackagist-theme/twentytwentyfive # theme from wordpress.org
```

**Update a specific package:**

```bash
composer update wpackagist-plugin/safe-svg
```

**Update all packages:**

```bash
composer update
```

**Install after cloning (dev setup):**

```bash
composer install   # installs everything in composer.lock including wp-content packages
```

Commit `composer.lock` after any `require` or `update` so CI uses the exact same versions.

## WP-CLI

```bash
./wp.sh plugin list
./wp.sh cron event run vandrekalender_run_scrapers   # run scrapers manually
```

## Code Standards

```bash
./validate.sh          # all checks: PHPCS, Prettier, unit tests, theme + plugin build (CI runs the same)
./vendor/bin/phpunit   # unit tests only
composer run phpcs     # check PHP
composer run phpcbf    # auto-fix PHP
```

## Database

```bash
./mysql-export.sh              # export to .sql
./mysql-import.sh backup.sql   # import from .sql
```

**After importing a production dump**, check that `WORDPRESS_DB_PREFIX` in `.env` matches the table prefix in the dump. If WP-CLI reports a prefix mismatch, update `.env` and restart with `./start.sh` before continuing.

Then run a URL search-replace so WordPress uses your local URL instead of the live site:

```bash
./wp.sh search-replace 'https://allevandreture.dk' 'http://localhost:8080' --skip-columns=guid
```

Replace `8080` with your actual `WORDPRESS_PORT` from `.env` if you changed it. The `--skip-columns=guid` flag preserves post GUIDs, which should keep pointing to the origin URL.

**To sync production uploads**, set `NORDICWAY_SSH_HOST`, `NORDICWAY_SSH_PORT`, `NORDICWAY_SSH_USERNAME`, `NORDICWAY_DEST_PATH`, and `NORDICWAY_SSH_KEY_PATH` in `.env`, then run `./sync-uploads.sh`.

## Deploy

Push to `main` → auto-deploys to Nordicway staging via GitHub Actions.

For production: Actions → `Deploy to Nordicway` → choose `production`.

## See Also

[CLAUDE.md](CLAUDE.md) — the map for developers and agents: links to [how we work](docs/contributing/index.md), [principles](docs/principles/index.md) and [how the product works](docs/index.md).
