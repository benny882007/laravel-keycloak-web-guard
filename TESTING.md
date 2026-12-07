# Tests

The repository includes dependency-free regression runners. They currently
contain 30 focused checks covering token parsing, selected ID-token claims,
the Keycloak user model, user-provider construction, KeycloakService state
handling and URL construction. It does not require a live Keycloak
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
- KeycloakService state save, matching/mismatching/empty validation and removal.
- Absolute URL construction, existing query preservation/override and default HTTPS scheme.

Some tests are expected to fail against the current implementation. They
capture defects to be fixed in separate commits; they are not evidence that
the implementation already passes the security checks.

## Not yet covered

- HTTP discovery, authorization-code exchange, userinfo and refresh flows.
- One-time state consumption and callback replay/CSRF behavior (the current service only validates state; the callback does not consume it after success).
- Guard event dispatch and multiple-guard isolation.
- Middleware authorization for guests, empty role lists and any/all semantics.
- Service-provider registration across supported Laravel versions.

These areas need framework-level tests with Laravel's test application and
mocked Guzzle responses. No live Keycloak instance should be required.

## Execution status

The test sources have been committed, but this branch has not yet been executed
in a PHP runtime. GitHub API file/commit checks do not count as a test run.
The service tests use narrow Laravel/Guzzle stubs; they do not prove compatibility
with real framework containers, middleware pipelines or HTTP response implementations.
