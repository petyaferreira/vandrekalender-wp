# 0020: Finish a PR's leftover steps before it is merged

Decided 1 December 2026 ([#307](https://github.com/petyaferreira/vandrekalender-wp/issues/307)).

## Decision

A PR whose description lists steps that were not done, and that an agent can do, is not ready. The agent that next works with the PR does them on the PR branch before Petya tests or merges it. That includes an agent that was only asked to check the PR out or explain it. Steps only Petya can do stay flagged in the description and are named to her plainly before she merges. Leftovers are never moved to a follow-up issue just because the review called them "not a merge blocker". The rule is in `CLAUDE.md`, so every agent reads it, with the details in [pull-requests.md → Review loop](../contributing/pull-requests.md#review-loop).

## Why

The daily agent runs in the cloud and sometimes cannot finish a step, so it writes it under "Not done" in the PR. Nothing handed that on. For #300 (Month Quick Filter) the editor translation file and a line in the past walks page setup were listed as not done. The review bot called them not a merge blocker. The local agent that checked the PR out for Petya had Docker and could have done both, but only mentioned them in side notes. Petya merged, and the two steps took a follow-up issue (#307) and two more PRs (#308, #309). A rule only in `pull-requests.md` would not have helped: an agent asked "what is this PR about" never opens that page.

Removing the cause where possible is preferred: [0019](0019-translation-tools-from-composer.md) lets the cloud run the translation steps itself. This rule covers what is left, such as checks on the local Docker stack.

## Do not propose

A follow-up issue as the default home for a PR's unfinished steps.

## Revisit when

The daily agent gets an environment that can do everything a local session can, so PRs no longer arrive with agent-doable leftovers.
