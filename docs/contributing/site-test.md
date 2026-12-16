# Site test

Open this when **Site test** is red on a PR, when you add a block or a pattern, or to check a plugin, library or WordPress update in a browser.

```bash
./update.sh                        # first: install and build
npx playwright install chromium    # once
./site-test.sh                     # start, test, delete (a minute or two)
./site-test.sh --keep              # the same, but leave the site running to look at
./site-test.sh --stop              # delete a site left running by --keep
```

It starts a new, empty WordPress in Docker with the newest WordPress version, our theme, our plugin and every plugin from `composer.json`, and checks it in a real browser with Playwright. It has its own name, ports and database (`tests/site/site-test.env`), so the local site is not touched. Nothing is scraped: scrapers only run where `VK_ENABLE_SCRAPING` is on.

It checks that:

- the pages, the organiser overview, every theme pattern and wp-admin load without errors
- every slider type starts, the arrows work, the marquee moves and the tabs switch
- the block editor opens every block and pattern without "invalid content"
- our own code writes no PHP warning, and nothing at all a fatal error

It does not see changes in spacing or colour, or anything that needs real content, settings or an outside service (forms, email, Google login). The filters, calendar, map and "Jeg kommer" are only loaded, without walks; using them comes in the second step of [#399](https://github.com/petyaferreira/vandrekalender-wp/issues/399).

## When it runs

`.github/workflows/site-test.yml` runs it on every pull request, Dependabot's included, and every Monday. **Do not merge a Dependabot PR while Site test is red.** Plugin versions are locked in `composer.lock`, so when only the Monday run fails, a new WordPress version is the likely cause. GitHub emails about a failed Monday run, and the log lists the WordPress and plugin versions above the checks.

It is not part of `./validate.sh`, because it needs Docker and is slower, and the staging deploy does not wait for it. Why, and why Playwright: [decision 0029](../decisions/0029-site-test-in-a-throwaway-wordpress.md).

## When it fails

Open the run on GitHub and read the step **Site test**. The file `site-test-report` at the bottom of the run has a screenshot of each failed check. On your machine, `--keep` leaves the site running to look at.

## When you add something

- **A block:** add it to `tests/site/blocks.html` (copy the markup from the code editor). The test fails until you do. A block with its own JavaScript also needs a check in `tests/site/front.spec.mjs`.
- **A pattern:** nothing to do. `tests/site/setup.php` makes a page for each one, or an organiser page when the pattern is for that post type.
