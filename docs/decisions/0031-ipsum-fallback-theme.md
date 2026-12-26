# 0031: Ipsum is the fallback theme, and no Twenty Twenty-* theme is installed

Decided 25 December 2026 ([#421](https://github.com/petyaferreira/vandrekalender-wp/issues/421)).

## Decision

`composer.json` requires `wpackagist-theme/ipsum` as the fallback theme, the one WordPress switches to when the active theme breaks or goes missing. The Composer `remove-default-themes` script and the `Dockerfile` strip every bundled `twentytwenty*` theme (three, four, five), so none of them is installed.

## Why

- WordPress now ships Ipsum (by WordPress.org) as its new default theme, and the same line is shared with the template and the sister sites, so all four move together.
- A fallback only has to exist and be maintained by WordPress.org. Ipsum is, and the Twenty Twenty-* themes are the old ones.
- One fallback theme means one theme to update and nothing else listed under Appearance → Themes.

## Do not propose

- Going back to a core default theme such as Twenty Twenty-Five as the fallback: Ipsum replaces it on purpose.
- Keeping the bundled `twentytwenty*` themes "just in case": they are stripped from the image seed, because the entrypoint would otherwise copy them back on every start.

## Revisit when

Ipsum is dropped from wordpress.org, or WordPress warns about a missing default theme on a site without a `twentytwenty*` theme (WordPress picks its fallback through the `WP_DEFAULT_THEME` constant, so check what it names on the local stack).
