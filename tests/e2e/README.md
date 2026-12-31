# Everest Forms — E2E suite

Playwright, Chromium only. The tests cover the core flows (build a form, submit
it, emails, validation, uploads, entries) and guard specific bugs fixed since
3.4.8, each traced to its changelog entry in the spec's `@source`. See "What is
not covered" below before trusting a green run.

### Regression guards by release

In `specs/shared/` unless the path says `free/`.

| Release | Change | Spec |
|---|---|---|
| 3.6.8 | AI Abilities: settings reach the MCP endpoint, delete-form trashes, outside recipients need a yes, Pro abilities locked in free | `rest-api/ai-abilities` |
| 3.6.4 | Stored XSS from a WYSIWYG field value opened on the entry screen | `security/wysiwyg-entry-stored-xss` |
| 3.6.4 | Reflected XSS from a crafted settings notice link | `security/settings-error-reflected-xss` |
| 3.6.1 | Query params in external redirect URLs were HTML-encoded | `submission/external-redirect-query-params` |
| 3.6.0 | Revamped Style Customizer — panel structure | `style-customizer/style-customizer-v2` |
| 3.6.0 | Revamped Style Customizer — a preset reaches the form | `style-customizer/color-preset-reaches-front-end` |
| 3.5.3 | CAPTCHA language reset to English (UK) after saving | `settings/captcha-language-persists` |
| 3.5.3 | Hide "Add Repeater Row" when Pro is inactive | `free/builder/pro-gated-controls` |
| 3.5.3 | Field settings tabs needed a double-click | `builder/field-option-groups` |
| 3.5.3 | Renamed Payment menu to Payments | `admin/menus-and-pages` |
| 3.5.3 | Active addons list in System Info | `admin/menus-and-pages` |
| 3.5.0 | Conditional logic showcased as a Pro feature | `free/builder/pro-gated-controls` |
| 3.5.0 | Export and Print on the free Analytics page | `admin/menus-and-pages` |


## Running it

The tests run on a clean WordPress in Docker with the built plugin, on <http://localhost:8892> (admin / password). You need Docker running.

```bash
npm run build                 # in the plugin folder; again after each code change
cd tests/e2e
npm ci                        # first time only
npx playwright install chromium
npm run env:start
npm test                      # everything
npm run test:smoke            # only: does the plugin work at all?
npx playwright test --project=free --no-deps emails   # one spec, without resetting the site
```

`npm test` resets the site, creates a form on a page, runs the smoke test, then the rest. If the smoke test fails, the rest does not run. After a failure, the screenshot, trace and `debug.log` are in `test-results/`.

- The plugin only builds in a folder named `everest-forms`.
- Port taken? Set `WP_ENV_PORT` for both `env:start` and `test`.
- Creating a form from a template needs internet access, because the plugin downloads its template list.
- `npm run env:stop` stops the site, `npm run env:destroy` removes it.

## On GitHub

`.github/workflows/e2e.yml` runs everything when a PR is ready for review, on each push after that, and after a merge into `pre-develop`. It skips drafts and the Release PR. It is not a required check.

To run it again without a push, comment `@tg-autopilot e2e` on a line of its own. You need write access, and the PR must be ready for review and not from a fork. The command works once `e2e-comment.yml` and `e2e.yml` are on `develop`.

The result is posted as one comment on the PR, which each new run updates. PRs from forks only get the check.

After a failure, download `e2e-results` from the run's page (kept for 14 days) and open a trace with `npx playwright show-trace <trace.zip>`.

## Where a test goes

| Folder | For |
|---|---|
| `specs/smoke/` | Does the plugin work at all? |
| `specs/shared/` | Features in the free plugin that must also work with Pro active |
| `specs/free/` | Things that are only true without Pro |

`utils/forms.ts` has the shortest way in: `createContactForm()` for a form on a page, `page` as the admin and `visitor` as someone not logged in. `mu-plugins/evf-e2e-helpers.php` creates that data and keeps emails instead of sending them. It exists only on the test site.

`utils/people.ts` logs in as someone with fewer rights, to test who may open what. `security/entry-access` shows how.

Break the feature on purpose and see the new test fail before you trust it.

## Conventions

Every test carries a docblock with `@area`, `@tier`, `@source` and `@why`. The
`@why` is the load-bearing one: it says what would break in the product if this
test failed, so a future reader can judge whether a failure matters or whether
the test has simply gone stale.

Assertions carry messages that name the *product* consequence, not the DOM
condition. "Settings saving is broken" is useful; "expected value to be X" is
not.

## Things this suite learned the hard way

Recorded because each cost a debugging cycle and the DOM gives no hint:

- The **template filters** (All / Free / Premium) are Chakra tabs —
  `<button role="tab">`. An explicit ARIA role wins over the tag, so
  `getByRole('button')` does not match them.
- **Every template card** carries its own hidden "Use this template" button. An
  unscoped lookup matches five and fails strict mode.
- The **confirmation modal** is a Chakra portal with no `role="dialog"` and no
  accessible name. It is targeted by `.chakra-modal__content-container`.
- **WP list-table row actions** (the Trash link) are visually hidden until the
  row is hovered. Clicking one retries against an off-viewport element until
  the hook times out. Read the `href` and navigate to it instead — it carries
  the nonce anyway.
- The **form builder guards navigation** with an unsaved-changes confirm.
- **`locator.innerText()` auto-waits for the element to exist.** Reading a
  possibly-absent element (`#login_error`, a notice, an error banner) costs the
  full actionability timeout every time it is absent — which is usually the
  passing path. Call `count()` first.
- **`browser.newContext()` is not logged out.** Playwright passes the project's
  admin login on to it. Use the `visitor` fixture, or
  `browser.newContext(ANONYMOUS)`.
- **`networkidle` is not a save signal in the builder.** It is a long-lived page
  that keeps chattering, so the wait resolves immediately and a following
  navigation races the write — the field you just added is silently discarded.
  Wait for the `admin-ajax.php` response whose body contains
  `everest_forms_save_form` (see `saveForm()` usage).
- **Smart tags are not processed in the confirmation success message.**
  `everest_forms_process_smart_tags` is applied to redirect URLs and email
  fields only (`class-evf-form-task.php:877` renders the message as-is), so a
  `{field_id="..."}` there renders literally. This is by design, not a bug.
- **The external-URL setting strips `{`, `"` and `}` on save**, so a smart tag
  cannot be smuggled through a redirect query value either.
- The plugin's **preview URL (`?form_id=<id>&evf_preview=true`) is admin-only**.
  An anonymous request gets the theme's page with no form in it, so any
  submission test that uses it is really testing an administrator submitting a
  form. Publish a real page instead — see `fixtures/published-form.ts`.
- **"All changes saved" in the Style panel is not a save signal.** It is the
  live preview's idle label and is on screen before anything changes, so
  waiting for it returns instantly and the front end gets read before the CSS
  is regenerated. Poll the rendered result instead.
- **Templates do not share field ids.** A spec that hardcodes `fullname` or
  `subject` will hang on a form built from a different template. Fill by input
  *type*.
- **Selecting a field does not open its settings.** The whole
  `.everest-forms-field-options` panel stays hidden until the sidebar's "Field
  Options" tab is clicked, and every field's option groups sit in the DOM at
  0x0 the entire time. Scope to the visible wrapper or you will click a group
  belonging to a different field.
- The Style panel's **TEMPLATE / COLORS labels are `text-transform: uppercase`**.
  The DOM text is "Template" and "Colors", so an exact match on the rendered
  casing finds nothing.
- **Conditional Logic shares the `-advanced` group class** with real option
  groups but is a Pro upsell that does not toggle. Exclude it with
  `:not(.evf-cl-upsell-group)`.
- The Tools page tab slug is **`system_info`**, not `system_status`. An unknown
  `tab` value renders an "Undefined array key" PHP warning
  (`html-admin-page-tools.php:91`) — a pre-existing bug, not one this suite
  introduced.

## What is not covered

Honest gaps, roughly in priority order:

1. **Email breadth.** `submission/emails` covers one owner and one visitor
   email. Attachments, CC/BCC, templates and conditional emails are not covered.
2. **Style Customizer breadth.** `color-preset-reaches-front-end` proves the
   pipeline works for one free colour preset. The per-property coverage the
   v1→v2 fix history argues for — typography, spacing, borders, per-element
   overrides — is all Pro-gated and untestable on a free install.
3. **Capability boundaries** — the own-vs-others split on forms and entries.
4. **Upgrade routines.** 14 versioned steps, none exercised.
5. **Field-level validation** beyond required and email: phone, number, file.
6. **Entries management** beyond view, trash and delete: export, bulk actions.
7. **The 3.6.1 Country smart-tag fix.** Attempted and abandoned: the fix lives in
   the array-shaped branch of `EVF_Smart_Tags::process()`, and neither reachable
   free surface gets there — the success message never runs smart tags, and the
   redirect URL field strips the tag's braces on save. It is very likely only
   observable through an email notification, which `mailbox()` can now read. A first
   version of this spec passed identically with the fix present and reverted;
   it was deleted rather than kept, because a guard that cannot fail is worse
   than no guard.

A green run means the core flows work and the specific bugs listed above are still
fixed. It does not mean everything works.
