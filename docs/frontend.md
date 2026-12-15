# Frontend

> Source of truth for blocks, templates, filters, and the calendar UI.

Design references: [design/](design/index.md).

---

## Where frontend code lives (plugin)

One rule: **our own JS and CSS goes through the build.** Its version is then the build's content hash (`index.asset.php`), so a changed file gets a new URL after a deploy and browsers don't keep a cached old copy.

| Folder | What | Build? |
|---|---|---|
| `blocks/` | Gutenberg block sources (block.json, edit.js, view.js, style.scss) | Yes → `build/blocks/`, registered from there |
| `resources/` | Non-block scripts: the editor sidebars (event-meta-fields, organiser-fields) and the `[vk_filtered_count]` frontend script (filtered-count). Each one is an entry in `build:resources` and `start:resources` in `package.json` | Yes → `build/resources/`, registered from there with the version in its `index.asset.php` |
| `assets/` | Third-party libraries (`assets/vendor/swiper/`) and media (`assets/video/`), served as-is | No. A library is registered with its own version number (Swiper `'12.0.3'`); change it when the library is upgraded |
| `build/` | Compiled output. Gitignored — CI builds it on deploy. Never edit by hand | — |

A new script of our own goes in `blocks/` or `resources/`, never in `assets/` ([decision 0009](decisions/0009-assets-versioned-by-build.md)).

## Block and pattern category

Every new block and pattern goes in the project category **Alle Vandreture** (slug `allevandreture`), never in a core one (`widgets`, `design`, `text`, `featured`, …). `tests/BlockCategoriesTest.php` enforces it: it fails, naming the file, when a `block.json` or a pattern header (without `Inserter: no`) has another category.

- **Blocks:** set `"category": "allevandreture"` in `block.json`. The category is registered for the inserter by `Event::register_block_category()` (plugin, `includes/event/class-event.php`) on the `block_categories_all` filter. It is prepended, so it is the first category in the inserter.
- **Patterns:** set `Categories: allevandreture` in the header of the file in the theme's `patterns/`. The category is registered by `vandrekalender_register_pattern_category()` (theme, `functions.php`) on `init` at priority **9**: WordPress registers the theme's pattern files on `init` at priority 10, and a pattern naming a category that does not exist yet is left out of the inserter's category list.

**Page patterns.** Besides the organiser patterns ([Organiser Page](#organiser-page)), the theme has section patterns for any page: "Page hero: text and image" (`page-hero.php`), "How It Works" (`how-it-works.php`, three numbered cards), "FAQ" (`faq.php`), "Text and CTA" and "Call to action: upcoming walks". **FAQ** (organiser pages, the past walks page) is two columns: an "Om …" heading (empty, with a placeholder: type "Om arrangøren", "Om arkivet", …), text and an image (`.vk-faq__image`), beside "Ofte stillede spørgsmål" with the questions in a core Accordion. The image fills the space left under the text so both columns end level, between 240px and 480px high (cropped to fit), and is 4:3 once the columns stack. The FAQ style (questions as body-size rows with a divider, not h3 headings) applies to every core Accordion on the site. **Page hero** is the top of a page on the "Page (without title)" template: the H1, an intro and a link, beside a photo (`.vk-page-hero__image`) that follows the height of the text, between 220px and 420px (cropped), so the filters or content below stay near the top. Below 782px the photo comes first, as a 16:9 strip.

---

## Accessibility conventions

**Tap targets: every standalone interactive control is at least 44px tall** (nav links, buttons, tabs, icon buttons, form inputs, standalone links). WCAG 2.2 AA only requires 24×24, but 44px is the house standard. Use `min-height: 44px` on the clickable element itself (with `display: inline-flex; align-items: center` for text links) rather than em-based padding — min-height holds at any font size. Links inside running text (paragraphs) are exempt per WCAG and must NOT get a min-height. Existing examples: `.header-login-button a` and the navigation rules in the theme's `screen.scss`, `__navigation-item` in the tabs block, `__nav` in the event-calendar block.

---

## Blocks

Block sources live in `wp-content/plugins/vandrekalender-events/blocks/`. Besides the blocks below there are generic layout blocks (`link-box`, `slider`, `slider-slide`, `tabs`, `tab`) and **Event Filters**, described under [Filter Bar](#filter-bar).

**Slider** (`blocks/slider/`): Swiper, started by `callbacks.setup` in `view.js` through `data-wp-init`. `data-wp-init`, `data-wp-run`, `data-wp-watch` and `data-wp-router-region` take no `--suffix`: WordPress 7.2 ignores the directive if there is one, and says so only with `SCRIPT_DEBUG` on. That stopped the front page marquee ([#397](https://github.com/petyaferreira/vandrekalender-wp/issues/397)). `tests/BlockDirectivesTest.php` refuses such a suffix, and `check-slider.mjs` checks production daily ([decision 0028](decisions/0028-daily-slider-check-on-production.md)).

**Event Cards** (`blocks/event-cards/`) — the filterable card grid. Fully server-rendered for SEO using the Interactivity API: `render.php` queries and renders all cards (cumulative pagination via the `side` URL param, 12 per page (`Vandrekalender_Event_Rest_Api::CARDS_PER_PAGE`; 12 fills whole rows in the 1–4 column grid), reusing `Vandrekalender_Event_Rest_Api::build_query_args()`), and `view.js` is a `viewScriptModule` store that re-renders by navigating with `@wordpress/interactivity-router`, which swaps the block's `data-wp-router-region`. Reacts to `vk:filters-change` from the Event Filters block (listener attached in `callbacks.init` — the directive parser rejects the colon in the event name, so `data-wp-on-document--` can't be used). Requires the `--experimental-modules` flag on `wp-scripts build`/`start`, already set in `package.json`. New interactive blocks should follow this pattern (see paychex-wp for more examples). This is [decision 0017](decisions/0017-interactivity-api-for-frontend.md): Interactivity API for anything that updates server-rendered content or shares state with another block, plain JS only for self-contained widgets. Router rules: a router region needs `data-wp-interactive` on the region element itself, because the router only finds `[data-wp-interactive][data-wp-router-region]` (see the comment in `blocks/past-walks/render.php`); navigate with `{ force: true }` when the URL may already have changed before the router loaded (see `blocks/past-walks/view.js`); don't drop a navigation because another is in flight, the router discards outdated ones itself (`navigatingTo`). A card's place text is `event_place_name, event_municipality`, or the `Event::coordinates_label()` GPS text when both are empty.

**Event Calendar** (`blocks/event-calendar/`) — the month grid, same fully server-rendered pattern as Event Cards. `render.php` renders the grid (per-day counts via `Vandrekalender_Event_Rest_Api::count_events_by_day()`) plus the selected day's events. Each day shows its count in a dot; at 480px and narrower the dot is hidden from sight (screen readers still read it) and the day is shaded instead (1 to 4 walks light, 5 to 9 medium, 10 or more dark), with a legend under the grid. View state lives in the URL — `maaned` (YYYY-MM) picks the month, `dag` (YYYY-MM-DD) selects a day — and `view.js` only navigates through the router. Month/day buttons carry their target in plain `data-month`/`data-day` attributes, **not** `data-wp-context`: the router morphs reused elements in place and their context keeps its initial value, so a context payload goes stale after the first navigation. A filter change resets to the current month on purpose (or to the month the date range starts in), so the concurrent Cards/Calendar router navigations hit the identical URL. The filter bar's date range only limits which days show events; days outside it stay empty. A range of exactly one whole month (what a Month Quick Filter chip sets, see [Filter Bar](#filter-bar)) is dropped when the user goes to another month with the arrows: `goToMonth` removes `date_from`, `date_to` and `side`, writes the URL and dispatches `vk:filters-change`, so the cards, the filter inputs and the chips follow and the calendar shows the new month's events instead of 0. A custom range (say 1–15 March) stays.

**Event Map** (`blocks/event-map/`) — Leaflet needs the client, so this one only partially converts: a small controls-strip island whose `data-wp-context` carries the map config **and** the initial pin payload (`Vandrekalender_Event_Rest_Api::locations_payload()`), so first paint needs no REST call. `view.js` lazy-loads Leaflet and the marker-cluster plugin in `callbacks.init` with a dynamic `import()` of the npm packages (exact versions in the plugin's `package.json`; webpack splits them into their own chunks in `build/`, so pages without a map do not load them; module chunks are named `*.module.js` in `webpack.config.js`, because the classic Event Route Map also lazy-loads Leaflet into the same folder and in development mode the two chunks would get the same name; the plugins read the global `L`, so `view.js` sets `window.L` before importing them) and only refetches `GET /vandrekalender/v1/events/locations` on `vk:filters-change`. The camera never follows the pins — fixed Denmark view; filter changes only swap markers. Hard-won rules for coexisting with the router, all of which broke the map before:

- **Leaflet CSS is part of the block stylesheet, never injected from JS.** `index.js` imports `leaflet/style.css` (a file with that name so wp-scripts puts it in `style-index.css`, which WordPress enqueues server-side; `webpack.config.js` lets the build find Leaflet's images). The router manages the `<head>` across client-side navigations, and JS-injected `<link>` tags come out of that morphing present in the DOM but no longer applied — tiles and controls silently lose all layout.
- **The map canvas lives outside the island** (plain sibling div) and the context is read-only: island re-renders would wipe or reset DOM the runtime didn't render. Status/reset visibility is mutated directly on the elements.
- **The map is never created against a hidden (zero-size) container** — cluster maths and tile layout inherit the broken geometry and nothing repairs it. `view.js` waits for the canvas to have real size (the Tabs block dispatches a bubbling `vk:tab-shown` on the activated panel; a slow poll is the fallback — ResizeObserver alone proved unreliable for the display-none→block flip).

**Event Info Card** (`blocks/event-info-card/`) — the sticky summary in the single event sidebar. Routes render as tabs in `Event::sort_routes_by_distance()` order (ascending, routes with no distance last), not `event_routes`' stored (creation) order — Event Route Map sorts the same way, so both blocks always agree. The price reads "{n} kr per participant", "Free" or "Price not listed"; "per participant" only follows an amount (`Vandrekalender_Event_Rest_Api::has_price_amount()`), and the route tabs show or hide it with the price. The "Place" row shows `event_place_name`, else `event_municipality`, else `Event::coordinates_label()` ("GPS 55.67286° N, 12.56103° Ø") for events placed only by pasted coordinates. The "Organiser" row shows, for an event with an `event_organiser` term, the organisation's name ("Dansk Vandrelaug", not the DVL chapter) with an initials badge (`Event::organiser_initials()`, until organisers have logos), linked to its page; otherwise `event_organiser_name` as plain text. No term and no name, no row. "Show directions" comes from `Event::directions_url()`: Google Maps to the address, or to the coordinates when there is no address, or, when the pin is only approximate (`event_location_approximate`), to the place name ("Rungsted station, Danmark"). Two scripts on purpose: `view.js` is a plain `viewScript` for the route tabs (they swap values the runtime never rendered, and also swap the "Download GPX" link and dispatch `vk:route-change` — see Event Route Map below), and `join.js` is the `viewScriptModule` holding the "Jeg kommer" CTA (Interactivity API).

The bottom CTA slot holds exactly one of four things, decided server-side:

- `Vandrekalender_Event_Attendees::is_joinable()` **and the viewer is the event's organiser** (`Vandrekalender_Event_Join::is_event_organiser()`, i.e. the `post_author`) → a non-interactive line, "Du er arrangør af denne tur". The organiser runs the walk, so they are not one of its attendees; none of the interactive join state is set up for them (no `data-wp-interactive`, no dialog). The self-join is also refused in the backend (see below), so this is a UI mirror of a real rule, not just a hidden button.
- The event date is before today in the site timezone (`Event::is_past_date()`) → only the note "Denne tur har fundet sted." No booking link, no sign-up button. The join itself is refused in the backend too: `Vandrekalender_Event_Past_Events::disable_join_for_past_events()` turns `is_joinable()` off for past events, using the same `is_past_date()`.
- `is_joinable()` for anyone else → the sign-up button. Server-rendered with its final label, so first paint is right: "Jeg kommer" in forest, or "Deltager" in meadow (the lighter green) when the visitor is already signed up.
- Otherwise (today or a future date), the original "Book din plads" link out to `event_source_url`/`event_organiser_url`.

> "Organiser" here is the individual `post_author`. The shared-ownership `organizer` taxonomy — where a teammate who did not create the event could also count as its organiser — is a deliberately separate, later question (`docs/authentication.md`).

The card normally returns early when the event has no routes; a joinable event skips that early return, since the card is now the only place the button can live. The price and start/cutoff rows are guarded individually instead.

**How the button behaves.** It is a real `<form>` posting to `admin-post.php`, and the server handler is a **toggle** — it joins when you are not attending and cancels when you are — so both directions work with JavaScript off. `data-wp-on--submit` is attached **only when a user is logged in**: a logged-out submit has to reach the server so the pending-join cookie is set before the login redirect (see `docs/authentication.md`). With JavaScript, joining is a `POST` to `/vandrekalender/v1/events/{id}/join`, and cancelling first opens a confirmation before the `DELETE` — so the destructive direction is never one stray click. Per-block values (event ID, attending, busy, confirming, note) live in `data-wp-context`; translated labels and the REST URL/nonce are global `wp_interactivity_state()`.

The confirmation is a native `<dialog>` driven from `callbacks.toggleDialog`, which calls `showModal()`/`close()` in a `data-wp-watch` on `context.confirming`. `showModal()` is the only way to get the backdrop, focus trap and Escape handling, and it cannot be expressed as an attribute binding — the bare `open` attribute renders a non-modal box. The top layer also means the card's `position: sticky` cannot clip it.

**Event Route Map** (`blocks/event-route-map/`) — draws the GPX track(s) attached to a single event's routes (a different block from Event Map, which is the Denmark-wide event calendar). `render.php` returns nothing when no route has a `gpx_id`, so it never leaves an empty gap; otherwise it embeds each GPX-bearing route (`id`, `distance_km`, `gpx_url`, sorted like Event Info Card's tabs) as JSON in a `data-vk-routes` attribute, plus the info card's default-active route's id in `data-vk-initial-route-id` (the first route in that same sorted order, whether or not it has a file — see `$vk_first_route` in Event Info Card's `render.php`), and gets Leaflet's CSS through its block stylesheet (same "never inject from JS" rule as Event Map, followed here for consistency even though this block does not use the router). `view.js` is a **plain `viewScript`**, not the Interactivity API — the single event page is not a router region, so there is no `<head>`-morphing hazard or shared state to coordinate.

It lazy-loads Leaflet and the `leaflet-gpx` plugin with a dynamic `import()` of the npm packages, draws one `L.GPX` layer per route with a distinct colour and plain dot start/end markers (leaflet-gpx's own defaults point at GitHub-hosted images). Only the *selected* route's track is ever shown on the map — not dimmed alongside the rest — matching how every other tab-driven value in the info card (price, start/cutoff time) fully replaces on switch rather than leaving the previous one lingering:

- First paint shows only `data-vk-initial-route-id`'s track (matching the info card's default-active tab), not every track — unless that route has no file, in which case it falls back to fitting all tracks (nothing has set the map's view yet, so an empty unset canvas would be worse).
- `vk:route-change` (dispatched by Event Info Card's tab switcher, `detail.id` matching a route's `id`) switches to that route's track, or hides every track if the selected route has none — this is a real click, so unlike the initial-load fallback above, the view is left as is rather than snapping to fit-all.
- A "Show all routes" toggle button (rendered only when 2+ routes have a file) shows every track together and fits bounds to all of them, overriding the current selection until a route is clicked again.

A download link per route sits below the map.

**Organiser page blocks** (`blocks/organiser-*`, used only in the organiser section patterns, hidden from the inserter). **Organiser Logo** renders the organiser page's featured image in a circle, or `Event::organiser_initials()` of the page title until there is one. **Official Organiser Badge** renders "Officiel arrangør" only when `organiser_official` is set; in the editor it shows faded otherwise. **Organiser Stats** renders the panel beside the hero's intro: one row each for the organiser's upcoming walks ("Kommende ture"), the regions they are in ("Regioner") and the shortest to longest route ("Distancer", e.g. "30–100 km"; left out when no route has a distance). **Organiser Past Tours** ("Past Tours", #176) lists the organiser's last three past walks, newest first (`Organiser_Walks::past()`): date, name linked to the walk, and "place, length" (`Organiser_Walks::past_detail()`), or "Der er ingen tidligere ture endnu."; then "Se flere tidligere ture" to the past walks page `/tidligere-vandreture/?organiser=<slug>`, shown only once that page is published. It has no heading: the pattern's heading is editable text. **Organiser Regions** lists those regions with their number of walks, most first, each linking to the same page filtered by the region at its walks (`?region=<slug>#kommende-ture`), or "Der er ingen kommende ture lige nu." without walks. **Organiser List** shows organisers with a published page as cards (logo or initials, name, upcoming walks). With `show: "others"` ("Andre arrangører", in `single-organiser.html`, not in the post) it shows up to six organisers other than the page shown, those sharing the most regions first, then by number of walks, and a "Se alle arrangører" link; nothing when there is no other page. With `show: "all"` (the overview, `archive-organiser.html`) it shows every organiser with a page, by name, with its regions. All three compute from the linked term's upcoming walks on every render, never stored, through `Organiser_Walks` (one query for every organiser's upcoming walks per request). In the editor, Stats and Regions show a placeholder text.

**Event count shortcodes** (registered in `vandrekalender-events.php`, for use inside paragraph text). Both render an inline `<span>` that inherits the surrounding text colour and size:

- `[vk_upcoming_count]` — number of upcoming events (event date ≥ today). Static — never reacts to the filter bar. Used on the cover hero.
- `[vk_filtered_count]` — number of events matching the active filters, plus what the page pins (see [Filter Bar](#filter-bar)). Server-renders the initial count from the URL params, then updates live via `GET /vandrekalender/v1/events/count` whenever the Event Filters block broadcasts `vk:filters-change` (enqueues `build/resources/filtered-count/index.js`, built from `resources/filtered-count/index.js`). The pinned filters reach the script in `data-presets`.

---

## Page Templates

All page templates share one skeleton — header part → `<main>` → footer part — and are **top-flush**: `<main>` sets `margin-top:0`, so the first content block sits directly under the header. Gaps between sections come from the root `blockGap` (`medium`) in theme.json; templates only ever *remove* structural spacing, never add it (the one exception: the default `page.html`, which renders the title, keeps a `medium` space above it).

| Template | Use case |
|---|---|
| `page.html` (default) | Standard content pages. Renders the post title, so the editor shows a title field for new pages (#255). |
| `page-without-title.html` | "Page (without title)": pages that put their own H1 in the content (front page, Kontakt, Tidligere ture). Also the hero template: make the first content block a full-width Cover and it sits flush against the header. The default before #255; the existing pages were moved to it in #255. |
| `page-spaced-no-title.html` | "Page (spaced, no title)": like page-without-title, but the content sits in a constrained `<main>` (Om os). |
| `page-without-gaps.html` | Full-bleed pages: zero `blockGap` between content blocks and a flush footer. |
| `single-event.html` | Single event view, with breadcrumbs ("Kalender / Title", or "Kalender / Tidligere ture / Title" for a walk the past walks page lists: past, within its 12 months). |
| `single-organiser.html` | An organiser's page: breadcrumbs ("Kalender / Arrangører / Name", see `Vandrekalender_Breadcrumbs`), the post content and Organiser List ("Andre arrangører"). The page itself is built from the `organiser-*` section patterns, see [Organiser Page](#organiser-page). |
| `archive-organiser.html` | The organiser overview `/arrangoerer/`: breadcrumbs ("Kalender / Arrangører"), heading and intro, and Organiser List with every organiser. The browser title is the post type's archives label "Arrangører" (`Organiser::filter_archive_title()`), not the admin's "Arrangørsider". |
| `taxonomy.html` | Region (`/region/<slug>/`) and length (`/laengde/<slug>/`) pages, with breadcrumbs ("Kalender / Region"). |
| `index.html` | Archive fallback. |

Breadcrumbs come from the core Breadcrumbs block. `Vandrekalender_Breadcrumbs` (`includes/class-breadcrumbs.php`) makes every trail start with "Kalender" (linked to `pll_home_url()` when Polylang is active). Events have no archive (#176), so core would put the event's region in the trail; an event's trail is "Kalender / Title" instead, or "Kalender / Tidligere ture / Title" for a walk the past walks page lists (past, within `RETENTION_MONTHS`). The front page and top-level pages (including the past walks page) have no breadcrumbs.

There is deliberately no `front-page.html` — the front page uses `page-without-title.html` like any other page with its own H1.

## Past Walks Page

`/tidligere-vandreture/` lists the walks of the last `Vandrekalender_Past_Walks::RETENTION_MONTHS` (12) months up to yesterday, newest first, grouped by month (design and spec: `docs/design/passed-events-page/`). It is a normal page with the "Page (without title)" template (`page-without-title.html`), built like the front page: the **Event Filters** block set to **Past**, and below it the **Past Walks** block with the results ([decision 0015](decisions/0015-past-walks-page-is-a-page.md)). Its content: an H1 Heading (wide, so it lines up with the list; the default template would put the title in the 800px column), the intro and a "Se kommende ture ›" link as Paragraphs, Event Filters, Month Quick Filter (setting **Months: Past**), Past Walks (both wide) and the theme pattern **Call to action: upcoming walks** (`patterns/upcoming-walks-cta.php`, "Lyst til at gå selv?"). No breadcrumb and no tabs: it is a top-level page.

**Setup, once per site** (local, staging, production): Pages → Add New, title "Tidligere vandreture", slug `tidligere-vandreture`, template "Page (without title)"; add the "Page hero: text and image" pattern (H1 "Tidligere vandreture", the intro, the link "Se kommende ture ›" to the front page, a photo), the Event Filters block (align wide, setting **Walks: Past**), the Month Quick Filter block (setting **Months: Past**), the Past Walks block (align wide), the "How It Works" pattern (eyebrow "brug arkivet", three things the archive is for), the "FAQ" pattern ("Om arkivet" with text and an image, beside questions about the archive) and the "Call to action: upcoming walks" pattern; publish. In Rank Math set the title `Tidligere vandreture i Danmark | Alle Vandreture` and the description `Se vandreture, der allerede er afholdt de seneste 12 måneder: dato, sted, længde og arrangør.` Until the page exists, the links to it are left out.

The **Past Walks** block (`blocks/past-walks/`) renders the results, like Event Cards does for upcoming walks:

- Filters are the calendar's, from the URL (`Vandrekalender_Event_Rest_Api::filters_from_query()`): `region`, `organiser`, `length`, `date_from`, `date_to`, `is_free`. The dates only narrow the window, never widen it (`Vandrekalender_Past_Walks::date_range()`); "free" runs in PHP as in the calendar.
- Count line ("212 afholdte ture matcher dine valg"), month groups (header with the month's total over the whole filtered list), and rows: date, walk (links to the walk), organiser (links to `get_term_link()`, the organiser page or the filtered calendar), place, length, region. Rows stack on mobile and become a five-column grid from 782px.
- 10 walks, then 10 more with each "Vis flere vandreture", under "Viser 10 af 212 ture". `?side=N` shows the first N × 10 (the same cumulative parameter as Event Cards). "Vis flere vandreture" is a link to the next `?side`, so it works without JavaScript and crawlers can follow it.
- `view.js` (Interactivity API module, as Event Cards) re-renders the list through `@wordpress/interactivity-router` on "Vis flere vandreture" and on `vk:filters-change` from Event Filters.
- `Vandrekalender_Past_Walks` (`includes/class-past-walks.php`) sets `noindex, follow` on filtered and `?side=` URLs; the canonical stays the page itself. It finds the page by its slug `tidligere-vandreture` for the links to it; every link to the page, including the organiser page's, goes through `Vandrekalender_Past_Walks::url()`.
- Links to the page: "Se alle tidligere vandreture" under a past event's "Denne tur har fundet sted" notice, and "Tidligere ture" in a past event's breadcrumb.

"Spring til måned" is [#198](https://github.com/petyaferreira/vandrekalender-wp/issues/198).

---

## Filter Bar

The **Event Filters** block (`blocks/event-filters/`) renders a `<form class="vk-filters">`. `render.php` builds the region options from the `event_region` taxonomy (only regions that have events) and the organiser options from the `event_organiser` terms that have at least one upcoming event, sorted by name (the select is left out when there are none); the length options are fixed. Its setting **Walks** (`walks` attribute) is Upcoming by default; set to **Past** (the past walks page), both lists only hold terms with a walk in the past walks window (`Vandrekalender_Past_Walks::window_terms()`) and the date inputs get that window as `min` / `max`.

| Control | URL / REST param | Values |
|---|---|---|
| Region (select) | `region` | region term slug |
| Organiser (select) | `organiser` | organiser term slug (the REST API also takes several, comma-separated) |
| Length (toggle pills, several can be on) | `length` | `kort` (0–10 km), `mellem` (10–25 km), `lang` (25+ km), comma-separated |
| From date / To date | `date_from`, `date_to` | `YYYY-MM-DD` |
| Free only (checkbox) | `is_free` | `true` |

The **Month Quick Filter** block (`blocks/month-quick-filter/`, [#198](https://github.com/petyaferreira/vandrekalender-wp/issues/198)) goes next to Event Filters: a row of 6 month chips headed "Spring til måned" that set `date_from` and `date_to` to one month. Its setting **Months** (`direction` attribute) is Future by default (this month and the next 5, soonest first) or Past (this month and the 5 before, newest first, never older than `Vandrekalender_Past_Walks::retention_cutoff()`). `Vandrekalender_Month_Quick_Filter::month_options()` works the months out from today on every render, nothing is stored. Each chip is a plain link to the page with the month's dates, keeping `region`, `organiser`, `length` and `is_free` and dropping `side`. With JavaScript, `view.js` writes the URL and dispatches `vk:filters-change` as Event Filters does, and Event Filters re-reads the URL on that event so its date inputs follow. The chip whose month matches the URL exactly has `aria-current="true"`; clicking it clears both dates. Going to another month with the Event Calendar's arrows clears them too (see Event Calendar above). When Event Filters moves to the shared store ([#203](https://github.com/petyaferreira/vandrekalender-wp/issues/203)), this block moves with it.

**Known exception to [decision 0017](decisions/0017-interactivity-api-for-frontend.md):** Event Filters is plain JS until its rework ([#203](https://github.com/petyaferreira/vandrekalender-wp/issues/203)). The others are the event page pair Event Info Card and Event Route Map, which use the custom `vk:route-change` event, and Tabs, whose `vk:tab-shown` event tells an Event Map inside a tab to re-measure itself.

The URL is the single source of truth. `view.js` (a plain `viewScript`) reads the controls on every change, writes them to the query string with `history.replaceState`, and dispatches a bubbling `vk:filters-change` event on `document`. On load it fills the controls from the URL, so reloads and shared links keep their state. "Reset" clears everything. Event Cards, Event Calendar, Event Map and the `[vk_filtered_count]` shortcode listen for `vk:filters-change`; the server side reads the same params with `Vandrekalender_Event_Rest_Api::filters_from_query()`.

With no date params the query is floored at today (upcoming events only); an explicit past range still works. Some pages pin a filter regardless of the URL, through `Vandrekalender_Event_Rest_Api::page_presets()`: a region or length archive its term, an organiser page its organiser. Event Cards, Event Calendar, Event Map and `[vk_filtered_count]` merge those presets over the URL's filters. On an organiser page the organiser select is left out. An organiser page without an organiser (a draft) pins `NO_ORGANISER`, which matches no walk, so it never shows every walk as its own.

With no filters from the visitor and nothing upcoming, Event Cards says "Der er ingen kommende ture lige nu." instead of "no walks match your filters".

---

## Organiser Page

`/arrangoerer/<slug>/`, a post of the `organiser` post type ([data-model.md](data-model.md#custom-post-type-organiser), [decision 0008](decisions/0008-organiser-pages-as-post-type.md)), design in `docs/design/organiser-page/`. A new page starts from four theme patterns (`Organiser::PATTERNS`, the post type's `template`), top to bottom:

| Pattern | Content |
|---|---|
| `organiser-hero` | Two columns from 860px (design `docs/design/organiser-page/arrangoer-header-1b.html`): Organiser Logo and Official Organiser Badge in a row, the post title as H1, the excerpt as the short description (write one: without it WordPress cuts one from the page's text; a hand-written one is shown whole, and the block's "read more" text is dropped, since its link only points back at the page: `Organiser::filter_excerpt_block()`, #329; the editor preview still cuts at 55 words) and a dark outlined "Besøg hjemmeside" button whose link the editor sets; beside them Organiser Stats as a 320px panel |
| `organiser-walks` | "Kommende ture" with `[vk_filtered_count]`, the filter bar, the Month Quick Filter (Months: Future), and the list, calendar and map tabs (list first). Anchor `#kommende-ture` |
| `faq` | The FAQ pattern (see Page patterns under [Block and pattern category](#block-and-pattern-category)); type "Om arrangøren" in its empty heading. Organiser pages made before #259 have the same sections from its old name `organiser-about`; their saved `vk-organiser-about__*` classes were renamed to `vk-faq__*` by hand with WP-CLI `search-replace` (#261). |
| `organiser-regions-past` | Two columns: "Ture i hele landet", its heading and intro in one group ("Regions intro") and Organiser Regions in another ("Regions list"); beside it "Tidligere ture" with Organiser Past Tours |

Each pattern's outer group has `templateLock: "contentOnly"`: texts, images, links and FAQ questions can be changed and added, the sections and their order cannot. The patterns are in the theme, the post type's `template` names them from the plugin; it only applies to a new page, so changing a pattern does not change pages already written. Styles: `.vk-organiser-page` and `.vk-organiser-hero` in the theme's `screen.scss` (the FAQ's styles are site-wide, see Page patterns), the logo, badge, stats, regions, past tours and organiser list in their blocks. The separate `organiser-faq` pattern is gone: the FAQ moved into `organiser-about`, which became the general `faq` pattern in #259. Pages written with either keep their sections.

**Structured data.** `Organiser_Schema` (`includes/organiser/class-organiser-schema.php`, #224) prints one `application/ld+json` block in `wp_head` on a published organiser page linked to a term, with one `@graph`: an Organization (`name` from the linked term; `description` from the Rank Math description, else the excerpt, else the first paragraph; `image` the first `core/image` of the content; `sameAs` the most common valid organiser website on the term's events), a WebPage whose `about` is the Organization, the BreadcrumbList (Kalender, Arrangører, name) and an ItemList of up to 12 upcoming walks (`position` and `url` only; the Event data sits on each event page). No ItemList without upcoming walks, no FAQPage, email, telephone or address. The arrays are built by static functions that take arrays, tested in `tests/Organiser/OrganiserSchemaTest.php`. It departs from the design spec's section 7 on purpose ([decision 0004](decisions/0004-own-event-json-ld.md)).

---

## Event Card

One `<li class="vk-card">` per event, rendered by the Event Cards block, the whole card being a link to the event (design: `docs/design/organiser-page/tur-kort-2a.html`). It shows, top to bottom: the featured image (large size, as a background); one uppercase row with the date ("lør 24. okt", the year added when it is not this year; the format is a translatable string with the context "event card date") and, after a dot, the organiser (the `event_organiser` term, else `event_organiser_name`; plain text, cut with an ellipsis when long, left out on an organiser's own page, where every walk is its own); the title; the place (`event_place_name, event_municipality`, or the GPS text when both are empty); and tags, all in the same cream style, with the distances of all routes (sorted, e.g. "10, 21 km"), the price and the region. The price reads "Price not listed" (Danish "Pris ikke oplyst") when no route has a price, "Free" when the cheapest is 0, otherwise "from N kr" with the cheapest route's price. There is no difficulty badge. Cards are sorted by event date ascending, 12 per page, with a "Show more walks" button that loads the next 12 (see Event Cards above).

---

## Single Event Page

`single-event.html` is the header part, then `<main>` with the title (wide), and two columns: a 66% column with the excerpt, featured image, post content and the **Event Route Map**; a 34% column with the **Event Info Card**. The info card's route tabs switch the price and times and tell the route map which track to show (`vk:route-change`); both are described under Blocks above.

**Sign-up CTA.** One slot in one place — the bottom of the Event Info Card. An event created on allevandreture.dk gets "Jeg kommer" there (or "Du er arrangør af denne tur" if you created it); a scraped event gets "Book din plads" in the identical slot. See the Event Info Card block above.

> `single-event.html` also exists as a **user customisation in the database** (`wp_template` post `single-event`). Editing the theme file alone changes nothing on a site that has one — the DB copy wins. Add new blocks in the Site Editor, or update both.

### SEO title and description

`class-event-seo-meta.php` builds the `<title>` and meta description of a single walk from our own data, through Rank Math's `rank_math/frontend/title` and `rank_math/frontend/description` filters (#97). Rank Math reuses both for `og:title` and `og:description`. It does nothing when the editor wrote a `rank_math_title` / `rank_math_description` for that walk, and on a walk without a valid date, so Rank Math's template stays the fallback.

- **Title:** `{walk title} · {date} · {town} - {site name}`, with the date as `14. dec. 2026` and the municipality as town. The date is left out when the title already ends with it (`disambiguate_title()` adds one to recurring walks); the town is left out when empty.
- **Description**, at most 155 characters, cut on a word with "…": `{Gratis }vandretur {distance} ved {town} {weekday} {date} kl. {start time} med {organiser}. {first sentence of the walk text}`. `Gratis` only when the cheapest recorded price is 0 (an unknown price is not free). The distance is `8 km` or `8–25 km` for several routes. Missing parts are left out. A past walk starts with `Tidligere vandretur` instead and keeps the date.
- The words are English source strings with Danish in the plugin's `.po` (month and weekday names included), so `/en/` pages get English text. The date a recurring walk's title already ends with is matched on day and year with any month word, because `disambiguate_title()` saves it in Danish.
- The text is built by pure static functions, unit tested in `tests/Seo/`.
