import { defineConfig, devices } from '@playwright/test';
import { ADMIN_STATE, SITE_URL } from './utils/wp-env';

/**
 * E2E tests against the wp-env test site described by `.wp-env.json`.
 *
 * Order: reset and seed the site, smoke test, main tests, then keep the PHP log.
 * If the smoke test fails, the main tests do not run.
 */
export default defineConfig({
  outputDir: '../../test-results',
  // Creating a form in the builder and publishing a page can take 20s before a test checks anything.
  timeout: 60_000,
  // One at a time: the tests share one site, and settings and styles are single rows in its options table.
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: [
    ['list'],
    // On GitHub: marks failures on the PR, and names tests that only passed on a retry.
    ...(process.env.GITHUB_ACTIONS ? [['github'] as const] : []),
    ['html', { outputFolder: '../../playwright-report', open: 'never' }],
    ['json', { outputFile: '../../test-results/results.json' }],
  ],
  use: {
    ...devices['Desktop Chrome'],
    baseURL: SITE_URL,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [
    { name: 'free:seed', testDir: './setup', testMatch: 'seed.setup.ts', teardown: 'free:logs' },
    { name: 'free:smoke', testDir: './specs/smoke', dependencies: ['free:seed'] },
    {
      name: 'free',
      testDir: './specs',
      testMatch: ['shared/**/*.spec.ts', 'free/**/*.spec.ts'],
      dependencies: ['free:smoke'],
      use: { viewport: { width: 1440, height: 900 }, storageState: ADMIN_STATE },
    },
    { name: 'free:logs', testDir: './setup', testMatch: 'logs.teardown.ts' },
  ],
});
