import { readdirSync, readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { open, pages, watchProblems } from './helpers.mjs';

const root = new URL('../../', import.meta.url);

test('blocks.html has every block of the plugin', () => {
  const blocks = new URL(
    'wp-content/plugins/vandrekalender-events/blocks/',
    root
  );
  const content = readFileSync(new URL('blocks.html', import.meta.url), 'utf8');
  const missing = readdirSync(blocks, { withFileTypes: true })
    .filter(entry => entry.isDirectory())
    .map(({ name }) =>
      JSON.parse(readFileSync(new URL(`${name}/block.json`, blocks), 'utf8'))
    )
    .filter(({ name }) => !content.includes(`<!-- wp:${name} `))
    .map(({ name }) => name);
  expect(missing, 'add these blocks to tests/site/blocks.html').toEqual([]);
});

const paths = [
  ['front page', '/'],
  ['post', '/hello-world/'],
  ['search', '/?s=hello'],
  ['organisers', '/arrangoerer/'],
  ['not found', '/no-such-page/', 404],
  ...pages.map(({ slug, path }) => [slug, path]),
];

for (const [name, path, status] of paths) {
  test(`page loads without errors: ${name}`, async ({ page }) => {
    const problems = watchProblems(page);
    await open(page, path, status);
    await expect(page.locator('main').first()).toBeVisible();
    await page.waitForLoadState('networkidle');
    expect(problems()).toEqual([]);
  });
}

test('header and footer each show their own menu', async ({ page }) => {
  await open(page, '/');
  for (const [part, label] of [
    ['header', 'Header link'],
    ['footer', 'Footer link'],
  ]) {
    await expect(
      page.locator(`${part} .wp-block-navigation-item__label`),
      `the menus in setup.php must have the IDs in parts/${part}.html`
    ).toHaveText([label]);
  }
});

test.describe('blocks', () => {
  test.beforeEach(async ({ page }) => {
    await open(page, pages.find(({ slug }) => slug === 'blocks').path);
  });

  const translate = slider =>
    slider
      .locator('.swiper-wrapper')
      .evaluate(el => new DOMMatrix(getComputedStyle(el).transform).m41);

  test('every slider starts', async ({ page }) => {
    const sliders = page.locator('.wp-block-vandrekalender-slider');
    await expect(sliders).toHaveCount(4);
    for (const slider of await sliders.all()) {
      await expect(slider).toHaveClass(/swiper-initialized/);
    }
  });

  test('marquee moves by itself', async ({ page }) => {
    const slider = page.locator('.wp-block-vandrekalender-slider.is-marquee');
    await expect(slider).toHaveClass(/swiper-initialized/);
    const before = await translate(slider);
    await expect.poll(() => translate(slider)).not.toBe(before);
  });

  test('normal slider: next and previous', async ({ page }) => {
    const slider = page.locator('.wp-block-vandrekalender-slider.is-normal');
    const active = slider.locator('.swiper-slide-active');
    await expect(active).toHaveText('normal 1');
    await slider.locator('.swiper-button-next').click();
    await expect(active).toHaveText('normal 2');
    // Swiper ignores a click while the slide is still moving.
    await expect
      .poll(() => slider.evaluate(el => el.swiper.animating))
      .toBe(false);
    await slider.locator('.swiper-button-prev').click();
    await expect(active).toHaveText('normal 1');
  });

  test('hero slider: arrows move the counter', async ({ page }) => {
    const slider = page.locator(
      '.wp-block-vandrekalender-slider.is-hero-progress'
    );
    const counter = slider.locator('.swiper-page-counter');
    await expect(counter).toHaveText('1 / 5');
    await slider.locator('.swiper-button-next').click();
    await expect(counter).toHaveText('2 / 5');
  });

  test('vertical slider: the text menu changes slide', async ({ page }) => {
    const slider = page.locator('.wp-block-vandrekalender-slider.is-vertical');
    const buttons = slider.locator('.swiper-text-nav__btn');
    await expect(buttons).toHaveCount(5);
    await buttons.nth(2).click();
    await expect(buttons.nth(2)).toHaveClass(/is-active/);
    await expect(slider.locator('.swiper-slide-active')).toHaveText(
      'vertical 3'
    );
  });

  test('tabs: a click shows the other panel', async ({ page }) => {
    const tabs = page.locator('.wp-block-vandrekalender-tabs');
    await expect(tabs.getByText('First panel')).toBeVisible();
    await expect(tabs.getByText('Second panel')).toBeHidden();
    await tabs.getByRole('tab', { name: 'Two' }).click();
    await expect(tabs.getByText('Second panel')).toBeVisible();
    await expect(tabs.getByText('First panel')).toBeHidden();
  });

  test('link box is a link', async ({ page }) => {
    await expect(page.getByRole('link', { name: 'Link box' })).toHaveAttribute(
      'href',
      'https://example.com/'
    );
  });
});
