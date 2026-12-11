# Past walks page for allevandreture.dk: build spec

Split out of the [organiser page spec](../organiser-page/organiser-page-spec.md) (28 October 2026). Design files in this folder: `Tidligere.dc.html` (mobile) and `TidligereDesktop.dc.html` (desktop). Build issue: [#176](https://github.com/petyaferreira/vandrekalender-wp/issues/176); retention: [#37](https://github.com/petyaferreira/vandrekalender-wp/issues/37).

**Where the design files differ from the build** (checked 11 December 2026, [#379](https://github.com/petyaferreira/vandrekalender-wp/issues/379)). The design files are not updated; this spec and [docs/frontend.md](../../frontend.md#past-walks-page) describe the build:

* They show a breadcrumb "Kalender / Tidligere ture". The page has none: it is a top-level page.
* They show month chips with gaps, linking to month pages, inside the filter box. The build has no month pages; "Spring til måned" is its own block below the filters, always 6 months, and a chip sets the date filters.
* Length labels: they say "Kort (0 til 10 km)", the build says "Kort (0–10 km)" (the shared Event Filters block).
* Button: they say "Vis flere ture", the build says "Vis flere vandreture" (the same string as the calendar's Event Cards).
* They show only the filters, the list and the call to action. The built page also has a page hero with a photo, "How It Works" and an FAQ ("Om arkivet").

## 1. Past walks page (Tidligere ture)

Design files: `Tidligere.dc.html` (mobile) and `TidligereDesktop.dc.html` (desktop). Same theme.json tokens as [the organiser page spec, section 1b](../organiser-page/organiser-page-spec.md#1b-design-tokens-use-the-existing-themejson-only), nothing new. The month headings on mobile use the theme size extra-large (24px) and the walk title uses the theme size medium (18px).

Purpose: a plain archive for people who want to find a walk that already happened. It is a list, not a second calendar. Do not build a calendar view or a map view for this page.

* **URLs:** `/tidligere-vandreture/` is the archive, and the only page. "Vis flere vandreture" links to `?side=2`, `?side=3`, … (the calendar list's cumulative parameter, so no extra URL rules; decided 28 October 2026). There are no month pages: a month is the archive with `date_from` and `date_to` set ([#198](https://github.com/petyaferreira/vandrekalender-wp/issues/198)).
* **No tabs** (decided 2 November 2026: the "Kommende ture" / "Tidligere ture" tabs in the first design were a mistake). From the top: a page hero (H1, intro, "Se kommende ture ›", photo), the filters, "Spring til måned", the results, "How It Works", an FAQ ("Om arkivet") and the call to action ([setup](../../frontend.md#past-walks-page)).
* **List:** grouped by month, newest first, with the month name and number of walks in each group header (counted over the whole filtered list). Each row shows date, walk name, place, region, distance and organiser name (links to the organiser page, or to the filtered calendar when the organiser has none). No images, no price chips, no "Gratis" label.
* **Desktop row:** grid with columns date, walk and organiser, place, distance, region. **Mobile row:** stacked, date on top, then name, then place and region, then a distance chip and the organiser link.
* **Row link:** the walk name links to the walk page when the walk page still exists. Otherwise it is plain text.
* **Filters:** the calendar's Event Filters block, set to Past (decided 2 November 2026): region, organiser, length ("Kort (0–10 km)", "Mellem (10–25 km)", "Lang (25+ km)"), from and to date, free only, and reset. No search. Region and organiser only offer values with a walk in the window, and the dates stay inside it. Filters change the list without changing the canonical URL.
* **"Spring til måned":** the Month Quick Filter block below Event Filters ([#198](https://github.com/petyaferreira/vandrekalender-wp/issues/198)). Always 6 chips: this month and the 5 before, newest first, never older than the retention window. A chip is a link that sets `date_from` and `date_to` to that month and keeps the other filters; clicking the current month's chip again clears the dates. The chips do not depend on the filters, so a month with no matching walk still has a chip and shows the empty list.
* **Empty months in the list:** a month only appears as a group in the list if at least one walk matches the current filters.
* **"Vis flere vandreture"** (decided 2 November 2026, replacing "Nyere" / "Ældre" pages): 10 walks, then 10 more with each click, under "Viser 10 af 212 ture". It is a link, so it works without JavaScript; there is no button once every walk is shown.
* **Count line:** "212 afholdte ture matcher dine valg", counted over the filtered list.
* **Call to action at the bottom:** "Lyst til at gå selv?" with a button to the upcoming walks.
* **Organiser page link:** the "Se flere tidligere ture" link on an organiser page goes to `/tidligere-vandreture/?organiser={slug}` (decided 28 October 2026: the same `organiser` parameter as the calendar filters).

Meta and headings:

* Archive title: `Tidligere vandreture i Danmark | Alle Vandreture`
* Archive meta: `Se vandreture, der allerede er afholdt de seneste 12 måneder: dato, sted, længde og arrangør.`
* One H1, "Tidligere vandreture". Month group headings are H2.
* No breadcrumb: the page is a top-level page like Om os (decided 28 October 2026). A past event's breadcrumb does go through it: "Kalender / Tidligere ture / Title".

Indexing:

* The archive is indexable and in the sitemap.
* Filtered URLs (`?region=`, `?organiser=`, `?length=`, the dates, `?is_free=`) and `?side=` URLs are noindex, follow, and canonical to the clean URL (`Vandrekalender_Past_Walks`).
* Do not add Event markup for the archive list. Event markup belongs on the walk pages.

## 2. Retention: walks older than 12 months

The site archives walks 12 months after they happen and deletes them 3 years after that. Treat 12 as a single setting (RETENTION_MONTHS). The intro on the archive page and its Rank Math description say "de seneste 12 måneder" as plain text, so edit them by hand if the value changes.

What removal does to SEO: an archived walk answers 410, so it drops out of Google at archiving, not at the final deletion 3 years later. Removed pages drop out of Google and lose their search traffic and links, but that does not lower the ranking of the rest of the site. The risks are lost traffic from walks that still rank, and organiser pages that become thin. So do the removal carefully:

* **Weekly job** finds walks older than RETENTION_MONTHS and lists them as candidates.
* **Keep flag:** before removal, check Google Search Console (clicks in the last 12 months) and backlinks. A walk with traffic or links gets a "behold" flag and is skipped. This check can be manual at first, but the flag must exist in the data model.
* **Removal:** set the walk status to archived. The walk URL returns 410 Gone (404 is acceptable if 410 is hard to do). Do not redirect old walks to the front page, because Google treats that as a soft 404.
* **Redirects:** an archived recurring walk keeps the existing 301 to its next upcoming occurrence. No other 301s for now (decided 10 November 2026); never redirect to the front page.
* **Delete later:** archived walks are deleted 3 years after they were archived, with their images and GPX files, but only files nothing else uses.
* **Cleanup:** remove archived walks from the XML sitemap, the archive lists, the organiser pages' "Tidligere ture", and from the derived counts. Fix internal links to the removed URL.
* **"Spring til måned"** only shows months inside the window.
* **Organiser pages:** after removals, an organiser may have no upcoming and no past walks. Follow [the organiser page spec, section 6](../organiser-page/organiser-page-spec.md#6-indexing-rules): keep the page indexable when it has about text, show the zero state, and set noindex, follow when it has neither text nor walks.
* **Early removal:** private guides can ask for their walks to be removed earlier. Support a manual "fjern nu" action in the admin.
* **Default decision:** no text only archive rows beyond 12 months. Add that later only if Search Console shows the old pages still matter.

Decided (28 October 2026, [#37](https://github.com/petyaferreira/vandrekalender-wp/issues/37#issuecomment-6465222423)): only the flag on each walk, off by default, with a "Due for removal" filter in the Events list. The planned "Behold" column was dropped on 23 November 2026: it was empty for almost every walk. Removal runs without anyone acting; checking Search Console is optional.

Decided (10 November 2026, [#37](https://github.com/petyaferreira/vandrekalender-wp/issues/37#issuecomment-6791819009)): archive first and delete 3 years later, as above. No new 301s for now: only an archived recurring occurrence keeps its existing redirect to the next occurrence. There are no month pages: "Spring til måned" sets the date filters instead ([#198](https://github.com/petyaferreira/vandrekalender-wp/issues/198)). Why archive first: [decision 0018](../../decisions/0018-past-walks-archived-then-purged.md). Steps: [docs/history/past-walks-retention-plan.md](../../history/past-walks-retention-plan.md).

## 3. Definition of done

* The Tidligere ture archive renders as described in section 1, works without JavaScript, and has the meta, canonical and noindex rules from section 1.
* The 12 month removal job runs, respects the "behold" flag, returns 410 for removed walks, and cleans sitemap, lists and counts.
