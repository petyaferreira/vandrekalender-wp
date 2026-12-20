# 0007: A scheduled agent finishes one `agent-ready` issue a day, within the Pro subscription

Decided 19 October 2026 with Petya ([#79](https://github.com/petyaferreira/vandrekalender-wp/issues/79)).

## Decision

A Claude Code scheduled cloud agent runs once a day (23:00 Europe/Copenhagen; 22:00 when this was decided) and finishes one issue labelled `agent-ready`, following [daily-agent.md](../contributing/daily-agent.md). Low-risk PRs it merges itself ([0006](0006-agents-merge-low-risk-prs.md)); others wait for Petya. Since 20 December 2026, when an issue turns out to be blocked, it says why on the issue, removes `agent-ready` and takes the next one in the same run, up to three blocked issues ([#416](https://github.com/petyaferreira/vandrekalender-wp/issues/416)).

## Why

- Agents filed issues but worked them only when Petya started a session, so the board only grew. Kody solves this with a daily sweep over its `friction` issues.
- **Budget:** only Petya's Pro subscription, no paid usage. One PR per run, stop early, at most two review rounds keeps a run small and its cost predictable. A late start (22:00 then, 23:00 now) leaves the 5-hour session window reset by morning and does not compete with Petya's own sessions. Each run also triggers one review-bot run on the same subscription.
- **The next issue after a blocked one:** a blocked issue usually costs little, and waiting for the next night left four issues behind one for three nights in December 2026. Still one PR per run.
- **Only `agent-ready`:** the daily agent never decides what is worth doing or clear enough. Kody does the same the other way round (`friction-skipped`). Until 23 October 2026 only Petya added the label, and issues waited for her. Since then the agent that files an issue in a session with Petya adds it when the issue can be done alone in one small PR ([#140](https://github.com/petyaferreira/vandrekalender-wp/issues/140), [tasks-and-issues.md](../contributing/tasks-and-issues.md)). The daily agent still never labels its own issues, so it cannot choose its own next work.
- **Instructions in the repo**, not in the scheduler prompt, so changes to them are reviewed in PRs.

## Do not propose

More than one PR per run, more runs a day, or the agent choosing issues without `agent-ready`, without checking `/usage` with Petya first.

## Revisit when

The weekly limit runs out because of the agent, or runs keep finishing with room to spare and Petya wants more done.
