import { expect, test } from '@playwright/test';
import { open, walks, watchProblems } from './helpers.mjs';

// What a visitor sees when they filter and browse walks, on the made-up walks
// from setup.php. The expected walks are worked out here from that list.

const upcoming = walks.filter(({ month }) => month > 0);
const past = walks.filter(({ month }) => month < 0 && month > -12).reverse();

const by = organiser => walk => walk.organiser === organiser;
const inRegion = municipality => walk => walk.municipality === municipality;
const isFree = ({ prices }) => prices.includes('0');

/** Sorted, because two walks on the same day have no fixed order. */
const titles = list => list.map(({ title }) => title).sort();

const shownTitles = async locator =>
  (await locator.filter({ visible: true }).allTextContents()).sort();

let problems;
test.beforeEach(({ page }) => {
  problems = watchProblems(page);
});
test.afterEach(() => {
  expect(problems()).toEqual([]);
});

const openWalks = async (page, path) => {
  await open(page, path);
  // A change made before the page's scripts have started is lost. The form stops
  // its own submit once they have, and nothing else happens.
  await page.waitForFunction(
    () =>
      !document
        .querySelector('.vk-filters')
        .dispatchEvent(new Event('submit', { cancelable: true }))
  );
};

const chip = (page, index) => page.locator('.vk-months__chip').nth(index);

test.describe('upcoming walks', () => {
  const STEP = 12;

  test.beforeEach(({ page }) => openWalks(page, '/kommende-ture/'));

  /** The count above the filters, and the cards of the first `shown` walks. */
  const expectWalks = async (page, expected, shown = STEP) => {
    await expect
      .poll(() => shownTitles(page.locator('.vk-card__title')))
      .toEqual(titles(expected.slice(0, shown)));
    await expect(page.locator('.vk-filtered-count')).toHaveText(
      String(expected.length)
    );
    await expect(
      page.getByRole('button', { name: 'Vis flere vandreture' })
    ).toHaveCount(expected.length > shown ? 1 : 0);
  };

  /** The same walks now, and after a reload with the filters in the URL. */
  const expectWalksAlsoAfterReload = async (page, expected) => {
    await expectWalks(page, expected);
    await page.reload();
    await expectWalks(page, expected);
  };

  test('without filters, all upcoming walks', async ({ page }) => {
    await expectWalks(page, upcoming);
  });

  test('filter by region', async ({ page }) => {
    const region = page.getByLabel('Region');
    await region.selectOption('hovedstaden');
    await expectWalksAlsoAfterReload(
      page,
      upcoming.filter(inRegion('København'))
    );
    await expect(region).toHaveValue('hovedstaden');
  });

  test('filter by organiser', async ({ page }) => {
    const organiser = page.getByLabel('Arrangør');
    await organiser.selectOption('Prøveholdet');
    await expectWalksAlsoAfterReload(page, upcoming.filter(by('Prøveholdet')));
    await expect(organiser.locator('option:checked')).toHaveText('Prøveholdet');
  });

  test('filter by length, one pill and then two', async ({ page }) => {
    const long = page.getByRole('button', { name: 'Lang (25+ km)' });
    const short = page.getByRole('button', { name: 'Kort (0–10 km)' });
    await long.click();
    await expectWalks(
      page,
      upcoming.filter(({ km }) => km.some(length => length > 25))
    );
    await short.click();
    await expectWalksAlsoAfterReload(
      page,
      upcoming.filter(({ km }) =>
        km.some(length => length <= 10 || length > 25)
      )
    );
    await expect(long).toHaveAttribute('aria-pressed', 'true');
    await expect(short).toHaveAttribute('aria-pressed', 'true');
  });

  test('filter by dates', async ({ page }) => {
    // From a day with a walk to a day with a walk: both are included.
    const from = upcoming.find(({ month }) => month === 2).date;
    const to = upcoming.findLast(({ month }) => month === 2).date;
    const fromInput = page.getByLabel('Fra dato');
    const toInput = page.getByLabel('Til dato');
    await fromInput.fill(from);
    await expectWalks(
      page,
      upcoming.filter(({ date }) => date >= from)
    );
    await toInput.fill(to);
    await expectWalksAlsoAfterReload(
      page,
      upcoming.filter(({ date }) => date >= from && date <= to)
    );
    await expect(fromInput).toHaveValue(from);
    await expect(toInput).toHaveValue(to);
  });

  test('free only', async ({ page }) => {
    const free = page.getByLabel('Kun gratis');
    await free.check();
    await expectWalksAlsoAfterReload(page, upcoming.filter(isFree));
    await expect(free).toBeChecked();
  });

  test('filters work together, and reset clears them', async ({ page }) => {
    await page.getByLabel('Region').selectOption('midtjylland');
    await page.getByLabel('Arrangør').selectOption('Testvandrerne');
    await page.getByLabel('Kun gratis').check();
    await chip(page, 1).click();
    // Without any one of the four, there would be more walks.
    const expected = upcoming.filter(
      ({ month, title }) => month === 1 && title.startsWith('Hedetur')
    );
    await expectWalks(page, expected);
    await page.getByRole('button', { name: 'Mellem (10–25 km)' }).click();
    await expectWalks(page, expected);

    await page.getByRole('button', { name: 'Nulstil' }).click();
    await expectWalks(page, upcoming);
    await expect(page.getByLabel('Region')).toHaveValue('');
    await expect(page.getByLabel('Arrangør')).toHaveValue('');
    await expect(page.getByLabel('Kun gratis')).not.toBeChecked();
    await expect(page.getByLabel('Fra dato')).toHaveValue('');
    await expect(page.getByLabel('Til dato')).toHaveValue('');
    await expect(
      page.locator('.vk-filters__pill[aria-pressed="true"]')
    ).toHaveCount(0);
    expect(new URL(page.url()).search).toBe('');
  });

  test('three quick changes of organiser end on the last one', async ({
    page,
  }) => {
    // Answers for the first two choices arrive after the last one's.
    let release;
    const released = new Promise(resolve => {
      release = resolve;
    });
    const late = [];
    await page.route(
      url =>
        !['testvandrerne', null].includes(url.searchParams.get('organiser')),
      async route => {
        late.push(route.request());
        await released;
        await route.continue();
      }
    );

    const organiser = page.getByLabel('Arrangør');
    await organiser.selectOption('Prøveholdet');
    await organiser.selectOption('Øvelsesklubben');
    await organiser.selectOption('Testvandrerne');
    const expected = upcoming.filter(by('Testvandrerne'));
    await expectWalks(page, expected);

    expect(late.length).toBeGreaterThan(0);
    release();
    for (const request of late) {
      await (await request.response()).finished();
    }
    // Let the page handle them before looking again.
    await page.evaluate(
      () => new Promise(resolve => requestIdleCallback(resolve))
    );
    await expectWalks(page, expected);
    await expect(organiser.locator('option:checked')).toHaveText(
      'Testvandrerne'
    );
  });

  test('"Vis flere" adds walks, also after a filter change', async ({
    page,
  }) => {
    const more = page.getByRole('button', { name: 'Vis flere vandreture' });
    await more.click();
    await expectWalks(page, upcoming, 2 * STEP);
    await more.click();
    await expectWalks(page, upcoming, 3 * STEP);

    const filtered = upcoming.filter(by('Testvandrerne'));
    await page.getByLabel('Arrangør').selectOption('Testvandrerne');
    await expectWalks(page, filtered);
    await more.click();
    await expectWalks(page, filtered, 2 * STEP);
    await page.reload();
    await expectWalks(page, filtered, 2 * STEP);
  });

  test('month chips', async ({ page }) => {
    // The first chip is the current month.
    const inMonth = upcoming.filter(({ month }) => month === 2);
    await chip(page, 2).click();
    await expectWalks(page, inMonth);
    await expect(chip(page, 2)).toHaveAttribute('aria-current', 'true');
    await expect(page.locator('.vk-months__chip[aria-current]')).toHaveCount(1);

    await page.getByLabel('Arrangør').selectOption('Testvandrerne');
    await expectWalksAlsoAfterReload(page, inMonth.filter(by('Testvandrerne')));

    await chip(page, 3).click();
    await expectWalks(
      page,
      upcoming.filter(({ month }) => month === 3).filter(by('Testvandrerne'))
    );
    // The active chip turns its month off again.
    await chip(page, 3).click();
    await expectWalks(page, upcoming.filter(by('Testvandrerne')));
    await expect(page.locator('.vk-months__chip[aria-current]')).toHaveCount(0);
  });

  test.describe('calendar', () => {
    const next = page => page.getByRole('button', { name: 'Næste måned' });
    const previous = page =>
      page.getByRole('button', { name: 'Forrige måned' });
    const day = (page, number) =>
      page.locator('.vk-calendar__num').getByText(number, { exact: true });

    /** The month, and the number of walks on each day that has any. */
    const expectMonth = async (page, month, list) => {
      const inMonth = list.filter(walk => walk.month === month);
      // English: WordPress's own Danish is not installed (site-test.sh).
      const label = new Date(inMonth[0].date).toLocaleDateString('en-GB', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
      });
      await expect(page.locator('.vk-calendar__month')).toHaveText(label);
      const expected = {};
      for (const { date } of inMonth) {
        const number = Number(date.slice(-2));
        expected[number] = (expected[number] ?? 0) + 1;
      }
      await expect
        .poll(() =>
          page
            .locator('.vk-calendar__day.has-events')
            .evaluateAll(days =>
              Object.fromEntries(
                days.map(el => [
                  el.querySelector('.vk-calendar__num').textContent,
                  Number(el.querySelector('.vk-calendar__dot').textContent),
                ])
              )
            )
        )
        .toEqual(expected);
    };

    const expectDay = (page, expected) =>
      expect
        .poll(() => shownTitles(page.locator('.vk-calendar__event-title')))
        .toEqual(titles(expected));

    const onDay5 = month => walk =>
      walk.month === month && /-05$/.test(walk.date);

    test.beforeEach(({ page }) =>
      page.getByRole('tab', { name: 'Kalender' }).click()
    );

    test('month arrows and choosing a day', async ({ page }) => {
      await next(page).click();
      await expectMonth(page, 1, upcoming);
      await next(page).click();
      await expectMonth(page, 2, upcoming);
      await previous(page).click();
      await expectMonth(page, 1, upcoming);

      await day(page, '5').click();
      await expectDay(page, upcoming.filter(onDay5(1)));
      await day(page, '8').click();
      await expectDay(
        page,
        upcoming.filter(({ month, date }) => month === 1 && /-08$/.test(date))
      );
      // The chosen day closes again.
      await day(page, '8').click();
      await expectDay(page, []);
    });

    test('follows the filters and the month chips', async ({ page }) => {
      const filtered = upcoming.filter(by('Testvandrerne'));
      await page.getByLabel('Arrangør').selectOption('Testvandrerne');
      await expect(page.locator('.vk-filtered-count')).toHaveText(
        String(filtered.length)
      );
      await next(page).click();
      await expectMonth(page, 1, filtered);
      await day(page, '5').click();
      await expectDay(page, filtered.filter(onDay5(1)));

      await chip(page, 2).click();
      await expectMonth(page, 2, filtered);
      await day(page, '5').click();
      await expectDay(page, filtered.filter(onDay5(2)));

      // Leaving the month of a chip turns the chip off, or the next month would
      // be empty.
      await next(page).click();
      await expectMonth(page, 3, filtered);
      await expect(page.locator('.vk-months__chip[aria-current]')).toHaveCount(
        0
      );
      await expect(page.locator('.vk-filtered-count')).toHaveText(
        String(filtered.length)
      );
    });
  });
});

test.describe('past walks', () => {
  const STEP = 10;

  test.beforeEach(({ page }) => openWalks(page, '/tidligere-vandreture/'));

  const more = page => page.getByRole('link', { name: 'Vis flere vandreture' });

  const expectWalks = async (page, expected, shown = STEP) => {
    await expect
      .poll(() => shownTitles(page.locator('.vk-past-walks__title')))
      .toEqual(titles(expected.slice(0, shown)));
    await expect(page.locator('.vk-past-walks__count')).toContainText(
      `${expected.length} `
    );
    await expect(more(page)).toHaveCount(expected.length > shown ? 1 : 0);
  };

  test('"Vis flere" adds walks, also after a filter change', async ({
    page,
  }) => {
    // Newest first, and nothing from more than 12 months ago.
    await expectWalks(page, past);
    await more(page).click();
    await expectWalks(page, past, 2 * STEP);
    await more(page).click();
    await expectWalks(page, past, 3 * STEP);

    const filtered = past.filter(by('Testvandrerne'));
    await page.getByLabel('Arrangør').selectOption('Testvandrerne');
    await expectWalks(page, filtered);
    await more(page).click();
    await expectWalks(page, filtered, 2 * STEP);
    await page.reload();
    await expectWalks(page, filtered, 2 * STEP);
  });

  test('filters and month chips', async ({ page }) => {
    await page.getByLabel('Region').selectOption('nordjylland');
    await expectWalks(page, past.filter(inRegion('Aalborg')));
    await page.getByLabel('Kun gratis').check();
    await expectWalks(page, past.filter(inRegion('Aalborg')).filter(isFree));
    await page.getByRole('button', { name: 'Nulstil' }).click();
    await expectWalks(page, past);

    // The first chip is the current month, the third is two months ago.
    const inMonth = past.filter(({ month }) => month === -2);
    await chip(page, 2).click();
    await expectWalks(page, inMonth);
    await page.getByLabel('Region').selectOption('hovedstaden');
    await expectWalks(page, inMonth.filter(inRegion('København')));
    await page.reload();
    await expectWalks(page, inMonth.filter(inRegion('København')));
  });
});
