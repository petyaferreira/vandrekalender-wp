# 0029: A site test checks every PR in a throwaway WordPress with Playwright

Decided 16 December 2026 with Petya ([#399](https://github.com/petyaferreira/vandrekalender-wp/issues/399)).

## Decision

`./site-test.sh` starts a new WordPress in Docker with our theme, plugin and the Composer plugins, and checks it in a real browser with Playwright. GitHub Actions runs it on every pull request and weekly with the newest WordPress. PanBase and Tryllejan have the same test. How it works: [site-test.md](../contributing/site-test.md).

## Why

`./validate.sh` has no WordPress, so an update could break a page or a block with every check green. WordPress 7.2 stopped the sliders that way ([#397](https://github.com/petyaferreira/vandrekalender-wp/issues/397)), and it was first seen on production. Checking pages, every slider type, the tabs and the block editor is more than one behaviour, which is when [0028](0028-daily-slider-check-on-production.md) said a browser library is worth its upkeep.

## Do not propose

- Running it in `./validate.sh`: that stays fast and free of Docker ([0005](0005-unit-tests-without-wordpress.md)).
- Testing with a copy of the production database: it has personal data in it, and the result would depend on the day's walks.
- Dropping the daily production check (0028) because of this one: the live site updates WordPress by itself, between the weekly runs.

## Revisit when

It fails often for reasons that are not a fault on the site, or it takes so long that PRs wait for it.
