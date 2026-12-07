# 0024: Platform scrapers read the real organiser from the event page; a platform's name is never the organiser

Decided 7 December 2026 with Petya ([#88](https://github.com/petyaferreira/vandrekalender-wp/issues/88)).

## Decision

For a sign-up platform such as Sportstiming, the scraper reads the organiser from the event page: the page's own organiser panel first, the schema.org Event JSON-LD `organizer` second. A page with neither gets no organiser: empty `event_organiser_name` and `event_organiser_url`, no `event_organiser` term. The term, when there is one, is named after the organiser (`Event::PLATFORM_SOURCES`).

## Why

Sportstiming sets the organiser of every event to "Sportstiming", but each event is run by a different club or company. Of 35 live pages checked on 7 December 2026, 24 had an "Arrangør" panel and 11 named no organiser in structured data. Only 3 of those 11 name one in the description, each in a different format.

## Do not propose

- Setting the platform's name as the organiser.
- Guessing the organiser from the description text or contact emails.
- An alias table that merges names that differ ("Eventyrsport" and "Eventyrsport Events").

## Revisit when

A platform offers the organiser as a field in its API or listing, or the share of pages without an organiser makes a manual or parsed fallback worth its cost.
