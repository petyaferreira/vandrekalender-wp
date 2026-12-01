# 0019: WP-CLI's translation commands come from Composer

Decided 1 December 2026 ([#307](https://github.com/petyaferreira/vandrekalender-wp/issues/307)).

## Decision

`wp-cli/i18n-command` is a Composer dev dependency. The translation steps in [i18n.md](../i18n.md#generating-translation-files) run `vendor/bin/wp i18n make-pot` and `vendor/bin/wp i18n make-json` on the host, not `./wp.sh i18n …` in the WordPress container. Everyone uses the same command: Petya's laptop, local agents, the daily agent in the cloud.

## Why

The `wp i18n` commands only read files; they need no WordPress site, database or Docker. Run through `./wp.sh`, they needed the Docker stack, which the cloud does not have, and the sandbox refuses to download WP-CLI during a run. So the daily agent could not finish translations: for #300 (Month Quick Filter) it added the strings to the `.po` by hand and left `make-json` as "not done". The PR was merged without the editor translation file, and it took #307, #308 and #309 to finish. The daily agent's `composer install` now brings the command along, with no extra setup step.

Version: 2.7 (the newest that works with stable WP-CLI 2.12; 3.x needs an unreleased WP-CLI). From 2.7 on, `make-json` no longer changes the `.po`, so the old `--no-purge` is gone. Checked on 1 December 2026: the output matches the files `./wp.sh` made, apart from line numbers in the `.pot` references to the plugin header.

## Do not propose

Running the translation commands through `./wp.sh` again, or a separate cloud-only way to make translation files.

## Revisit when

WP-CLI is needed in the cloud for something that does need WordPress (a database, a site): that is a different problem, and this dependency does not solve it.
