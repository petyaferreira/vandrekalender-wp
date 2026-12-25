# Decisions

Decisions already taken, so nobody proposes the opposite again without knowing why. Check here before proposing a change to how the project is set up, built or run. To change a decision, ask Petya; if she agrees, update the record (or mark it replaced) in the same PR as the change.

| # | Decision | Date |
|---|---|---|
| [0001](0001-no-branch-protection.md) | No branch protection on `main` | 14 Oct 2026 |
| [0002](0002-no-frontend-event-form.md) | No frontend event form; organisers use the WordPress editor | 14 Oct 2026 |
| [0003](0003-no-claude-code-hooks.md) | No Claude Code hooks for checking; the pre-commit hook and `./validate.sh` do the checking (the one hook is the daily cleanup, 0022) | 14 Oct 2026 |
| [0004](0004-own-event-json-ld.md) | Our own JSON-LD (events and organiser pages) is the only structured data; Rank Math's schema stays off | 13 Aug 2026 |
| [0005](0005-unit-tests-without-wordpress.md) | Tests run with plain PHPUnit and stand-ins, not the WordPress test suite | 19 Oct 2026 |
| [0006](0006-agents-merge-low-risk-prs.md) | Agents merge low-risk PRs, only through `./merge-low-risk.sh` | 19 Oct 2026 |
| [0007](0007-daily-scheduled-agent.md) | A scheduled agent finishes one `agent-ready` issue a day, within the Pro subscription | 19 Oct 2026 |
| [0008](0008-organiser-pages-as-post-type.md) | Organiser pages are a post type, linked to the organiser taxonomy | 21 Oct 2026 |
| [0009](0009-assets-versioned-by-build.md) | The plugin's own scripts and styles are versioned by the build's content hash, not by file time | 22 Oct 2026 |
| [0010](0010-leaflet-bundled-from-npm.md) | Leaflet and its plugins are bundled from npm, not loaded from a CDN | 8 Oct 2026 |
| [0011](0011-php-84-everywhere.md) | PHP 8.4 everywhere, the version Nordicway runs | 23 Oct 2026 |
| [0012](0012-node-24-everywhere.md) | Node 24 everywhere, set once in `.nvmrc` | 23 Oct 2026 |
| [0013](0013-github-rest-only-in-the-cloud.md) | In the cloud, agents use the GitHub REST API only; GraphQL is blocked by design | 23 Oct 2026 |
| [0014](0014-no-enrichment-queue.md) | No wp-admin queue of scraped events missing data | 28 Oct 2026 |
| [0015](0015-past-walks-page-is-a-page.md) | The past walks page `/tidligere-vandreture/` is a normal page built from a block and a pattern, not a route and template in code | 28 Oct 2026 |
| [0016](0016-dependabot-pr-summary-read-only.md) | Dependabot PRs get a two-line summary from a read-only Claude; the workflow posts it | 3 Nov 2026 |
| [0017](0017-interactivity-api-for-frontend.md) | Frontend behaviour uses the Interactivity API; plain JS only for self-contained widgets | 2 Nov 2026 |
| [0018](0018-past-walks-archived-then-purged.md) | Old walks are archived after 12 months (410, unless "Behold") and deleted 3 years later with files nothing else uses | 10 Nov 2026 |
| [0019](0019-translation-tools-from-composer.md) | WP-CLI's translation commands come from Composer (`vendor/bin/wp i18n`), not the Docker container, so the cloud can run them | 1 Dec 2026 |
| [0020](0020-finish-pr-leftovers-before-merge.md) | A PR's "not done" steps that an agent can do are done on the PR branch before Petya tests or merges it, never moved to a follow-up issue | 1 Dec 2026 |
| [0021](0021-nightly-local-cleanup-with-launchd.md) | Replaced by 0022. Merged worktrees were to be removed nightly by launchd on Petya's Mac | 2 Dec 2026 |
| [0022](0022-daily-cleanup-from-session-start-hook.md) | The first Claude Code session of the day runs `./cleanup-merged.sh` from a `SessionStart` hook, in the background (launchd cannot read `~/Documents`) | 4 Dec 2026 |
| [0023](0023-email-verification-from-wordpress-core.md) | Email verification comes from WordPress core (emailed set-password link) and Google; no verification code of our own | 7 Dec 2026 |
| [0024](0024-platform-scrapers-read-the-organiser.md) | Platform scrapers read the real organiser from the event page; a platform's name is never the organiser | 7 Dec 2026 |
| [0025](0025-rank-math-page-list-via-watcher.md) | Rank Math Analytics' page list is kept current by calling Rank Math's own Watcher for every saved event and organiser page | 9 Dec 2026 |
| [0026](0026-no-rank-math-score.md) | We do not chase the Rank Math score; walk titles and descriptions come from our own data | 7 Dec 2026 |
| [0027](0027-keep-dvl-walks-abroad.md) | Walks abroad that DVL lists stay in the calendar; other scrapers still skip events abroad | 15 Dec 2026 |
| [0028](0028-daily-slider-check-on-production.md) | A daily browser check on production watches the sliders, with a script of our own | 15 Dec 2026 |
| [0029](0029-site-test-in-a-throwaway-wordpress.md) | A site test checks every PR in a throwaway WordPress with Playwright, outside `./validate.sh` | 16 Dec 2026 |
| [0030](0030-daily-agent-report-by-email.md) | The daily agent reports by email, sent by a GitHub workflow | 20 Dec 2026 |
| [0031](0031-ipsum-fallback-theme.md) | Ipsum is the fallback theme, and no Twenty Twenty-* theme is installed | 25 Dec 2026 |

## Format

A record is written in the same PR as the change that makes the decision ([pull-requests.md](../contributing/pull-requests.md#before-opening-a-pr)). A new record is the next number, `NNNN-short-name.md`, even when the decision was taken earlier: numbers follow the order records were written, and the date is when the decision was taken (0004 and 0010 are dated before the record above them). A record is only for a decision that would otherwise be proposed again. A two-way tweak needs no record ([two-way doors](../principles/two-way-doors.md)).

```markdown
# NNNN: <the decision, as a statement>

Decided <date> (<issue link>).

## Decision
## Why
## Do not propose
## Revisit when
```
