# PHPStan

PHPStan reads the PHP code without running it and finds mistakes such as undefined variables, functions and methods that don't exist, and missing arguments. It runs on GitHub for every PR that is ready for review.

## Running it

```bash
composer install --working-dir=tests/phpstan
composer phpstan
```

## When it reports a problem

- **Fix the code.** Don't add the problem to `baseline.neon`: that file is for problems that were there before we started using PHPStan.
- **If PHPStan is wrong,** for example about a class from another plugin, add a narrow rule with a comment to `ignoreErrors` in `phpstan.neon`.

After fixing old problems, make the baseline smaller with `composer phpstan:baseline`. Check in the diff that it only removes lines.
