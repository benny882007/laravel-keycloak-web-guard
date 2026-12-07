# Tests

The repository includes a dependency-free regression runner. It currently
contains 21 focused checks covering token parsing, selected ID-token claims,
the Keycloak user model and construction through the user provider. It does not require a live Keycloak
server or a Laravel application.

Run it after installing package dependencies:

```sh
composer install
composer test
```

The runner intentionally uses no PHPUnit dependency, so it can be used with
this legacy package without changing its runtime dependency set.

## Current regression coverage

- Access, refresh and ID token accessors.
- JWT claim parsing and access-token expiration, including a missing `exp`.
- ID-token expiration, issuer, audience and authorized-party (`azp`) checks,
  including multi-audience cases.
- Malformed compact tokens, missing payload segments and invalid JSON.
- ID-token subject matching and mismatch.
- KeycloakUser attribute filtering and authentication identifier.
- User-provider construction of the configured model.
- Rejection of an ID token whose signature has not been verified.

Some tests are expected to fail against the current implementation. They
capture defects to be fixed in separate commits; they are not evidence that
the implementation already passes the security checks.

## Not yet covered

- HTTP discovery, authorization-code exchange, userinfo and refresh flows.
- State lifecycle, one-time state consumption and callback replay/CSRF behavior.
- Guard event dispatch and multiple-guard isolation.
- Middleware authorization for guests, empty role lists and any/all semantics.
- Service-provider registration across supported Laravel versions.

These areas need framework-level tests with Laravel's test application and
mocked Guzzle responses. No live Keycloak instance should be required.

## Execution status

The test source has been committed, but this branch has not yet been executed
in a PHP runtime. GitHub API file/commit checks do not count as a test run.
