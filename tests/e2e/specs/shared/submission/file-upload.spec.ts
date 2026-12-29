import { createContactForm, entriesUrl, fillContactForm, submitForm, test, expect } from '../../../utils/forms';

const CONTENT = '%PDF-1.4\n% evf e2e upload\n';

test('an uploaded file reaches the entry unchanged', async ({ page, visitor }) => {
  const { formId, pageUrl } = createContactForm('File upload', {
    form_fields: { resume: { id: 'resume', type: 'file-upload', label: 'Resume', 'meta-key': 'resume', extensions: 'pdf' } },
    structure: { row_1: { grid_1: { 4: 'resume' } } },
  });
  await visitor.goto(pageUrl);
  await fillContactForm(visitor, { fullname: 'Asha', email: 'asha@example.com', subject: 'Job' });

  const chooser = visitor.waitForEvent('filechooser');
  await visitor.locator('.everest-forms-uploader').click();
  await (await chooser).setFiles({ name: 'resume.pdf', mimeType: 'application/pdf', buffer: Buffer.from(CONTENT) });
  await expect(visitor.locator('.dz-preview.dz-success')).toHaveCount(1);
  await submitForm(visitor);

  await page.goto(entriesUrl(formId));
  await page.goto((await page.locator('a[href*="view-entry="]').first().getAttribute('href')) as string);
  const file = page.locator('.evf-field-value a[href*="resume"]').first();
  const response = await page.request.get((await file.getAttribute('href')) as string);
  expect(response.status()).toBe(200);
  expect(await response.text()).toBe(CONTENT);
});
