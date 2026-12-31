# Everest Forms tests

- **Unit tests** (this page): `tests/phpunit`. They check PHP functions in a real WordPress and take a few seconds.
- **E2E tests**: see [e2e/README.md](e2e/README.md). They use the plugin in a browser.

Both run on GitHub for every PR that is ready for review, and after a merge into `pre-develop`.

## Running the unit tests

You need PHP 7.4 or newer with `mysqli`, and [Composer](https://getcomposer.org/).

1. Install the test tools. This also downloads the WordPress that is tested with.

   ```bash
   composer install --working-dir=tests/phpunit
   ```

2. Start an empty database, for example with Docker:

   ```bash
   docker run -d --name evf-tests-db -p 3307:3306 -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=wordpress_test mariadb:lts
   ```

   **Warning:** the tests delete all tables in this database each time they run. Never use your site's database.

3. Run the tests from the plugin folder:

   ```bash
   WP_TESTS_DB_HOST=127.0.0.1:3307 composer test
   ```

   To run some of them, add for example `-- --filter Likert`.

`WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER` and `WP_TESTS_DB_PASS` change the other database settings. See `wp-tests-config.php`.

## Adding a test

- Put it in `tests/phpunit/includes`, in a file whose name ends in `-test.php`, with a class that extends `WP_UnitTestCase`.
- Nobody is logged in at the start of a test. Use `wp_set_current_user()` for anything that needs permission, such as `evf()->form->create()`.
- Check that the test fails when the code it covers is broken.

The tools in `tests/phpunit/composer.json` are separate from the plugin's own packages, because the plugin's `vendor` folder is committed and shipped.
