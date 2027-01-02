import { test, expect } from '../../../fixtures/form';
import { ANONYMOUS } from '../../../utils/wp-env';
import type { Page } from '@playwright/test';

/**
 * Regression guard: the date picker only starts on the form's own Date / Time
 * inputs.
 *
 * init_datepicker() selected every `.evf-field-date-time .flatpickr-field` on
 * the page, so look-alike markup in the post content around an embedded form
 * was handed to flatpickr as well. flatpickr reads its options from the
 * element's data-* attributes and writes prevArrow / nextArrow into the
 * calendar as HTML, so whoever could write that markup could run script for
 * everyone who opened the page.
 */

test.setTimeout(150_000);

const MARKER = 'evfQaDatePicker';

/**
 * @area    security
 * @tier    fresh
 * @guards  everest-forms-pro#1362
 * @source  Patchstack VDP 41125 — stored XSS through the date picker
 * @why     Look-alike date markup outside the form was initialised by the
 *          plugin's date picker, and its data-prev-arrow was written into the
 *          calendar as HTML. Guards that only the form's own inputs become
 *          pickers; does not assert the picker's styling, formats or arrows.
 */
test('the date picker ignores look-alike markup outside the form @fresh @security', async ({
  page,
  browser,
  form,
}) => {
  await addDateField(page, form.id);

  const nonce = await restNonce(page);
  const lookalike =
    '<div class="evf-field-date-time"><span id="evf-qa-lookalike" class="flatpickr-field" data-date-time="date" ' +
    `data-prev-arrow="&lt;img src=x onerror=&quot;document.body.dataset.${MARKER}=1&quot;&gt;"></span></div>`;
  const hostRes = await page.request.post('/wp-json/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    data: {
      title: `QA date picker host ${form.id}`,
      status: 'publish',
      content:
        `<!-- wp:html -->\n${lookalike}\n<!-- /wp:html -->\n\n` +
        `<!-- wp:shortcode -->\n[everest_form id="${form.id}"]\n<!-- /wp:shortcode -->`,
    },
  });
  expect(hostRes.status(), 'Could not publish a page to host the form and the look-alike markup.').toBe(201);
  const host = await hostRes.json();

  const visitor = await browser.newContext(ANONYMOUS);
  try {
    const vp = await visitor.newPage();
    await vp.goto(host.link, { waitUntil: 'domcontentloaded' });

    const own = vp.locator('form.everest-form .evf-field-date-time .flatpickr-field').first();
    await expect(
      own,
      'The hosted form has no Date / Time picker input, so this guard would pass without testing anything.',
    ).toBeAttached({ timeout: 30_000 });
    await expect
      .poll(() => own.evaluate((el) => Boolean((el as unknown as { _flatpickr?: unknown })._flatpickr)), {
        message:
          "The form's own date input never became a picker, so the date picker did not run and this guard proves nothing.",
        timeout: 30_000,
      })
      .toBe(true);

    await expect(
      vp.locator('#evf-qa-lookalike'),
      'The look-alike markup is missing from the page, so there was nothing for the date picker to ignore.',
    ).toBeAttached();
    expect(
      await vp
        .locator('#evf-qa-lookalike')
        .evaluate((el) => Boolean((el as unknown as { _flatpickr?: unknown })._flatpickr)),
      'The date picker started on markup from the page content, outside the form. Its data-* attributes ' +
        'then set flatpickr options, which is the stored XSS this guard exists for.',
    ).toBe(false);
    expect(
      await vp.locator('.flatpickr-prev-month img, .flatpickr-next-month img').count(),
      'A data-prev-arrow / data-next-arrow value was written into a calendar as HTML.',
    ).toBe(0);

    await vp.waitForLoadState('networkidle').catch(() => {
      /* The marker check below still runs. */
    });
    expect(
      await vp.evaluate((key) => document.body.dataset[key] ?? null, MARKER),
      'Script from the look-alike markup ran on page load.',
    ).toBeNull();
  } finally {
    await visitor.close();
    await page.request
      .delete(`/wp-json/wp/v2/pages/${host.id}?force=true`, { headers: { 'X-WP-Nonce': nonce } })
      .catch(() => {
        /* Never fail a run over cleanup. */
      });
  }
});

/**
 * Add a Date / Time field to the fixture's form through the builder, and save.
 */
async function addDateField(page: Page, formId: string): Promise<void> {
  await page.goto(`/wp-admin/admin.php?page=evf-builder&tab=fields&form_id=${formId}`, {
    waitUntil: 'domcontentloaded',
  });

  const button = page.locator('#everest-forms-add-fields-date-time');
  await expect(button, 'The builder offers no Date / Time field.').toBeVisible({ timeout: 30_000 });
  await button.click();

  await expect(
    page.locator('.everest-forms-field[data-field-type="date-time"]').first(),
    'Clicking the Date / Time field did not add it to the form.',
  ).toBeVisible({ timeout: 30_000 });

  await page.locator('.everest-forms-save-button').first().click();
  await expect(
    page.locator('.everest-forms-save-button'),
    'Saving the form with its new Date / Time field never finished.',
  ).toBeEnabled({ timeout: 30_000 });
  await page.waitForTimeout(1_000);
}

/**
 * A REST nonce for the logged-in admin, read off a wp-admin screen rather than
 * minted — cookie-authenticated REST requests are rejected without the nonce
 * WordPress itself issued for this session.
 */
async function restNonce(page: Page): Promise<string> {
  await page.goto('/wp-admin/post-new.php?post_type=page', { waitUntil: 'domcontentloaded' });
  const handle = await page.waitForFunction(
    () => (window as unknown as { wpApiSettings?: { nonce?: string } }).wpApiSettings?.nonce,
    undefined,
    { timeout: 30_000 },
  );
  const value = (await handle.jsonValue()) as string;
  expect(value, 'No REST nonce on the new-page screen; cannot create the host page.').toBeTruthy();
  return value;
}
