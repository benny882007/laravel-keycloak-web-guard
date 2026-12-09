# Source-level branch coverage matrix

This file maps meaningful source conditions to existing named regression scenarios. It complements, but does not replace, Xdebug's runtime-specific edge/path report.

## JWT and user model

| Source condition family | Regression evidence |
|---|---|
| Token constructor: access/refresh/ID token and expiry fields present or absent | reads access, refresh and ID tokens; token-without-exp regression |
| Token parser: string vs non-string, malformed compact form, absent payload, invalid/scalar JSON, extra segments | malformed compact token; missing payload segment; non-JSON/scalar payload; extra segments |
| Expiry and temporal claims | unexpired/expired token; missing/future/non-numeric/string iat; string/missing exp; future/non-numeric nbf |
| ID-token issuer/audience/authorized party | matching issuer/audience; wrong or missing expected issuer/audience; wrong audience; single/multiple audience with and without azp; wrong/empty azp; object aud; non-string aud members |
| UserInfo subject comparison | matching subject; mismatched, missing, empty and non-string subject |
| KeycloakUser profile iteration and allowlist | empty profile; single-field profile; multiple allowed fields plus extra field; incomplete profile; unknown-field rejection |
| Explicitly ignored password/remember-token methods | five named tests assert BadMethodCallException for each @codeCoverageIgnore method |

## Guard, callback, middleware and provider

| Source condition family | Regression evidence |
|---|---|
| Guard credential presence and token validation | absent credentials; incomplete credentials; valid credentials; missing access token; missing ID token |
| Guard provider/profile outcomes and debug mode | null provider; profile failure; stale-user cleanup; debug-mode callback exception; repeated authenticated check; explicit re-authentication after changed credentials/profile; unresolved provider for changed subject |
| Guard role extraction | guest vs authenticated; empty vs named requirements; selected resource; resource plus realm roles; missing token; absent claims; scalar resource/realm containers; scalar resource-client container; scalar realm `roles`; malformed role shape; numeric-only and mixed numeric/string role non-coercion; unsigned-token denial |
| Callback controller | provider error with/without description; missing/mismatched/valid state; missing/present code; successful authentication; failed token validation; replay |
| Role middleware | all roles vs any role; matching vs no match; guest vs authenticated; empty role list |
| Provider route booleans | default login/logout/callback with registration disabled; sparse configuration with login/logout/callback disabled and registration enabled |
| Provider boot/register callbacks | guard driver, facade binding, middleware aliases/group, user provider, Gate allow/deny, config publish/merge |

## KeycloakService

| Source condition family | Regression evidence |
|---|---|
| Constructor defaults vs subclass-preconfigured values | default service fixtures; subclass-provided base URL, realm, client ID/secret, cache, callback and logout redirect |
| Login/register/logout URL conditions | login and registration endpoint URL; default and configured logout redirect; ID token present/absent |
| URL parser branches | relative URL; scheme-less authority; HTTPS URL; host-only URL; explicit port; query absent/present; fragment without equals; embedded equals; caller values override existing query; percent-encoded query key decoding (new strict regression) |
| Authorization token exchange | successful 200; non-200; malformed JSON; Guzzle exception; client secret absent/present |
| Refresh exchange | missing refresh token; successful 200; non-200; malformed/scalar JSON; missing replacement access token; transport exception; client secret absent/present |
| Refresh invalidation | HTTP 204 success; non-204 rejection; Guzzle exception; client secret absent/present; request method, endpoint and form fields asserted |
| Discovery and cache | cache disabled (no shared cache read/write, fresh request per service); cache miss/hit; cache partition by realm and base URL (new positive regressions); malformed cached value; malformed/scalar/non-200 Discovery; issuer mismatch; invalid/missing endpoint; transport exception |
| UserInfo retrieval | valid profile; non-200; malformed/scalar JSON; missing/empty/non-string/mismatched subject; missing/invalid endpoint; transport exception |
| refreshTokenIfNeeded | non-array credentials; missing access token; missing refresh token (including expired access token); unexpired token; expired token with successful/failed refresh |
| Guzzle error logging | exception without response; response without request accessor; response with request accessor |

## Source-level audit closure — 2026-12-09

- Inspected all 13 production PHP files and reconciled their conditional outcomes with the named regression suites. No remaining feasible source-level conditional outcome was found without test evidence.
- The audit found one omission in the matrix: `invalidateRefreshToken()` with an empty client secret. Added a test that asserts HTTP 204 success, POST method, logout endpoint and exact form fields without `client_secret`.
- Verified the new case on PHP 7.4, 8.2 and 8.4 in [CI run 48211140149](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48211140149). It passes on all three runtimes; the suite now has 218 cases, 135 passed / 83 strict regression failures per runtime.
- Strict expected-failure assertions remain unchanged. A failed assertion still exercises its source path; it is not evidence that the branch was skipped.
- Raw Xdebug edge/path percentages remain runtime-specific diagnostics. Residual exception exits, loop transitions and straight-line opcode artifacts are classified in `tests/COVERAGE-REACHABILITY.md`; they are not untested business conditions.
- Maintain this inventory when production source changes. Do not change production code or weaken assertions on this branch.


## Redundancy review — 2026-12-09

Removed one duplicate missing-`sub` ID Token regression from `tests/run.php`: both cases called `validateIdToken()` with equivalent valid issuer/audience and absent subject, asserting the same rejection. The only difference was an unrelated `exp` offset. The retained case preserves the missing-subject expectation. Similar names elsewhere were reviewed and retained because they exercise distinct grant types, claims, role containers, middleware semantics or integration boundaries.
