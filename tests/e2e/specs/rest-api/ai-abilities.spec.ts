import { test, expect, type Page } from '@playwright/test';

/**
 * AI Abilities: the settings that govern what AI apps may do, and the MCP
 * endpoint that enforces them.
 *
 * Every call goes through `/everest-forms/v1/mcp` as the logged-in admin, the
 * same route an AI app uses, so a failure here is what a connected app would
 * see. The settings are changed through the real Settings screen and read back
 * from the database, never assumed.
 *
 * Each test captures the three AI options first and puts them back after, and
 * every form a test creates is deleted for good before it ends. Pro areas a
 * site had chosen survive the restore, because saving on a free site keeps the
 * Pro areas already stored.
 */

const SETTINGS = '/wp-admin/admin.php?page=evf-settings&tab=ai_integration';
const MCP = '/?rest_route=/everest-forms/v1/mcp';
const SWITCH = '#everest_forms_enable_ai_abilities';
const AREAS = '#everest_forms_ai_ability_areas';
const CHANGES = '#everest_forms_ai_allow_changes';

type AiSettings = { enabled: boolean; changes: boolean; areas: string[] };
type ToolResult = { error?: string; data?: any };

async function readSettings(page: Page): Promise<AiSettings> {
  await page.goto(SETTINGS, { waitUntil: 'domcontentloaded' });
  await expect(
    page.locator(AREAS),
    'The Enabled Abilities list is not on the AI Abilities settings tab any more.',
  ).toHaveCount(1);
  return page.evaluate(
    ([s, a, c]) => ({
      enabled: (document.querySelector(s) as HTMLInputElement).checked,
      changes: (document.querySelector(c) as HTMLInputElement).checked,
      areas: Array.from((document.querySelector(a) as HTMLSelectElement).selectedOptions).map((o) => o.value),
    }),
    [SWITCH, AREAS, CHANGES],
  );
}

async function writeSettings(page: Page, settings: AiSettings): Promise<void> {
  await page.goto(SETTINGS, { waitUntil: 'domcontentloaded' });
  await page.evaluate(
    ([s, a, c, value]) => {
      const set = value as AiSettings;
      (document.querySelector(s as string) as HTMLInputElement).checked = set.enabled;
      (document.querySelector(c as string) as HTMLInputElement).checked = set.changes;
      Array.from((document.querySelector(a as string) as HTMLSelectElement).options).forEach((o) => {
        o.selected = set.areas.includes(o.value);
      });
    },
    [SWITCH, AREAS, CHANGES, settings] as const,
  );
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('button[name="save"]').click()]);
}

async function restNonce(page: Page): Promise<string> {
  const response = await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce');
  return (await response.text()).trim();
}

async function rpc(page: Page, method: string, params: Record<string, unknown> = {}) {
  const response = await page.request.post(MCP, {
    headers: { 'X-WP-Nonce': await restNonce(page), 'Content-Type': 'application/json', Accept: 'application/json' },
    data: { jsonrpc: '2.0', id: Date.now(), method, params },
  });
  return { status: response.status(), body: await response.json().catch(() => null) };
}

async function tool(page: Page, name: string, args: Record<string, unknown> = {}): Promise<ToolResult> {
  const { status, body } = await rpc(page, 'tools/call', { name, arguments: args });
  if (200 !== status) {
    return { error: `HTTP ${status} ${body?.code ?? ''} ${body?.message ?? ''}` };
  }
  if (body?.error) {
    return { error: body.error.message };
  }
  const text = body?.result?.content?.[0]?.text ?? '';
  let data: any;
  try {
    data = JSON.parse(text);
  } catch {
    data = text;
  }
  if (body?.result?.isError) {
    return { error: typeof data === 'object' && data?.message ? data.message : String(text) };
  }
  return { data };
}

async function isPro(page: Page): Promise<boolean> {
  return page.evaluate(() => !!(window as any).evf_data?.is_pro);
}

let original: AiSettings | null = null;
const created: number[] = [];

test.beforeEach(async ({ page }) => {
  original = await readSettings(page);
});

test.afterEach(async ({ page }) => {
  if (created.length) {
    await writeSettings(page, { enabled: true, changes: true, areas: ['forms'] });
    while (created.length) {
      await tool(page, 'delete-form', { form_id: created.pop(), permanent: true });
    }
  }
  if (original) {
    await writeSettings(page, original);
    original = null;
  }
});

/**
 * @area    rest-api
 * @tier    fresh
 * @source  #1686 AI Abilities settings and MCP endpoint
 * @why     The AI Abilities tab is the site owner's only control over what an
 *          AI app can see and change. If its options stop saving, or the
 *          endpoint stops reading them, an owner who switched something off
 *          is still exposed.
 */
test('AI Abilities settings save and the MCP endpoint follows them @fresh @rest-api @settings', async ({ page }) => {
  await writeSettings(page, { enabled: true, changes: true, areas: ['forms', 'entries', 'fields'] });
  const saved = await readSettings(page);
  expect(saved.enabled && saved.changes, 'Enable AI Abilities or Allow changes did not survive a save and reload.').toBe(true);
  expect(saved.areas, 'The Enabled Abilities choice did not survive a save and reload.').toEqual(['forms', 'entries', 'fields']);

  const list = await rpc(page, 'tools/list');
  const tools: Array<{ name: string; annotations?: Record<string, boolean> }> = list.body?.result?.tools ?? [];
  const names = tools.map((t) => t.name);
  for (const name of ['list-forms', 'get-form-health', 'restore-form', 'restore-entry', 'bulk-update-entry-status', 'list-notifications', 'update-form-notifications']) {
    expect(names, `The ${name} ability is no longer offered to AI apps.`).toContain(name);
  }
  expect(tools.find((t) => 'list-forms' === t.name)?.annotations?.readOnlyHint, 'list-forms is no longer marked read-only, so AI apps will ask before every read.').toBe(true);
  expect(tools.find((t) => 'delete-form' === t.name)?.annotations?.destructiveHint, 'delete-form is no longer marked destructive, so AI apps may run it without asking.').toBe(true);

  if (!(await isPro(page))) {
    for (const name of ['analytics-summary', 'get-submission-trends', 'update-form-style', 'get-payment-settings']) {
      expect(names, `${name} is a Pro ability but a free site offers it to AI apps.`).not.toContain(name);
    }
  }

  await writeSettings(page, { enabled: true, changes: true, areas: ['forms'] });
  const blocked = await tool(page, 'list-entries', {});
  expect(blocked.error ?? '', 'Entries is switched off, yet an AI app can still list entries.').toContain('Enabled Abilities');

  await writeSettings(page, { enabled: true, changes: false, areas: ['forms'] });
  const write = await tool(page, 'create-form', { title: `QA AI ${Date.now()}` });
  expect(write.error ?? '', 'Allow changes is off, yet an AI app can still create a form.').toMatch(/change/i);
  const read = await tool(page, 'list-forms', { limit: 1 });
  expect(read.error, 'Reads must keep working while changes are switched off.').toBeUndefined();

  await writeSettings(page, { enabled: false, changes: false, areas: ['forms'] });
  const off = await rpc(page, 'tools/list');
  expect(off.status, 'Enable AI Abilities is off, yet the MCP endpoint still answers.').toBe(403);
});

/**
 * @area    rest-api
 * @tier    fresh
 * @source  #1686 delete-form moves a form to the trash unless permanent is set
 * @why     An AI app that deletes the wrong form must leave a way back. Before
 *          this change one call removed a form and every entry with no undo.
 */
test('delete-form trashes a form, restore-form brings it back, permanent deletes it @fresh @rest-api', async ({ page }) => {
  await writeSettings(page, { enabled: true, changes: true, areas: ['forms'] });
  const made = await tool(page, 'create-form', { title: `QA AI delete ${Date.now()}`, fields: [{ type: 'text', label: 'Name' }] });
  const formId = Number(made.data?.id);
  expect(formId, `create-form did not create a form: ${made.error ?? JSON.stringify(made.data)}`).toBeGreaterThan(0);
  created.push(formId);

  const trashed = await tool(page, 'delete-form', { form_id: formId });
  expect(trashed.data?.trashed, `delete-form without permanent did not move the form to the trash: ${trashed.error ?? JSON.stringify(trashed.data)}`).toBe(true);

  const restored = await tool(page, 'restore-form', { form_id: formId });
  expect(restored.error, 'restore-form could not bring a trashed form back.').toBeUndefined();
  const form = await tool(page, 'get-form', { form_id: formId });
  expect(form.error, 'The restored form cannot be read, so restore-form did not bring it back.').toBeUndefined();

  const gone = await tool(page, 'delete-form', { form_id: formId, permanent: true });
  expect(gone.data?.deleted, 'delete-form with permanent did not delete the form.').toBe(true);
  created.pop();
  const after = await tool(page, 'get-form', { form_id: formId });
  expect(after.error ?? '', 'A permanently deleted form can still be read.').toMatch(/not found/i);
});

/**
 * @area    rest-api
 * @tier    fresh
 * @source  #1686 update-form-notifications
 * @why     A new recipient outside the site's domain receives every
 *          submission. The owner has to agree before an AI app adds one, or a
 *          prompt injection could quietly exfiltrate form data.
 */
test('a notification recipient outside the site needs confirmation @fresh @rest-api', async ({ page }) => {
  await writeSettings(page, { enabled: true, changes: true, areas: ['forms', 'notifications'] });
  const made = await tool(page, 'create-form', { title: `QA AI notify ${Date.now()}`, fields: [{ type: 'email', label: 'Email' }] });
  const formId = Number(made.data?.id);
  expect(formId, `create-form did not create a form: ${made.error ?? JSON.stringify(made.data)}`).toBeGreaterThan(0);
  created.push(formId);

  const asked = await tool(page, 'update-form-notifications', { form_id: formId, to: 'outsider@example.com' });
  expect(asked.data?.status, 'An outside recipient was accepted without asking the owner.').toBe('confirmation_required');
  const listed = await tool(page, 'list-notifications', { form_id: formId });
  expect(JSON.stringify(listed.data ?? {}), 'The unconfirmed outside recipient was saved anyway.').not.toContain('outsider@example.com');

  const smuggled = await tool(page, 'update-form-notifications', { form_id: formId, to: '{form_name}@example.com', confirm: true });
  expect(smuggled.error ?? '', 'A smart tag inside an address was accepted; it can expand to any recipient when the email is sent.').toContain('not a valid recipient');
});

/**
 * @area    rest-api
 * @tier    fresh
 * @source  #1686 Pro abilities shown locked in free
 * @why     Free sites see what Pro adds, locked, using the same upgrade prompt
 *          as the rest of the plugin. If the lock breaks, free users either
 *          see nothing or think a Pro ability works for them.
 */
test('free shows Pro abilities locked with the upgrade prompt @fresh @rest-api @settings', async ({ page }) => {
  await writeSettings(page, { enabled: true, changes: true, areas: ['forms', 'entries', 'fields'] });
  test.skip(await isPro(page), 'Pro is active, so nothing is locked.');

  await page.locator('#evf-ai-abilities-open').click();
  const chip = page.locator('.evf-ai-chip.is-locked', { hasText: 'Form analytics' });
  await expect(chip, 'Form analytics is not shown as a locked Pro ability on a free site.').toBeVisible();
  await expect(chip.locator('.evf-ai-pro'), 'The locked ability has no PRO badge.').toBeVisible();
  await chip.click();
  await expect(
    page.locator('.jconfirm-title', { hasText: 'Form analytics is a PRO Feature' }),
    'Clicking a locked ability does not open the upgrade prompt.',
  ).toBeVisible();
});
