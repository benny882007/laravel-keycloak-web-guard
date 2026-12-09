# Regression tests

Русская версия: [TESTING-RU.md](TESTING-RU.md). Русский реестр дефектов: [tests/KNOWN-DEFECTS-RU.md](tests/KNOWN-DEFECTS-RU.md).

This branch contains seven dependency-free PHP regression runners. Together
they currently define **218 test cases**: token/model/provider 61, service 16,
HTTP/OIDC 77, callback 12, Guard 33, middleware 7 and service-provider 12. They exercise package classes using
small Laravel/Guzzle test doubles; no Laravel application, Keycloak server,
network access or PHPUnit installation is required. The exhaustive per-test
check/purpose/expected-result inventory is in [tests/TEST-CATALOG.md](tests/TEST-CATALOG.md).
Known failures are classified only when their exact test and exception
fingerprint match [tests/ExpectedFailures.json](tests/ExpectedFailures.json).
The severity-based inventory and recommended remediation order are in
[tests/KNOWN-DEFECTS.md](tests/KNOWN-DEFECTS.md).

A strict HTTP regression covers a refresh response whose optional `refresh_token` is a JSON array rather than a string. It fails on PHP 7.4, 8.2 and 8.4: the implementation accepts the malformed credential and proceeds to UserInfo.

## Running the suite

The regression runners are dependency-free and do not require `composer install`.
Composer is used only as a task runner:

```sh
composer lint
composer test
```

The Composer scripts use command arrays so each command is executed separately
and consistently across supported PHP runtimes.

## Latest verified matrix

CI run [48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199),
commit [`2f7ecaa`](https://github.com/benny882007/laravel-keycloak-web-guard/commit/2f7ecaa68d978c1709e87f1dac777298fbd47cb7),
completed successfully on PHP 7.4, 8.2 and 8.4.

| Runner | PASS | XFAIL | XPASS | FAIL |
|---|---:|---:|---:|---:|
| Token / Model / Provider | 38 | 23 | 0 | 0 |
| Service | 15 | 1 | 0 | 0 |
| HTTP / OIDC | 37 | 40 | 0 | 0 |
| Callback | 6 | 6 | 0 | 0 |
| Guard | 20 | 13 | 0 | 0 |
| Middleware | 7 | 0 | 0 | 0 |
| Service Provider | 12 | 0 | 0 | 0 |
| **Total per PHP runtime** | **135** | **83** | **0** | **0** |

The separate real-Guzzle contract suite passes all 4 tests on PHP 7.4, 8.2 and
8.4. Laravel 12/Testbench integration completes with 15 tests / 72 assertions:
6 ordinary PASS and 9 expected XFAIL. All seven dependency-free runners,
all three Guzzle jobs, and the Laravel integration job are green.

Observed executable-line coverage remains 100%: PHP 7.4 386/386, PHP 8.2
394/394, PHP 8.4 394/394. Branch/path metrics remain informational and do not
weaken assertions.

## Redundancy review — 2026-12-09

- Removed one duplicate missing-`sub` ID Token test from `tests/run.php`. It called the same `validateIdToken()` path with the same issuer/audience and expected exception as the retained test; only the irrelevant future `exp` offset differed.
- The retained test still covers the missing-subject rejection. The change removes one redundant failure without weakening the assertion or changing production code.
- Kept similarly named tests where the protocol path or contract differs: authorization-code vs refresh responses, each distinct ID Token continuity claim, resource vs realm role containers, and the two callback replay/state-consumption integration checks.
- No other pair was proven to be behaviorally redundant. The remaining overlap is deliberate cross-layer coverage or independent public-method/claim contracts.
- The seven dependency-free runners now contain 218 cases. The separate real-Guzzle contract runner has 4 cases; Laravel/Testbench integration has 15 tests.

The strict HTTP regressions continue to document malformed refresh credentials,
lost refresh-session values, OIDC ID Token continuity and UserInfo subject
validation. Their assertions remain unchanged; the known current failures are
classified as XFAIL rather than weakening the contract. The 2026-12-09 matrix
contains 135 PASS and 83 XFAIL per PHP runtime, with zero XPASS and zero
unexpected FAIL. No production source was changed.


Composer executes the runners in this order:

1. `tests/run.php` — token, model and provider tests (61 cases).
2. `tests/service-run.php` — state/session and URL helper tests (16 cases).
3. `tests/http-run.php` — OpenID discovery, cache, token exchange, refresh, UserInfo and HTTP failure tests (77 cases).
4. `tests/callback-run.php` — login/logout/register actions, callback errors, state validation, code exchange and redirect lifecycle (12 cases).
5. `tests/guard-run.php` — guest/authenticated state, identity, role checks, provider failure, stale-user cleanup, remember-me behavior and credential validation, guest identifiers, missing-token role denial and successful credential validation, changed-identity re-authentication, unresolved-provider re-authentication, mixed numeric/string role arrays, malformed nested role containers, forged access-token signature rejection and debug-mode callback exception handling (33 cases).
6. `tests/middleware-run.php` — role middleware any/all behavior and guest denial (7 cases).
7. `tests/provider-run.php` — isolated service-provider registration, middleware aliases/group, routes, config publishing, Gate/Auth callbacks, facade accessor and exception type behavior (12 cases).

Each runner prints PASS, XFAIL, XPASS or FAIL for every case. A matching
registered XFAIL is accepted; XPASS and unexpected FAIL keep the runner
non-zero. A failing regression case is a recorded defect, not a reason to
weaken the assertion.



The 2026-12-08 JWT audit added two explicit ID-token signature regressions: an unsecured
`alg: none` ID Token with an empty signature and an RS256-shaped token with a
forged signature and plausible `kid`. Both are rejected by the test contract but
currently accepted by `KeycloakAccessToken::validateIdToken()`. Together with the
existing unsigned-token case, the three signature regressions fail on PHP 7.4,
8.2 and 8.4. The JWT parser currently decodes only the payload segment; it does
not authenticate the JOSE header, read the documented static Realm public
key or verify the signature. The role guard similarly parses access-token claims without
cryptographic verification; a forged RS256-shaped access token with a plausible `kid`
now has its own strict regression. The documented static `KEYCLOAK_REALM_PUBLIC_KEY`
(RS256) setting is not read by the production validator; JWKS retrieval is not
part of the documented package contract. A separate ID Token regression confirms that
missing `sub` is accepted despite the claim being required by OIDC Core. These are security findings, not coverage gaps
that can be closed by adding more unsigned fixtures.

## Line coverage

GitHub Actions enables Xdebug on each PHP matrix job and runs every regression
runner in a separate instrumented process. The shutdown handler writes one
snapshot per runner; `tests/coverage-report.php` merges them and reports
executable-line hits for files under `src/`.

The report labels its percentage **observed source line coverage**. It excludes Xdebug status `-1` (non-executable) and `-2` (dead code) from the denominator, lists source files not loaded by any runner, and reports line hits only for executable source lines under `src/`. All 13 production PHP files are observed and currently have 100% executable-line coverage on PHP 7.4, 8.2 and 8.4. Five KeycloakUser methods carry `@codeCoverageIgnore`; each is separately exercised by a named test and verified to throw `BadMethodCallException`, but source annotations exclude their bodies from Xdebug's line denominator. Branch-edge and path data are also collected; no coverage threshold weakens test assertions or changes production source.

Historical first instrumented matrix [47922982119](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47922982119) produced the following initial observed-line results:

| PHP | Covered / executable lines | Observed line coverage | Source files loaded |
|---|---:|---:|---:|
| 7.4 | 348 / 392 | 88.78% | 13 / 13 |
| 8.2 | 353 / 400 | 88.25% | 13 / 13 |
| 8.4 | 353 / 400 | 88.25% | 13 / 13 |

These initial percentages were later corrected because the denominator included Xdebug's `-1` non-executable lines. The current matrix below is authoritative.

PHP 7.4 and PHP 8.2/8.4 expose slightly different executable-line totals
through Xdebug; percentages should therefore be compared within the same
runtime rather than averaged.

The current PHP 8.2/8.4 per-file report:

| Source file | Covered / executable lines | Coverage |
|---|---:|---:|
| `Auth/Guard/KeycloakWebGuard.php` | 50 / 50 | 100.00% |
| `Auth/KeycloakAccessToken.php` | 46 / 46 | 100.00% |
| `Auth/KeycloakWebUserProvider.php` | 11 / 11 | 100.00% |
| `Controllers/AuthController.php` | 25 / 25 | 100.00% |
| `Exceptions/KeycloakCallbackException.php` | 4 / 4 | 100.00% |
| `Exceptions/KeycloakCanException.php` | 1 / 1 | 100.00% |
| `Facades/KeycloakWeb.php` | 2 / 2 | 100.00% |
| `KeycloakWebGuardServiceProvider.php` | 36 / 36 | 100.00% |
| `Middleware/KeycloakAuthenticated.php` | 1 / 1 | 100.00% |
| `Middleware/KeycloakCan.php` | 7 / 7 | 100.00% |
| `Middleware/KeycloakCanOne.php` | 8 / 8 | 100.00% |
| `Models/KeycloakUser.php` | 17 / 17 | 100.00% |
| `Services/KeycloakService.php` | 186 / 186 | 100.00% |

All 13 production PHP files are now loaded by at least one runner.
The facade has a contract test for its registered service accessor. The
`KeycloakCanException` test checks its Laravel authentication-exception type and inherited message behavior. The source declares `sss__construct()`, not PHP's `__construct()`; the misspelled method is an empty no-op and has no executable body statement. The test-only branch does not call it as a valid constructor or correct the production finding.

Historical 191-case matrix [47974719059](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47974719059), commit `c204eebcf64e010585f60fc2f0ad2db5af1f7536`, reported **129 passed / 62 failed**. It is retained as a historical checkpoint; the latest verified totals are recorded above.


To run locally with Xdebug installed:

```sh
mkdir -p /tmp/keycloak-coverage
for test_file in tests/run.php tests/service-run.php tests/http-run.php \
  tests/callback-run.php tests/guard-run.php tests/middleware-run.php \
  tests/provider-run.php; do
  snapshot="/tmp/keycloak-coverage/$(basename "$test_file" .php).ser"
  COVERAGE_OUTPUT="$snapshot" php \
    -d auto_prepend_file=tests/coverage-bootstrap.php "$test_file"
done
php tests/coverage-report.php /tmp/keycloak-coverage
```

## Test inventory

### 1. Token, model and provider — `tests/run.php`

| Test area | Cases | What is checked |
|---|---:|---|
| Token accessors | 1 | Access, refresh and ID token values are read from the token data. |
| Access-token claims | 1 | Compact-token payload claims and nested role claims are parsed. |
| Access-token expiry | 3 | Unexpired, expired and missing-`exp` tokens. |
| ID-token claims | 17 | Matching issuer/audience, wrong issuer, expired token, malformed audience object/array entries, empty `azp`, future/missing/non-numeric/string `iat`, string `exp`, future/non-numeric `nbf`, missing/empty/non-string `sub`, empty payload. |
| Malformed JWT input | 5 | Non-compact input, missing payload segment, invalid JSON, scalar JSON payload and extra compact segments; warning-free rejection is required. |
| Userinfo subject binding | 2 | Matching subject and mismatched/missing subject behavior. |
| User model | 8 | Allowlisted name/email accessors, `getKey()`, `getAuthIdentifier()`, identifier field name, non-fillable field filtering, missing-email behavior, and role-check delegation to the Auth facade. |
| User provider | 6 | Configured model instantiation plus explicit rejection of identifier lookup, remember-token lookup/update, password validation and password rehashing. |
| JWT signature | 3 | Reject an unverified ID Token, `alg: none`, and a forged signature with a plausible `kid`. |
| Audience / authorized party | 3 | Multiple audiences with matching `azp`, missing `azp`, and wrong `azp`; separate malformed audience-shape cases are included in ID-token claims. |

**Important limitation:** the signature test is a security regression assertion.
It does not itself implement cryptographic verification. The production code
must verify the signature against trusted Keycloak keys and enforce an
algorithm policy before the test can pass.



The 2026-12-08 subject-claim audit added an explicit missing-`sub` ID Token
regression. It fails on PHP 7.4, 8.2 and 8.4 because the current
`validateIdToken()` implementation does not require the claim. After the redundancy review, the current dependency-free
suite contains 218 cases: 135 passed and 83 failed on each runtime.

### 2. Service state and URL helpers — `tests/service-run.php`

| Test | What it verifies |
|---|---|
| Saves generated state | A generated state value is stored in the session and has the expected random-token length. |
| Validates saved state | A callback value equal to the session challenge is accepted. |
| Rejects empty callback state | An empty callback parameter is rejected. |
| Rejects mismatched state | A value different from the session challenge is rejected. |
| Rejects missing session state | A callback value is rejected when no challenge was stored. |
| Forgets state | The state key is removed from the session. |
| Builds absolute URL | Query parameters are appended to an absolute endpoint. |
| Merges existing query | Existing query values survive, while explicitly supplied values override collisions. |
| Preserves explicit port | A non-default port remains in the absolute endpoint after query parameters are added. |

The final URL case verifies that an explicit non-default port is preserved when query parameters are added. The URL helper runner passes all nine cases on the latest observed PHP 8.2 and 8.4 runs.

These tests use a minimal session and Config facade stub. They do not validate
Laravel's real session middleware or container integration.

### 3. Callback lifecycle — `tests/callback-run.php`

| Test | What it verifies |
|---|---|
| Rejects mismatched state | A callback with a state value that does not match the saved challenge throws a callback exception, clears state and does not exchange the code. |
| Rejects missing state | A callback without state is rejected and clears the saved challenge. |
| Keycloak authorization error | The provider's error description is surfaced as a callback exception and state is expected to be consumed. |
| Error-code fallback | When no error description is supplied, the provider error code is used as the exception message. |
| Successful callback | The authorization code is exchanged, Auth validation succeeds and the user is redirected to the intended destination; state must be consumed. |
| Failed token validation | An invalid token result redirects back to the login route and consumes state. |
| Missing authorization code | A valid state without a code redirects to login and consumes state. |
| Provider error with invalid state | An OAuth error response is not trusted until its state is validated; invalid state is rejected first. |
| Callback replay | A state consumed by a successful callback cannot be reused for a second callback. |

The callback fake models state as a one-time session value: validation succeeds only while it is available, and `forgetState()` consumes it. The callback runner loads the real `AuthController` and exception class but
replaces Laravel request, facade, redirect and response dependencies with
small deterministic doubles. It verifies controller branching and expected
state lifecycle; it is not a full HTTP/kernel or Laravel integration test.

The current controller clears state only for invalid/missing state. The
provider-error, successful callback, failed-authentication and missing-code
cases deliberately assert one-time state consumption and therefore expose
missing cleanup paths in the current implementation.

### 4. Guard state, identity and role checks — `tests/guard-run.php`

| Test | What it verifies |
|---|---|
| Guest with empty role requirement | A guest must not satisfy an empty role requirement. |
| Guest with named role | A guest cannot satisfy a named role requirement. |
| All requested roles | Every requested role must be present across resource and realm roles. |
| Unverified access-token roles | Role claims from an unsigned token must not authorize access. |
| Forged access-token signature | An RS256-shaped access token with a plausible `kid` but forged signature must not authorize its privileged role claim. |
| Empty requirement for authenticated user | Records the current implementation's vacuous-true behavior for an empty required-role list; this is not treated as a security denial assertion. |
| Combined role extraction | Resource roles and realm roles are returned together. |
| Authenticated event payload | The event must carry the user authenticated by this guard, not a different user from the default facade guard. |
| Guest check / guest state | With no stored credentials, `check()` is false and `guest()` is true. |
| Local user state | `hasUser()` reflects the user assigned to this guard and changes after clearing it. |
| User identifier | `id()` returns the identifier for an authenticated user and `null` for a guest. |
| Failed profile lookup | A missing profile denies authentication, clears stored credentials and does not leave a local user. |
| Provider returns no user | A profile that cannot be resolved by the provider must not authenticate or dispatch an Authenticated event. |
| Credentials disappear after login | A previously authenticated guard must clear its local identity when stored credentials disappear. |
| Profile lookup fails after login | A failed profile lookup must clear both stored credentials and the previously assigned local user. |
| Missing role claims | A valid token with no role claims returns an empty role list and cannot satisfy a named role check. |
| Malformed role claims | Scalar resource-client containers and scalar realm `roles` must fail closed instead of granting access or throwing. |
| Malformed resource container | A scalar `resource_access` claim must be denied safely. |
| Malformed realm container | A scalar `realm_access` claim must be denied safely. |
| Non-string role entries | Nested/non-string role entries must not be accepted as valid roles. |
| Repeated check | After successful lazy authentication, a second `check()` must reuse the resolved user rather than query the provider again. |
| Missing role credentials | Role lookup denies when no token or no access token is stored. |
| Successful credential validation | `validate()` stores access/ID tokens, defaults a missing refresh token to an empty string, and authenticates the provider-resolved user. |
| Debug-mode callback failure | Invalid profile credentials are cleared and a `KeycloakCallbackException` with the documented prefixed message is thrown when `app.debug` is enabled. |

The guard runner includes both unsigned and forged-signature access-token cases; neither may grant a role before cryptographic verification. It uses the real guard class with minimal provider, request,
facade and event doubles. Its wrapper resets token/profile/saved-token state,
default Auth facade state and the dispatched-event log before every case to
prevent cross-test contamination. It covers local user state, guest/check and
identifier contracts, successful and incomplete credential validation,
missing-token role denial, failed-profile cleanup, role extraction and event
payload behavior against a simulated different default-guard user. It does
not test the complete Laravel authentication flow, guard-name registration or
middleware dispatch. The empty-role and malformed-role cases are
expected regression assertions: the current `hasRole()` implementation
returns true for an empty requested list because `array_diff([], ...)` is empty.

### 5. HTTP token and UserInfo flows — `tests/http-run.php`

| Test | What it verifies |
|---|---|
| Discovery cache miss | OpenID configuration is fetched and stored when the cache is empty. |
| Discovery cache hit | A second service instance reuses cached configuration without another discovery request. |
| Discovery transport failure | A discovery request exception is wrapped with context and prevents the token exchange request. |
| Malformed discovery JSON | Invalid discovery JSON must stop processing before a token request is attempted. |
| Non-200 discovery response | An unsuccessful discovery response must stop processing before a token request is attempted. |
| Missing token endpoint | A discovery document without `token_endpoint` must be rejected before token exchange. |
| Missing UserInfo endpoint | A profile lookup must stop before making a UserInfo request when `userinfo_endpoint` is absent. |
| Invalid UserInfo endpoint type | A non-string `userinfo_endpoint` must not be passed to the HTTP client. |
| Authorization-code exchange | OpenID discovery is requested first; the token endpoint receives the authorization code, client ID and authorization-code grant. |
| Non-200 token response | A token endpoint response other than HTTP 200 returns an empty result. |
| Guzzle exception during exchange | A transport exception from the token endpoint is caught and produces an empty result. |
| Malformed token JSON | Invalid JSON must produce a safe empty result rather than `null` or a scalar. |
| Empty refresh token | Refresh is skipped and no HTTP request is sent if no refresh token is supplied. |
| Refresh exchange | The refresh-token grant and old refresh token are sent; the returned token data is surfaced. |
| Malformed refresh JSON | Invalid JSON must produce an empty result, not `null`. |
| Non-object refresh JSON | A JSON scalar must be rejected instead of escaping the array contract. |
| Incomplete refresh response | A response without a replacement `access_token` must be rejected. |
| Refresh transport exception | A Guzzle exception during refresh returns an empty result. |
| Expired-token refresh lifecycle | An expired access token is refreshed, replacement credentials are saved to session, and the new access token is used for UserInfo. |
| Failed refresh cleanup | A rejected refresh response clears the previously stored session token and stops before UserInfo. |
| Refresh transport cleanup | A refresh transport exception clears stale session credentials and stops before UserInfo. |
| Malformed refresh cleanup | Malformed refresh JSON clears stale session credentials and stops before UserInfo. |
| Invalid refreshed access-token type | A non-string replacement access token is not used for a UserInfo request and does not remain in session. |
| Rejected refresh invalidation | A response other than HTTP 204 returns `false`. |
| Refresh invalidation exception | A Guzzle transport exception returns `false`. |
| Matching UserInfo subject | The profile is returned when UserInfo `sub` matches the ID-token `sub`; the bearer access token is sent. |
| Mismatched UserInfo subject | The profile must be rejected when the two subject identifiers differ. |
| Non-200 UserInfo response | An unsuccessful UserInfo response returns an empty profile. |
| Malformed UserInfo JSON | Invalid JSON must return an empty profile, not `null` or a scalar. |
| Scalar UserInfo JSON | A JSON scalar must be rejected rather than returned as a profile. |
| Missing UserInfo subject | A profile without `sub` must be rejected. |
| Empty UserInfo subject | An empty `sub` must be rejected. |
| Non-string UserInfo subject | A non-string `sub` must be rejected. |
| UserInfo transport exception | A Guzzle exception returns an empty profile. |

The HTTP runner uses a queue-backed fake Guzzle client and small response/body
objects. It checks request method, endpoint sequencing and selected form
fields. It does not open sockets or contact a Keycloak server.

### 6. Role middleware — `tests/middleware-run.php`

| Test | What it verifies |
|---|---|
| All-role middleware success | `KeycloakCan` receives the complete role list and permits access when every role is present. |
| All-role middleware denial | `KeycloakCan` denies access when at least one requested role is missing. |
| Any-role middleware success | `KeycloakCanOne` checks roles individually and permits access when one matches. |
| Any-role middleware denial | `KeycloakCanOne` denies access when none of the requested roles match. |
| Authenticated request without role arguments | `KeycloakCan` allows an authenticated request when no role arguments are supplied. |
| Guest request without role arguments | `KeycloakCanOne` denies a guest when no role arguments are supplied. |

The middleware runner loads the real middleware classes and substitutes the
Laravel Auth facade, request, base Authenticate middleware and authorization
exception. It verifies the any/all decision contract, not Laravel's route
pipeline, guard selection or exception rendering.

The current guard returns `false` from `roles()` for a guest, then passes that
boolean into `array_diff()` in `hasRole()`. This is not a valid array argument
and can produce a type error on modern PHP; on older runtimes its coercion can
also make the surrounding `empty()` check unsafe. Separately, an empty role
list for an authenticated user makes `array_diff([], ...)` empty, so
`hasRole([])` returns true. The tests record safe-denial expectations; they do
not alter production code.

The malformed token-JSON, refresh-JSON and UserInfo-JSON cases are expected to
expose unchecked `json_decode()` results. Refresh responses also need an
associative-object shape and a non-empty replacement `access_token`. UserInfo
must be an associative object with a non-empty string `sub`; the mismatched
subject case also exposes that the return value of `validateSub()` is ignored.
Discovery documents also need validation for endpoint presence, string URL types and absolute HTTPS URLs. New cases cover a missing and a non-string `userinfo_endpoint`, insecure HTTP token/UserInfo endpoints, and a relative token endpoint; these currently remain expected-failure assertions.

## Current coverage and remaining gaps

The suite now includes all seven dependency-free runners, four real-Guzzle
contract tests, and 15 Laravel 12/Testbench integration tests. The older
historical notes below this section describe earlier checkpoints and must not
be read as the current coverage inventory.

Current integration coverage includes session-backed routes, callback state
consumption/replay, middleware pipeline behavior and process isolation. It
does not establish compatibility with every Laravel version listed in the
package README.

The following contracts remain incomplete or intentionally unclaimed:

- **JWT authenticity:** production code decodes JWT payloads but does not
  verify signatures or use the documented static Realm public key. Negative
  unsigned/forged-token regressions expose this P0 defect. A positive signed
  RS256 test is blocked until the accepted key format and algorithm policy are
  specified and implemented.
- **OAuth callback/state:** regressions cover provider-error ordering,
  one-time state, replay and state cleanup across terminal callback paths.
  Several remain XFAIL.
- **JWT claims:** required `sub`, `iat`, `nbf`, and strict claim types/shapes
  have regression coverage; some assertions remain XFAIL.
- **Discovery and HTTP trust boundaries:** metadata shape, issuer, required
  endpoints, HTTPS URLs and cache handling are tested. This is not a claim of
  complete network/TLS security coverage.
- **Refresh and UserInfo:** response types, refresh rotation, ID Token
  continuity, subject binding and session cleanup have regression coverage;
  some remain XFAIL.
- **Guard and Laravel integration:** guest denial, role claim types, stale-user
  cleanup and named-guard event payloads are tested; some remain XFAIL.
- **Not implemented/claimed:** PKCE, JWKS discovery/key rotation, token
  revocation and external OpenID conformance are not counted as covered
  features. Add tests only after the relevant contract is explicitly adopted.

See [tests/TEST-CATALOG.md](tests/TEST-CATALOG.md) for the exact per-test
inventory and [tests/KNOWN-DEFECTS.md](tests/KNOWN-DEFECTS.md) for severity
and remediation details. The Russian equivalents are
[TESTING-RU.md](TESTING-RU.md) and
[tests/KNOWN-DEFECTS-RU.md](tests/KNOWN-DEFECTS-RU.md).

## Execution status

The source-level inventory contains 116 test cases; this is not a passing-test
count.

The first GitHub Actions run for commit `bed44de` (run
[47904839497](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47904839497))
revealed a defect in the Composer script definition:

- PHP 7.4 and 8.2 jobs were marked successful, but their logs contain only the
  nine syntax checks; the seven regression runners were not executed.
- PHP 8.4 failed because the shell passed `&&` to PHP as an input filename
  (`Could not open input file: &&`).
- Therefore **none of the three jobs establishes a passing regression suite**.

The Composer scripts have since been changed to arrays of individual
commands. The next Actions run, [47905245606](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47905245606),
confirmed that all nine syntax checks and the first runner execute on all
three PHP versions. The first runner reported **15 passed, 9 failed** on each
version. Its failures concern existing implementation gaps (JWT validation
and the user authentication identifier), not PHP-version-specific behavior.
The Composer test script stops at that first failing runner, so the remaining
six runners were not executed in this run.

The complete workflow run [47907454402](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47907454402) is now superseded by later test-only corrections. The latest strict-fixture full matrix run is [47910336089](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47910336089). PHP 7.4, 8.2 and 8.4 all completed lint and all seven runners with identical totals. The workflow conclusion is `failure` because expected regression assertions remain failing; this is a completed test matrix, not a green suite.

The strict regression results from both available runtime logs are:

| Runner | Passed | Failed |
|---|---:|---:|
| `tests/run.php` | 25 | 10 |
| `tests/service-run.php` | 9 | 0 |
| `tests/http-run.php` | 18 | 21 |
| `tests/callback-run.php` | 6 | 6 |
| `tests/guard-run.php` | 18 | 9 |
| `tests/middleware-run.php` | 6 | 0 |
| `tests/provider-run.php` | 11 | 0 |
| **Total** | **93** | **46** |

The Service runner now passes all nine cases, including preservation of an explicit URL port and existing query parameters. The Guard event regression deliberately uses different users for the package guard and Laravel's default guard; it remains failing because the event currently reads the default facade user. This assertion was kept strict rather than changed to make the test pass.

A preceding run, [47909881419](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47909881419), showed 72/44 because the event fixture accidentally used the same user for both guards. That false-positive was corrected in the next commit; do not use the 72/44 figure as the current baseline.

Remaining failures cover JWT validation and parsing, KeycloakUser identity, Discovery/token/UserInfo response validation, callback state lifecycle, and Guard fail-closed behavior. They are expected regression findings and still require contract-aware triage; do not weaken security assertions to obtain a green run. The same strict-fixture results were reproduced on PHP 7.4, 8.2 and 8.4 in run 47910336089.


## Syntax validation

The Composer lint script runs `php -l` against both shared stubs and all seven runners before the test suite. This catches parse errors early but does not execute test behavior or prove framework compatibility.


### HTTP fixture isolation

Before each HTTP case, the runner resets the shared Cache fake and the in-memory session fake. This prevents a token or cached Discovery document from a previous test from influencing the next case. Cache and session state can still be deliberately shared within one test to verify cache reuse and token persistence.


### Discovery cache lifetime limitation

The production service currently calls `Cache::put($cacheKey, $configuration)` without an explicit lifetime. The test cache double records writes but does not model expiration. Therefore the suite can verify cache miss/hit and malformed-entry recovery, but cannot claim TTL/expiry coverage. A cache lifetime policy and a clock-aware cache fake should be designed against the package's supported Laravel versions before adding expiry assertions.


## Framework compatibility inventory

The README advertises Laravel 5.8 and Laravel 7, 8, 9, 10 and 11. The package requires Guzzle `^6.5|^7.0`, but declares neither a PHP platform requirement nor Illuminate/Laravel version constraints. Composer therefore does not enforce the advertised framework matrix.

The framework release requirements give this source-level PHP floor by Laravel major:

| Laravel | Framework minimum PHP | Evidence / qualification |
|---|---:|---|
| 5.8 | 7.1.3 | Laravel 5.8 release requirements |
| 7 | 7.2.5 | Laravel 7 upgrade guide |
| 8 | 7.3.0 | Laravel 8 upgrade guide |
| 9 | 8.0.2 | Laravel 9 release requirements |
| 10 | 8.1.0 | Laravel 10 upgrade guide |
| 11 | 8.2.0 | Laravel 11 release requirements |

These are framework minimums, not proof that this package works on every listed combination. The package source itself uses nullable parameter syntax (PHP 7.1+). Its `KeycloakWebUserProvider` also declares `rehashPasswordIfRequired()`, which Laravel added to the `UserProvider` contract in Laravel 11; declaring an additional public method does not break the older interface, while the implementation's signature matches the Laravel 11 contract. The Guzzle constraint permits either major, but the actual selected version depends on Composer's PHP/platform resolution. The package's use of both Guzzle majors still needs runtime verification.

The dependency-free runners use PHP features such as `Throwable` and scalar/return type declarations, so the test harness itself must also be checked against the oldest PHP runtime intended for the package. Do not equate the source syntax floor with a supported runtime matrix.

The current runners do not boot Laravel and cannot prove service-provider auto-discovery, Auth provider/driver registration, facade resolution, middleware aliases, route registration, session middleware ordering, or Guzzle integration. Those require real Laravel applications for selected version/PHP combinations.


### 7. Service provider wiring — `tests/provider-run.php`

| Test | What it verifies |
|---|---|
| Custom guard extension | The provider registers the `keycloak-web` driver extension callback. |
| Facade service binding | The `keycloak-web` container binding is registered. |
| Middleware group | The `keycloak-web` group starts the session before the authentication middleware. |
| Middleware aliases | Both role middleware aliases are registered. |
| Route registration | Configured routes receive their expected names and the disabled route is omitted. |
| Auth provider and Gate | The `keycloak-users` provider and `keycloak-web` Gate ability are registered. |
| Auth provider callback | The registered callback creates the package user provider, which instantiates the configured model from profile credentials. |
| Gate callback | The registered ability forwards role/resource arguments and maps a false role decision to `null`. |
| Config publishing | The package config is published and merged under `keycloak-web`. |

These tests load the real package service-provider and user-provider classes but use minimal test doubles for Laravel's container, facades and router. They verify registration calls, the user-provider factory, model construction and Gate callback behavior in isolation. They do **not** boot Laravel, exercise Composer package auto-discovery, instantiate a real AuthManager guard, or prove framework-version compatibility.


## Test architecture: Laravel is not a requirement for the whole suite

Laravel is deliberately **not** a dependency of the fast regression suite.
Most package behavior can and should be tested with plain PHP, deterministic
fixtures and narrow framework doubles. This keeps token parsing, Guard logic,
role decisions, callback handling, HTTP response validation and service helpers
fast and independent of a particular Laravel release.

Use three distinct test layers:

1. **Framework-independent unit/regression tests (default):** exercise package
   logic directly. These should remain runnable without booting Laravel and
   should not acquire a Laravel runtime dependency.
2. **Isolated framework-contract tests:** use doubles to verify that package
   code calls expected extension points. The provider runner belongs here. It
   checks registration intent, not the internal behavior of Laravel.
3. **Real Laravel integration tests (targeted):** use an actual Laravel
   application only for behavior owned by Laravel itself: Composer
   auto-discovery, ServiceProvider lifecycle, AuthManager construction and
   named-guard selection, facade/container resolution, real route and
   middleware pipelines, session middleware, and framework event dispatch.

The third layer should be a separate optional development/test environment,
not a production dependency and not a prerequisite for running the first
layer. Do not add a blanket Laravel or Orchestra Testbench dependency to
`require`. Before selecting a Testbench/Laravel version, first establish the
package's PHP and Laravel compatibility matrix; the README currently lists
Laravel 5.8 and 7–11, while Composer does not enforce that claim. If one
Testbench release cannot cover the declared matrix, use separate matrix jobs
or small version-specific integration fixtures rather than silently narrowing
support.

A separate real-client contract job installs Guzzle 7 and runs four contract
scenarios on PHP 7.4, 8.2 and 8.4. This verifies actual Guzzle 7 request,
response and exception behavior across the package's current PHP test matrix.
Guzzle 6 is not force-installed: Composer security advisories blocked the
earlier resolution, and the workflow does not disable that protection.

A test that uses doubles must never be described as proof of real Laravel
integration. Conversely, do not introduce a full Laravel boot for tests that
can be expressed more reliably as plain PHP unit tests.

### Laravel contract and Guzzle source comparison

A source comparison was made against Laravel framework branches 5.8, 7.x, 8.x, 9.x, 10.x and 11.x, and Guzzle 6.5.8 / 7.0.0 / 7.1.0 / 7.9.2. This is source-level inspection, not Composer resolution or runtime compatibility proof.

| Contract | Version change | Package implementation | Assessment |
|---|---|---|---|
| `Illuminate\Contracts\Auth\Guard` | `hasUser()` is absent in Laravel 5.8–8 and present from 9–11. Laravel 11 documents `setUser()` as returning `$this`; earlier contracts document `void`. | Guard implements `hasUser()` and accepts nullable `Authenticatable` in `setUser()`. Its `setUser()` method returns nothing. | Method coverage is sufficient across the listed versions. Nullable parameter is broader than the contract's non-null parameter and is PHP-compatible. On Laravel 11, the documented fluent return behavior is not implemented; no native return type makes this a behavioral, not interface-loading, mismatch. |
| `Authenticatable` | Laravel 11 adds `getAuthPasswordName()`. | `KeycloakUser` declares it, but throws `BadMethodCallException`, as do password and remember-token methods. | The interface method exists, but its required string result is not provided. This is only safe if framework password/remember-token paths never call it; verify with a real Laravel 11 app. |
| `UserProvider` | Laravel 11 adds `rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false)`. | Provider declares the method but throws `BadMethodCallException`. | Signature shape is present, but the operation is not implemented. Verify whether any supported package integration path invokes it; do not treat method presence alone as behavioral compatibility. |

Laravel 11 adds `SensitiveParameter` attributes to selected UserProvider parameters. These attributes do not change the method parameter types or require the implementing methods to repeat the attributes. The inspected package methods retain compatible parameter shapes.

### Guzzle call-surface comparison

Guzzle 6.5.8's `ClientInterface::request()` has no native parameter/return declarations; Guzzle 7 adds a native `string $method` parameter and `ResponseInterface` return type. The package calls `request()` with literal `GET` / `POST` strings and consumes response methods `getStatusCode()` and `getBody()`; it does not implement `ClientInterface` and does not call the Guzzle 7-only typed API surface. The inspected call sites therefore appear source-compatible with both majors.

The package catches `GuzzleException` and conditionally checks exception methods such as `getResponse()` / `getRequest()` with `method_exists()`. The test fake does not implement the real Guzzle interface, so none of this is a runtime compatibility result. A small optional integration test against the actual selected Guzzle 6 and 7 packages remains required.

### Framework API source comparison

The inspected Laravel 5.8 and 11 sources both expose `AuthManager::extend()` / `provider()`, `Router::middlewareGroup()` / `aliasMiddleware()`, `Gate::define()`, and `ServiceProvider::mergeConfigFrom()` / `publishes()`. The package uses these APIs in their shared forms. This reduces concern about those particular method names/signatures, but does not prove provider lifecycle, facade resolution, route boot or middleware execution in a real application.

## GitHub Actions CI

The `test/unit-baseline` branch now includes `.github/workflows/php-tests.yml`.
It runs `composer lint` and then each of the seven PHP regression runners
independently on PHP 7.4, 8.2 and 8.4 using Ubuntu 22.04. It continues through
all runners after a failure so one defect does not hide later results. The workflow is triggered by pushes
to `test/unit-baseline` or `master`, Pull Requests targeting `master`, and
manual `workflow_dispatch` requests. Manual dispatch becomes available from
the Actions UI after the workflow is present on the repository's default
branch. Each matrix job uploads its console log as a 14-day artifact,
including when a runner fails. The workflow has read-only repository
permissions and does not install Laravel, PHPUnit or contact Keycloak.

The workflow definition is active in GitHub. The initial run
[47904839497](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47904839497)
exposed the Composer command-chaining issue. The corrected run
[47905245606](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47905245606)
executed lint and the first regression runner on PHP 7.4, 8.2 and 8.4. Each
reported 15 passing and 9 failing cases. The remaining six runners were
skipped because Composer stops after the first failed script. The workflow
has now been updated to execute every runner independently and continue
after failures. The latest full matrix run for the expanded KeycloakUser and
KeycloakWebGuard tests is [47930077723](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47930077723),
on PHP 7.4, 8.2 and 8.4. All three versions report lint success and 93 passed /
46 failed. Model coverage verifies the public email accessor, identifier methods,
filtering, missing-email and incomplete-profile behavior, and role-check
delegation. Provider coverage also verifies that the complete profile is
passed unchanged to a configured model. The Guard
runner reports 18 passed / 9 failed on each runtime. The detailed classification
of the 46 failures is in [`tests/FAILURE-TRIAGE.md`](tests/FAILURE-TRIAGE.md). The earlier green PHP 7.4/8.2 statuses from run 47904839497 were lint only and are not test-suite passes.


## Shared test support

`tests/TestAssertions.php` contains the common strict identity assertion used by the seven isolated regression runners. Runner-local assertion names remain as thin wrappers so existing test intent and diagnostics stay readable. The helper is included in the Composer lint command. The runners remain separate processes because their Laravel test doubles define overlapping global classes.


## Harness lifecycle and parity audit

The shared assertion refactor was checked against the prior baseline (`db973ee`). Registered scenario names and order matched exactly at that historical checkpoint: 156/156 preserved (48 token/model/provider, 9 service, 43 HTTP/OIDC, 12 callback, 27 Guard, 6 middleware, 11 service-provider). CI run [47964983856](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47964983856) confirms per-runner exit status on PHP 7.4, 8.2 and 8.4: runners with assertion failures return 1, clean runners return 0; lint and coverage report return 0. Mutable fake/session/cache state is reset by the corresponding runner before each test, provider state through `providerFixture()`, and temporary error handlers in the main runner are restored in `finally`. The subsequent source-level order/state audit is complete and recorded in `tests/ORDER-DEPENDENCE.md`; no confirmed in-process state leak was found. Randomizing separate PHP processes is not represented as an in-process test.


## Shared test fixtures

`tests/TestFixtures.php` owns the shared compact unsigned JWT fixture encoder used by the token and HTTP runners. Existing runner-local `jwt()` / `httpJwt()` wrappers preserve their distinct marker strings and existing fixture behavior. The helper is linted by Composer. These fixtures are explicitly unsigned test payloads, not cryptographic signature-verification fixtures.


Latest fixture-helper verification: CI run [47966362179](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47966362179) on PHP 7.4, 8.2 and 8.4. Composer lint exit 0; all seven runner counts remain unchanged at 95 passed / 61 failed. Observed line coverage remains 88.78% on PHP 7.4 and 88.25% on PHP 8.2/8.4. The matrix remains red because of the documented regression/security expectations, not because of the fixture extraction.


### Fixture reuse review — HTTP, configuration and users

The O3 review found no additional safe shared extraction beyond the unsigned JWT encoder. HTTP response/body doubles are local to the HTTP runner. The service and service-provider runners use configuration fakes with different contracts (fixed defaults versus mutable registration/merge state). User/provider fixtures are intentionally scenario-specific anonymous implementations. Keeping these local preserves setup visibility and avoids introducing a generic test factory that would conceal the behavior under test.


### Behavioral duplicate and table-driven review

All 156 cases across the seven runners were reviewed by setup, operation, and asserted result. No exact duplicate was found. Similar scenarios intentionally exercise different layers/contracts (service helper vs callback controller, Guard vs middleware, direct provider vs provider registration), or distinct malformed-input classes. JWT, Discovery, UserInfo and callback security variants remain individually named so a failure identifies the exact rejected input and remains easy to triage. No scenario was removed or folded into a loop; this review made no test-code changes.


### Standardized runner reporting verification

Added a shared PHP 7.4-compatible `TestReporter` used by all seven runners. PASS lines remain individually named; FAIL lines include exception class and message; summaries use consistent `<runner> result: N passed, M failed` labels. Composer lint includes the helper, and the Actions job-summary parser consumes the new labels.

Verified in [CI run 47967449811](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47967449811) at commit `214f7052bdf2be8ce760ffa20b055ab64758cc93`: lint exit 0 on PHP 7.4, 8.2 and 8.4; 156 cases unchanged at 95 passed / 61 failed; runner exit codes unchanged; line coverage 88.78% on PHP 7.4 and 88.25% on PHP 8.2/8.4. The red status remains attributable to existing regression expectations, not the reporting change.


### Runner inventory and CI continuation

The 156 named test cases remain in the same seven runner files and retain their established order. The reporting-only change preserved the baseline per-runner results: 27/21, 9/0, 18/25, 6/6, 18/9, 6/0 and 11/0 (passed/failed). The workflow continues through all seven runners after a failure, records each exit code, and uses a separate coverage snapshot per runner before producing a combined report. Coverage collection completed successfully on PHP 7.4, 8.2 and 8.4 in the reporting verification run.


### Dead test helper/fixture audit

A cross-runner reference scan found one unused standalone helper, `assertTrueValue()` in `tests/run.php`; it was removed. No fixture class or stub method was removed because apparently unused methods (for example session `save()` and HTTP response/body accessors) are invoked dynamically by the production code under test. CI [47967775247](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47967775247) confirmed unchanged case totals and coverage on PHP 7.4, 8.2 and 8.4.


### CI duration and source inventory audit

The baseline matrix run [47963575973](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47963575973) had PHP job wall-clock durations of 9–10 seconds; the optimized harness run [47967775247](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47967775247) had durations of 10–12 seconds. This is a single hosted-runner sample and does not establish a performance improvement; repeatable timing instrumentation is still needed. Each job runs Composer lint once and each regression runner once, with no second aggregate test invocation. The source tree contains 13 PHP files and the combined coverage report observes all 13/13; no source files are unobserved.


### Branch and path coverage

Branch/path collection is enabled through Xdebug's `XDEBUG_CC_BRANCH_CHECK`. The report merges each runner's isolated snapshot and unions executed branch edges and paths while retaining the existing line-coverage calculation. It supports the branch-aware file shape and line-only file shape; coverage-report exits non-zero if no branch/path data is produced.

Reconfirmed in [CI run 48211140149](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48211140149):

| PHP | Line coverage | Raw Xdebug branch edges | Multi-exit edges (heuristic) | Path coverage |
|---|---:|---:|---:|---:|
| 7.4 | 100.00% (386/386) | 77.38% (236/305) | 95.60% (174/182) | 38.52% (168/431) |
| 8.2 | 100.00% (394/394) | 77.38% (236/305) | 95.60% (174/182) | 38.52% (166/431) |
| 8.4 | 100.00% (394/394) | 74.78% (252/337) | 91.92% (182/198) | 31.26% (168/531) |

Branch/path denominators reflect each PHP runtime's opcode graph, so percentages are reported per runtime rather than pooled. Raw Xdebug edges are retained. The multi-exit metric is a derived heuristic counting edges from branch nodes with at least two outgoing edges; it is not asserted to be identical to source-level boolean decision coverage. No threshold is imposed. All 13 source PHP files remain observed. The latest residual multi-exit edges and their reachability classification are tracked in tests/COVERAGE-REACHABILITY.md; source-level branch outcomes are mapped in tests/BRANCH-MATRIX.md.


## Optional real-framework integration

A separate GitHub Actions job installs Orchestra Testbench 10 (Laravel 12) and
PHPUnit 11 on PHP 8.2 at CI runtime. The job is named laravel-12-integration to
match the framework version actually installed. It does not add Laravel or Testbench to
the package's runtime dependencies and does not change the dependency-free
PHP 7.4/8.2/8.4 regression matrix.

The first integration tests verify custom driver resolution through the real
Laravel AuthManager and the Authenticated event payload for a non-default
named guard. The event assertions are intentionally strict: the current
production implementation reads the default facade guard/user instead of
the guard instance that performed authentication, so a red assertion is an
expected production regression, not a reason to weaken the test.

Laravel 5.8 and 7–11 remain unverified in this integration layer. An initial Testbench 9 / Laravel 11 dependency resolution was blocked by Packagist security advisories; the workflow does not bypass Composer's security policy. Their README
support claim is not treated as independently confirmed until compatible
dependency combinations execute in CI.


First Laravel 12 integration execution: dependency installation and real AuthManager
guard resolution passed. The strict Authenticated-event assertion failed because
the event reports the default guard name `web` instead of
`keycloak-integration`. Separate assertions now cover the event's user payload,
and a real HTTP-kernel/session route-pipeline case has been added; their results
are pending the next CI run.


Second Laravel 12 integration execution (commit 70ccdcadb805ebf16b0ba2130e7083095588cd8f):
the real AuthManager resolution and real session/route middleware pipeline tests
passed. The two independent named-guard event assertions failed as expected:
the event guard was `web`, and the event user was `null`. These are production
regressions; no source changes were made. A positive control for the configured
default guard is now included to distinguish the named-guard defect from the
normal default-guard path.


Third Laravel 12 integration execution (commit 45070527748512e2d9d8c9370a934de6dd68270d):
3 of 5 integration tests pass — real AuthManager driver resolution, default-guard
event payload control, and real HTTP/session middleware redirect. Two strict
named-guard event assertions fail: event guard is `web` and event user is
`null`. Workflow: https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47978309479


### Real callback/session lifecycle regression tests

The Laravel 12 integration suite now drives the package's registered `/login` and
`/callback` routes through Laravel's real HTTP kernel and session middleware.
A session-backed test service keeps the OAuth state in the same session key used
by KeycloakService, without making network calls to Keycloak.

Strict regressions require state cleanup after a successful callback, provider
error, token-exchange exception and failed authentication, and reject replay of
a previously accepted state in the dependency-free callback runner. CI run
[47979653673](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47979653673)
executed all 9 Laravel integration tests (33 assertions): 3 passed and 6 failed.
The four real-session terminal-path checks each observed _keycloak_state
remaining in session. The two named-guard event assertions also remain failing.
These are expected production regressions; this test-only branch does not
change controller, guard or service code.


Fourth Laravel 12 integration execution (commit 5dc04f8d7e5328936f047bc9934873cef0a1bf95):
9 tests / 33 assertions, 3 passed and 6 failed. The AuthManager resolution, default-guard
event control and middleware/session route-pipeline test pass. The named-guard event
still reports web and null. Four session-backed callback terminal paths — successful
authorization, provider error, token-exchange exception and failed authentication —
all leave the OAuth state in session. The dependency-free regression matrix remains
129 passed / 62 failed on PHP 7.4, 8.2 and 8.4. Workflow:
https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47979653673


Fifth Laravel 12 integration execution (commit f9e267c0601261e85fe4cff64a8f2118155103fe):
11 tests / 42 assertions, 4 passed and 7 failed. The new invalid-state scenario passes and confirms
that the existing invalid-state path clears the session value. The missing-authorization-code
scenario fails: after a valid state but absent code, the controller redirects to login while
leaving _keycloak_state in session. The previous four callback cleanup failures and both
named-guard event failures remain. Workflow:
https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47980066944


Sixth Laravel 12 integration execution (commit 781eeffdb8f206d872425ff9c81db098843acd3a):
12 tests / 43 assertions, 4 passed and 8 failed. The new provider-error ordering test confirms that
AuthController handles the provider error before checking state: a callback with an error and
no state throws [Keycloak Error] Cancelled instead of [Keycloak Error] Invalid state. This is
an additional security regression, separate from the failure to consume a previously saved
state on provider-error callbacks. The invalid-state cleanup control still passes. The two
named-guard event failures and five state-retention failures remain. Default regression matrix:
129 passed / 62 failed on PHP 7.4, 8.2 and 8.4, with 100% executable line coverage on each
runtime. Workflow:
https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47980353849


### Callback session isolation and replay

The last CI-verified Laravel 12 integration execution ran 14 tests / 60
assertions. Run
[47983977815](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47983977815)
completed with 8 failures and 6 passing tests.

The separate replay test passes: it executes a second callback request even
when the preceding state-cleanup assertion fails. The attempted in-process
two-session test was removed because the Testbench request client returned
state written in session A while reporting a different session ID for session
B. This does not establish whether the package or the reused in-process
session store is responsible; it is not evidence of a cross-session product
defect.

The process-isolated replacement test now passes in CI. The parent test
launches two separate PHPUnit worker processes sharing one file-session
directory. The first performs the real login route and persists OAuth state;
the second submits a callback without session A's cookie. The test confirms
distinct process and session IDs, no state in the second process, and callback
rejection. The integration suite reports 14 tests / 60 assertions, with
6 passing and 8 expected regression failures. The workflow also records the
resolved Testbench, Laravel and PHPUnit versions for each integration run.

The previously confirmed callback failures remain state retention after
success, provider error, token-exchange exception, failed authentication and
missing code; plus provider-error handling before state validation. Named-guard
event payload assertions also fail. No production code or security assertion
was changed.


Refresh/session consistency regressions and fixture cleanup (2026-12-08):
CI run [48002650481](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48002650481)
re-ran all 214 dependency-free cases on PHP 7.4, 8.2 and 8.4. Each runtime
reported 134 passed / 80 failed, with 36/40 in HTTP/OIDC; lint passed and
executable-line coverage remained 100% (386/386 on PHP 7.4; 394/394 on PHP
8.2/8.4). Two new strict session-integrity cases fail as intended: refreshed
credentials remain in session after a replacement ID Token issuer mismatch,
and after UserInfo returns HTTP 503. The test fixtures for these cases now
share focused helpers; the UserInfo case also asserts the third request uses
the refreshed bearer token. Laravel 12 integration remains 15 tests / 63
assertions, 6 passed / 9 failed. No production source or assertion was changed.

## Standards-based test recommendations

The current package-specific test plan is maintained in [tests/RECOMMENDED-TESTS.md](tests/RECOMMENDED-TESTS.md). It maps PHPUnit, Orchestra Testbench, OpenID Connect Core, RFC 9700, OWASP WSTG and OpenID Foundation RP conformance guidance to this package's existing coverage and gaps.

Key distinction: the HTTP and claim regressions use unsigned JWT fixtures. They verify parsing and claim behavior only; they do not prove cryptographic signature validation. The login URL currently sends state but no PKCE challenge or OIDC nonce. These are explicit security/feature gaps, not covered behavior. PKCE tests should accompany a separately authorized implementation rather than pretending the existing flow supports it.

The HTTP fixture optimization at commit [d3dece7](https://github.com/benny882007/laravel-keycloak-web-guard/commit/d3dece765f38df328aa5329a38f360b8c1aacaab) introduced a single expired-user-credentials fixture used by the refresh scenarios. The HTTP inventory remained exactly 76/76 named cases in the same order, with no case additions, removals or assertion changes. CI run [48016452833](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48016452833) retained the HTTP runner result of 36 passed / 40 strict regression failures on PHP 7.4, 8.2 and 8.4.

### Real Guzzle 7 contract CI result (2026-12-08)

Run [48097115478](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48097115478) resolved stable Guzzle **7.17.4** on PHP 7.4 and passed all four real-client contract cases:
- Discovery followed by authorization-code exchange and encoded form fields;
- UserInfo bearer Authorization header;
- HTTP 503 handling at the token endpoint;
- connection exception handling during Discovery.

The same run's existing regression runners remained unchanged at 134 passed / 80 failed per PHP runtime; PHP lint passed and observed source line coverage remained 100%. The overall workflow is red because those strict production-regression expectations and the nine Laravel integration regressions remain failing, not because the Guzzle 7 contract job failed.

Guzzle 6.5 installation was separately attempted and blocked by Composer's security-advisory policy. No advisory bypass was added.

### Laravel integration dependency pin verification (2026-12-08)

Run [48104550541](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48104550541)
verified the exact direct versions specified in the workflow:
Laravel Framework **12.76.0**, Orchestra Testbench **10.13.0** and PHPUnit
**11.5.58**. Composer installed these versions and the integration suite
remained at 15 tests / 63 assertions, 6 passed / 9 failed. The failures match
the previously recorded named-guard event and callback-state regressions;
pinning the direct versions did not change their outcome.

The same run passed all four real-Guzzle contract tests on PHP 7.4, 8.2 and
8.4, resolving Guzzle **7.17.4** in each job. This is the second consecutive
verified run with all three Guzzle jobs green.

**Reproducibility limitation:** pinning direct package versions is not a
locked dependency graph. Composer still resolves transitive packages during
the job. The root `composer.lock` is not suitable as the integration lock:
it does not contain Testbench or PHPUnit and includes several `dev-master`
transitive packages. A separate integration lock file must be generated by
Composer and verified with `composer install`; no hand-authored lock data or
security-advisory bypass is acceptable. Until then, this CI environment is
direct-version-pinned, not fully dependency-reproducible.

The PHP 7.4, 8.2 and 8.4 regression jobs continue to fail on the documented
strict expectations. No production source, default branch or test assertion
was changed to make the workflow green.

### Isolated Laravel integration lock file (2026-12-08)

The Laravel 12 integration environment now has its own Composer project:
`tests/integration/composer.json` and `tests/integration/composer.lock`.
The package itself is installed through a local path repository; Laravel,
Testbench, PHPUnit and their transitive dependencies stay outside the package's
runtime dependency declaration and the root lock file.

The lock was generated by Composer in CI and committed at
[`b427e8d`](https://github.com/benny882007/laravel-keycloak-web-guard/commit/b427e8d).
It resolves 118 packages, including the local package. The locked framework
stack is Laravel **12.76.0**, Orchestra Testbench **10.13.0**, PHPUnit
**11.5.58** and Guzzle **7.17.4**. All external packages are stable releases;
the only `dev-` package entry is the package itself, linked from this branch.

CI run [48105696810](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48105696810)
generated the lock, removed the integration `vendor` directory and successfully
ran a fresh `composer install` from that lock before executing PHPUnit. The
session-isolation worker now receives its PHPUnit executable through
`KEYCLOAK_PHPUNIT_BINARY`, so it works with the isolated vendor directory.
The integration suite returned to its full 15 tests / 63 assertions: 6 passed
and 9 strict regressions failed, matching the prior results.

All three real-Guzzle jobs passed again: four contract cases each on PHP 7.4,
8.2 and 8.4. The three dependency-free regression jobs remain red on their
documented strict expectations.

Committed-lock verification: CI run
[48106046509](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48106046509)
checked out the repository lock file and ran `composer install` directly.
Composer verified the lock against the PHP platform and installed exactly
118 packages with 0 updates and 0 removals. The installed Laravel, Testbench,
PHPUnit and Guzzle versions matched the lock. The integration tests again
reported 15 tests / 63 assertions, 6 passed / 9 expected regression failures.
The lock-commit step correctly detected that the file was already committed
and made no further change.

A strict `composer validate --strict` check in run
[48106186231](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48106186231)
returned non-zero because Composer warns about the deliberately exact
framework/tool versions and the local branch dependency. These are intentional
test-environment constraints, not malformed lock data. The workflow now uses
normal `composer validate`. In run
[48106378861](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48106378861)
the manifest/lock validation completed successfully (with the same
publishability warnings), then Composer verified the committed lock against
the PHP platform and installed 118 packages with 0 updates and 0 removals.
The full Laravel integration suite ran: 15 tests / 63 assertions, 6 passed /
9 strict regression failures. The three Guzzle 7 matrix jobs also passed
again; all three dependency-free regression jobs remain red on documented
strict expectations.


## Expected-failure reporting

Known baseline defects are reported as **XFAIL** only when the exact runner and
test name match the registry and the thrown exception class/message prefix
matches a fingerprint captured on PHP 7.4, 8.2 and 8.4. XFAIL is accepted in the
runner exit status but remains visible in logs and summaries.

If a registered test passes, it is reported as **XPASS** and the runner exits
non-zero. This requires reviewing the implementation and test contract, then
removing the expected-failure entry so the test returns to ordinary PASS. An
unregistered failure or a mismatched exception fingerprint remains **FAIL**.
Syntax/lint errors, setup failures and coverage-reporting errors are never
classified as XFAIL.

The Laravel 12/Testbench integration suite applies the same policy to its nine
confirmed baseline assertion failures: only the expected PHPUnit assertion
message is accepted. Any different exception/assertion remains a real failure;
a fixed assertion becomes XPASS and fails pending review. Guzzle contract tests
have no expected failures and remain ordinary PASS/FAIL checks.


The latest verified XFAIL implementation is described in
[tests/TEST-CATALOG.md](tests/TEST-CATALOG.md), with fingerprints in
[tests/ExpectedFailures.json](tests/ExpectedFailures.json). The integration
suite applies the same review-required XPASS behavior to its nine known
assertion failures.


## Verification refresh — 2026-12-09

Latest verified baseline: commit `2f7ecaa68d978c1709e87f1dac777298fbd47cb7`,
[CI run 48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199).
All seven dependency-free runners, three Guzzle 7 jobs and Laravel 12 integration
job completed successfully. Standalone totals remain 218 (135 PASS, 83 XFAIL)
per PHP runtime; Guzzle is 4/4 PASS per runtime; Laravel integration is 6 PASS
and 9 XFAIL (15 tests, 72 assertions).

The 100% line-coverage figure is limited to 13/13 source files observed by
Xdebug. It does not imply full decision or path coverage: branch edges are
77.38% on PHP 7.4/8.2 and 74.78% on PHP 8.4; multi-exit edges are 95.60% and
91.92%; paths are 38.98% and 31.64%, respectively. Five methods annotated
`@codeCoverageIgnore` are outside the executable-line denominator.

### Warning audit

The PHP 7.4 Guard runner emitted warnings from malformed role claims:
`array_diff()` received bool/null instead of an array, and `array_merge()`
received strings instead of arrays. These warnings were not previously
promoted to test failures and therefore could be hidden behind a later
assertion result. The Guard test harness now converts PHP warning/notice
levels into `ErrorException`; only the four registered malformed-role/guest
regressions may classify the exact warning fingerprint as XFAIL. Any new or
different warning remains FAIL. PHP 8.2/8.4 raise TypeError for the equivalent
invalid argument paths and retain their existing fingerprints.

### Positive cryptographic-path limitation

The passing test `accepts ID token with matching issuer and audience` verifies
claim-level acceptance only. Its fixture is an unsigned compact token. It is
not evidence that a correctly signed JWT is authenticated. The current
production validator decodes claims but does not verify the JWT signature or
use the documented static Realm public key. A meaningful positive signed-token
test is therefore blocked until the production signature-verification
contract is implemented and independently specified. Do not count the
claim-level test as cryptographic success, and do not add a test that passes
merely because signature verification is absent.

GitHub Actions also reports Node.js 20 deprecation notices for the currently
pinned action major versions. The runner forces Node.js 24 and the jobs pass;
this is a maintenance warning, not a PHP test failure. Action upgrades are
deferred rather than mixed into this test-baseline change.
