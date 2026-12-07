# Tests

The repository includes a dependency-free regression runner. It currently
covers the token parser and the Keycloak user model without requiring a live
Keycloak server or a Laravel application.

Run it after installing the package dependencies:

```sh
composer install
composer test
```

The runner intentionally uses no PHPUnit dependency, so it can be used with
this legacy package without changing its runtime dependency set.

## Current regression coverage

- Access, refresh and ID token accessors.
- JWT claim parsing and access-token expiration.
- ID-token expiration, issuer and audience checks.
- Malformed compact tokens and invalid JSON payloads.
- KeycloakUser attribute filtering and authentication identifier.
- Rejection of an ID token whose signature has not been verified.

Some tests are expected to fail against the current implementation. They
capture defects to be fixed in separate commits; they are not evidence that
the implementation already passes the security checks.

## Not yet covered

- HTTP discovery, authorization-code exchange, userinfo and refresh flows.
- State lifecycle and callback replay/CSRF behavior.
- Guard event dispatch and multiple-guard isolation.
- Middleware authorization for guests, empty role lists and any/all semantics.
- Service-provider registration across supported Laravel versions.

These areas need framework-level tests with Laravel's test application and
mocked Guzzle responses. No live Keycloak instance should be required.
