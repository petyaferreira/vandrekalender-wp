# Vandrekalender

Walking events calendar for Denmark (walking tours in Denmark, plus the few abroad that DVL lists: [0027](docs/decisions/0027-keep-dvl-walks-abroad.md)). Aggregates events from scrapers, Facebook and user submissions. WordPress: plugin `wp-content/plugins/vandrekalender-events`, theme `wp-content/themes/vandrekalender-theme`, local Docker stack.

`./validate.sh` is the single check that a change is ready. CI runs the same script, and staging deploys only when it passes.

Never push to `main`, never force push. Every PR goes through the [review loop](docs/contributing/pull-requests.md#review-loop) before you report it done. Merge only low-risk PRs, only with `./merge-low-risk.sh`; Petya merges the rest ([risk categories](docs/contributing/pull-requests.md#risk-categories)).

Before Petya tests or merges a PR, including one you only check out or explain, do its "not done" steps that need no input from her on the PR branch ([leftover steps](docs/contributing/pull-requests.md#review-loop)).

Found a real problem outside the current task? File the issue yourself, with `agent-ready` when it qualifies (the daily agent never adds that label), and tell Petya the number. Never ask her first ([rules](docs/contributing/tasks-and-issues.md)).

This file is a map, not the docs. Open the page the task needs:

- Work starts from a GitHub issue; the board decides what is next: [docs/contributing/tasks-and-issues.md](docs/contributing/tasks-and-issues.md)
- How we work (PRs and review loop, code standards, local dev): [docs/contributing/](docs/contributing/index.md)
- How we build (cleanup, source of truth, failing loudly, one-way doors): [docs/principles/](docs/principles/index.md)
- Decisions already taken; check before proposing a change to how the project is set up: [docs/decisions/](docs/decisions/index.md)
- Before choosing a colour, font size or button style, or building a block, pattern or template: [docs/design/design-system.md](docs/design/design-system.md)
- How the product works (data model, scrapers, frontend, deployment, i18n) and a code map: [docs/](docs/index.md)
