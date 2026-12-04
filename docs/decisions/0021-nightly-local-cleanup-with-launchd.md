# 0021: Merged worktrees are removed by a nightly launchd job

**Replaced** by [0022](0022-daily-cleanup-from-session-start-hook.md) on 4 December 2026: macOS does not let a launchd job read the repo in `~/Documents` ([#322](https://github.com/petyaferreira/vandrekalender-wp/issues/322)).

Decided 2 December 2026 ([#197](https://github.com/petyaferreira/vandrekalender-wp/issues/197)).

## Decision

`./cleanup-merged.sh` removes worktrees whose PR is merged, with their local branches, and the `vk-preview-*` containers that served them. A launchd agent on Petya's Mac runs it every night at 23:00. The script lives in the repo and `validate.sh` runs its self-test. The plist lives outside the repo, and its setup is in local-dev.md (setup since removed). No tokens and no Claude are involved.

## Why

The rule "whoever creates a worktree removes it" only works while that agent is still running. Usually agents open PRs, the session ends, and Petya merges the next day, so nobody is left to clean up. On 2 November 2026 four merged worktrees and a preview container were left behind (#194). On 2 December 2026 there were six, about 2.5 GB, two of them weeks old. The [daily agent](../contributing/daily-agent.md) cannot do it, because it runs in the cloud and cannot see this machine.

Alternative considered: a `SessionStart` hook in `.claude/settings.json` that runs the same script. It needs no setup outside the repo, but it adds a GitHub call per worktree to every session start, and it runs in Petya's own sessions too. A nightly job costs nothing during work.

## Do not propose

- Cleaning up from the daily agent or another cloud agent: it cannot see this machine.
- `git branch -d` instead of the merged-PR check: for a pushed branch it compares with the branch's own upstream, not `main` (#195).

## Revisit when

Work moves off this Mac (for example to cloud sessions only), so there are no local worktrees left to clean up.
