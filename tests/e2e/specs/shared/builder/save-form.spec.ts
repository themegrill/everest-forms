import { createContactForm, test, expect } from '../../../utils/forms';

test('a field added in the builder is saved and shown to visitors', async ({ page, visitor }) => {
  const { formId, pageUrl } = createContactForm('Save form');
  const builder = `/wp-admin/admin.php?page=evf-builder&tab=fields&form_id=${formId}`;
  await page.goto(builder);

  await page.locator('#everest-forms-add-fields-number').click();
  const added = page.locator('#everest-forms-builder .everest-forms-field[data-field-type="number"]');
  await expect(added).toBeVisible();
  await added.click();
  await page.locator('.everest-forms-field-option:visible input[name$="[label]"]').first().fill('Guests');

  const saved = page.waitForResponse((response) =>
    (response.request().postData() ?? '').includes('action=everest_forms_save_form'),
  );
  await page.locator('.everest-forms-save-button').first().click();
  expect((await (await saved).json()).success).toBe(true);

  await page.goto(builder);
  await expect(added, 'The new field is gone after reopening the builder.').toContainText('Guests');
  await expect(page.locator('#everest-forms-builder .everest-forms-field')).toHaveCount(5);

  await visitor.goto(pageUrl);
  await expect(visitor.getByLabel('Guests')).toBeVisible();
});
