# 0025: Rank Math Analytics' page list is kept current by calling Rank Math's own Watcher for every saved event and organiser page

Decided 9 December 2026 ([#366](https://github.com/petyaferreira/vandrekalender-wp/issues/366)).

## Decision

`Vandrekalender_Rank_Math_Analytics` calls `\RankMath\Analytics\Watcher::get()->update_post_info()` on `wp_after_insert_post` for every event and organiser page, in every context (wp-admin, REST, cron, WP-CLI). It skips when Rank Math is not loaded, its Analytics module is off or no Google account is connected. If one of the Rank Math classes it calls is missing, it writes the cause and the fix to the server log.

## Why

Rank Math deletes the Search Console data and URL inspections of pages that are not on its page list (`rank_math_analytics_objects`), and it only updates that list in wp-admin. Scraped events never reached it, so Rank Math Analytics showed only old pages (#349). The Watcher is the same code Rank Math runs in wp-admin and in its "Rebuild Index for Analytics" tool, so the rows we add are exactly the rows Rank Math would add: the permalink, the SEO fields, the indexable flag, and removal of a post that is no longer published.

## Do not propose

- Writing to `rank_math_analytics_objects` ourselves: we would copy Rank Math's column logic and fall out of step with it on every update.
- Force-loading Rank Math's Analytics module outside wp-admin: it also loads its admin screens, AJAX and notices, which do not belong in cron.
- Turning off Rank Math's cleanup of data for pages not on the list: the cleanup is right for pages that are really gone, and the list is still needed for Rank Math's per-page reports.
- A scheduled "Rebuild Index for Analytics": it empties the list first, so the data is missing until it finishes, and new events still wait for the next run.

## Revisit when

A Rank Math update renames or removes `RankMath\Helper`, `RankMath\Google\Authentication` or `RankMath\Analytics\Watcher` (the server log says so), or Rank Math starts updating its page list outside wp-admin itself.
