# 0028: A daily browser check on production watches the sliders

Decided 15 December 2026 ([#397](https://github.com/petyaferreira/vandrekalender-wp/issues/397)). Petya asked for a check that the slider really starts; the agent chose how, and merging the PR approves it.

## Decision

`.github/workflows/check-slider.yml` runs `check-slider.mjs` once a day. It opens the production front page in headless Chrome and fails when a slider does not start or the marquee stands still. The script drives the Chrome that GitHub's runner already has, using only what Node has built in.

## Why

WordPress 7.2 stopped the sliders without any change in this repo, and nothing noticed: the page loaded, and the console on production was silent. `./validate.sh` and CI have no WordPress ([0005](0005-unit-tests-without-wordpress.md)), so only a look at the running site finds this.

## Rejected

- **Playwright or Puppeteer:** a dependency and its updates, for one check on one page. The site test ([0029](0029-site-test-in-a-throwaway-wordpress.md)) has since brought Playwright in, for pull requests; this check works without it and stays as it is.
- **An uptime service:** it sees that the page answers, not that a script on it works.
- **A step in the deploy workflow:** WordPress can update on days when we deploy nothing.

## Do not propose

Running it in `./validate.sh`, or dropping it because the site test exists: the live site updates WordPress by itself.

## Revisit when

A second behaviour must be watched on production itself. Then write these checks with Playwright, like the site test, instead of extending the script.
