# 0025: We do not chase the Rank Math score; walk titles and descriptions come from our own data

Decided 7 December 2026 with Petya ([#97](https://github.com/petyaferreira/vandrekalender-wp/issues/97)).

## Decision

No focus keyword is set on walks and the Rank Math score is not a goal. The title and meta description of a single walk are built in the plugin from the walk's own data (date, town, organiser, distance, start time), unless an editor wrote one in the Rank Math box. See [frontend.md](../frontend.md#seo-title-and-description).

## Why

Search Console shows Google finds, indexes and understands the walk pages (about 1,190 pages indexed, 0 invalid Event items). The score is an editor checklist. What people see in results, a title without date or place and a description of scraped text, is what is worth improving.

## Do not propose

- Setting a focus keyword on walks, or editing walks to raise the score.
