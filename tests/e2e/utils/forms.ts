import { test as base, expect, type Page } from '@playwright/test';
import { ANONYMOUS, wpEval } from './wp-env';

/** `page` is the admin; `visitor` is someone who is not logged in. */
export const test = base.extend<{ visitor: Page }>({
  visitor: async ({ browser }, use) => {
    const context = await browser.newContext(ANONYMOUS);
    await use(await context.newPage());
    await context.close();
  },
});

export { expect };

export type ContactForm = { formId: number; pageUrl: string };
export type Email = { to: string | string[]; subject: string; message: string };

/** A contact form (name, email, subject, message) on its own page. `changes` is merged into the saved form data. */
export function createContactForm(title: string, changes: object = {}): ContactForm {
  const json = Buffer.from(JSON.stringify(changes)).toString('base64');
  return wpEval(`evf_e2e_create_contact_form( '${title}', json_decode( base64_decode( '${json}' ), true ) )`);
}

export const fieldSelector = (id: string): string => `[name="everest_forms[form_fields][${id}]"]`;

export async function fillContactForm(page: Page, values: Record<string, string>): Promise<void> {
  for (const [id, value] of Object.entries(values)) {
    await page.locator(fieldSelector(id)).fill(value);
  }
}

export async function submitForm(page: Page): Promise<void> {
  await page.locator('.everest-forms-submit-button').click();
  await expect(page.locator('.everest-forms-notice--success'), 'The form was not accepted.').toBeVisible();
}

export const entryCount = (formId: number): number => wpEval(`count( evf_get_entries_ids( ${formId} ) )`);
export const mailbox = (): Email[] => wpEval('evf_e2e_mailbox()');
export const emptyMailbox = (): void => void wpEval("delete_option( 'evf_e2e_mailbox' )");
export const entriesUrl = (formId: number, status = ''): string =>
  `/wp-admin/admin.php?page=evf-entries&form_id=${formId}${status && `&status=${status}`}`;
