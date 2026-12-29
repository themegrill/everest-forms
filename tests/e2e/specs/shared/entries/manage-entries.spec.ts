import { createContactForm, entriesUrl, entryCount, fillContactForm, submitForm, test, expect } from '../../../utils/forms';

test('an entry can be viewed, trashed and deleted for good', async ({ page, visitor }) => {
  const { formId, pageUrl } = createContactForm('Manage entries');
  const answers = { fullname: 'Asha Rai', email: 'asha@example.com', subject: 'Opening hours', message: 'Open on Sunday?' };
  await visitor.goto(pageUrl);
  await fillContactForm(visitor, answers);
  await submitForm(visitor);

  const row = page.locator('tbody tr', { hasText: answers.fullname });
  await page.goto(entriesUrl(formId));
  await expect(row).toHaveCount(1);

  // Row links only appear on hover, so follow their address instead of clicking.
  const follow = async (selector: string) => page.goto((await row.locator(selector).first().getAttribute('href')) as string);

  await follow('a[href*="view-entry="]');
  for (const answer of Object.values(answers)) {
    await expect(page.locator('.evf-field-value', { hasText: answer }).first()).toBeVisible();
  }

  await page.goto(entriesUrl(formId));
  await follow('a[aria-label="Trash form entry"]');
  await page.goto(entriesUrl(formId));
  await expect(row, 'The trashed entry is still in the main list.').toHaveCount(0);

  await page.goto(entriesUrl(formId, 'trash'));
  await expect(row, 'The trashed entry is not in the trash.').toHaveCount(1);
  await follow('a[aria-label="Delete form entry permanently"]');
  expect(entryCount(formId), 'The entry is still in the database.').toBe(0);
});
