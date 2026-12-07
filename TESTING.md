# Tests

The repository includes a dependency-free regression runner for the access-token
component. It uses PHP's built-in runtime and does not require a live Keycloak
server or a Laravel application.

Run it after installing the package dependencies:

```sh
composer install
composer test
```

The runner is intentionally kept independent of PHPUnit so it can be used
without adding a test framework dependency to this legacy package.

The malformed-token case is a regression test: it expects malformed compact
tokens to return an empty claims array without PHP warnings. The current
implementation may fail this case; keep the test red until the corresponding
fix is made in a separate change.
