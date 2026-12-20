# Daily agent

Open this when you are the daily agent, or when changing what it does.

A Claude Code scheduled cloud agent runs every day at 23:00 (Europe/Copenhagen). Its prompt only says to follow this page, so what it does is reviewed here like any other change. It exists because agents file issues but only work them when Petya starts a session, so the board only grew. It runs within Petya's Pro subscription, so every run is small and stops early. Why: [decision 0007](../decisions/0007-daily-scheduled-agent.md).

## One run

1. **Pick one issue.** Only an open issue with the `agent-ready` label, without `needs-decision`, and without an open PR for it. Take the lowest issue number (the oldest), not the board order: the sandbox blocks GitHub's GraphQL API ([decision 0013](../decisions/0013-github-rest-only-in-the-cloud.md)), so the `gh` subcommands built on it fail there. Run `./gh-rest.sh agent-ready`: it lists the open `agent-ready` issues without `needs-decision` and without an open PR that mentions them (`#<n>` in the PR body, or a branch named `<prefix>/<n>-...`), oldest first, and the first line is yours. Never add `agent-ready` yourself, not even to issues you file during the run.
2. **Nothing to pick: send the [report](#report) and stop.** Do not look for other work.
3. **Read the issue** (`gh api repos/petyaferreira/vandrekalender-wp/issues/<n>`). If it is unclear, or bigger than one small PR, it is [blocked](#a-blocked-issue): the comment is the question or a proposed split. Before the installs, try what the issue needs from outside the repo (a page to save as a fixture, for example), so a blocked issue costs seconds, not ten minutes. When you fetch a page from a site we scrape, send the scraper's user-agent: `curl -A 'Vandrekalender/1.0 (+https://allevandreture.dk)' <url>`. Sportstiming answers 403 to plain `curl` and 200 to this one (checked from a Mac on 20 December 2026).
4. **Do the work** as in [tasks-and-issues.md](tasks-and-issues.md) and [pull-requests.md](pull-requests.md): run `git fetch origin` and branch from `origin/main`, not from the local `main`, only what the issue asks plus its [cleanup](../principles/cleanup.md), `./validate.sh`, a PR that says `Closes #<n>`. Cleanup: before opening the PR, `git grep` the old names the change replaces and fix every hit. #115 replaced the `vandrekalender.dk` domain in one table and left it in README and three docs. Open the PR with `./gh-rest.sh pr-create <title> <body-file>` after pushing the branch. Wherever a `gh` command fails with the GraphQL error, use `./gh-rest.sh` or the `gh api` REST call instead.

   The sandbox may reuse an old clone, so its local `main` can be days behind. On 22 October the agent branched from a `main` without decisions 0008 and 0009, numbered its record 0008, and its push conflicted with `main` ([#139](https://github.com/petyaferreira/vandrekalender-wp/issues/139)). Before every push, run `git fetch origin && git merge origin/main`, resolve any conflict (for a decision record, take the next free number), and run `./validate.sh` again.
5. **Review loop, at most two rounds.** The GraphQL `gh` commands fail here; use `./gh-rest.sh pr-checks <PR>` (name, status and conclusion of each check) and `./gh-rest.sh pr-review <PR>` (the last review summary, then the inline comments).

   Run `pr-checks` every minute until `Validate` and `claude-review` are `completed`. If neither has started 3 minutes after a push, check first whether the PR conflicts with `main`: GitHub runs no `pull_request` workflows on a conflicting PR. Run `git fetch origin && git merge-tree --write-tree HEAD origin/main`; exit code 1 means a conflict, so merge `origin/main` as above and push again. Do not ask the API for `mergeable_state`, because `.claude/settings.json` denies `gh api *merge*`. Once both checks have completed, read the last review summary and the inline comments. The review is done only when the summary ends with `Verdict: no findings`. The `claude-review` check passes whatever the verdict says: #115 stopped at a green check with `Verdict: changes requested`. Otherwise fix what is right, push, and check again. After two rounds without `no findings`, comment on the PR what is blocking and stop.

   `no findings` does not close optional points. Handle every optional point (nit, suggestion) in the last review summary and in the inline comments: fix it, or explain in the closing comment why not (for example: it is out of scope, or it is wrong). A nit fix is pushed like any other fix and gets one more check-and-review round; it still counts toward the two-round limit.
6. **Merge or hand over.** Low risk (`./pr-risk.sh <PR>`): run `./merge-low-risk.sh <PR>`. Medium or high: leave the PR for Petya.
7. **Closing comment.** Post it with `./gh-rest.sh comment <PR> <body-file>`. Every run ends with a PR comment, also after a merge, so Petya can tell that the run finished on purpose. The comment states the review verdict, the risk from `./pr-risk.sh`, whether the PR was merged and, if not, why (for example: "high risk, left for Petya"), and each optional point, saying whether it was fixed or why not.

8. **Send the [report](#report).**

One PR per run, even when it finished early. Only a blocked issue is followed by another one. In the cloud there is no Docker stack, so `./wp.sh` does not work: say in the PR that the change was not tested on the local stack. The translation steps do work there ([i18n.md](../i18n.md#generating-translation-files), with `vendor/bin/wp`), so run them all: new or changed strings are never a leftover.

## A blocked issue

An issue is blocked when it cannot become a PR in this run because of the issue itself: it is unclear or too big, a site refuses the request, or it needs a file, an access or a decision you do not have. Do not work around it. Then:

1. Write a comment that says what you tried, what came back (the command and the answer), and what would unblock it. Run `./gh-rest.sh blocked <n> <body-file>`: it posts the comment and removes `agent-ready`, so the next run does not pick the issue again. Whoever unblocks it puts the label back.
2. Drop any half-done work: `git reset --hard && git clean -fd` (this keeps the installs, which git ignores).
3. Go back to step 1 of [One run](#one-run) and take the next issue right away. Stop after three blocked issues in one run: something else is probably wrong, and the run has to stay small.

Once the PR is open, the issue is no longer blocked: the review loop's own limits apply, and you do not start another issue.

When the **environment** is broken (setup, Composer, GitHub access), every issue would fail the same way. Leave the labels alone, do not try the next issue, send the report and stop.

Why: on 17, 18 and 19 December 2026 three runs in a row picked #352, got a 403 from sportstiming.dk, and stopped. The label stayed on, nothing was written on the issue, and four other issues waited behind it ([#416](https://github.com/petyaferreira/vandrekalender-wp/issues/416)).

## Report

Every run ends with one email to Petya, also when there was nothing to pick or the environment was broken. Write the report to a file and run `./gh-rest.sh report "<subject>" <body-file>`. It starts a workflow that emails it to `kontakt@allevandreture.dk` ([decision 0030](../decisions/0030-daily-agent-report-by-email.md)). Do not send a push notification: Petya has them turned off.

- **Subject:** the outcome, for example `Daily agent: PR #409 ready for you (#350)`, `Daily agent: PR #395 merged (#346)` or `Daily agent: no PR, 3 issues blocked`.
- **Body:** plain text, short, with full links. The PR with its risk, its review verdict and what Petya has to do; then each blocked issue with the reason and what would unblock it. No secrets: the repo is public, and so are the workflow's logs.

If the command fails, say so in your final message, with the error.

## Setup in the cloud

Before `./validate.sh`, install what CI installs (`.github/workflows/ci.yml`). Run these as **four separate Bash commands, in this order, each with `timeout: 600000`**. Each fits in 10 minutes on its own, so it finishes in the foreground. Times measured on 23 October 2026 ([#154](https://github.com/petyaferreira/vandrekalender-wp/issues/154)):

```bash
# 1. Composer: 4–9 minutes
export COMPOSER_ALLOW_SUPERUSER=1
composer config --global 'preferred-install.wpackagist-plugin/*' dist
composer config --global 'preferred-install.wpackagist-theme/*' dist
composer config --global 'preferred-install.*' source
composer install --no-interaction
```

```bash
# 2. Root npm (Prettier): seconds
export PATH=/opt/node24/bin:$PATH && npm ci
```

```bash
# 3. Theme: about 1½ minutes
export PATH=/opt/node24/bin:$PATH && cd wp-content/themes/vandrekalender-theme && (npm ci || npm install)
```

```bash
# 4. Plugin: under a minute
export PATH=/opt/node24/bin:$PATH && cd wp-content/plugins/vandrekalender-events && (npm ci || npm install)
```

Do not put them in one command: on 23 October the four together ran past 10 minutes and were moved to the background ([#155](https://github.com/petyaferreira/vandrekalender-wp/issues/155)). If a command is moved to the background anyway, wait for its completion notification. Do not write wait loops (`until … pgrep …; sleep`) and do not use `pkill`: on 23 October such a loop waited 10 minutes for nothing, and `pkill` killed the agent's own shell.

Shell state does not carry over between commands, so start **every** command that runs `node`, `npm` or `./validate.sh` with `export PATH=/opt/node24/bin:$PATH`. Otherwise the sandbox's own Node 22 runs, and the `versions` check in `./validate.sh` fails.

PHP 8.4, Node 24 and gettext come from the environment's setup script, not from the repo: the sandbox ships PHP 8.3 and Node 20–22, and we use PHP 8.4 and Node 24 everywhere ([decisions 0011](../decisions/0011-php-84-everywhere.md) and [0012](../decisions/0012-node-24-everywhere.md)). The script installs PHP 8.4 from the `ondrej/php` PPA (key from `keyserver.ubuntu.com`, packages from `ppa.launchpadcontent.net`, both on the environment's allowed domains), Node 24 from `nodejs.org` into `/opt/node24`, and gettext (`msgmerge`, `msgattrib`, `msgfmt` for the translation steps) from Ubuntu's own packages; the sandbox ships none of it. It ends by checking all three, so a session without them fails at startup ("Setup script failed") instead of stopping halfway through a run ([#368](https://github.com/petyaferreira/vandrekalender-wp/issues/368)). The script only lives in claude.ai/code → environment settings; its text is in [#150](https://github.com/petyaferreira/vandrekalender-wp/issues/150).

The sandbox runs as root, and Composer then turns its plugins off. This repo needs two: one registers the WordPress standard with PHPCS (without it the `phpcs` check fails), the other installs the WordPress plugins into `wp-content/`. `COMPOSER_ALLOW_SUPERUSER=1` turns them back on; the sandbox is discarded after each run.

The sandbox's network proxy blocks `api.github.com` for every repo but this one, so Composer cannot download GitHub packages (PHPCS, PHPUnit and most others) as zips. The `preferred-install` lines make it clone them with `git` instead, which works. WordPress plugins and themes stay zips from `downloads.wordpress.org`: their fallback is `svn`, which the sandbox does not have. Do not add `--prefer-dist`, it overrides these lines. The install takes about 6½ minutes. The global config only lives in the sandbox; `composer.json`, CI and local installs are unchanged. The environment's network access must allow `wpackagist.org` and `downloads.wordpress.org` (claude.ai/code → environment settings).

Checked by a probe run on 19 October 2026 ([#81](https://github.com/petyaferreira/vandrekalender-wp/issues/81)): Composer 2.8, and `gh` can reach the repo with push rights. `gh auth status` reports the token as invalid there although API calls work; trust the API calls, not that line. The install steps above were checked by probe runs on 20 October 2026: `composer install` exits 0 and `phpcs` lists the WordPress standard.

## For Petya

- Mark a card for it: add the `agent-ready` label. Agents in your sessions add it to issues they file when the issue qualifies ([tasks-and-issues.md](tasks-and-issues.md)); remove it if you disagree. Good cards are clear and small; product-docs cards are finished completely (merged), code cards come back as a PR for review.
- It emails a report to `kontakt@allevandreture.dk` after every run. No email in the morning means the run broke off or the email failed: look at the run in claude.ai/code → Routines, and at the Daily agent email workflow in GitHub → Actions.
- When it removed `agent-ready` from a blocked issue, its comment there says what would unblock it. Put the label back when that is done.
- See what it did: `gh pr list --author @me --state all --search "created:>=<date>"`, and merged without you: `gh pr list --state merged --label auto-merged`.
- Cost: check `/usage` the morning after. Each run also triggers one review-bot run.
- Pause or change the time: claude.ai/code → Routines.
