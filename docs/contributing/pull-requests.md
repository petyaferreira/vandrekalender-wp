# Pull requests

Every PR starts from an issue ([tasks-and-issues.md](tasks-and-issues.md)), goes through the two sections below, and is merged according to its [risk category](#risk-categories). Features split into steps in a plan file also follow [Planned features](#planned-features).

## Before opening a PR

- `./validate.sh` must pass (it runs on the host, not in Docker). See [code-standards.md](code-standards.md).
- Test the change on the local Docker stack (as the plan describes, for planned features). Use `./wp.sh` for WP-CLI and `curl` against `http://localhost:8080` for pages and REST. Say clearly in the PR description which tests you ran and which ones you could not run (for example anything that needs clicking in the browser).
- When a test shows the change doing something wrong, find the cause and fix it in this PR. Never write it into the PR or the docs as a known limitation without having looked. If it really cannot be fixed here, file an issue ([tasks-and-issues.md](tasks-and-issues.md)) in the same session. In #378 the first real run showed the preview's menu home link and language switcher going to the main site's port; the agent guessed the script could not change them, wrote that into `local-dev.md`, and Petya had to ask for the fix (Polylang's cached URLs, about ten minutes).
- Frontend changes are verified with a screenshot of each state plus a computed-style probe of a known-good element (`getComputedStyle`, `getBoundingClientRect()`), never with element counts alone. While fixing the event map (July 2026), tile and marker counts looked healthy through four wrong fixes while the map was visibly broken.
- Changed PHP logic comes with a unit test in the same PR: [tests.md → When a PR needs a test](tests.md#when-a-pr-needs-a-test).
- Update the docs the change affects (for a planned feature, the docs the plan names, for example `docs/data-model.md`).
- When the change replaces or removes something, `git grep` its old names and fix every hit ([cleanup.md](../principles/cleanup.md)).
- If the change chose one approach over a real alternative that someone could propose again (a tool, a library, a way of testing or deploying), add a decision record in the same PR ([decisions/](../decisions/index.md)) and name it in the PR description. Do not wait to be asked: in #68 the choice of plain PHPUnit over the WordPress test suite was only recorded (0005) after Petya asked.
- Say in the PR description whether the change is a **two-way or a one-way door** ([what that means](../principles/two-way-doors.md)), so Petya knows where to spend her review.
- Stage your files by path (`git add <file>`), never `git add -A` or `git add .`: Petya keeps her own untracked work in the checkout. In #169 `git add -A` swept her mockup into the PR.
- Remove any preview container you started for the check ([local-dev.md → Clean up what you start](local-dev.md#clean-up-what-you-start)). Once the PR is merged, remove its worktree and local branch too.

## Review loop

- Opening or updating a PR starts the automatic review (`.github/workflows/claude-code-review.yml`). Wait for it with `gh pr checks <number> --watch`.
- Read the review: the summary with `gh pr view <number> --comments` and the inline comments with `gh api repos/petyaferreira/vandrekalender-wp/pulls/<number>/comments`.
- A PR that changes `.github/workflows/claude-code-review.yml` is **not reviewed**: the action refuses to run when its own workflow differs from `main`. The `claude-review` check is then red with "this PR is NOT reviewed" (it fails whenever a run posts no summary comment). Keep such changes in their own small PR and ask Petya to review it by hand; Petya merges it despite the red check.
- Treat review comments as suggestions, not orders. Fix the ones that are correct. If you disagree, reply on the comment with the reason and do not change the code.
- Push the fixes to the same branch, then check the review again.
- Post replies and closing comments with `./gh-rest.sh comment <PR> <body-file>`. `.claude/settings.json` denies `gh api *merge*`, and the pattern also matches the word in a comment's text, so `gh api ... -f body="..."` gets blocked. The script reads the text from a file, so it never matches. Issue and PR bodies come from a file too. Locally, `gh issue create`, `gh pr create` and `gh pr edit` take `--body-file <file>` (their `-F` is `--body-file`, so `-F body=@file` fails there). In the cloud those commands fail ([decision 0013](../decisions/0013-github-rest-only-in-the-cloud.md)): open a PR with `./gh-rest.sh pr-create <title> <body-file>`.
- Stop after 3 review rounds per PR and ask Petya what to do.
- If an earlier PR in the stack changes after later PRs exist, tell Petya and rebase the later branches on top of it.
- Finish a PR's leftover steps before it is merged. When a PR description says a step an agent can do was not done (usually because it ran in the cloud without Docker: i18n steps, `./wp.sh` checks, tests on the local stack, docs to update), the agent that picks up the PR, for example to check it out for Petya to test, does it on the PR branch, pushes, updates the description, and only then reports the PR ready. When you report a PR ready on Petya's machine, remove its worktree and switch the main checkout to the PR branch (if `git status` is clean): she tests in the main checkout, which localhost serves. Steps only Petya can do (clicking in the browser, a yes for production) stay flagged in the description as [Before opening a PR](#before-opening-a-pr) says; tell her about them plainly before she merges, not in a side note. Steps that a plan puts in a later PR are not leftovers. Never move a leftover to a follow-up issue just because the review called it "not a merge blocker". Why: [decision 0020](../decisions/0020-finish-pr-leftovers-before-merge.md). After #300 was merged without its i18n step 4 and a line in the past walks page setup, they took a follow-up issue (#307) and two more PRs.

## Risk categories

`./pr-risk.sh <PR>` says how risky a PR is, from the files it changes. The agent does not decide; the script does, and a PR takes the highest category of its files. Why: [decision 0006](../decisions/0006-agents-merge-low-risk-prs.md).

| Category | Files | Merged by |
|---|---|---|
| Low | Docs that describe the product: `docs/*.md`, `docs/business/`, `docs/history/`, `docs/design/`, `README.md` | The agent, with `./merge-low-risk.sh <PR>` |
| Medium | Theme and plugin code, `docs/plans/` | Petya |
| High | The guardrails: `CLAUDE.md`, `docs/contributing/`, `docs/principles/`, `docs/decisions/`, `validate.sh`, `composer.*`, `package*.json`, `.github/`, `.githooks/`, `.claude/`, `phpcs.xml`, `phpunit.xml.dist`, `tests/`, these two scripts, and any file not listed | Petya, reviewing carefully |

For a low-risk PR, when the review loop is done, run `./merge-low-risk.sh <PR>`. It merges only when the PR is open, not a draft, targets `main`, is low risk, and on its head commit Validate and `claude-review` passed and the review summary ends with `Verdict: no findings`. Otherwise it says why and merges nothing: fix that, or leave the PR for Petya. Never merge any other way (`.claude/settings.json` blocks `gh pr merge`). Merged PRs get the `auto-merged` label, so Petya can check them: `gh pr list --state merged --label auto-merged`.

To keep a PR low risk, keep product docs out of PRs that touch anything else.

## Planned features

Used for features that are split into small steps in a plan file, for example `docs/history/route-gpx-plan.md`. Do one PR (one step) at a time.

- Branch names: `feature/<feature>-<step number>-<short name>`, for example `feature/gpx-1-uploads`.
- Step 1 branches from `main` and its PR targets `main`.
- Every later step branches from the previous step's branch, and its PR targets that branch (`gh pr create --base <previous branch>`). This is a stacked PR, so each PR only shows its own changes.
- Only do the step you were asked to do. Do not start the next step.
