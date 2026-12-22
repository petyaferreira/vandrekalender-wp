# Design system

Open this before choosing a colour, font size, spacing, button or card style, building a block, pattern or template, or changing `theme.json`.

The values live in `wp-content/themes/vandrekalender-theme/theme.json`. This page says which one to use where. Use the presets (`var:preset|color|forest`, `has-forest-background-color`, `var(--wp--preset--color--forest)`), never a hex code or a font name. Written from `theme.json`, the block styles and the live site on 22 December 2026. When this page and the code disagree, fix whichever is wrong in the same PR.

## The look in one line

Calm and outdoors. Dark forest green frames a white page, cream boxes hold the tools, and large, thin Newsreader headings sit above plain Inter text. The colour comes from the photos of the walks.

## Colours

| Slug | Hex | Use it for |
|---|---|---|
| `white` | `#FFFFFF` | Page background, event cards, form fields, text on dark fills |
| `charcoal` | `#1D1A14` | Body text and headings |
| `forest` | `#2D5F3F` | The brand colour. Header, footer, buttons, the selected pill or tab, number badges, large numbers |
| `fern` | `#527A50` | Field labels in the filters, "Nulstil", outlines of filter pills, focus ring in the accordion |
| `meadow` | `#C2D9B0` | Borders and dividers around cards and boxes. As a fill: the call-to-action band, the "Officiel arrangør" badge, hover on pills |
| `cream` | `#FAF5EC` | Quiet boxes: filters, step cards, numbers panel, tags, calendar days. Hover on white cards |
| `fjord` | `#1E6FA5` | Links in text. In the calendar and on the map: the number of walks, the selected day, the pins |
| `fjord-deep` | `#154F78` | Links on hover, focus and active |
| `pebble` | `#7A7268` | Secondary text on white: place, counts, notes, tabs that are not selected |
| `bark` | `#7A5230` | The date on an event card, the price in the calendar's list of walks |
| `amber` | `#D97535` | Small marks only: the border around today, the end of a route on the map |
| `golden` | `#E8B040` | A rare highlight box, with `charcoal` text ("Her kan du finde" on Om os) |

**Green is for doing, blue is for going and for walks.** Buttons and choices are `forest`; text links and everything that counts or places a walk are `fjord`.

### Pairs that pass

Text needs 4.5:1 against its background (WCAG AA). Check any pair that is not here before using it.

| Background | Text that passes |
|---|---|
| `white` | `charcoal`, `forest`, `fern` (4.9), `bark`, `pebble` (4.7), `fjord`, `fjord-deep` |
| `cream` | `charcoal`, `forest`, `fern` (4.5, just), `bark`, `fjord`, `fjord-deep`. **Not `pebble`** (4.4) |
| `meadow` | `charcoal`, `forest` (4.9), `fjord-deep`. **Not `fjord`** (3.6), `fern` or `pebble` |
| `forest` | `white`, `cream`, `meadow` (4.9) |
| `fern`, `fjord`, `bark` | `white` |
| `golden`, `amber` | `charcoal` only |

`meadow`, `golden` and `amber` are never text on a light background. When a block has white text on a dark fill, set the text colour to `white` on the block: `screen.scss` then makes its links inherit white instead of blue.

## Typography

Two self-hosted families, both under the Open Font License. Never load them from Google. Files: the theme's `assets/fonts/README.md`.

- **Newsreader** (`newsreader`), weight 300: headings, and large numbers such as the organiser's. Its size gives it weight, so never make it bold: the theme ships 300 only, and the browser fakes anything heavier.
- **Inter** (`inter`), weights 400 and 600: everything else. The theme ships no 700; bold text shows as 600.

| Element | Size preset | Line height |
|---|---|---|
| Body | `regular` (16px) | 1.5 |
| H1 | `5-extra-large` (36 to 56px, fluid) | 1.2 |
| H2 | `4-extra-large` (32 to 48px) | 1.2 |
| H3 | `3-extra-large` (28 to 40px) | 1.2 |
| H4 | `2-extra-large` (24 to 32px) | 1.3 |
| H5 | `extra-large` (24px) | 1.4 |
| H6 | `large` (20px) | 1.2 |
| Lead text on a photo, the 404 message | `large` (20px) | 1.5 |
| Name of a walk in a list or on a card | `medium` (18px), Inter 600 | 1.2 to 1.3 |
| Secondary text, pills, tabs | `small` (14px) | |
| Tags, labels, dates | `x-small` (12px) | |

- The organiser's name is the one larger H1: 40 to 64px, line height 1.
- `2-x-small` (10px) is only for initials in the 24px badge. Text in form fields is at least 16px, or iPhones zoom in on the page.
- **Labels in capitals** are Inter 600, `x-small`, with 0.04em to 0.08em letter spacing: filter labels, "Spring til måned", weekdays, dates in lists. The **Eyebrow** block style is the larger version above a section heading: `regular`, weight 400, `forest`.
- Headings are in sentence case. Every page has one H1.

## Spacing and layout

| Slug | Value | Use it for |
|---|---|---|
| `small` | 12px | Top and bottom of the header, gaps inside a card |
| `regular` | 16px | Gap between cards, between text parts |
| `medium-clamp` | 12 to 24px, fluid | Padding in cards and the info card, gap in the menu |
| `medium` | 24px | Footer padding, between rows in a card |
| `large` | 16 to 32px, fluid | Page margin left and right, padding in larger boxes |
| `extra-large` | 32 to 64px, fluid | Between sections (the default block gap), top and bottom of a full-width band |

- Text is 800px wide (`contentSize`), cards, filters and lists 1376px (`wideSize`, align wide), photos and colour bands go to the edges (align full).
- An overview page's heading is wide too, so it lines up with the list under it. A text page keeps everything in the 800px column.
- **Breakpoints:** 600px (one column, filters stacked, "on mobile" block styles), 782px (WordPress's columns stack, the site name disappears from the header), 960px (the menu becomes a burger). The calendar changes at 480px: shades of green instead of numbers.

## Shape, borders and shadow

| Radius | Use it for |
|---|---|
| 999px (pill) | Buttons, filter pills, month chips, tags, badges |
| 50% | Number badges, organiser logos, the calendar's arrows |
| 16px (`1rem`) | Content boxes made in the editor: step cards, info boxes, photos in text |
| 14px | The info card on a walk, the cancel dialog |
| 12px | Organiser cards, the region list, the call to action under a list |
| 10px | Event cards, the filter box, the numbers panel, maps |
| 8px | Days in the calendar and the walks under it |
| 6px | Form fields |

- New box made in the editor: 16px. New block that shows walks: 10px. Do not add another value.
- Boxes are told apart by a 1px `meadow` border or a `cream` fill, not by a shadow. Two things float and have one: the info card (`0 10px 30px rgba(29, 26, 20, 0.08)`) and an event card on hover.
- A heavier line marks structure: 2px `meadow` under the tabs, 3px `forest` under the selected one, 2px `forest` under a month in the past walks list.

## Buttons and links

- **Main button:** `forest` fill, `white` text, pill, at least 44px high. Set both colours on the core Button block: without them it is WordPress's own dark grey. One per section.
- **Button on a walk** ("Book din plads", "Jeg kommer"): the same, full width in the info card, weight 600. Signed up: `meadow` fill with `forest` text.
- **Second choice:** the outline style with a `charcoal` border and text, filled `charcoal` on hover ("Besøg hjemmeside" on organiser pages).
- **In the header:** a white outline pill ("Log ind").
- **Pills that choose something** (length, month, route): outline when off, `meadow` on hover, `forest` with `white` text when on.
- **Text links** are `fjord` and underlined, `fjord-deep` on hover. A link that leads on ends with ›: "Se kommende ture ›".
- **An action that undoes** is a plain underlined link, never a button ("Nulstil").
- Buttons name the action, in Danish: "Find en vandretur", "Opret en begivenhed".
- **Focus is always visible:** an outline with 2px space around it, in `forest`, `fjord` or `fern`.
- Every control is at least 44px high. The exception and the details: [frontend.md](../frontend.md#accessibility-conventions).

## Components

Use what exists before making something new. How each block works: [frontend.md](../frontend.md#blocks).

| Component | Looks like | Where |
|---|---|---|
| Header | `forest` band, the mark (50px) with the name in white, menu, "Log ind" | `parts/header.html` |
| Footer | `forest` band, the full badge (120px), links in two columns, contact | `parts/footer.html` |
| Hero with photo | Full-width photo with a dark overlay, white H1 and `large` text, photo credit bottom right | Cover block on the front page and Kontakt |
| Page hero | H1, intro and link beside a photo as high as the text; on phones the photo is a strip on top | pattern `page-hero` |
| Event card | White, `meadow` border, 180px photo, date in `bark` and organiser in one row, name, place in `pebble`, `cream` tags at the bottom. The whole card is one link and lifts 2px on hover. No photo: a green gradient | block `event-cards` |
| Filters | `cream` box with `meadow` border, labels in `fern`, "Nulstil" top right; no border on phones | block `event-filters` |
| Month chips | A label in capitals and a row of pills | block `month-quick-filter` |
| Tabs | Text with a line under it: Kalender, Liste, Kortvisning | block `tabs` |
| Calendar | `cream` days with a `fjord` dot that grows with the number of walks, `amber` border on today, 700px wide | block `event-calendar` |
| Info card | White with a soft shadow, price first, then rows with the label left and the value right, button last. Stays in view on scroll | block `event-info-card` |
| Past walks | A plain list by month with thin `meadow` lines, no cards | block `past-walks` |
| Organiser card | Round logo or initials, name, number of walks and regions; `cream` on hover | block `organiser-list` |
| Numbers panel | `cream` box, label left, large `forest` Newsreader number right | block `organiser-stats` |
| Steps | Three `cream` cards with a `forest` number badge, H3 and one sentence, under an eyebrow and a centred H2 | pattern `how-it-works` |
| Call-to-action band | Full-width `meadow`, heading and text left, button right | pattern `text-and-cta` |
| Call to action under a list | The same content in a `cream` box with a `meadow` border | pattern `upcoming-walks-cta` |
| Questions | Rows with a line between them and a + that turns into × | pattern `faq` |
| 404 | A drawing in the palette (trees, signpost), centred text, one button | pattern `not-found` |

Block styles in the editor (`styles/blocks/`): Photo Credit, Eyebrow, Circle badge, Fill height, No padding on mobile, No border radius on mobile.

## Photos, logo and icons

- **Photos** show Danish nature, paths and coast, or people walking, in daylight. Every stock photo has a credit in the Photo Credit style: white on a dark pill, bottom right. Text on a photo needs a dark overlay.
- **Logo:** the mark (`assets/img/allevandreture-mark.svg`) in the header, the full badge with the name (`allevandreture-logo.svg`) in the footer, because its lettering cannot be read below about 120px. Both take the colour of the text around them; use white on `forest`.
- **Icons:** there is no icon set. Arrows are the characters ‹ › →. Do not add an icon font.
- **Motion** is short: 0.12 to 0.15 seconds on hover. The strip of organisers on the front page is the only thing that moves by itself.

## Voice

Danish, and "du" to the visitor. Short and practical: what it is, where, when, what it costs. Friendly without exclamation marks ("Ups, den sti findes ikke").

## Known differences

What the site does today that does not follow this page: some text shows in the browser's own fonts, two buttons are not pills, and the `pebble` text on an organiser card falls to 4.4:1 while the card is `cream` on hover ([#424](https://github.com/petyaferreira/vandrekalender-wp/issues/424)). Do not copy them.

## Changing the design

- **A colour:** change its `color` in `theme.json` and keep the slug: a removed slug fails silently in every block that uses it. The block styles also hold each colour as a fallback (`var(--wp--preset--color--forest, #2d5f3f)`), so search for the old hex too. Then check the pairs above again and update this page in the same PR.
- **A new colour or size:** first try the ones here. If it is really needed, add it to `theme.json` and to the table above.
