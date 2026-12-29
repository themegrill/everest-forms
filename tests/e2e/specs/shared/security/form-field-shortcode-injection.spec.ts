import { test, expect } from '../../../fixtures/form';
import { ANONYMOUS } from '../../../utils/wp-env';
import type { Page } from '@playwright/test';

/**
 * Regression guard: a submitted textarea value re-rendered into a block-embedded
 * form cannot run as a shortcode.
 *
 * When a form is shown through the plugin's own "Everest Forms" block
 * (everest-forms/form-selector), the block renders during do_blocks()
 * (the_content priority 9) and that output is then scanned by do_shortcode()
 * (priority 11). The textarea printed a reflected POST value in element body
 * with esc_html(), which leaves [ and ] intact — so an anonymous visitor could
 * post [audio src=...] as the field value and have WordPress run the core
 * shortcode, returning its output in the response. The shortcode form embed is
 * not affected: only the block's do_blocks() output is re-scanned.
 *
 * The textarea now entity-encodes square brackets in the reflected body
 * (&#x5B; / &#x5D;), so the value still displays as typed but do_shortcode() can
 * no longer read it as a shortcode.
 */

test.setTimeout(150_000);

const MARKER = 'https://attacker.example/evf-qa-shortcode.mp3';

/**
 * @area    security
 * @tier    fresh
 * @source  Patchstack VDP 0c73d06c — unauthenticated shortcode execution via a reflected form field
 * @why     An anonymous visitor could make WordPress run an attacker-chosen
 *          shortcode by posting [shortcode] text as a textarea value of a
 *          block-embedded form. Guards that the reflected value is inert, not
 *          the textarea's styling, and not the shortcode-embed path core
 *          already protects.
 */
test('a reflected textarea value cannot run a shortcode on a block-embedded form @fresh @security', async ({
  page,
  browser,
  form,
}) => {
  // Host the form through the block, not the shortcode: only the block's
  // do_blocks() output is re-scanned by do_shortcode(), so the shortcode embed
  // would prove nothing.
  const nonce = await restNonce(page);
  const hostRes = await page.request.post('/wp-json/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    data: {
      title: `QA block form host ${form.id}`,
      status: 'publish',
      content: `<!-- wp:everest-forms/form-selector {"formId":"${form.id}"} /-->`,
    },
  });
  expect(
    hostRes.status(),
    'Could not publish a block page to host the form, so the block render path is unreachable.',
  ).toBe(201);
  const host = await hostRes.json();

  const visitor = await browser.newContext(ANONYMOUS);
  try {
    const vp = await visitor.newPage();
    await vp.goto(host.link, { waitUntil: 'domcontentloaded' });

    const textarea = vp.locator('textarea[name^="everest_forms[form_fields]"]').first();
    await expect(
      textarea,
      'The hosted form has no textarea field, so this guard would pass without testing anything.',
    ).toBeAttached({ timeout: 30_000 });
    const fieldName = (await textarea.getAttribute('name')) as string;

    // Anonymous POST straight to the page, the way the PoC does — no form UI, no
    // admin cookies, no nonce; the plugin re-renders the form with the value.
    const exploit = await vp.request.post(host.link, {
      form: { 'everest_forms[id]': form.id, [fieldName]: `[audio src=${MARKER}]` },
    });
    const exploitHtml = await exploit.text();

    expect(
      exploitHtml.includes('wp-audio-shortcode'),
      'An anonymous POST of [audio src=...] into the textarea ran the core [audio] shortcode and ' +
        'returned its rendered output. This is the unauthenticated shortcode execution this guard exists for.',
    ).toBe(false);

    // Control: the same text without brackets is echoed back verbatim, proving
    // the form really does reflect the submitted value — so the check above is
    // asserting on a live reflection, not a form that ignored the input.
    const control = await vp.request.post(host.link, {
      form: { 'everest_forms[id]': form.id, [fieldName]: `audio src=${MARKER}` },
    });
    expect(
      (await control.text()).includes(`audio src=${MARKER}`),
      'The form did not reflect the submitted textarea value at all, so the guard proves nothing.',
    ).toBe(true);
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
 * @area    security
 * @tier    fresh
 * @source  QA review of PR #1691 — same reflected shortcode execution through the WYSIWYG field
 * @why     The WYSIWYG field passes the reflected value to wp_editor(), which
 *          HTML-escapes it but leaves [ and ] intact, so the block's output was
 *          re-scanned by do_shortcode() exactly as the textarea's was. Guards
 *          that the reflected rich-text value is inert; does not assert the
 *          editor's toolbar, styling or TinyMCE behaviour.
 */
test('a reflected WYSIWYG value cannot run a shortcode on a block-embedded form @fresh @security', async ({
  page,
  browser,
  form,
}) => {
  const fieldId = await addWysiwygField(page, form.id);

  const nonce = await restNonce(page);
  const hostRes = await page.request.post('/wp-json/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    data: {
      title: `QA block form host ${form.id}`,
      status: 'publish',
      content: `<!-- wp:everest-forms/form-selector {"formId":"${form.id}"} /-->`,
    },
  });
  expect(
    hostRes.status(),
    'Could not publish a block page to host the form, so the block render path is unreachable.',
  ).toBe(201);
  const host = await hostRes.json();

  const visitor = await browser.newContext(ANONYMOUS);
  try {
    const vp = await visitor.newPage();
    await vp.goto(host.link, { waitUntil: 'domcontentloaded' });

    const fieldName = `everest_forms[form_fields][${fieldId}]`;
    await expect(
      vp.locator(`textarea[name="${fieldName}"]`),
      'The hosted form has no WYSIWYG field, so this guard would pass without testing anything.',
    ).toBeAttached({ timeout: 30_000 });

    const exploit = await vp.request.post(host.link, {
      form: { 'everest_forms[id]': form.id, [fieldName]: `[audio src=${MARKER}]` },
    });
    expect(
      (await exploit.text()).includes('wp-audio-shortcode'),
      'An anonymous POST of [audio src=...] into the WYSIWYG field ran the core [audio] shortcode ' +
        'and returned its rendered output. This is the unauthenticated shortcode execution this guard exists for.',
    ).toBe(false);

    const control = await vp.request.post(host.link, {
      form: { 'everest_forms[id]': form.id, [fieldName]: `audio src=${MARKER}` },
    });
    expect(
      (await control.text()).includes(`audio src=${MARKER}`),
      'The form did not reflect the submitted WYSIWYG value at all, so the guard proves nothing.',
    ).toBe(true);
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
 * @area    security
 * @tier    fresh
 * @guards  everest-forms-pro#1325
 * @source  Patchstack VDP 0c73d06c — success message read from the request
 * @why     A valid submission could carry its own success message, display
 *          location and form state as POST or query-string parameters, and the
 *          block's output was then re-scanned by do_shortcode(). Guards that the
 *          request cannot set them; does not assert the message's wording,
 *          styling or position.
 */
test('a submitted success message cannot run a shortcode on a block-embedded form @fresh @security', async ({
  page,
  browser,
  form,
}) => {
  const nonce = await restNonce(page);
  const host = await publishBlockHost(page, nonce, form.id);

  const visitor = await browser.newContext(ANONYMOUS);
  try {
    const vp = await visitor.newPage();
    await vp.goto(host.link, { waitUntil: 'domcontentloaded' });
    await expect(vp.locator('form.everest-form'), 'The hosted page shows no form.').toBeAttached({
      timeout: 30_000,
    });

    await vp.evaluate((marker) => {
      const form = document.querySelector('form.everest-form') as HTMLFormElement;
      form.querySelectorAll<HTMLInputElement>('[name^="everest_forms[form_fields]"]').forEach((el) => {
        if (el.disabled || ['hidden', 'submit', 'button', 'file'].includes(el.type)) return;
        if (el.type === 'checkbox' || el.type === 'radio') el.checked = true;
        else if (el.tagName === 'SELECT') (el as unknown as HTMLSelectElement).selectedIndex = (el as unknown as HTMLSelectElement).options.length - 1;
        else if (el.type === 'email') el.value = 'qa@example.com';
        else if (el.type === 'url') el.value = 'https://example.com';
        else if (el.type === 'number') el.value = '1';
        else if (el.type === 'tel') el.value = '+15555550100';
        else el.value = 'QA visitor';
      });
      const extra: Record<string, string> = {
        evf_popup_message: `[audio src=${marker}]`,
        evf_message_display_location: 'top',
        evf_form_state_type: 'reset',
      };
      const action = new URL(form.action || location.href);
      Object.entries(extra).forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
        action.searchParams.set(name, value);
      });
      form.action = action.toString();
      form.noValidate = true;
      (window as unknown as { jQuery?: (el: Element) => { off: (e: string) => void } }).jQuery?.(form).off('submit');
    }, MARKER);
    const [response] = await Promise.all([
      vp.waitForNavigation(),
      vp.evaluate(() => HTMLFormElement.prototype.submit.call(document.querySelector('form.everest-form'))),
    ]);
    const html = (await response?.text()) ?? '';

    expect(
      html.includes('everest-forms-notice--success'),
      'The submission did not succeed, so the success-message path was never reached and the guard proves nothing.',
    ).toBe(true);
    expect(
      html.includes('wp-audio-shortcode'),
      'A success message sent with the submission ran the core [audio] shortcode. ' +
        'This is the unauthenticated shortcode execution this guard exists for.',
    ).toBe(false);
    expect(
      html.includes(MARKER),
      'The success message shown to the visitor was taken from the submitted request instead of the form settings.',
    ).toBe(false);

    const stateUrl = new URL(host.link);
    stateUrl.searchParams.set('evf_form_state_type', 'evfqastate');
    const stateHtml = await (await vp.request.get(stateUrl.toString())).text();
    expect(
      stateHtml.includes(`data-formid="${form.id}"`),
      'The hosted page did not render the form, so the form state check proves nothing.',
    ).toBe(true);
    expect(
      stateHtml.includes('data-form_state_type="evfqastate"'),
      'The form state was taken from the request URL.',
    ).toBe(false);
  } finally {
    await visitor.close();
    await deletePage(page, nonce, host.id);
  }
});

/**
 * @area    security
 * @tier    fresh
 * @guards  everest-forms-pro#1325
 * @source  Patchstack VDP 0c73d06c — reflected input values keep shortcode brackets
 * @why     A failed submission re-renders text and email inputs with the posted
 *          value in their value attribute, inside the block's output that
 *          do_shortcode() scans. Guards that the brackets are entity-encoded
 *          there; does not assert which field types the template contains.
 */
test('a reflected text or email value keeps its brackets encoded on a block-embedded form @fresh @security', async ({
  page,
  browser,
  form,
}) => {
  const nonce = await restNonce(page);
  const host = await publishBlockHost(page, nonce, form.id);

  const visitor = await browser.newContext(ANONYMOUS);
  try {
    const vp = await visitor.newPage();
    await vp.goto(host.link, { waitUntil: 'domcontentloaded' });
    const names = await vp
      .locator('form.everest-form input[type="text"][name^="everest_forms[form_fields]"], form.everest-form input[type="email"][name^="everest_forms[form_fields]"]')
      .evaluateAll((els) => els.map((el) => el.getAttribute('name') as string));
    expect(
      names.length,
      'The hosted form has no text or email input, so this guard would pass without testing anything.',
    ).toBeGreaterThan(0);

    const posted: Record<string, string> = { 'everest_forms[id]': form.id };
    names.forEach((name) => (posted[name] = `[audio src=${MARKER}]`));
    const html = await (await vp.request.post(host.link, { form: posted })).text();

    expect(
      html.includes(`value="[audio src=${MARKER}]"`),
      'A posted value was re-rendered into an input value attribute with its shortcode brackets intact.',
    ).toBe(false);
    expect(
      html.includes(`value="&#x5B;audio src=${MARKER}&#x5D;"`),
      'The form did not reflect the posted value at all, so the guard proves nothing.',
    ).toBe(true);
    expect(html.includes('wp-audio-shortcode'), 'A reflected input value ran the core [audio] shortcode.').toBe(false);
  } finally {
    await visitor.close();
    await deletePage(page, nonce, host.id);
  }
});

/**
 * Publish a page that shows the form through the plugin's own block.
 */
async function publishBlockHost(page: Page, nonce: string, formId: string): Promise<{ id: number; link: string }> {
  const res = await page.request.post('/wp-json/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    data: {
      title: `QA block form host ${formId}`,
      status: 'publish',
      content: `<!-- wp:everest-forms/form-selector {"formId":"${formId}"} /-->`,
    },
  });
  expect(res.status(), 'Could not publish a block page to host the form, so the block render path is unreachable.').toBe(201);
  return res.json();
}

/**
 * Delete a host page; never fail a run over cleanup.
 */
async function deletePage(page: Page, nonce: string, id: number): Promise<void> {
  await page.request
    .delete(`/wp-json/wp/v2/pages/${id}?force=true`, { headers: { 'X-WP-Nonce': nonce } })
    .catch(() => {
      /* Never fail a run over cleanup. */
    });
}

/**
 * Add a WYSIWYG field to the fixture's form through the builder, and save.
 * Returns the id the builder assigned, since the front-end input is named after it.
 */
async function addWysiwygField(page: Page, formId: string): Promise<string> {
  await page.goto(`/wp-admin/admin.php?page=evf-builder&tab=fields&form_id=${formId}`, {
    waitUntil: 'domcontentloaded',
  });

  const button = page.locator('#everest-forms-add-fields-wysiwyg');
  await expect(
    button,
    'The builder offers no WYSIWYG field at all, so there is nothing to guard here.',
  ).toBeVisible({ timeout: 30_000 });

  const locked = await button.evaluate((el) =>
    el.classList.contains('upgrade-modal') || el.classList.contains('evf-upgrade-addon'),
  );
  test.skip(locked, 'WYSIWYG is a Pro field and Pro is not active on this site.');

  await button.click();

  const field = page.locator('.everest-forms-field[data-field-type="wysiwyg"]').first();
  await expect(field, 'Clicking the WYSIWYG field did not add it to the form.').toBeVisible({
    timeout: 30_000,
  });
  const fieldId = await field.getAttribute('data-field-id');
  expect(fieldId, 'The new WYSIWYG field has no field id to submit against.').toBeTruthy();

  await page.locator('.everest-forms-save-button').first().click();
  await expect(
    page.locator('.everest-forms-save-button'),
    'Saving the form with its new WYSIWYG field never finished.',
  ).toBeEnabled({ timeout: 30_000 });
  await page.waitForTimeout(1_000);

  return fieldId as string;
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
