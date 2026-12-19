import { expect, test } from '@playwright/test';
import { open, pages, watchProblems } from './helpers.mjs';

test.beforeEach(async ({ page }) => {
  await page.goto('/wp-login.php');
  // WordPress focuses this field 200 ms after loading. Filling in the form before
  // that can put the password in the username field.
  await expect(page.locator('#user_login')).toBeFocused();
  await page.fill('#user_login', process.env.SITE_USER);
  await page.fill('#user_pass', process.env.SITE_PASSWORD);
  await page.click('#wp-submit');
  await page.waitForURL(url => !url.pathname.endsWith('/wp-login.php'));
  // On a new site, plugins such as Rank Math first redirect to a welcome screen
  // of their own, once each. Reload until wp-admin itself opens.
  await expect(async () => {
    await page.goto('/wp-admin/');
    await expect(page.locator('#wpadminbar')).toBeVisible({ timeout: 2000 });
  }).toPass();
});

for (const path of ['index.php', 'plugins.php', 'upload.php']) {
  test(`wp-admin opens: ${path}`, async ({ page }) => {
    await open(page, `/wp-admin/${path}`);
    await expect(page.locator('#wpbody')).toBeVisible();
  });
}

for (const { id, slug } of pages) {
  test(`editor opens without broken blocks: ${slug}`, async ({ page }) => {
    const problems = watchProblems(page);
    await open(page, `/wp-admin/post.php?post=${id}&action=edit`);
    await page.waitForFunction(
      () => window.wp?.data?.select('core/block-editor')?.getBlockCount() > 0
    );
    // "missing" is a block that is not registered; invalid is one whose saved
    // HTML no longer matches its code ("unexpected or invalid content").
    const broken = await page.evaluate(() => {
      const flat = blocks =>
        blocks.flatMap(block => [block, ...flat(block.innerBlocks)]);
      return flat(window.wp.data.select('core/block-editor').getBlocks())
        .filter(block => !block.isValid || block.name === 'core/missing')
        .map(block => block.attributes.originalName || block.name);
    });
    expect(broken).toEqual([]);

    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    await expect(canvas.locator('[data-block]').first()).toBeVisible();
    // Shown in place of a block whose editor code crashed.
    await expect(canvas.locator('.block-editor-warning')).toHaveCount(0);
    expect(problems()).toEqual([]);
  });
}
