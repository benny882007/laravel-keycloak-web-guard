# Feasible source-level path matrix

This matrix records meaningful, finite combinations of inputs and outcomes. It is intentionally not a Cartesian product of every field: many combinations are mutually exclusive, redundant, or unbounded. Each row represents a distinct control-flow path or a security-relevant transition.

## KeycloakService — Discovery and cache

| Dimension | Feasible outcomes | Evidence / status |
|---|---|---|
| Shared cache disabled | No cache read/write; each new service loads Discovery | Disabled-cache test — PASS |
| Cache enabled | Miss then store; hit and reuse; malformed cached value rejected/reloaded | Three named cache tests — PASS or strict expected-failure for malformed value |
| Discovery transport | HTTP 200; non-200; Guzzle transport exception | Positive, non-200 and exception cases |
| Discovery body | Object; malformed JSON; scalar JSON | Named malformed/scalar tests — strict regressions |
| Repeated lookups on one instance | `getUserProfile()` reads `issuer` and then `userinfo_endpoint` from the same Discovery document | Matching-subject UserInfo test verifies the next request is UserInfo with the bearer header; no duplicate Discovery request |
| Trust and endpoints | Matching issuer; substituted issuer; missing/wrong-type token endpoint; missing/wrong-type UserInfo endpoint; HTTP and relative endpoints | Named endpoint/issuer tests — strict regressions where current source is unsafe |
| Cache expiry | No TTL contract is currently defined by production code | Blocked: agree a cache lifetime policy before adding clock/expiry expectations |

## KeycloakService — token exchange, refresh and invalidation

| Flow | Finite dimensions | Evidence / status |
|---|---|---|
| Authorization-code exchange | Client secret absent/present × HTTP 200/non-200 × valid/malformed/scalar/missing-access/missing-token_type/non-string-token_type body × transport exception | Existing named cases cover the meaningful combinations; missing and non-string required `token_type` are strict regressions |
| Refresh exchange | Refresh token absent/present × secret absent/present × HTTP 200/non-200 × valid/malformed/scalar/missing/non-string access token × transport exception | Existing named cases cover the meaningful combinations |
| Refresh decision | Non-array credentials; access token absent; refresh token absent; token unexpired; token expired with successful/failed refresh | Existing cases cover the decision outcomes; expired success and failure include session persistence/cleanup assertions |
| Refresh invalidation | HTTP 204 accepted; other status rejected; transport exception; client secret absent/present | HTTP 204, non-204, exception, and client-secret present/absent tests — PASS on PHP 7.4/8.2/8.4 |
| Refresh succeeds but replacement ID Token fails validation | Do not leave unvalidated replacement credentials in the session | New strict HTTP regression — FAIL on PHP 7.4/8.2/8.4: issuer mismatch returns an empty profile but refreshed credentials remain in `_keycloak_token` |
| Refresh succeeds but UserInfo retrieval fails | Do not leave partially accepted replacement credentials in the session | New strict HTTP regression — FAIL on PHP 7.4/8.2/8.4: UserInfo HTTP 503 returns an empty profile but refreshed credentials remain in `_keycloak_token` |
| Refresh response omits replacement refresh token | Existing refresh token must remain in session while replacement access token is used | New strict HTTP regression: FAIL — refresh response replaces entire credentials array and drops the existing refresh token |
| Refresh response contains a non-string replacement refresh token | Reject malformed rotation data before persisting credentials or requesting UserInfo | New strict HTTP regression: FAIL on PHP 7.4/8.2/8.4 — array value is saved and UserInfo is requested |
| Refresh response contains an empty replacement refresh token | Reject malformed token value before persisting credentials or requesting UserInfo | New strict HTTP regression: FAIL on PHP 7.4/8.2/8.4 — empty value is saved and UserInfo is requested |
| Refresh response contains a non-string `scope` | Reject malformed scope shape before persisting credentials or requesting UserInfo | New strict HTTP regression: FAIL on PHP 7.4/8.2/8.4 — array value is saved and UserInfo is requested |
| Refresh response omits `scope` | Preserve the originally granted scope because the refresh request omits a scope override | New strict HTTP regression: FAIL — saved credentials lose the original scope |
| Refresh response omits `id_token` | OpenID Connect permits omission; retain the current unexpired ID Token for identity binding | New strict HTTP regression: FAIL — saved credentials lose the ID Token and UserInfo validation fails |
| Refresh response returns a new ID Token with a different `sub` | Require the refreshed subject to equal the original ID Token subject | New strict HTTP regression: FAIL — new token and matching UserInfo can switch the authenticated subject |
| Refresh response returns an ID Token with stale `iat` | Require `iat` to represent issuance time of the new ID Token | New strict HTTP regression: FAIL — old issuance timestamp is accepted |
| Refresh response changes ID Token `aud` | Require audience to remain identical to the original ID Token | New strict HTTP regression: FAIL — additional audience is accepted when configured client ID and `azp` match |
| Refresh response changes ID Token `auth_time` | Preserve original authentication time when the original token contains `auth_time` | New strict HTTP regression: FAIL — changed authentication time is accepted |
| Refresh response changes ID Token `nonce` | If returned, nonce must match the original ID Token nonce | New strict HTTP regression: FAIL — changed nonce is accepted |
| Refresh response omits required `token_type` | Reject the successful OAuth token response before UserInfo | New strict HTTP regression: FAIL — response is accepted and UserInfo is requested |
| Refresh response contains non-string `token_type` | Reject the malformed successful OAuth token response before UserInfo | New strict HTTP regression: FAIL — array value is accepted and UserInfo is requested |
| Refresh response explicitly changes `scope` | Store the scope actually returned by the authorization server, replacing the prior scope | New positive HTTP regression: PASS on PHP 7.4/8.2/8.4 |
| Refresh response omits `expires_in` | Field is RECOMMENDED, not REQUIRED; expiration is derived from the JWT `exp` claim, so do not carry a stale relative lifetime | No stale-value preservation expectation; verify JWT expiry path instead |
| Guzzle error logging | Exception without response; response without request accessor; response and request accessor | Three named cases — PASS |

## KeycloakService — UserInfo

| Dimension | Feasible outcomes | Evidence / status |
|---|---|---|
| Access token and ID token | Valid; absent/invalid; expired access token requiring refresh | Existing token/profile and refresh-path cases |
| UserInfo endpoint | Valid HTTPS URL; missing; non-string; insecure HTTP URL | Named endpoint cases; unsafe endpoint outcomes remain strict regressions |
| HTTP response | 200; non-200; transport exception | Named positive, non-200 and exception cases |
| Body | Valid object; malformed JSON; scalar JSON | Named positive/malformed/scalar cases |
| Subject binding | Matching; mismatching; missing; empty; non-string | Named subject cases; mismatches and invalid forms remain strict regressions |

## Guard — authentication and roles

| Dimension | Feasible outcomes | Evidence / status |
|---|---|---|
| Credentials | Absent; incomplete; complete | Named Guard cases |
| Profile resolution | Valid profile; null provider; empty profile; lookup failure | Named cases; several fail-closed expectations remain strict regressions |
| Debug behavior | Debug disabled returns false; debug enabled throws callback exception | Named cases |
| Repeated authentication | Cached authenticated user; missing credentials after prior success; failed profile after prior success; changed credentials whose profile cannot be resolved by UserProvider | New transition test: previous user is cleared, but `validate()` incorrectly returns true; separate missing-credentials and profile-failure paths remain strict regressions |
| Role claims | No claims; valid resource roles; valid realm roles; both; malformed top-level and nested scalar containers; numeric-only and mixed numeric/string role values; unsigned access token | Scalar resource-client container safely denied; scalar realm `roles` is a strict regression (PHP 7.4 grants; PHP 8.2/8.4 throw `TypeError`) |
| Role selection | Default client resource; explicit resource; empty role list; named role; guest vs authenticated | Named cases |
| Re-authentication transition | Existing authenticated user, then changed credentials/profile, then a second explicit validation; provider returns null for the new subject | Known user replacement passes; unresolved new subject clears local user but `validate()` still returns true — FAIL on PHP 7.4/8.2/8.4 |

## Callback — OAuth state/code/error transitions

| Dimension | Feasible outcomes | Evidence / status |
|---|---|---|
| Provider error | Error with description; error without description; provider error with invalid state | Named cases |
| State | Missing; mismatch; valid; replay after successful callback | Named cases; replay rejection passes independently; state-consumption remains a strict regression |
| Replay after provider error | Repeat identical error callback with the same state | Laravel integration: FAIL — second callback surfaces `Cancelled` again instead of `Invalid state` |
| Authorization code | Missing; present | Named cases |
| Token validation | Accepted; rejected | Named success/failure cases |
| Terminal cleanup | Provider error, invalid state, token-exchange failure, validation failure, success | State consumption and cleanup are strict regression expectations; current controller does not consume state on every terminal path |

## Guard and callback integration gaps

These are not Xdebug-only edges. They require either additional test doubles with a faithful contract or the optional Laravel integration layer:

1. Verify the Authenticated event's guard name and user for default and non-default guards through a real Laravel AuthManager.
2. Exercise malformed nested role structures and mixed role arrays; nested scalar resource-client container is safely denied, but scalar realm `roles` is unsafe: PHP 7.4 grants the requested role and PHP 8.2/8.4 throw `TypeError`.
3. Verify callback state is consumed on success, provider error, token-exchange failure and validation failure; verify replay is rejected after each terminal path. All five cleanup paths have real-session integration regressions; the current controller fails the cleanup assertions. The independent replay check and process-isolation check pass.
4. Exercise the real session and route middleware pipeline only in the optional integration layer, not by making the dependency-free suite depend on Laravel.

## Interpretation

- A row marked GAP is an actionable missing scenario, not an instruction to alter production code on this branch.
- Strict expected-failure tests remain valid evidence even while the CI matrix is red.
- Add a test when it provides a new source-level path or a meaningful security transition; do not add one solely to raise an Xdebug path percentage.
- Mark a gap complete only after the new named case is run on PHP 7.4, 8.2 and 8.4 and its result is documented.

## Real Laravel integration layer

| Scenario | Runtime / evidence | Status |
|---|---|---|
| Custom guard resolution through Laravel AuthManager | Laravel 12 / Testbench 10 / PHP 8.2 | PASS on first integration run |
| Authenticated event guard name | Real AuthManager and event dispatcher; expects the named guard | FAIL: actual event guard is `web`, not `keycloak-integration` |
| Authenticated event user | Real AuthManager and event dispatcher; expects the named guard's user | FAIL: actual event user is `null` |
| Default-guard event control | Configured default guard is the Keycloak guard | PASS: correct guard name and KeycloakUser payload |
| Session and route middleware pipeline | Real Laravel HTTP kernel and session middleware | PASS: guest receives redirect to the named Keycloak login route |
| Cross-process OAuth session isolation | Two independent PHPUnit worker processes, shared file-session directory, distinct process/session IDs | PASS in run [47983977815](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47983977815): session A state is absent in B and B's callback is rejected |
| Callback state consumed after successful callback | Laravel 12 / Testbench 10; real `/login` and `/callback` routes with session-backed service | FAIL expected: controller leaves state in session |
| Callback state consumed after provider error | Laravel 12 / Testbench 10; provider error through real callback route | FAIL expected: error branch exits before state validation/cleanup |
| Successful callback state replay rejected | Laravel 12 / Testbench 10; repeat same callback request through real session | PASS: second callback is not accepted as a successful /admin redirect; state cleanup remains a separate failing assertion |


### Refresh/session partial-update verification

| Scenario | Test boundary | Current evidence |
|---|---|---|
| Replacement ID Token fails issuer validation after refresh | Discovery + successful refresh response; no UserInfo request | Strict regression asserts no session credentials remain; FAIL on PHP 7.4/8.2/8.4 because rotated credentials remain |
| UserInfo fails after successful refresh | Discovery + successful refresh response + UserInfo HTTP 503 | Strict regression asserts the third request uses the refreshed bearer token and session is cleared; FAIL on PHP 7.4/8.2/8.4 because rotated credentials remain |
