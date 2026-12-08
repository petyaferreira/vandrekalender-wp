# Data Model

> Source of truth for the `event` custom post type — fields, taxonomies, REST API, and block editor implementation.

---

## Custom Post Type: `event`

Registered in `includes/event/class-event.php`.

- **Slug:** `event` (code always in English — URL slugs translated via Polylang, see `docs/i18n.md`)
- **Public URL slug:** `begivenhed` (Danish default), `event` (English)
- **supports:** `title`, `editor`, `excerpt`, `thumbnail`, `author`, `custom-fields`
- **has_archive:** `false`: the calendar on the front page lists the events, so `/begivenhed/` is a 404 (#176). Event URLs keep the `/begivenhed/` base through the rewrite slug
- **show_in_rest:** `true` — required for block editor and REST API
- **Status `archived`** ([#266](https://github.com/petyaferreira/vandrekalender-wp/issues/266), decision 0018), in `includes/class-archived-walks.php`: not public, so it is out of every list (they all ask for `publish`). Its URL answers 301 to the next occurrence of its series when there is one, else 410 Gone with the 404 page (`Vandrekalender_Event_Past_Events::handle_archived_walk()`). `exclude_from_search` is `false`, so `post_status => 'any'` lookups (scrapers, Facebook importer) still find it: a scraper leaves it archived while the scraped date is before the retention cutoff, and updates and publishes it when the date is inside the window. The Events list shows "Arkiveret (n)" (not under "All"), and the row action "Gendan" publishes the walk again (needs the right to publish). The row action "Fjern nu" ([#268](https://github.com/petyaferreira/vandrekalender-wp/issues/268)) archives one published walk right away, any date and also when "Behold" is ticked, for example when a private guide asks for their walks to be removed early; it asks for confirmation first. Both check the nonce, the capability and the walk's current status in `Vandrekalender_Archived_Walks::handle_status_change()`. A weekly job archives old walks that are not kept (`Vandrekalender_Archive_Job`, [docs/scrapers.md](scrapers.md#archiving-old-walks))
- **Lifecycle of a walk** (decision 0018): **published** → **archived** `RETENTION_MONTHS` (12) months after its `event_date`, unless "Behold" (`event_keep`) is ticked, or earlier by hand with "Fjern nu" → **deleted for good** `Vandrekalender_Purge_Job::ARCHIVE_PURGE_YEARS` (3) years after `event_archived_at`, with its attendees and the files nothing else uses. Until it is deleted, "Gendan" undoes the archiving. Both steps run in the same weekly job, without anyone acting ([docs/scrapers.md](scrapers.md#archiving-old-walks))

---

## Core WordPress Fields

Native WP fields — no custom registration needed.

| Field | Type | Notes |
|---|---|---|
| `post_title` | string | Event name. Used to auto-generate the slug |
| `post_content` | blocks | Full event description. Rich text, images, headings |
| `post_excerpt` | string | Short summary for event cards |
| `post_author` | int | WP user ID of the creator |
| `post_name` | string | URL slug. Auto-generated from `post_title`. æ→ae, ø→oe, å→aa |

---

## Event Details — Post Meta

### `event_date`

| Field | Type | Filter? | Notes |
|---|---|---|---|
| `event_date` | string | ✅ Yes | Date the event takes place. Format: `YYYY-MM-DD`. Use `type: DATE` in `meta_query` for range filtering |

### `event_routes`

Array of route options for the event. Stored as JSON in post meta, in whatever order the editor created them — the frontend sorts by distance ascending, not stored order. Registered as `type: array`.

Each route object:

| Key | Type | Notes |
|---|---|---|
| `distance_km` | float | Distance in kilometres e.g. `30.0` |
| `start_time` | string | Departure time. Format: `HH:MM` |
| `cutoff_time` | int | Maximum allowed completion time in hours e.g. `8` |
| `price` | float | Price in DKK. `0` = free |
| `gpx_id` | string | Attachment ID of the GPX file in the Media Library. Empty string when none. Set by the editor or a scraper |
| `gpx_source_url` | string | The URL on the source site the GPX was downloaded from. Set by scrapers only, to avoid re-downloading on every run. Empty for organiser uploads. Stripped by `Event::strip_gpx_source_url()` from every public response — the core `view`-context REST output (`rest_prepare_event`) and the custom `/vandrekalender/v1/events` endpoints (`class-event-rest-api.php`). Still present in `edit` context so the block editor round-trips it on save without erasing it |
| `gpx_name` | string | Original GPX filename, for display and the download link. Set by the editor or a scraper |

Example:

```json
[
  { "distance_km": 30.0, "start_time": "08:00", "cutoff_time": 8, "price": 0, "gpx_id": "", "gpx_source_url": "", "gpx_name": "" },
  { "distance_km": 50.0, "start_time": "06:00", "cutoff_time": 12, "price": 250, "gpx_id": "", "gpx_source_url": "", "gpx_name": "" }
]
```

Route display name is derived at render time — never stored: `{post_title} {distance_km} km` e.g. "Mammutmarch 50 km".

### `is_free` (derived — **not** a stored meta field)

`is_free` is **not** post meta and is never written to the database. It is computed on the fly by `Vandrekalender_Event_Rest_Api::is_event_free()`: an event is free only when the cheapest price recorded in `event_routes` is `0`. A route with no numeric price (empty, missing, or text such as "gratis") records nothing and is skipped, so an event where no route has a price is **not** free: its price is unknown. The cards, calendar day list, map popup and info card show "Pris ikke oplyst" (`Price not listed`) for it, the REST `price_from` is `null`, and the "Free only" filter leaves it out (the opposite filter, `is_free=false`, returns it, because it is not free) (`cheapest_price()` returns the cheapest recorded price or `null`; the JSON-LD `offers` use it too, and are left out when it is `null`). Exposed in REST responses and consumed by the free/paid toggle filter, which runs in PHP after the query (price lives inside the routes JSON, so it cannot be a SQL `meta_query`).

---

## Event Location — Post Meta

Address input in the editor uses **Adressevælger** (`adressevaelger.dk`, Klimadatastyrelsen), the official Danish address register. It replaced DAWA, which shut down on 1 October 2026 (see `docs/history/dawa-migration-plan.md`). Free, but every call needs a token (`VANDREKALENDER_ADRESSEVAELGER_TOKEN`, see `docs/deployment.md` → Address search token).

The editor searches `/husnumre/soeg` while the user types, then fetches `/husnumre/{id}` for the picked house number. That lookup returns coordinates in **EPSG:25832** (UTM 32N, metres), which the editor converts to WGS84 latitude/longitude with our own helper `resources/event-meta-fields/utm-to-latlng.js` before saving (see *Coordinate conversion* below), and a four-digit municipality **code** (e.g. `0101`), which is mapped to its name with the static list in `data/municipalities.json`.

`data/municipalities.json` is the **single source** for municipalities: code → `{ name, region }` for the 98 municipalities plus Christiansø (codes and names from Danmarks Statistik, the same names already stored on existing events). The editor uses it for code → name, and `Event::municipality_region_map()` builds its name → region lookup from the same file, so the two can never drift apart. To change a municipality or its region, edit only this file.

The scrapers use the same service server-side (`Vandrekalender_Geocoder`, see `docs/scrapers.md` → Geocoding), with the same coordinate conversion and municipality list.

### Coordinate conversion (UTM 32N → latitude/longitude)

Adressevælger returns positions as EPSG:25832 (ETRS89 / UTM zone 32N) metres, e.g. Helgolandsgade 3 is `x=723913.84, y=6175420.05`, while `event_lat` / `event_lng` are degrees. The conversion is **our own helper**, not a library:

- **Why not `proj4`:** the first version of the migration used the `proj4` npm package. It supports every projection and coordinate format, and it grew the editor script from 13 KiB to 147 KiB to do one conversion. The helper is about 25 lines and keeps the script under 20 KiB.
- **Formula:** inverse transverse Mercator with Krüger's series on the GRS80 ellipsoid (zone 32: central meridian 9°E, scale 0.9996, false easting 500 000 m). ETRS89 and WGS84 differ by under a metre, so the result is used as WGS84 directly. Values are rounded to 7 decimals (about 1 cm).
- **Checked:** against `proj4` for real Adressevælger addresses in Copenhagen, Rønne, Christiansø, Skagen, Thisted, Esbjerg, Sønderborg and Gedser. Every result was within 1 cm, and the difference is the 7-decimal rounding. Christiansø is the furthest point from the zone's central meridian, where the error would be largest.
- **Shared with the server:** the server-side geocoder uses the same formula, ported line for line to PHP in `includes/class-utm-converter.php`, so the editor and the scrapers always produce the same coordinates for the same address (checked: identical for 8 addresses across Denmark, Christiansø included). Change one, change both.

**Reference coordinates.** Both helpers must return exactly these values (7 decimals) for these Adressevælger points. Check them after any change to either file:

| Address | x (EPSG:25832) | y (EPSG:25832) | lat | lng |
|---|---|---|---|---|
| Helgolandsgade 3, 1653 København V | 723913.84 | 6175420.05 | 55.6728586 | 12.5610342 |
| Store Torv 1, Rønne, 3700 Rønne | 863465.13 | 6121042.35 | 55.1024714 | 14.6997173 |
| Christiansø 1, 3760 Gudhjem | 892312.50462501 | 6147899.35579871 | 55.3204708 | 15.1865207 |
| Sct. Laurentii Vej 1, 9990 Skagen | 595138.28 | 6399237.37 | 57.7251950 | 10.5974043 |
| Tordenskjoldsgade 1, 6700 Esbjerg | 464480.46 | 6147034.66 | 55.4681724 | 8.4381703 |
| Rådhustorvet 1, 6400 Sønderborg | 550624.6983165281 | 6084992.801707251 | 54.9093796 | 9.7896298 |
| Stationsvejen 1, 4874 Gedser | 689333.59 | 6051481.81 | 54.5753310 | 11.9293575 |
| Storegade 1, 7700 Thisted | 481220.7 | 6312394.91 | 56.9547821 | 8.6912387 |

```bash
# PHP
./wp.sh eval 'print_r( Vandrekalender_Utm_Converter::to_lat_lng( 723913.84, 6175420.05 ) );'
# JS (from wp-content/plugins/vandrekalender-events)
cp resources/event-meta-fields/utm-to-latlng.js /tmp/utm.mjs && node -e "import('/tmp/utm.mjs').then(m => console.log(m.utmToLatLng(723913.84, 6175420.05)))"
```


| Field | Type | Required | Filter? | Notes |
|---|---|---|---|---|
| `event_place_name` | string | — | — | Optional human-readable name e.g. `Dyrehaven` or `Silkeborg Sti ved parkeringen`. Shown on event cards. Falls back to `event_municipality`, then to the coordinates as "GPS 55.67286° N, 12.56103° Ø" (`Event::coordinates_label()`, also used in the info card and join emails) |
| `event_address` | string | ✅ | — | Full validated address string e.g. `I G Smiths Alle 12, 2650 Hvidovre`. Set via Adressevælger search |
| `event_lat` | float | ✅ | ✅ (map) | Latitude. Derived from the picked address. Used for map pins in the map view. Proximity search: [#42](https://github.com/petyaferreira/vandrekalender-wp/issues/42) |
| `event_lng` | float | ✅ | ✅ (map) | Longitude. Derived from the picked address. Used for map pins in the map view. Proximity search: [#42](https://github.com/petyaferreira/vandrekalender-wp/issues/42) |
| `event_location_approximate` | boolean | — | — | `true` when `event_lat`/`event_lng` only place the walk roughly: a scraper had no exact meeting point (Opdag Verden: a point on the route, or the centre of the region; Mammut and Sportstiming: the centre of the postcode area when the geocoder does not know the street; see `docs/scrapers.md`). The map still shows the pin, but `Event::coordinates()` treats it as missing, so there is no "GPS …" label, directions go to the place name instead, and the JSON-LD has no `geo`. The editor sets it to `false` whenever someone sets the location by hand. Default `false` |
| `event_municipality` | string | ✅ | — | Municipality name e.g. `Hvidovre`. Derived from the picked address (code mapped through `data/municipalities.json`). Used internally to assign `event_region` taxonomy term. Fallback display value on cards if `event_place_name` is not set. There is no municipality filter |

### Proximity Search (not built)

When a user searches "Valby", it is geocoded to coordinates, then a custom SQL haversine query finds events within a given radius using `event_lat` / `event_lng`. Standard `meta_query` cannot do this. Not built: [#42](https://github.com/petyaferreira/vandrekalender-wp/issues/42).

---

## Media

| Field | Type | Required | Notes |
|---|---|---|---|
| Featured image | WP native | — | Standard WP featured image (`post_thumbnail`). Shown on event page and event cards. If not set, a placeholder image is shown — handled in the theme template |
| Additional images | WP native | — | Editors add extra images via native WP Gallery block inside `post_content`. No separate meta field — keeps display consistent across all events |

---

## Organiser — Taxonomy & Post Meta

### `event_organiser` Taxonomy

One term per organisation (Dansk Vandrelaug, Mammutmarch, Opdag Verden). Built in [#32](https://github.com/petyaferreira/vandrekalender-wp/issues/32); see the Taxonomies section below.

### `organiser` post type (the organiser's page)

See [Custom Post Type: `organiser`](#custom-post-type-organiser).

### Post Meta

| Field | Type | Required | Notes |
|---|---|---|---|
| `event_keep` | boolean | — | "Keep" (Danish "Behold"): `true` means the walk is never archived automatically ([#37](https://github.com/petyaferreira/vandrekalender-wp/issues/37), plan: `docs/history/past-walks-retention-plan.md`). Set with a checkbox in the editor sidebar. Default `false`. The events list has no column for it, only a "Due for removal" filter: published walks with `event_date` before `Vandrekalender_Past_Walks::retention_cutoff()` (today minus `RETENTION_MONTHS` months) and `event_keep` not true (a walk without a date is never due). The weekly archive job selects the same walks ([docs/scrapers.md](scrapers.md#archiving-old-walks)) |
| `event_archived_at` | string (`Y-m-d`) | — | The day the walk got the `archived` status (site timezone), set and cleared by `Vandrekalender_Archived_Walks::track_archived_at()`. `Vandrekalender_Purge_Job` deletes the walk 3 years after it ([#269](https://github.com/petyaferreira/vandrekalender-wp/issues/269)); a walk without it is never deleted. Not in REST |
| `event_organiser_name` | string | — | Organiser display name, also when the event has an `event_organiser` term: a DVL walk shows its chapter ("DVL Herning Ikast") and belongs to the Dansk Vandrelaug term. For manually created events defaults to the WP author's `display_name`. For scraped events set by the scraper from the source data |
| `event_organiser_url` | string (url) | — | Organiser's website or Facebook page |
| `event_organiser_email` | string (email) | — | Contact email. Admin only — never displayed publicly |

---

## Scraping — Post Meta

All scraping fields are admin only — never visible to event creators or the public.

| Field | Type | Required | Notes |
|---|---|---|---|
| `event_source` | string (enum) | — | `manual`, `scraped`, or `facebook` (imported via **Events → Add from Facebook**). Indicates how the event was created. Useful for filtering in WP admin |
| `event_source_url` | string (url) | ✅ (scraped) | Original URL scraped from. Used for deduplication — scraper skips if URL already exists |
| `event_source_name` | string | — | Human-readable source label e.g. `DVL.dk` or `Mammutmarch`. Shown in WP admin instead of raw URL |
| `event_scraped_at` | string (datetime) | — | Timestamp of last successful scrape. Useful for identifying stale events |
| `event_claimed` | boolean | — | Whether the organiser has claimed this event. Default: `false` |
| `event_claimed_by` | int | — | WP user ID of the organiser who claimed the event |
| `event_claimed_at` | string (datetime) | — | Timestamp when the event was claimed |
| `event_claim_token` | string | — | Single-use random token emailed to the organiser during the claim flow. Cleared after successful claim |
| `event_claim_token_expires` | string (datetime) | — | Expiry timestamp for the claim token. Token is invalid after 48 hours |
| `event_series_key` | string | — | `sanitize_title( event_source_name . ' ' . base_title )`, set on every scraped, unclaimed event. Groups recurring occurrences of the same walk (e.g. DVL's weekly walks) so a past occurrence can 301-redirect to the next upcoming one instead of being drafted. Empty for manually created and claimed events — they are never redirected. See `docs/history/past-events-brief.md` |

### Claim Flow

1. Organiser clicks "Claim this event" on the event page and enters their email
2. System checks that the email domain matches the domain in `event_source_url` — e.g. only a `@mammutmarch.dk` email can claim an event scraped from `mammutmarch.dk`. Request is rejected if domains don't match
3. A unique token is generated, stored in `event_claim_token` with a 48-hour expiry in `event_claim_token_expires`, and emailed to the organiser
4. Organiser clicks the link in the email — system validates the token is correct and not expired
5. On success: `event_claimed = true`, `event_claimed_by` and `event_claimed_at` set, token fields cleared
6. From this point the scraper will not overwrite the event — the base class skips claimed events

---

## Custom Post Type: `organiser`

An organiser's public page, one per `event_organiser` term ([decision 0008](decisions/0008-organiser-pages-as-post-type.md)). Registered in `includes/organiser/class-organiser.php`.

- **URL:** `/arrangoerer/<post-slug>/`; the post type archive `/arrangoerer/` is the overview. Not translated: Danish only.
- **supports:** `title`, `editor`, `thumbnail` (the logo), `excerpt`, `revisions`, `custom-fields`
- **show_in_rest:** `true`. `query_var` is `false`, so `?organiser=<slug>` stays the front page's filter and is not read as a request for an organiser post.
- **Capabilities:** own set (`edit_organisers`, `publish_organisers`, …), granted to administrators only in `Vandrekalender_Roles`. Organisations editing their own page: [#86](https://github.com/petyaferreira/vandrekalender-wp/issues/86).

| Meta key | Type | Notes |
|---|---|---|
| `organiser_term` | int | The `event_organiser` term the page is about. Set in the editor's Organiser panel. Needed to publish (or schedule, or make private): without it the save fails with `vandrekalender_organiser_term_missing` (400); a draft can wait. One page per term: saving a second post with the same term (any status but trash) fails with `vandrekalender_organiser_term_taken` (409), an unknown term with `vandrekalender_organiser_term_invalid` (400). The check runs only on REST saves (the block editor), not on WP-CLI or `wp_insert_post()`, not when a trashed page is restored, and not atomically: two saves at the same moment can both pass. Enough while only admins edit; revisit in [#86](https://github.com/petyaferreira/vandrekalender-wp/issues/86). Admins only |
| `organiser_official` | bool | Shows the "Officiel arrangør" badge. Admins only |

**Links.** `get_term_link()` on an `event_organiser` term returns the published page linked to it, else `/?organiser=<term-slug>`. A request for `/arrangoerer/<slug>/` with no published page, where `<slug>` is a term slug, redirects (302, since a page may be published there later) to `/?organiser=<slug>`, so the term archive URLs from before the post type keep working.

---

## Taxonomies

### `event_organiser`

One term per organisation, e.g. **Dansk Vandrelaug** for every DVL chapter. No archive of its own (no rewrite, not publicly queryable): a term's link is its organiser page when one is published, else the front page filtered by it (`/?organiser=<term-slug>`); see [Organiser pages](#custom-post-type-organiser). Shown as a column and a dropdown filter on the admin Events list (the `event_organiser=<slug>` query var still works in wp-admin; front-end code queries with `tax_query`).

- **Scraped events:** `upsert_event()` sets the term on every run from `event_source_name`, for the sources in `Event::ORGANISER_SOURCES` (the term has the source's name). Sources in `Event::PLATFORM_SOURCES` (Sportstiming, a sign-up platform for many organisers) get a term named after the event's own `event_organiser_name`, trimmed, and none when that is empty. When the page names no organiser, an `event_organiser_name` (and URL) set by hand in wp-admin is kept and gives the term (`Event::keeps_stored_organiser()`, [#360](https://github.com/petyaferreira/vandrekalender-wp/issues/360)); the platform's name is never the organiser ([#88](https://github.com/petyaferreira/vandrekalender-wp/issues/88), [decision 0024](decisions/0024-platform-scrapers-read-the-organiser.md)). Branches of one organisation share its term, as DVL chapters share Dansk Vandrelaug: an organiser name in `Event::ORGANISATION_BRANCHES` or starting with one of them and a space gets that organisation ("DGI Midtjylland" → DGI, "Eventyrsport Events" → Eventyrsport). Other names are not merged, but terms match case-insensitively by slug ("Over Stok og sten" and "Over stok og sten" are one term). Other sources get none. `wp vandrekalender backfill-organiser [--dry-run]` sets it on events scraped before the taxonomy existed, and lists manual and Facebook events without one. It also clears `event_organiser_name` and `event_organiser_url` on platform events scraped before #88 that name the platform as organiser: past walks are never scraped again, so they would show "Sportstiming" for good (`Event::is_platform_as_organiser()`). A platform event with no organiser then reads it from its own page (`Vandrekalender_Scraper_Sportstiming::organiser_from_page()`, one fetch per page per run, also with `--dry-run`, so a page that names no organiser is fetched again on the next run; a page that fails to load is a warning and counted in the summary), so past walks get their real organiser and term ([#355](https://github.com/petyaferreira/vandrekalender-wp/issues/355)).
- **Other events:** only admins assign it (`assign_terms` needs `manage_categories`), in the **Organisation** field of the editor's Organiser panel (the default taxonomy panel is hidden). Organisations with members who share events: [#86](https://github.com/petyaferreira/vandrekalender-wp/issues/86).

### `event_region`

5 Danish regions. Auto-assigned on save by mapping the municipality name to its region. The mapping lives in `data/municipalities.json` (see Event Location above), matched case-insensitively.

| Term | Slug |
|---|---|
| Hovedstaden | `hovedstaden` |
| Sjælland | `sjaelland` |
| Syddanmark | `syddanmark` |
| Midtjylland | `midtjylland` |
| Nordjylland | `nordjylland` |

Used as the primary location filter on the frontend. There is no municipality-level filter.

### `event_length`

Auto-assigned on save from all `distance_km` values in `event_routes`. An event with routes of 8 km and 30 km gets both `short` and `medium` terms. Kept as a taxonomy so distance filtering is a fast SQL query rather than PHP-level JSON iteration.

| Term | Slug | Range |
|---|---|---|
| Short | `short` | 0–10 km |
| Medium | `medium` | 10–25 km |
| Long | `long` | 25+ km |

---

## Filter Bar Summary

All filters for the frontend event listing. Each filter maps to either a meta field or a taxonomy term query.

| Field | Filter type | Notes |
|---|---|---|
| `event_date` | Date range picker | Presets: This weekend, This month, Next 3 months. Uses `meta_query` with `type: DATE` |
| `event_length` | Pills / checkboxes | Short / Medium / Long. Multiple selectable. Taxonomy query |
| `event_region` | Dropdown | 5 Danish regions. Taxonomy query |
| `event_organiser` | Dropdown | Organisers with at least one upcoming event. Taxonomy query |
| `is_free` | Toggle | Show free only / show all. Derived from `event_routes` prices, filtered in PHP (not a meta query) |

### Not built

| Field | Filter type | Notes |
|---|---|---|
| `event_lat` / `event_lng` | Proximity search | Find events within X km of a searched location. Requires haversine SQL query. [#42](https://github.com/petyaferreira/vandrekalender-wp/issues/42) |

---

## REST API

Base namespace: `vandrekalender/v1`

### Filter params

`GET /events/count` and `GET /events/locations` share these params. The cards block and the calendar's day list do not use the REST API: they render on the server ([frontend.md](frontend.md)).

**Filter params:**

| Param | Type | Maps to |
|---|---|---|
| `date_from` | string (YYYY-MM-DD) | `event_date` meta, `>=`. Defaults to today when neither date param is given, so all views show upcoming events only. An explicit past `date_from` still returns past events |
| `date_to` | string (YYYY-MM-DD) | `event_date` meta, `<=` |
| `length` | string | `event_length` taxonomy slug e.g. `short` |
| `region` | string | `event_region` taxonomy slug e.g. `midtjylland` |
| `organiser` | string | `event_organiser` taxonomy slug e.g. `dansk-vandrelaug`, comma-separated for several |
| `is_free` | boolean | Derived from `event_routes` prices (computed in PHP, not a meta field) |
| `lang` | string | `da` or `en`. Passed to Polylang via `WP_Query` `lang` arg |

---

### `GET /events/count`

Returns the number of published events matching the [filter params](#filter-params) (`date_from`, `date_to`, `region`, `organiser`, `length`, `is_free`), including the same upcoming-only default when no date range is given. Used by the `[vk_filtered_count]` shortcode.

**Response shape:**

```json
{ "count": 26 }
```

---

### `GET /events/locations`

Returns **all** matching events (same [filter params](#filter-params) and upcoming-only default, no pagination) as a slim map-pin payload: `id`, `title`, `permalink`, `date`, `lat`, `lng`, `distances_km`, `price_from`, `is_free`. Powers the map view — pins need every event but only the popup line, so this skips description rendering entirely (~130 KB for 500+ events). Events without usable coordinates (unset or 0/0) are excluded server-side.

---

## Attendees — custom table `wp_event_attendees`

Backs the "Jeg kommer" join button. One row per join, **not** a list in post meta: two people pressing the button in the same second would each read the same meta array and write it back, and the second write would silently drop the first person.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned, AI | Primary key |
| `event_id` | bigint unsigned | Event post ID |
| `user_id` | bigint unsigned | WordPress user ID |
| `joined_at` | datetime | UTC |

`UNIQUE KEY event_user (event_id, user_id)` is what actually prevents double joins — `Vandrekalender_Event_Attendees::add()` uses `INSERT IGNORE` and reports whether a row was really created, and only a genuinely new join sends the emails. A second key on `user_id` covers the future "my walks" list.

Created by `Vandrekalender_Event_Attendees::maybe_install_table()` through `dbDelta`, gated on the `vandrekalender_attendees_schema_version` option — the same versioned-option pattern as the roles setup, because deploys are a file sync and an activation hook never runs again.

**Joinable events only.** `Vandrekalender_Event_Attendees::is_joinable()` requires `post_status = publish` and `event_source` of `manual` (or empty, for rows that predate the meta default). Scraped and Facebook-imported events are run by external organisers who never see our attendee list, so they keep their "book with the organiser" link instead. Filterable via `vandrekalender_event_is_joinable`.

### `POST` / `DELETE /events/{id}/join`

Signs the **current user** up for an event, or cancels their sign-up. Both require a logged-in user (`X-WP-Nonce` with the `wp_rest` nonce).

`POST` returns 403 `vandrekalender_event_not_joinable` if the event does not accept sign-ups, or 403 `vandrekalender_event_own` if the current user is the event's organiser (they run the walk, they do not attend it). It is idempotent — joining twice returns `created: false` and sends no second email.

```json
{ "attending": true, "created": true, "count": 4 }
```

`DELETE` deliberately has **no** joinable check: if an event stops accepting sign-ups, the people already on the list must still be able to get off it. It sends no email (see the open question in `docs/authentication.md`).

```json
{ "attending": false, "removed": true, "count": 3 }
```

Only used once JavaScript has taken over. The no-JS and logged-out paths go through `admin-post.php?action=vk_join_event`, where a single handler toggles in whichever direction applies; see `docs/authentication.md`.

---

## Block Editor Implementation

All custom fields are added as panels in the block editor sidebar via `PluginDocumentSettingPanel`. The post content area is left free for the event description and images.

### Event Details panel

File: `resources/event-meta-fields/index.js`

| Field | UI component | Notes |
|---|---|---|
| `event_date` | `DatePicker` | Stores as `YYYY-MM-DD` |
| `event_routes` | Custom add/edit/remove list | Each route has `distance_km`, `start_time`, `cutoff_time`, `price`, and an optional GPX file (`MediaUpload`, `allowedTypes={['application/gpx+xml']}`) that sets `gpx_id`/`gpx_name`. `gpx_source_url` has no UI — set by scrapers only, round-tripped unchanged by `normalizeRoutes()` on Upload/Replace. Remove clears all three, including `gpx_source_url`. Scrapers skip claimed events; on an unclaimed scraped event the next scrape attaches the source's file again, like every other scraped field (see `docs/scrapers.md` → GPX files). Display name derived at render time as `{post_title} {distance_km} km` |
| `is_free` | Read-only derived display | Computed from route prices at read time — not stored, not editable |

### Location panel

| Field | UI component | Notes |
|---|---|---|
| `event_place_name` | `TextControl` | Optional, free text |
| `event_address` | `TextControl` with Adressevælger search | Picking a house number looks it up and populates `event_lat`, `event_lng`, `event_municipality` automatically. Picking a street only searches again with the street text, so its house numbers are listed. A failed search shows "Address search is unavailable"; a missing token shows "Address search is not configured" |
| `event_lat`, `event_lng` | `TextControl` (single "Coordinates" field) | Shows the stored pair as `lat, lng`. Auto-filled when an address is chosen. Accepts a pasted `lat, lng` pair (e.g. from a Facebook event page): the pasted coordinates are stored **as-is** for the map pin. When the pasted point is more than 25 m from the stored one (or there is no address yet), the **nearest address and its municipality** are looked up (`GET /vandrekalender/v1/geocode/reverse`, Datafordeler, see `docs/scrapers.md` → Geocoding) and replace the old ones, so the card and the region match the pin. Within 25 m it counts as the same spot (e.g. the same coordinates with fewer decimals) and the address is kept, as it is when the address is text the user typed with no stored point; then only a missing municipality is filled. While looking up, the panel says "Looking up the nearest address…". If the lookup fails, the pin is still saved and a message says so; the frontend then shows the coordinates as "GPS …" with directions to them. Emptying the field sets both coordinates to 0 |
| `event_municipality` | Hidden | Derived from the picked address — shown as a muted note under the fields. If the address has a municipality code that is not in `data/municipalities.json` (only possible after a municipal reform), a yellow warning appears right under the Address field with a "Municipality" dropdown of all names, so the editor can choose it and the region is still assigned. Add the new code to the JSON file when this happens |

### Organiser panel

To be built.

| Field | UI component | Notes |
|---|---|---|
| `event_organiser_name` | `TextControl` | Defaults to WP author display name |
| `event_organiser_url` | `TextControl` | URL input |
| `event_organiser_email` | `TextControl` | Admin only — not shown on frontend |

### Taxonomy panels

`event_region` and `event_length` are auto-assigned on save and should not be manually editable by editors. Their default WP taxonomy panels in the sidebar should be hidden.
