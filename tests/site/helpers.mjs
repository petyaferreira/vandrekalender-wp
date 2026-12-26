import { expect } from '@playwright/test';

/**
 * What setup.php made. `pages`: `{ id, slug, path }`. `walks`, by date:
 * `{ id, path, title, month, date, municipality, organiser, km, prices }`, where
 * `month` counts from the current month: -1 is last month.
 */
export const { pages, walks } = JSON.parse(process.env.SITE_CONTENT);

/**
 * Collects what went wrong in the browser while a test uses the page. Call it
 * before opening the page, and `expect(problems()).toEqual([])` at the end.
 */
export const watchProblems = page => {
  const problems = [];
  page.on('pageerror', error => problems.push(`JavaScript: ${error.message}`));
  page.on('response', response => {
    // Only this site's own files, the plugins' included: another site being
    // down (Gravatar, for example) is not an update that broke something.
    if (
      response.url().startsWith(process.env.SITE_URL) &&
      response.status() >= 400 &&
      response.request().resourceType() !== 'document'
    ) {
      problems.push(`${response.status()}: ${response.url()}`);
    }
  });
  page.on('console', message => {
    // WordPress reports a directive it ignores only as a warning, and that is
    // how the slider once stopped without any error.
    if (message.type() === 'warning' && /data-wp-/.test(message.text())) {
      problems.push(`Console: ${message.text()}`);
    }
  });
  return () => problems;
};

/** Opens a path and checks the status. site-test.sh checks the PHP log. */
export const open = async (page, path, status = 200) => {
  const response = await page.goto(path);
  expect(response.status(), `status of ${path}`).toBe(status);
};

/** Opens a page with walks and waits until its filters react. */
export const openWalks = async (page, path) => {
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

/** Fills in the login form that is open. */
export const logIn = async (page, user, password) => {
  // WordPress focuses this field 200 ms after loading. Filling in the form before
  // that can put the password in the username field.
  await expect(page.locator('#user_login')).toBeFocused();
  await page.fill('#user_login', user);
  await page.fill('#user_pass', password);
  await page.click('#wp-submit');
  await page.waitForURL(url => !url.pathname.endsWith('/wp-login.php'));
};
