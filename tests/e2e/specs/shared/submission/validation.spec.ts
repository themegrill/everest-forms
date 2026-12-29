import { createContactForm, entryCount, fieldSelector, fillContactForm, submitForm, test, expect } from '../../../utils/forms';

const VALID = { fullname: 'Asha', email: 'asha@example.com', subject: 'Hello' };

test('the browser stops a form with missing or wrong answers', async ({ visitor }) => {
  const { formId, pageUrl } = createContactForm('Browser validation');
  await visitor.goto(pageUrl);
  const submit = visitor.locator('.everest-forms-submit-button');
  const errors = visitor.locator('label.evf-error:visible');
  // The server shows the same messages, so also check that nothing was sent to it.
  let sent = 0;
  visitor.on('request', (request) => request.method() === 'POST' && request.isNavigationRequest() && sent++);

  await submit.click();
  await expect(errors, 'Name, Email and Subject are required.').toHaveCount(3);

  await fillContactForm(visitor, { ...VALID, email: 'not-an-email' });
  await submit.click();
  await expect(errors, 'Only the email is wrong now.').toHaveCount(1);
  await expect(errors).toContainText(/valid email/i);
  expect(sent, 'The browser sent a form it should have stopped.').toBe(0);

  await visitor.locator(fieldSelector('email')).fill(VALID.email);
  await submitForm(visitor);
  expect(entryCount(formId), 'The corrected form should be saved.').toBe(1);
});

test('the server stops the same answers when the browser check is skipped', async ({ visitor }) => {
  const { formId, pageUrl } = createContactForm('Server validation');

  for (const [answers, message] of [
    [{ ...VALID, subject: '' }, /field is required/i],
    [{ ...VALID, email: 'not-an-email' }, /valid email/i],
  ] as const) {
    await visitor.goto(pageUrl);
    await fillContactForm(visitor, answers);
    // form.submit() sends the form without running any of the page's checks.
    await visitor.locator('form.everest-form').evaluate((form) => HTMLFormElement.prototype.submit.call(form));
    await expect(visitor.locator('.everest-forms-notice--error')).toBeVisible();
    await expect(visitor.locator('form.everest-form')).toContainText(message);
  }
  expect(entryCount(formId), 'A rejected form was saved anyway.').toBe(0);
});
