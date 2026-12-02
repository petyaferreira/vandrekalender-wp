# Local dev

Set up and run the site on your machine. Checks before a PR: [code-standards.md](code-standards.md).

```bash
cp .env.example .env          # first time only
composer install              # installs PHPCS + git hooks
./start.sh                    # starts Docker stack
# WordPress:  http://localhost:${WORDPRESS_PORT}
# phpMyAdmin: http://localhost:${PHPMYADMIN_PORT}

nvm use                       # Node version from .nvmrc (decision 0012)
cd wp-content/themes/vandrekalender-theme && npm install && npm run build
cd wp-content/plugins/vandrekalender-events && npm install && npm run build
```

**Build assets** (both use `@wordpress/scripts`):
```bash
# Theme: resources/ → public/
cd wp-content/themes/vandrekalender-theme
npm run start   # dev watch
npm run build   # production

# Plugin blocks: blocks/ → build/
cd wp-content/plugins/vandrekalender-events
npm run start   # dev watch
npm run build   # production
```

## After every `git pull`

Including after merging Dependabot PRs: merging changes the lockfiles on GitHub, not what is installed here, and the bundled libraries (Leaflet in the map blocks) only change after a rebuild.

```bash
nvm use        # the script stops if Node does not match .nvmrc
./update.sh
```

It runs `composer install` (WordPress plugins, PHPCS, PHPUnit), `npm ci` in the root, theme and plugin, then `npm run build` in the theme and plugin, and stops at the first step that fails. It never updates to newer versions; that is Dependabot's job, via PRs ([dependabot-for-dependencies.md](../principles/dependabot-for-dependencies.md)).

- **Stop any `npm run start` watcher first**: `npm ci` replaces `node_modules` under it. For your own changes, `npm run start` is still the way to rebuild on save.
- **After plugin updates, open wp-admin once.** Some plugins update their database tables on the first admin page load.

**Email (local):** every `wp_mail()` is caught by Mailpit instead of being delivered — read it at `http://localhost:${MAILPIT_PORT}` (8025). Wired at the PHP level (`sendmail_path` in the Dockerfile), so there is no SMTP plugin to activate and nothing in the database. See [deployment.md → Email](../deployment.md#email).

**WP-CLI:**
```bash
./wp.sh plugin list
./wp.sh post list --post_type=event
./scrape.sh                          # run all scrapers now, logged to Events → Scraper Log
```

**Plugins** are installed with Composer (`composer require wpackagist-plugin/<slug>`, then `./wp.sh plugin activate <slug>`), never with `./wp.sh plugin install` or the WP admin: plugin folders are not committed, so anything else is invisible to deploys and gone after the next `composer install`. Details: [deployment.md](../deployment.md).

## Clean up what you start

Whoever creates a worktree or a preview container removes it. Nobody else knows it is safe to delete.

**Preview containers.** The main stack serves the main checkout. To check a worktree's branch in the browser, an agent may start a second WordPress container that mounts the worktree's plugin and theme (for example on port 8081). Name it `vk-preview-<issue>`. It uses the **main database**, so anything it writes changes the main site too. Remove it in the same session, as soon as the check is done:

```bash
docker rm -f -v vk-preview-<issue>   # -v also drops its /var/www/html volume
```

**Worktrees.** When the PR is merged, remove the worktree and its local branch. Check the merge on GitHub first:

```bash
gh pr list --head <branch> --state merged   # must list the PR; otherwise keep the worktree
git worktree remove <path> && git branch -D <branch>
```

Do not use `git branch -d` as the check. For a pushed branch it compares with the branch's own copy on GitHub, not with `main`, so it deletes an unmerged branch with only a warning. And when the remote branch is gone and the local `main` is behind, it refuses a branch that is merged.

`node_modules/` and `vendor/` are the only untracked files a worktree should have. If `git -C <path> status` shows anything else, ask Petya before removing it.

If the agent that created a worktree is gone (Petya merges the next day), the nightly cleanup below removes the worktree once its PR is merged. The daily agent cannot do it: it runs in the cloud and cannot see this machine.

### Nightly cleanup

`./cleanup-merged.sh` applies the rules above to every worktree and preview container on this machine. It removes a worktree and its local branch only when GitHub has a merged PR from the branch, the worktree has no commits after that PR, and `git status` shows nothing but `node_modules/` and `vendor/`. It keeps everything else and logs why. It removes a `vk-preview-*` container when a folder it mounts is gone. `--dry-run` only logs what it would do. `validate.sh` runs its `--self-test`.

launchd runs it every night at 23:00 from the main checkout. If the Mac is asleep at 23:00, it runs when the Mac wakes. The job is set up once per machine, outside the repo (Petya's step). Run this from the main checkout, because `$PWD` goes into the plist:

```bash
cat >~/Library/LaunchAgents/dk.vandrekalender.cleanup-merged.plist <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>Label</key><string>dk.vandrekalender.cleanup-merged</string>
    <key>ProgramArguments</key><array><string>$PWD/cleanup-merged.sh</string></array>
    <key>WorkingDirectory</key><string>$PWD</string>
    <key>EnvironmentVariables</key><dict><key>PATH</key><string>/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin</string></dict>
    <key>StartCalendarInterval</key><dict><key>Hour</key><integer>23</integer><key>Minute</key><integer>0</integer></dict>
    <key>StandardOutPath</key><string>$HOME/Library/Logs/vandrekalender-cleanup.log</string>
    <key>StandardErrorPath</key><string>$HOME/Library/Logs/vandrekalender-cleanup.log</string>
</dict>
</plist>
PLIST
launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/dk.vandrekalender.cleanup-merged.plist
```

To run it now: `launchctl kickstart gui/$(id -u)/dk.vandrekalender.cleanup-merged`, then read `~/Library/Logs/vandrekalender-cleanup.log`. To turn it off: `launchctl bootout gui/$(id -u)/dk.vandrekalender.cleanup-merged`.

The job runs whatever `cleanup-merged.sh` the main checkout has. If the main checkout is on a branch older than the script, the log shows the error, and the next run works once the checkout is back on `main`.

Why a nightly job and not a session hook: [decision 0021](../decisions/0021-nightly-local-cleanup-with-launchd.md).

Why: in #176 a preview container (`vk-worktree`) kept serving the merged `past-tours` worktree against the main database for days after PR #190 merged. Four merged worktrees were left behind as well (#194).

## Reference projects

| Project | Where | What to reference |
|---|---|---|
| master-of-magic-wp | [petyaferreira/master-of-magic-wp](https://github.com/petyaferreira/master-of-magic-wp) (public) | Nordicway deploy workflow |
| paychex-wp | Private work repo, only on Petya's laptop (`~/Documents/paychex`). Agents elsewhere (CI, review bot, cloud) cannot read it | Composer config, pre-commit hook, build tooling, Interactivity API block patterns (`src/wp-content/plugins/paychex-blocks/`) |
