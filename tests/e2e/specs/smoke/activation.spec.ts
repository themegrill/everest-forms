import { test, expect } from '@playwright/test';
import { ADMIN_STATE, debugLog, readSeed, wp } from '../../utils/wp-env';
import { phpErrors } from '../../utils/php-errors';

/** Does the plugin work at all? These run first; if one fails, there is no point running the rest. */

test('the plugin is active', () => {
  expect(wp('plugin', 'get', 'everest-forms', '--field=status')).toBe('active');
});

test('a visitor can open a page with a form', async ({ page }) => {
  const { formId, pageUrl } = readSeed();
  const response = await page.goto(pageUrl);
  expect(response?.status()).toBe(200);

  const form = page.locator(`form#evf-form-${formId}`);
  await expect(form.locator('input[name="everest_forms[form_fields][fullname]"]')).toBeVisible();
  await expect(form.locator('input[name="everest_forms[form_fields][email]"]')).toBeVisible();
  await expect(form.locator('.everest-forms-submit-button')).toBeVisible();
});

test.describe('as an admin', () => {
  test.use({ storageState: ADMIN_STATE });

  test('the builder opens a form with its fields', async ({ page }) => {
    const { formId } = readSeed();
    await page.goto(`/wp-admin/admin.php?page=evf-builder&tab=fields&form_id=${formId}`);

    const canvas = page.locator('#everest-forms-builder');
    await expect(canvas.locator('.everest-forms-field[data-field-type="email"]')).toBeVisible();
    await expect(canvas.locator('.everest-forms-field[data-field-type="textarea"]')).toBeVisible();
  });
});

// Last on purpose: it reads the errors written by the activation and by the pages opened above.
test('no PHP errors were logged', () => {
  expect(phpErrors(debugLog())).toEqual([]);
});
