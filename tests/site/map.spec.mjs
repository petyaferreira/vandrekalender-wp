import { expect, test } from '@playwright/test';
import { openWalks, walks, watchProblems } from './helpers.mjs';

// The map in its tab on the page with upcoming walks, as a visitor uses it.

const onMap = walks.filter(walk => walk.month > 0 && walk.onMap);
const by = organiser => walk => walk.organiser === organiser;
const count = (list, municipality) =>
  list.filter(walk => walk.municipality === municipality).length;

let problems;
test.beforeEach(async ({ page }) => {
  problems = watchProblems(page);
  // The background comes from another site. The map must work without it.
  await page.route(/tile\.openstreetmap\.org/, route => route.abort());
});
test.afterEach(() => {
  expect(problems()).toEqual([]);
});

const openTab = (page, name) => page.getByRole('tab', { name }).click();
const pins = page => page.locator('.vk-map__pin');

/**
 * The number of walks at each place that shows on the map, from west to east.
 * Walks close together are one marker with their number on it.
 */
const expectMarkers = async (page, expected) => {
  await expect
    .poll(() =>
      page.locator('.vk-map__canvas').evaluate(canvas => {
        const map = canvas.getBoundingClientRect();
        return [...canvas.querySelectorAll('.marker-cluster, .vk-map__pin')]
          .map(marker => ({
            walks: Number(marker.textContent || 1),
            box: marker.getBoundingClientRect(),
          }))
          .filter(
            ({ box }) =>
              box.width > 0 &&
              box.left >= map.left &&
              box.right <= map.right &&
              box.top >= map.top &&
              box.bottom <= map.bottom
          )
          .sort((a, b) => a.box.left - b.box.left)
          .map(marker => marker.walks);
      })
    )
    .toEqual(
      ['Aalborg', 'Aarhus', 'København']
        .map(municipality => count(expected, municipality))
        .filter(Boolean)
    );
  await expect(page.locator('.vk-map__status')).toBeHidden();
};

test('markers for the walks with coordinates, in a tab hidden on load', async ({
  page,
}) => {
  await openWalks(page, '/kommende-ture/');
  await expect(page.locator('.vk-map__canvas')).toBeHidden();
  await openTab(page, 'Kortvisning');
  await expectMarkers(page, onMap);
});

test('markers follow the filters', async ({ page }) => {
  await openWalks(page, '/kommende-ture/#kortvisning');
  await expectMarkers(page, onMap);

  await page.getByLabel('Arrangør').selectOption('Testvandrerne');
  await expectMarkers(page, onMap.filter(by('Testvandrerne')));
  await page.getByLabel('Region').selectOption('nordjylland');
  await expect(page.locator('.vk-map__status')).toHaveText(
    'Ingen vandreture med placering matcher dine filtre.'
  );
  await expect(page.locator('.marker-cluster, .vk-map__pin')).toHaveCount(0);
  await page.getByRole('button', { name: 'Nulstil', exact: true }).click();
  await expectMarkers(page, onMap);
});

test('a filter changed while the map is hidden', async ({ page }) => {
  await openWalks(page, '/kommende-ture/');
  await page.getByLabel('Arrangør').selectOption('Øvelsesklubben');
  const filtered = onMap.filter(by('Øvelsesklubben'));
  await openTab(page, 'Kortvisning');
  await expectMarkers(page, filtered);

  // And again, now that the map has been open.
  await openTab(page, 'Liste');
  await page.getByLabel('Region').selectOption('midtjylland');
  await openTab(page, 'Kortvisning');
  await expectMarkers(
    page,
    filtered.filter(({ municipality }) => municipality === 'Aarhus')
  );
});

/** The middle of each marker, from west to east. */
const pinPositions = page =>
  pins(page).evaluateAll(all =>
    all
      .map(pin => pin.getBoundingClientRect())
      .sort((a, b) => a.left - b.left)
      .map(({ x, y, width, height }) => [x + width / 2, y + height / 2])
  );

for (const hasTouch of [false, true]) {
  test.describe(hasTouch ? 'on a phone' : 'with a mouse', () => {
    test.use({ hasTouch });

    test('a marker opens its walk', async ({ page }) => {
      await openWalks(page, '/kommende-ture/#kortvisning');
      // Two walks in two places, so each is a marker of its own.
      await page.locator('.vk-months__chip').nth(1).click();
      await page.getByLabel('Arrangør').selectOption('Prøveholdet');
      const expected = onMap
        .filter(({ month }) => month === 1)
        .filter(by('Prøveholdet'));
      await expectMarkers(page, expected);
      await expect(pins(page)).toHaveCount(2);
      await page.locator('.vk-map__canvas').scrollIntoViewIfNeeded();

      let walk;
      for (const [index, municipality] of ['Aarhus', 'København'].entries()) {
        walk = expected.find(item => item.municipality === municipality);
        const position = (await pinPositions(page))[index];
        await (hasTouch
          ? page.touchscreen.tap(...position)
          : page.mouse.click(...position));
        // Leaflet closes a popup by fading it out, so it can still be seen for a
        // moment. One that stays open fades in all the way.
        const popup = page
          .locator('.leaflet-popup')
          .filter({ hasText: walk.title });
        await expect(popup).toHaveCSS('opacity', '1');
        await expect(page.locator('.leaflet-popup')).toHaveCount(1);
      }

      await page.getByRole('link', { name: 'Se detaljer' }).click();
      await expect(page).toHaveURL(url => url.pathname === walk.path);
      await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        walk.title
      );
    });
  });
}
