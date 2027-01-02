import type { Page } from '@playwright/test';
import { test, expect } from '../../../fixtures/form';

/**
 * Regression guard for themegrill/everest-forms-pro#1402.
 *
 * Duplicating a form used to force `is_new_form = true` on the copy. Pro reads
 * that flag to hide the legacy payment fields and the Payments tab on brand-new
 * forms, so a copy of a saved Stripe, Authorize.Net or PayPal form opened with a
 * blank payment field, no Payments tab, and either failed to save ("Meta Key
 * missing") or saved with its gateway settings erased.
 *
 * The visible symptom needs Pro and a payment add-on, which the @fresh site does
 * not have. What free owns is the flag itself, so that is what this asserts: a
 * copy of a form that has been saved is not a new form. The flag is read through
 * the plugin's own Export, which returns the stored form JSON as-is.
 */

test.setTimeout(150_000);

let duplicateId: string | null = null;

test.afterEach(async ({ page }) => {
  if (!duplicateId) return;
  const id = duplicateId;
  duplicateId = null;

  try {
    page.on('dialog', (dialog) => dialog.accept().catch(() => {}));
    await page.goto('/wp-admin/admin.php?page=evf-builder', { waitUntil: 'domcontentloaded' });
    const trash = page.locator(`a.submitdelete[href*="post=${id}"]`).first();
    if ((await trash.count()) > 0) {
      const href = await trash.getAttribute('href');
      if (href) await page.goto(href, { waitUntil: 'domcontentloaded' });
    }
  } catch {
    // Best-effort, as in the form fixture: cleanup must not mask the result.
  }
});

async function exportedFormData(page: Page, formId: string) {
  await page.goto('/wp-admin/admin.php?page=evf-tools&tab=export', { waitUntil: 'domcontentloaded' });
  const nonce = await page.locator('[name="everest-forms-export-nonce"]').inputValue();

  const response = await page.request.post('/wp-admin/admin.php?page=evf-tools&tab=export', {
    form: {
      'everest-forms-export-form': '1',
      'everest-forms-export-nonce': nonce,
      'form_ids[]': formId,
    },
  });
  expect(response.ok(), `Exporting form ${formId} failed with HTTP ${response.status()}.`).toBeTruthy();

  const exported = await response.json();
  return JSON.parse(exported.forms[0].form_post.post_content);
}

/**
 * @area    forms
 * @tier    fresh
 * @guards  themegrill/everest-forms-pro#1402
 * @source  write-fix 2026-12-04
 * @why     A duplicate carries its source's fields and payment settings, so it
 *          must keep the source's `is_new_form` state rather than being reset to
 *          a blank new form. Does not assert the Pro-side builder UI (needs Pro
 *          and a payment add-on); only the free-side state that drives it.
 *          Runs past 30s: it builds a form from a template and loads the
 *          builder twice, hence the 150s timeout.
 */
test('duplicating a saved form does not mark the copy as a new form @fresh @forms', async ({ page, form }) => {
  await page.goto(form.builderUrl('fields'), { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.everest-forms-overlay')).toBeHidden({ timeout: 60_000 });

  const [saveResponse] = await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes('admin-ajax.php') && (r.request().postData() ?? '').includes('everest_forms_save_form'),
      { timeout: 30_000 },
    ),
    page.locator('.everest-forms-save-button').click(),
  ]);
  expect((await saveResponse.json()).success, 'Saving the source form in the builder failed.').toBe(true);
  expect((await exportedFormData(page, form.id)).is_new_form, 'A saved form should no longer be new.').toBe(false);

  await page.goto('/wp-admin/admin.php?page=evf-builder', { waitUntil: 'domcontentloaded' });
  const duplicateHref = await page
    .locator(`a[href*="action=duplicate_form&form_id=${form.id}&"]`)
    .first()
    .getAttribute('href');
  expect(duplicateHref, `No Duplicate link for form ${form.id} in the forms list.`).toBeTruthy();

  await page.goto(duplicateHref as string, { waitUntil: 'domcontentloaded' });
  await expect(page).toHaveURL(/[?&]form_id=\d+/, { timeout: 45_000 });
  duplicateId = new URL(page.url()).searchParams.get('form_id');
  expect(duplicateId, 'Duplicating did not open the copy in the builder.').not.toBe(form.id);

  expect(
    (await exportedFormData(page, duplicateId as string)).is_new_form,
    'The copy of a saved form was marked as a new form, so Pro hides its legacy payment ' +
      'fields and Payments tab (pro#1402).',
  ).toBe(false);
});
