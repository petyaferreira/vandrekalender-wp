import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.SITE_URL;
if (!baseURL) {
  throw new Error('Run ./site-test.sh, which starts the site first.');
}

export default defineConfig({
  testDir: '.',
  outputDir: '../../test-results',
  // One small container serves the site, and the editor tests share a user.
  workers: 1,
  timeout: 60000,
  expect: { timeout: 15000 },
  forbidOnly: !!process.env.CI,
  reporter: [
    ['list'],
    ['html', { open: 'never', outputFolder: '../../playwright-report' }],
  ],
  use: {
    ...devices['Desktop Chrome'],
    baseURL,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
});
