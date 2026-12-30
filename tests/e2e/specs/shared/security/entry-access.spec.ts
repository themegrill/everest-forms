import { createContactForm, expect, fillContactForm, submitForm, test, type ContactForm } from '../../../utils/forms';
import { as, createUsers, deleteUsers, giveToOwner, type Person } from '../../../utils/people';
import { ANONYMOUS, wpEval } from '../../../utils/wp-env';

/**
 * @area    entries, uploads
 * @source  Most releases carry a security fix; the other security tests cover harmful input, not who may read what
 * @why     Entries hold visitors' private answers. Only people allowed to see them may open or export them.
 * @covers  the entries list, one entry, the CSV export and the upload folder, for a visitor, a subscriber, an editor,
 *          and a user who may only see the entries of their own forms.
 *          Not covered: a visitor who has the exact link of an uploaded file can open it. That is how uploads work today.
 */

const SECRET = 'Private answer of Asha';
const OWN = 'Answer on their own form';

let form: ContactForm;
let ownForm: ContactForm;
let entry: number;
let ownEntry: number;

const lastEntry = (formId: number): number => wpEval(`max( evf_get_entries_ids( ${formId} ) )`);
const listUrl = (formId: number): string => `/wp-admin/admin.php?page=evf-entries&form_id=${formId}`;
const entryUrl = (formId: number, id: number): string => `${listUrl(formId)}&view-entry=${id}`;
/** Through admin-ajax.php, which WordPress opens to everyone, so only the plugin's own check can refuse. */
const exportUrl = (person: Person, formId: number): string =>
  `/wp-admin/admin-ajax.php?action=e2e&page=evf-entries&export_action=1&form_id=${formId}&_wpnonce=${person.nonce('bulk-entries')}`;

test.beforeAll(async ({ browser }) => {
  createUsers();
  form = createContactForm('Access', {
    form_fields: { resume: { id: 'resume', type: 'file-upload', label: 'Resume', 'meta-key': 'resume', extensions: 'pdf' } },
    structure: { row_1: { grid_1: { 4: 'resume' } } },
  });
  ownForm = createContactForm('Access, own form');
  giveToOwner(ownForm.formId);

  const visitor = await (await browser.newContext(ANONYMOUS)).newPage();
  await visitor.goto(form.pageUrl);
  await fillContactForm(visitor, { fullname: SECRET, email: 'asha@example.com', subject: 'Job' });
  const chooser = visitor.waitForEvent('filechooser');
  await visitor.locator('.everest-forms-uploader').click();
  await (await chooser).setFiles({ name: 'private-resume.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n') });
  await expect(visitor.locator('.dz-preview.dz-success')).toHaveCount(1);
  await submitForm(visitor);
  await visitor.goto(ownForm.pageUrl);
  await fillContactForm(visitor, { fullname: OWN, email: 'ben@example.com', subject: 'Hi' });
  await submitForm(visitor);
  await visitor.context().close();

  entry = lastEntry(form.formId);
  ownEntry = lastEntry(ownForm.formId);
});

test.afterAll(deleteUsers);

test('an admin can open and export the entry @security @entries', async ({ browser }) => {
  const admin = await as(browser, 'admin');
  expect(await admin.read(listUrl(form.formId))).toContain(SECRET);
  expect(await admin.read(entryUrl(form.formId, entry))).toContain(SECRET);
  expect(await admin.read(exportUrl(admin, form.formId))).toContain(SECRET);
});

for (const name of ['visitor', 'subscriber', 'editor'] as const) {
  test(`${name}: entries cannot be opened or exported @security @entries`, async ({ browser }) => {
    const person = await as(browser, name);
    expect(await person.read(listUrl(form.formId))).not.toContain(SECRET);
    expect(await person.read(entryUrl(form.formId, entry))).not.toContain(SECRET);
    expect(await person.read(exportUrl(person, form.formId))).not.toContain(SECRET);
  });
}

test('a user limited to their own forms sees only those entries @security @entries', async ({ browser }) => {
  const owner = await as(browser, 'owner');
  expect(await owner.read(listUrl(ownForm.formId))).toContain(OWN);
  expect(await owner.read(entryUrl(ownForm.formId, ownEntry))).toContain(OWN);
  expect(await owner.read(exportUrl(owner, ownForm.formId))).toContain(OWN);

  expect(await owner.read(listUrl(form.formId))).not.toContain(SECRET);
  expect(await owner.read(entryUrl(form.formId, entry))).not.toContain(SECRET);
  expect(await owner.read(entryUrl(ownForm.formId, entry)), 'Their own form ID opened an entry of another form.').not.toContain(SECRET);
  expect(await owner.read(exportUrl(owner, form.formId))).not.toContain(SECRET);
});

test('an uploaded file has an unguessable name in a folder that shows no list @security @uploads', async ({ browser }) => {
  const [url = '', file] = wpEval<string>(`evf_decode( evf_get_entry( ${entry} )->fields )['resume']['value']`).match(/^.*\/([^/]+)$/) ?? [];
  expect(file, 'The entry has no uploaded file.').toMatch(/^private-resume-\w{32}\.pdf$/);

  // The plugin puts an empty index.html in the folder. Without it, many servers list the files.
  const visitor = await as(browser, 'visitor');
  const folder = await visitor.request.get(url.slice(0, -String(file).length));
  expect(folder.status()).toBe(200);
  expect(await folder.text()).toBe('');
});
