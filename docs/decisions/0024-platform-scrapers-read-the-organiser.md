# 0024: Platform scrapers read the real organiser from the event page; a platform's name is never the organiser

Decided 7 December 2026 with Petya ([#88](https://github.com/petyaferreira/vandrekalender-wp/issues/88)); branches added 8 December 2026.

## Decision

For a sign-up platform such as Sportstiming, the scraper reads the organiser from the event page: the page's own organiser panel first, the schema.org Event JSON-LD `organizer` second. A page with neither gets no organiser: empty `event_organiser_name` and `event_organiser_url`, no `event_organiser` term. The term, when there is one, is named after the organiser (`Event::PLATFORM_SOURCES`).

Branches of one organisation get the organisation's term, the same rule as for DVL, where every chapter gets Dansk Vandrelaug. "DGI Midtjylland" and "DGI Midt- og Vestsjælland" get **DGI**, "Eventyrsport Events" gets **Eventyrsport** (`Event::ORGANISATION_BRANCHES`, matched as the whole name or the name followed by a space). The event keeps its branch name in `event_organiser_name`. A new organisation with branches is added to that list.

A page that names no organiser keeps an organiser set by hand in wp-admin (added 8 December 2026, [#360](https://github.com/petyaferreira/vandrekalender-wp/issues/360)). The scraper itself still never guesses one, but Petya can look one up elsewhere, for example the Long Lonely Wolf Walk on the hall's own site. A page that names an organiser overrides a hand-set one, because the page is the source of truth for scraped fields.

## Why

Sportstiming sets the organiser of every event to "Sportstiming", but each event is run by a different club or company. Of 35 live pages checked on 7 December 2026, 24 had an "Arrangør" panel and 11 named no organiser in structured data. Only 3 of those 11 name one in the description, each in a different format.

## Do not propose

- Setting the platform's name as the organiser.
- Guessing the organiser from the description text or contact emails.
- A term per branch of one organisation (one for "DGI Midtjylland", another for "DGI Midt- og Vestsjælland"): branches share the organisation's term, as DVL chapters do.
- Merging names of different organisations because they look alike: only names in `Event::ORGANISATION_BRANCHES` are merged.

Branches: a walker looks for "DGI" or "Eventyrsport", not the regional branch, and one organiser page per organisation is what Petya maintains. On 8 December 2026 the live pages named two DGI regions and "Eventyrsport Events".

## Revisit when

A platform offers the organiser as a field in its API or listing, or the share of pages without an organiser makes a manual or parsed fallback worth its cost.
