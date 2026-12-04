# 0022: The first Claude Code session of the day removes merged worktrees, from a SessionStart hook

Decided 4 December 2026 with Petya ([#322](https://github.com/petyaferreira/vandrekalender-wp/issues/322)). Replaces [0021](0021-nightly-local-cleanup-with-launchd.md).

## Decision

A `SessionStart` hook (matcher `startup`) in `.claude/settings.json` runs `./cleanup-merged.sh --session-start`. Only the first new session of the day runs the cleanup, in the background, into `~/Library/Logs/vandrekalender-cleanup.log`. It keeps the worktree that session started in and does nothing in cloud sessions. No tokens and no Claude are involved: the hook is a shell command, and it prints nothing into the session. Details: [local-dev.md → Daily cleanup](../contributing/local-dev.md#daily-cleanup).

## Why

The nightly launchd job of 0021 never ran: macOS privacy protection blocks a launchd job from reading `~/Documents`, where the repo lives (exit 126, "Operation not permitted"). Petya turned down the other fixes: Full Disk Access for `/bin/bash` gives it to every bash script, and moving the repo out of `~/Documents` moves every worktree, Docker mount and path with it. A session runs inside the terminal, which already has access.

0021 turned the hook down because it would add GitHub calls to every session start and run in Petya's own sessions. Running once a day in the background removes the first cost; running in Petya's sessions is fine, since the rules only remove what is merged and clean.

## Do not propose

- Back to launchd, cron or another scheduler outside the terminal, while the repo is in `~/Documents`: same block.
- Running the cleanup on every session start, or in the foreground: it slows every start and the output would go into the session.
- The cleanup from the daily agent or another cloud agent: it cannot see this machine.

## Revisit when

The repo moves out of `~/Documents`, or work moves off this Mac (cloud sessions only), so there are no local worktrees left to clean up.
