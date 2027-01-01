# Everest Forms: guide for AI agents

Everest Forms is the free form builder plugin on WordPress.org. Everest Forms Pro is a separate, private plugin that needs this one and hooks into it. If another document here disagrees with this file, follow this file.

## Rules

- **Branch from `pre-develop` and open PRs into it.** `develop` only gets releases.
- **Support PHP 7.2 and newer.** No arrow functions, typed properties, `match`, named arguments or `str_contains()`.
- **Follow the WordPress coding standards,** and the style of the file you edit. Text domain: `everest-forms`.
- **Keep changes small.** Look for an existing `evf_…()` function before you write one.
- **Pro and customers' sites use our hooks and functions.** Don't rename or remove them, or change their arguments.
- **Don't edit the version number, `changelog.txt` or translation files.** That is done at release. Describe the change under "Changelog entry" in the PR instead.
- **This repo is public.** Don't describe security problems, customers or Pro's code in issues, PRs or commits.

## Where things are

| Path | What |
|---|---|
| `includes/class-evf-form-task.php` | A form submission from start to end |
| `includes/fields/` | Field types, based on `includes/abstracts/class-evf-form-fields.php` |
| `includes/evf-*-functions.php` | Shared functions |
| `includes/admin/` | Admin pages and the form builder |
| `includes/RestApi/`, `includes/abilities/` | REST API, and what AI tools can do with forms |
| `src/` | React code, built into `dist/` |
| `assets/js/`, `assets/css/` | Other scripts and styles |
| `addons/` | Integrations, such as page builders, and the Style Customizer |

A submission goes through `everest_forms_process_before` → each field is checked and formatted → `everest_forms_process_filter` → coupons are checked → `everest_forms_process` → the entry and emails → `everest_forms_process_complete`. Field types can replace the shared `validate()` and `format()`, so look in the field's own class too.

Forms are `everest_form` posts with JSON in the content. Read them with `evf()->form->get( $id, array( 'content_only' => true ) )`. Entries are in the tables `evf_entries` and `evf_entrymeta`.

## Commands

```bash
npm install --legacy-peer-deps && composer install --ignore-platform-reqs
npx grunt            # assets/: minified scripts, and styles. Don't run only some of its tasks
npm run build:core   # everything, also dist/
composer phpstan
composer test        # needs an empty database; it deletes all tables in it
```

Set up the tests first: [tests/README.md](tests/README.md), [tests/phpstan/README.md](tests/phpstan/README.md) and [tests/e2e/README.md](tests/e2e/README.md). **Never run them against a real site or its database.**

`vendor/`, `dist/` and the minified files are committed, and sites load the minified scripts (`.min.js`) unless `SCRIPT_DEBUG` is on. After changing a script or style, build it and commit the result. The build also changes files you didn't touch: leave those out. `composer install` changes `vendor/` too; only commit that when you update a package.

## Avoid these mistakes

- **Don't trust the browser.** Check permission and nonce for every action, clean input and escape output. Calculate prices and totals on the server.
- **The page and the server must agree** on amounts, rounding, and which fields are shown. Change both or neither.
- **`0` is an answer.** `empty( '0' )` is true in PHP, so compare with `''`. Check it on the page, and in validation, the entry, the email and the export.
- **Answers can be arrays** (checkboxes, uploads, address), and two fields can have the same label. Use field IDs.

## Tests

- **A bug fix needs a test that fails without the fix.** PHP: a unit test in `tests/phpunit/includes`. What a visitor or admin sees: an E2E test in `tests/e2e/specs`.
- Tests that also work with Pro go in `specs/shared`. Pro's E2E runs use them too.
- Fix what PHPStan reports. Don't add it to the baseline.
- In the PR, say what you tested and what you didn't.

## Reviewing a pull request

- **Check a claim before you report it.** Read the function you think is wrong, also when it is in WordPress. Examples: `esc_html()` and `esc_attr()` don't encode an entity twice, WordPress has its own `mb_substr()`, and unit tests undo their database changes.
- **Say how it fails:** which user does what, and what goes wrong. This repo is public: for a security problem that the PR doesn't fix, name the place but not the steps of the attack.
- **Report what this PR causes or makes worse.** If a problem was there before, say so in the comment, and only report it when it is serious.
- **Look for the same gap nearby.** When a PR changes a permission or a check, its button, bulk action, AJAX action and REST route often need it too.
- **Test odd input:** a hidden field, a list instead of text, an empty value, `0`, and PHP 8, which stops on wrong types.
- **Report a bug fix without a test.**
- **The same problem in several files is one comment.** Name the other files in it.
- **Don't report** version numbers, `Stable tag` or changelog lines that don't match. That is done at release.
- **E2E, unit tests and PHPStan are not required for merging,** so a skipped check doesn't block a PR.
