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

**Preview containers.** The main stack serves the main checkout. To check a worktree's branch in the browser, start a second WordPress container with the script, from the main checkout (the main stack must be running):

```bash
./preview.sh <worktree> <issue>   # starts vk-preview-<issue> on http://localhost:9000+<issue>
./preview.sh --list               # every preview container, leftovers too
./preview.sh stop <issue>         # removes it, with its /var/www/html volume
```

The script gives every preview the same name, port and settings: the main stack's image and `WORDPRESS_*` settings, with the worktree's theme and plugin mounted over the main checkout's. It uses the **main database**, so anything it writes changes the main site too (the script says so when it starts one). Polylang caches the menu's home link and the language switcher's links in that database with the main site's address; the script mounts `preview/mu-plugin.php`, which gives the preview its own port when it reads that cache and the main site's address back when it saves it. Remove it in the same session, as soon as the check is done. Do not write the `docker run` by hand: the daily cleanup finds previews by the `vk-preview-` name. `validate.sh` runs the script's `--self-test` with a fake docker; starting a real container is only checked on this machine.

**Worktrees.** Several sessions share the main checkout and switch its branch while others work, so do PR work in a worktree (`git worktree add -b <branch> ../vk-<issue> origin/main`), or run `git branch --show-current` before every edit and commit. In #176 another session switched the branch mid-task and an edit landed on the wrong PR. When the PR is ready, hand it over as [pull-requests.md → Review loop](pull-requests.md#review-loop) says.

When the PR is merged, remove the worktree and its local branch. Check the merge on GitHub first:

```bash
gh pr list --head <branch> --state merged   # must list the PR; otherwise keep the worktree
git worktree remove <path> && git branch -D <branch>
```

Do not use `git branch -d` as the check. For a pushed branch it compares with the branch's own copy on GitHub, not with `main`, so it deletes an unmerged branch with only a warning. And when the remote branch is gone and the local `main` is behind, it refuses a branch that is merged.

`node_modules/` and `vendor/` are the only untracked files a worktree should have. If `git -C <path> status` shows anything else, ask Petya before removing it.

If the agent that created a worktree is gone (Petya merges the next day), the daily cleanup below removes the worktree once its PR is merged. The daily agent cannot do it: it runs in the cloud and cannot see this machine.

Why: in #176 a preview container (`vk-worktree`) kept serving the merged `past-tours` worktree against the main database for days after PR #190 merged. Four merged worktrees were left behind as well (#194).

### Daily cleanup

`./cleanup-merged.sh` applies the rules above to every worktree and preview container on this machine. It removes a worktree and its local branch only when GitHub has a merged PR from the branch, the worktree has no commits after that PR, and `git status` shows nothing but `node_modules/` and `vendor/`. After the worktrees it goes through the local branches that no worktree has checked out (never `main`) and removes one with the same two checks: a merged PR from the branch on GitHub, and the branch's tip in that PR. An open PR, a PR closed without merging, no PR and commits after the PR keep it. It keeps everything else and logs why. It removes a `vk-preview-*` container when a folder it mounts is gone. `--dry-run` only logs what it would do. `validate.sh` runs its `--self-test`.

The first Claude Code session of the day runs it, from the `SessionStart` hook in `.claude/settings.json` (`--session-start`). Nothing to set up. The hook:

- runs only for a new session (not on resume, `/clear` or compacting), and only once a day: the date of the last run is in `.git/cleanup-merged-last-run`, shared by all worktrees. Sessions that start at the same moment take turns through a lock folder `.git/cleanup-merged.lock`, so only one runs it. A lock older than 10 minutes (left by a killed session) is removed, with a line in the log.
- runs it in the background and writes everything to `~/Library/Logs/vandrekalender-cleanup.log`. The session does not wait, and nothing goes into its context, so it costs no tokens.
- keeps the worktree the new session started in, even when its PR is merged.
- does nothing in cloud sessions (the daily agent), which have no worktrees of this Mac.

To run it again today: delete `.git/cleanup-merged-last-run` and start a new session, or run `./cleanup-merged.sh` by hand. If a session starts on a branch older than the hook, nothing runs; the next session on `main` or a newer branch runs it.

Why a session hook and not launchd: [decision 0022](../decisions/0022-daily-cleanup-from-session-start-hook.md).

## Reference projects

| Project | Where | What to reference |
|---|---|---|
| master-of-magic-wp | [petyaferreira/master-of-magic-wp](https://github.com/petyaferreira/master-of-magic-wp) (public) | Nordicway deploy workflow |
| paychex-wp | Private work repo, only on Petya's laptop (`~/Documents/paychex`). Agents elsewhere (CI, review bot, cloud) cannot read it | Composer config, pre-commit hook, build tooling, Interactivity API block patterns (`src/wp-content/plugins/paychex-blocks/`) |
