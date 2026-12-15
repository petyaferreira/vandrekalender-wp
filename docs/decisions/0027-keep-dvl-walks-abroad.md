# 0027: Walks abroad that DVL lists stay in the calendar

Decided 15 December 2026 with Petya ([#291](https://github.com/petyaferreira/vandrekalender-wp/issues/291)).

## Decision

The calendar is for walks in Denmark, with one exception: walks abroad that Dansk Vandrelaug (DVL) lists are kept. Other scrapers still skip events abroad (Mammut, Sportstiming).

## Why

DVL is a Danish walking club and its walks are for a Danish audience. The walks abroad are few: two known among about 410 listed, one in Sydslesvig just south of the border and one on Föhr. Border checks in the scraper would be code to maintain only to hide walks that visitors may want. They have no Danish municipality, so they show without a region and the region filter does not find them. That is accepted.

## Do not propose

- Skipping DVL walks by pin or by the country in the meeting point. It was built in [#393](https://github.com/petyaferreira/vandrekalender-wp/pull/393) and closed unmerged.
- Reporting a DVL walk abroad, or its missing region, as a bug.

## Revisit when

DVL lists many walks abroad, or trips far from Denmark, such as in Sweden or Norway.
