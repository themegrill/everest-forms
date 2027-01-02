import { test as setup, expect } from '@playwright/test';
import fs from 'fs';
import path from 'path';
import { ADMIN, ADMIN_STATE, SITE_URL, clearDebugLog, wp, wpEnv, wpEval, writeSeed } from '../utils/wp-env';

/** Start every run from a clean WordPress, so nothing left by an earlier run can make a test pass. */
setup('reset the site and create the test data', async ({ page, request }) => {
  setup.setTimeout(180_000);

  const plugin = path.join(__dirname, '..', '..', '..', 'build', 'everest-forms', 'everest-forms.php');
  expect(fs.existsSync(plugin), 'The plugin is not built. Run `npm run build` in the plugin folder.').toBe(true);
  await expect(
    request.get(SITE_URL, { maxRedirects: 0 }),
    `Nothing answers on ${SITE_URL}. Run \`npm run env:start\` in tests/e2e.`,
  ).resolves.toBeTruthy();

  clearDebugLog();
  wpEnv('reset');
  // wp-env hides a failed activation, so activate again where a failure is reported.
  wp('plugin', 'activate', 'everest-forms');
  wp('rewrite', 'structure', '/%postname%/', '--hard');
  // The first admin page after activation redirects to the welcome screen.
  wp('eval', 'delete_transient( "_evf_activation_redirect" );');

  const title = 'E2E contact form';
  writeSeed({ title, ...wpEval<{ formId: number; pageUrl: string }>(`evf_e2e_create_contact_form( '${title}' )`) });

  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(ADMIN.user);
  await page.locator('#user_pass').fill(ADMIN.password);
  await page.locator('#wp-submit').click();
  await expect(page.locator('#wpadminbar')).toBeVisible();
  await page.context().storageState({ path: ADMIN_STATE });
});
