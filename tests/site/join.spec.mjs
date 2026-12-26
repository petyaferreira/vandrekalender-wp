import { expect, test } from '@playwright/test';
import { logIn, open, walks, watchProblems } from './helpers.mjs';

// "Jeg kommer" on a walk's own page. Each test uses a walk of its own, so what
// one test signs up for does not change another. Users are made in setup.php.

const walk = name =>
  walks.find(({ month, title }) => month === 1 && title.startsWith(name));

const PASSWORD = 'site-test';
const card = page => page.locator('.vk-info-card');
const join = page => card(page).getByRole('button', { name: 'Jeg kommer' });
const attending = page => card(page).getByRole('button', { name: 'Deltager' });
const dialog = page =>
  page.getByRole('dialog').filter({ hasText: 'Vil du afmelde dig?' });

let problems;
test.beforeEach(({ page }) => {
  problems = watchProblems(page);
});
test.afterEach(() => {
  expect(problems()).toEqual([]);
});

const openLoggedIn = async (page, user, path) => {
  await open(page, `/wp-login.php?redirect_to=${encodeURIComponent(path)}`);
  await logIn(page, user, PASSWORD);
  await expect(page).toHaveURL(url => url.pathname === path);
};

/**
 * The number of people signed up is only shown to the organiser, in the email
 * they get about each change. Mailpit catches it.
 */
const expectOrganiserEmail = async (request, title, subject, text) => {
  let message;
  await expect
    .poll(async () => {
      const query = new URLSearchParams({
        query: `to:arrangoer@example.com subject:"${subject} ${title}"`,
      });
      const found = await request.get(
        `${process.env.SITE_MAIL_URL}/api/v1/search?${query}`
      );
      const { messages } = await found.json();
      message = messages[0];
      return messages.length;
    })
    .toBe(1);
  const mail = await request.get(
    `${process.env.SITE_MAIL_URL}/api/v1/message/${message.ID}`
  );
  expect((await mail.json()).Text).toContain(text);
};

test('logged out: log in first, and then you are signed up', async ({
  page,
}) => {
  const { path } = walk('Skovtur');
  await open(page, path);
  await expect(
    card(page).getByText('Du skal have en konto for at tilmelde dig.')
  ).toBeVisible();
  await join(page).click();

  await logIn(page, 'deltager1', PASSWORD);
  await expect(page).toHaveURL(url => url.pathname === path);
  await expect(attending(page)).toBeVisible();
  await expect(
    card(page).getByText('Du er tilmeldt — vi har sendt dig en bekræftelse')
  ).toBeVisible();

  await open(page, path);
  await expect(attending(page)).toBeVisible();
  await expect(card(page).getByText('Du er tilmeldt denne tur.')).toBeVisible();
});

test('logged in: sign up, change your mind twice, and cancel', async ({
  page,
}) => {
  await openLoggedIn(page, 'deltager1', walk('Strandtur').path);
  await join(page).click();
  await expect(attending(page)).toBeVisible();
  await expect(join(page)).toHaveCount(0);
  await expect(
    card(page).getByText('Du er tilmeldt — vi har sendt dig en bekræftelse')
  ).toBeVisible();
  await page.reload();
  await expect(attending(page)).toBeVisible();

  await attending(page).click();
  await dialog(page)
    .getByRole('button', { name: 'Nej, behold min plads' })
    .click();
  await expect(dialog(page)).toBeHidden();
  await expect(attending(page)).toBeVisible();

  await attending(page).click();
  await dialog(page).getByRole('button', { name: 'Ja, afmeld mig' }).click();
  await expect(dialog(page)).toBeHidden();
  await expect(join(page)).toBeVisible();
  await page.reload();
  await expect(join(page)).toBeVisible();
});

test('the organiser is told how many people come', async ({
  browser,
  page,
  request,
}) => {
  const { path, title } = walk('Bytur');
  await openLoggedIn(page, 'deltager1', path);
  await join(page).click();
  await expect(attending(page)).toBeVisible();
  await expectOrganiserEmail(
    request,
    title,
    'deltager1 kommer til',
    '1 person har tilmeldt sig'
  );

  const other = await browser.newPage();
  await openLoggedIn(other, 'deltager2', path);
  // Someone else being signed up does not make you signed up.
  await join(other).click();
  await expect(attending(other)).toBeVisible();
  await expectOrganiserEmail(
    request,
    title,
    'deltager2 kommer til',
    '2 personer har tilmeldt sig'
  );
  await other.close();

  await attending(page).click();
  await dialog(page).getByRole('button', { name: 'Ja, afmeld mig' }).click();
  await expect(join(page)).toBeVisible();
  await expectOrganiserEmail(
    request,
    title,
    'deltager1 har afmeldt sig',
    '1 person er tilmeldt nu'
  );
});

test('no button for the organiser, or on a past walk', async ({ page }) => {
  await openLoggedIn(page, 'arrangoer', walk('Skovtur').path);
  await expect(
    card(page).getByText('Du er arrangør af denne tur')
  ).toBeVisible();
  await expect(join(page)).toHaveCount(0);

  await page.context().clearCookies();
  await open(page, walks.find(({ month }) => month === -1).path);
  await expect(
    card(page).getByText('Denne tur har fundet sted.')
  ).toBeVisible();
  await expect(join(page)).toHaveCount(0);
});
