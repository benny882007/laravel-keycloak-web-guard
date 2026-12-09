# Recommended test strategy for a Laravel Keycloak / OIDC guard

This document maps established testing guidance to this package's actual responsibilities. It is a test plan, not a claim that every item is already implemented. The branch `test/unit-baseline` remains test-only: do not modify `src/`, `master`, or weaken an expected security result.

## Reference guidance

- **PHPUnit:** tests should verify observable outcomes, exceptions and side effects. Data providers are appropriate when cases share the same test logic and assertions; keep separate test methods when the cases need different assertions or structures. The current dependency-light runners are not PHPUnit test cases, so keep individually named cases rather than introducing a data-provider abstraction solely to shorten the file.
- **Laravel packages:** Orchestra Testbench is the established package-testing helper. Use it for tests that need a real Laravel application, service container, AuthManager, middleware, routes, facades and events. Keep fast isolated runners for protocol and value-object cases.
- **OpenID Connect:** use the Core specification's Authorization Code Flow, token response, ID Token validation, UserInfo and refresh-token sections as the protocol test oracle. The OpenID Foundation publishes RP conformance test plans; use the Basic RP profile as an external interoperability check for the Authorization Code Flow, and logout profiles only if the package claims logout support.
- **OAuth security:** RFC 9700 is the current OAuth 2.0 Security Best Current Practice. Its PKCE and authorization-code protections should inform the roadmap, but do not write tests that imply the package already supports a feature it does not implement.
- **OWASP:** the Web Security Testing Guide specifically recommends JWT signature/claim/header testing, OAuth token leakage and scope checks, token revocation/reuse, CSRF defenses for cookie-backed requests, and authentication checks across HTTP methods.

## Test layers recommended for this package

| Layer | What to verify | Current state / next action |
|---|---|---|
| Pure unit | JWT parsing, claim handling, role extraction, user model identifiers, URL construction | Existing runners cover many branches. Add boundary-focused cases where a distinct outcome is currently untested. |
| HTTP contract | Discovery, authorization-code exchange, refresh, UserInfo, revocation; exact methods, URLs, headers, form fields and request order | The HTTP runner covers the main success/error paths. Keep transport failures distinct from HTTP error responses and malformed successful responses. |
| OIDC protocol | Issuer, audience, azp, exp, iat, sub, nonce, UserInfo subject, refresh ID Token continuity | Several strict regressions exist. Major gap: current JWT fixtures are unsigned and do not prove signature verification. |
| Callback / browser flow | State generation, binding, validation, replay, provider errors, missing code, intended redirect and session behavior | Real Laravel integration tests cover callback state and named guard events; keep replay and cross-session cases independent. |
| Laravel integration | Package auto-discovery, provider boot, container/facade resolution, AuthManager guard creation, named guards, events, middleware and routes | Testbench integration exists for Laravel 12. Verify each Laravel major that the package actually claims to support. |
| Dependency compatibility | Real Guzzle 6 and 7 interfaces; supported PHP/Laravel combinations | Current fake transport does not prove real-client compatibility. Add a small contract suite using actual supported dependency versions. |
| Security / adversarial | Forged tokens, algorithm confusion, malformed claims, role coercion, stale identity, token leakage, session cleanup and replay | Many negative cases exist. Prioritize cryptographic verification and state/session boundaries. |
| External conformance | Interoperability with an independent OpenID Provider test suite | Not yet run. Use OpenID Foundation RP tests against a disposable test client/realm; do not use production credentials. |

## Priority test matrix

### P0 — Identity-token authenticity and validation

The current test JWT fixtures are unsigned or deliberately forged. They are useful for parsing and negative signature/claim regressions only; none is a positive cryptographic verification fixture.

**Audit finding (2026-12-08):** `KeycloakAccessToken::parseToken()` decodes only the
second compact-token segment. It does not parse or constrain the JOSE header,
read the documented static Realm public key, or verify the signature. `validateIdToken()`
checks selected claims but does not authenticate the token first. The guard
also extracts authorization roles from the access-token payload without
cryptographic verification. A separate Guard regression now supplies a forged RS256-shaped access token
with a plausible `kid` and privileged role claim; it must not authorize the role. Three strict regressions now cover an unverified
ID Token, `alg: none` with an empty signature, and an RS256-shaped token with a
forged signature and plausible `kid`; all three currently fail because the
implementation accepts the token. This is a confirmed security defect, not
evidence that a particular JOSE algorithm or JWKS rotation policy is already
implemented.

When signature verification is introduced or separately authorized, add real signed fixtures and test:

- valid RS256 signature using the configured Realm public key;
- invalid/forged signature, a different public key, malformed JWS and altered payload;
- reject `alg=none` and algorithms outside the documented RS256 policy;
- verify the accepted `KEYCLOAK_REALM_PUBLIC_KEY` encoding before fixing fixture format. README says the setting receives a string copied from Realm Settings; Keycloak 23.0.7's legacy adapter guide shows a base64-looking example without PEM markers but describes that separate adapter option as PEM, so it does not establish this package's format.
- issuer exact match; required `sub`, `aud`, `exp` and `iat`; audience array and `azp` rules;
- expired token, future `nbf` where applicable, and bounded clock-skew behavior;
- nonce match/mismatch when nonce is part of the authorization transaction;
- UserInfo `sub` must exactly match the validated ID Token subject.

JWKS discovery, `kid`-based key selection and key rotation are not part of the currently documented static-key contract. Add those tests only if a JWKS feature is explicitly adopted. Keycloak itself supports active and passive realm keys so previously issued tokens can remain verifiable during rotation; the package's single configured key cannot represent that set. If automatic rollover support is required, treat multi-key/JWKS support as a separate feature decision rather than silently broadening the static-key contract.

Do not add tests for `jku`/`x5u` behavior as if the package supports remote-key headers. If a JOSE/JWKS verifier is adopted, explicitly reject untrusted key URLs or constrain them to trusted metadata.

### P0 — Authorization callback and session integrity

- state is unpredictable, tied to the initiating browser session, and checked before trusting either success or provider-error parameters;
- missing, mismatched, replayed and cross-session state is rejected;
- state is consumed on every terminal callback path (success, provider error, missing code, token-exchange failure and failed authentication);
- callback failure never leaves an authenticated user or stale credentials behind;
- a failed refresh or failed validation of replacement credentials cannot leave a partially updated session;
- logout clears local credentials and exercises the intended refresh-token revocation behavior;
- authentication events identify the actual named guard and its user, not the default guard.

PKCE S256 deserves a separate feature/security item: RFC 9700 recommends it for confidential clients and requires it for public clients. The inspected login flow currently sends Authorization Code parameters and state but no `code_challenge`; do not mark PKCE as covered. Add client-side tests only alongside an explicitly authorized implementation: generate a transaction-specific S256 challenge, bind it to the initiating session/state, send the verifier only to the token endpoint, and reject/retry safely on token-exchange failure. Downgrade enforcement is primarily an authorization-server responsibility and belongs in an external conformance test, not a package-client unit test.

### P1 — Discovery and HTTP boundaries

- Discovery success, non-200, transport exception, malformed JSON, scalar JSON and structurally invalid object;
- required issuer and endpoint fields, issuer mismatch, endpoint type, absolute URI and HTTPS policy;
- malformed cached metadata is rejected and refreshed; cache keys do not collide across base URLs or realms;
- invalid Discovery stops the flow before token exchange or UserInfo;
- test endpoints on a different HTTPS host as valid when metadata and issuer are trusted: OAuth/OIDC does not imply every endpoint must share the issuer host;
- distinguish HTTP error status, transport exception and HTTP 200 with invalid payload.

### P1 — Token endpoint response contracts

Keep authorization-code and refresh responses separate because their semantics differ. Test:

- exact grant type and required form parameters, redirect URI and client authentication;
- non-200 and transport failure;
- malformed JSON, scalar JSON, missing/empty/non-string access token and missing/non-string token type;
- refresh-token rotation, omitted refresh token, invalid empty/non-string replacement;
- scope omission preserves the previously granted scope; an explicitly returned scope replaces it;
- no UserInfo request after an invalid token response;
- optional OIDC refresh ID Token behavior and continuity with the original authentication.

Do not require arbitrary unknown extension fields to be persisted. Do not treat `expires_in` as a reusable absolute timestamp: it is a relative lifetime.

### P1 — UserInfo and role authorization

- HTTP error, transport error, malformed/scalar JSON, missing/empty/non-string `sub`, and mismatched `sub`;
- bearer token is sent only in the Authorization header, never in the URL or logs;
- malformed nested role claims (scalar containers, missing arrays, non-string elements and numeric/string coercion);
- resource roles vs realm roles, resource selection, empty role requirements, all-of vs any-of middleware semantics;
- guest and stale-user denial, provider miss, repeated guard checks, and named-guard event behavior.

### P2 — Framework and operational compatibility

- establish the actual supported PHP and Laravel versions before expanding the matrix;
- run Testbench integration against each claimed Laravel major, especially contract transitions in Auth Guard, UserProvider and Authenticatable;
- run real Guzzle 6 and Guzzle 7 contract tests rather than relying only on a fake client;
- verify package auto-discovery, config publishing/merging, route registration and middleware order in a booted Laravel app;
- add deterministic tests for timeouts, redirects and cache expiry only after the package defines those policies;
- consider mutation testing for selected high-risk validators after the current regression baseline is stable. Mutation score is supplementary; it must not replace explicit security assertions.

## Current XFAIL triage

The live baseline has 92 expected failures: 83 standalone-runner cases and
9 Laravel 12/Testbench cases. Their exact names, priorities and recommended
remediation order are maintained in [KNOWN-DEFECTS.md](KNOWN-DEFECTS.md).
The current P0 items are token authenticity and OAuth callback/state integrity.
The P1 groups cover JWT claims, Discovery/endpoint trust, token/refresh/UserInfo,
guard authorization and named-guard events. P2 covers user identifier mapping
and query-string merging. This classification does not claim a root-cause fix
or expand the production feature contract.

## Redundancy review — 2026-12-09

The current inventory was compared by test name and behavior, then similar pairs were inspected in source and the latest CI logs. One exact behavioral duplicate was confirmed and removed: the two missing-`sub` ID Token cases in `tests/run.php` called the same validator with the same relevant claims and expected the same exception; only the unrelated `exp` offset differed.

The following similar-looking pairs are intentionally retained:
- callback replay-only vs state-consumption-plus-replay integration checks: one passes while the other exposes that session state is not actually removed, so they diagnose different outcomes;
- authorization-code vs refresh-token response tests: separate grant contracts;
- individual refreshed ID Token claim checks: separate OIDC continuity requirements;
- resource/realm/client role container tests: separate nested claim shapes;
- guard and middleware checks: direct guard semantics vs middleware policy;
- provider boot tests vs Testbench integration: isolated registration vs real framework wiring.

No other deletion was justified by the evidence. Do not remove tests based only on similar names or consolidate independent failure modes into one opaque assertion.

## Optimization rules for the current harness

1. Share only fixture construction that is semantically identical; keep each protocol/security scenario independently named.
2. Use table-driven tests only when the action and assertions are genuinely the same. Keep changed-subject, changed-audience, changed-nonce and other distinct OIDC violations separately reported.
3. Assert request count and order at trust boundaries, not only the final return value.
4. Reset session, cache, Auth facade, events and fake transport state between cases; verify cleanup in a test's own body where persistence is the behavior under test.
5. Keep unsigned JWT tests clearly labeled as parser/claim fixtures. Add separate signed fixtures for cryptographic tests.
6. Treat red regression tests as evidence of defects; never change expected results merely to obtain a green CI run.

## Primary references

- PHPUnit writing tests and data-provider guidance: https://docs.phpunit.de/en/13.4/writing-tests-for-phpunit.html
- Orchestra Testbench: https://github.com/orchestral/testbench
- Testbench / Laravel version compatibility: https://packages.tools/getting-started.html
- OpenID Connect Core 1.0, especially §§3.1.3.5–3.1.3.8 and §12.2: https://openid.net/specs/openid-connect-core-1_0.html
- OpenID Foundation RP conformance testing: https://openid.net/certification/connect_rp_testing/
- RFC 9700, OAuth 2.0 Security Best Current Practice: https://www.rfc-editor.org/rfc/rfc9700.html
- OWASP Web Security Testing Guide, API authentication: https://wstg.owasp.org/latest/16-API_Testing/05-Testing_API_Authentication_Mechanisms/

## Real Guzzle contract runner and dependency security finding

A dedicated `tests/guzzle-contract-run.php` now exercises the package with the actual Guzzle client, MockHandler, middleware history, PSR-7 requests/responses and real exception classes. It checks Discovery followed by authorization-code exchange, UserInfo bearer-header behavior, an HTTP 503 at the token endpoint, and a connection exception during Discovery. The JWT fixtures in this runner are unsigned and are not signature-verification tests.

The real-client runner is executed against Guzzle 7 on PHP 7.4. An attempted Guzzle 6.5 install was rejected by current Composer security-advisory blocking: the whole `^6.5` constraint resolved only to versions flagged by multiple advisories. The test workflow deliberately does not disable that protection or add advisory ignore entries. Therefore:
- Guzzle 7 real-client compatibility is tested.
- Guzzle 6.5 compatibility remains unverified and is a dependency-security concern, not a passing compatibility claim.
- The package's production constraint still declares `^6.5|^7.0`; changing/removing Guzzle 6 support requires a separately authorized production-manifest change, outside this test-only branch.

### Real Guzzle 7 contract CI result (2026-12-08)

Run [48097115478](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48097115478) resolved stable Guzzle **7.17.4** on PHP 7.4 and passed all four real-client contract cases:
- Discovery followed by authorization-code exchange and encoded form fields;
- UserInfo bearer Authorization header;
- HTTP 503 handling at the token endpoint;
- connection exception handling during Discovery.

The same run's existing regression runners remained unchanged at 134 passed / 80 failed per PHP runtime; PHP lint passed and observed source line coverage remained 100%. The overall workflow is red because those strict production-regression expectations and the nine Laravel integration regressions remain failing, not because the Guzzle 7 contract job failed.

Guzzle 6.5 installation was separately attempted and blocked by Composer's security-advisory policy. No advisory bypass was added.
