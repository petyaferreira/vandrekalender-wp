# Examples over prose

A short, real example teaches faster than a paragraph and is easier to keep correct. Take it from the code as it is today. If someone has to follow more than two or three steps, write a script and document the script: when to run it, the command, and how it looks when it fails.

## Example

Checking a change used to be prose in `CLAUDE.md`: run PHPCS at the root, then `npm run build` in the plugin, and in the theme if it was touched. Now it is one script:

- When: before every PR, and in CI on every push.
- Command: `./validate.sh`
- Failure: `validate: failed checks: phpcs prettier`, exit 1. Each failed check prints its own fix.

The same pattern: `./scrape.sh` instead of the WP-CLI command it wraps, `./wp.sh` instead of the `docker compose exec` line.

## Related

- [Keep agent context lean](lean-agent-context.md)
- [Harness engineering](../contributing/harness-engineering.md): when to make a script or a check instead of a doc
