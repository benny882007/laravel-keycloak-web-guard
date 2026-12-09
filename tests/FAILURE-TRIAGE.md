# Regression failure triage

This file records the strict regression failures observed on
`test/unit-baseline`. It is test documentation only; production source is
intentionally unchanged.

Latest completed default runner matrix: [48211140149](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48211140149), on test commit `22ee457e542cff4ff00a14be0ddfbc4d761e91a2`.
PHP 7.4, 8.2 and 8.4 produce the same runner totals: lint succeeds and the
seven runners report 135 passed / 84 failed (219 cases). Per-runner results
(passed/failed): token/model/provider 38/24, service 15/1, HTTP/OIDC 37/40,
callback 6/6, Guard 20/13, middleware 7/0 and provider 12/0. The Guard suite
contains 33 named cases. The latest strict regressions include missing ID Token
`sub`, unsecured and forged ID Token signatures, forged access-token role
claims, malformed nested roles, unresolved-provider re-authentication and
refresh-response field handling; no production code or security assertion was changed.

## Classification

### JWT and KeycloakUser — 24 failures

| Finding | Assessment |
|---|---|
| ID-token `aud` is an object rather than a string or JSON array | The parser decodes objects and arrays both as PHP associative arrays. The validator then treats object values as audience members and accepts the malformed claim when `azp` matches. Keep strict. |
| ID-token `aud` array contains a non-string entry | The validator checks only whether the configured client ID appears in the cast array; it does not reject other non-string members. Keep strict. |
| ID-token `azp` is present but empty with a single audience | The validator uses `empty()` to decide whether `azp` is present, so an empty string bypasses the required check. A present `azp` must be a non-empty string and identify the client. Keep strict. |
| ID-token `iat` is missing | OIDC ID Tokens require an `iat` claim; the validator currently accepts a token without it. The expected-failure regression remains strict. |
| ID-token `iat` is in the future | The validator currently accepts a future issued-at timestamp. The expected-failure regression remains strict. |
| ID-token `iat` is not numeric | The validator currently ignores the claim type and accepts a non-NumericDate string. Keep strict. |
| ID-token `exp` is a string | The validator casts `exp` to integer and accepts a future numeric string, although JWT NumericDate is numeric. Keep strict. |
| ID-token `iat` is a numeric string | The validator ignores `iat`; a JSON string is not a NumericDate number. Keep strict. |
| ID-token `nbf` is non-numeric | The validator ignores `nbf` and accepts a malformed value. Keep strict. |
| ID-token `sub` is empty or non-string | The validator does not require a non-empty string subject. Keep both shape regressions strict. |
| ID-token `nbf` is ignored | Confirmed validation gap; keep strict. |
| Compact JWT with missing segments emits an undefined-index warning | Confirmed parser robustness gap; keep strict. |
| Missing payload, invalid JSON and scalar JSON are not normalized to an empty claims object | Confirmed parser shape/robustness gaps; keep strict. |
| Extra compact-token segments are accepted | Confirmed malformed-token acceptance; keep strict. |
| ID-token signature is not verified | Critical security gap. Three strict cases reject an unverified token, `alg: none` with an empty signature, and an RS256-shaped token with a forged signature and plausible `kid`; all currently pass validation. Keep strict. |
| ID token without `sub` is accepted by validation | Confirmed OIDC claim-validation gap. The test directly requires `validateIdToken()` to reject a missing `sub`; it remains a failing regression expectation until the implementation is corrected. |
| `KeycloakUser::getKey()` and `getAuthIdentifier()` return null even when the profile contains email | Confirmed model defect: the constructor stores email in `$attributes`, but these methods read the separate declared protected `$email` property, which is never assigned. The public magic email accessor does return the profile value; separate tests now isolate both failing identifier methods. |

The tests do not establish that the package's access-token claims are
cryptographically trustworthy. Parsing a JWT payload is not signature
verification. The documented contract is a static Keycloak Realm RS256 public
key through `KEYCLOAK_REALM_PUBLIC_KEY`, but production code does not read the
setting or verify with it. The source also has no `jwks_uri` retrieval,
`kid`-based selection, key cache or rotation. Do not treat JWKS rotation as a
current package requirement. README says `KEYCLOAK_REALM_PUBLIC_KEY` is a string
copied from the Realm Settings RS256 Public Key field. Keycloak 23.0.7's legacy adapter guide shows a base64-looking example
without PEM markers but describes that separate adapter option as PEM; that
does not establish this package's accepted format. Keep the package's exact encoding
unresolved until its key-loading contract is verified; do not assume a format
for positive signed fixtures.

### HTTP and OIDC service — 40 failures

| Finding | Assessment |
|---|---|
| Malformed, non-200, scalar or structurally invalid Discovery documents do not stop the flow before token exchange | Fail-closed validation gap; keep strict. |
| Discovery token endpoint missing or not a string is accepted | Required endpoint/type validation gap; keep strict. |
| Insecure HTTP token endpoint is used | OIDC endpoint transport must use HTTPS; the service currently passes the HTTP URL to the client. Keep strict. |
| Relative token endpoint is used | Discovery endpoints must be absolute URLs; the service currently passes the relative path to the client. Keep strict. |
| Insecure HTTP UserInfo endpoint is used | The service currently sends the bearer-token request over an insecure HTTP URL. Keep strict. |
| Discovery `issuer` is trusted without matching the configured realm issuer, and its UserInfo endpoint is then used | Confirmed issuer/endpoint substitution gap: a Discovery response can supply an attacker-controlled issuer and UserInfo endpoint; a token with the same untrusted `iss` claim passes the current check and the returned profile is accepted. Keep strict. |
| Malformed cached Discovery data is trusted instead of being discarded and reloaded | Cache validation gap; keep strict. |
| Missing or invalid UserInfo endpoint still causes an HTTP request | Endpoint validation gap; keep strict. |
| Malformed authorization, refresh and UserInfo JSON return `null`; scalar JSON can return a scalar | The public methods document array results; response-shape handling is inconsistent and should remain covered. |
| Refresh response without a replacement `access_token` is accepted | Invalid OAuth refresh response; keep strict. |
| Authorization token response without `access_token` is accepted | Invalid OAuth token response; keep strict. |
| Authorization-code token response without required `token_type` is accepted | RFC 6749 §5.1 marks `token_type` REQUIRED for successful token responses. The current method returns the response and treats it as valid. Strict regression; keep. |
| Authorization-code token response with non-string `token_type` is accepted | RFC 6749 §§5.1 and 7.1 require a token-type value, not an array. Current method returns it unchanged. Strict regression; keep. |
| Non-string refreshed `access_token` is retained | Invalid credential type can enter session state; keep strict. |
| Successful refresh response omits `refresh_token` and the existing token is discarded | OAuth refresh responses may omit rotation; the client must retain the existing refresh token when no replacement is issued. Current `refreshTokenIfNeeded()` replaces the entire credentials array, losing the still-valid refresh token. New strict regression; keep. |
| Successful refresh response omits `scope` and the original grant is discarded | RFC 6749 §6 treats an omitted refresh-request scope as the originally granted scope. The test expects the stored scope to survive when the response omits it; current whole-array replacement drops it. Strict regression; keep. |
| Successful refresh response explicitly returns a changed `scope` | Positive control: the replacement scope must overwrite the previous scope. This test passes on PHP 7.4, 8.2 and 8.4; keep to prevent a future merge-based fix from retaining stale authorization scope. |
| Successful OIDC refresh response omits `id_token` and the current ID Token is discarded | OpenID Connect Core §12.2 explicitly permits omission of `id_token` in a refresh response. The test expects the current still-valid ID Token to remain available for subject binding; current replacement loses it and UserInfo processing fails. Strict regression; keep. |
| Successful OIDC refresh response returns an ID Token with a different `sub` from the original authentication | OIDC Core §12.2 requires the refreshed ID Token subject to match the original ID Token subject. Current code validates UserInfo against the new ID Token only and accepts a switch from `user-123` to `user-456`. Strict regression; keep. |
| Successful OIDC refresh response returns an ID Token with stale `iat` | OIDC Core §12.2 requires `iat` to represent issuance time of the new ID Token. Current validation ignores the claim and accepts the old timestamp. Strict regression; keep. |
| Successful OIDC refresh response changes `aud` | OIDC Core §12.2 requires the refreshed ID Token audience to equal the original ID Token audience. Current validation only checks that the configured client ID appears and accepts an added audience with matching `azp`. Strict regression; keep. |
| Successful OIDC refresh response changes `auth_time` | If the original ID Token contains `auth_time`, OIDC Core §12.2 requires the refreshed token to preserve the original authentication time. Current validation does not compare it. Strict regression; keep. |
| Successful OIDC refresh response changes `nonce` | OIDC Core §12.2 says a refreshed ID Token should not contain `nonce`; if present, it must equal the original value. Current validation ignores it. Strict regression; keep. |
| Successful refresh response omits `token_type` | RFC 6749 §5.1 marks `token_type` REQUIRED. The current refresh path accepts the response and proceeds to UserInfo without validating this required field. Strict regression; keep. |
| Successful refresh response contains a non-string `token_type` | RFC 6749 §§5.1 and 7.1 require a token-type value, not an array. The current refresh path accepts it and proceeds to UserInfo. Strict regression; keep. |
| Refresh response omits `expires_in` | RFC 6749 §5.1 marks `expires_in` RECOMMENDED, not REQUIRED. Access-token expiry is derived from the JWT `exp` claim; do not copy a previous relative lifetime as though it applied to the new token. No stale-value preservation test is asserted. |
| UserInfo subject mismatch is ignored | Confirmed identity-binding gap; the result of `validateSub()` is ignored. |
| UserInfo without `sub`, with empty `sub`, or non-string `sub` is accepted | UserInfo subject validation gap; keep strict. |
| URL builder does not decode percent-encoded existing query keys before merging caller parameters | A semantically identical encoded key (for example `%63lient_id`) is retained separately from `client_id`, so the caller's override does not replace it. The new focused regression expects normalized key handling and remains strict; test-only branch does not change the URL builder. |

The array-return expectations are grounded in the PHPDoc contracts of
`getAccessToken()`, `refreshAccessToken()`, and `getUserProfile()`.
The OIDC identity checks are separate from mere JSON parsing.

### Callback state lifecycle — 6 failures

| Finding | Assessment |
|---|---|
| Provider error callback is processed before state validation | CSRF/state validation bypass; keep strict. |
| Replaying a provider-error callback is not rejected as invalid state | New real-session integration expectation: after the first provider-error response, the same state must not be accepted again; keep strict. |
| State is not consumed on provider-error, success, failed-authentication or missing-code paths | State lifecycle gap; keep strict. |
| Replaying a previously successful callback state is not accepted as another successful callback | Independent dependency-free and real Laravel integration replay checks pass; keep the positive regression test. The separate state-consumption assertions still fail. |

The service's isolated state validation tests pass. The remaining callback
failures are in the controller's callback flow: it does not consistently
validate and consume state on every callback path. Replay rejection is covered
by an independent test and passes; it is not part of the confirmed failure set.

### Guard and role handling — 13 failures

| Finding | Assessment |
|---|---|
| Guest role checks pass boolean `false` into `array_diff()` | Confirmed fail-closed gap with PHP-version-dependent behavior: PHP 7.4's loose scalar comparison can make a guest appear to have a requested role (and an empty requirement passes vacuously); PHP 8.2/8.4 throw `TypeError`. The strict guest-denial assertions are retained. |
| Roles parsed from an unsigned access token authorize access | Critical trust-boundary gap; keep strict. |
| Roles parsed from an RS256-shaped access token with a forged signature authorize access | Critical trust-boundary gap: a plausible `kid` and privileged role claim are accepted without cryptographic verification. Keep strict. |
| Authenticated event carries the default facade user rather than this guard's user | Confirmed multi-guard event payload mismatch. |
| Authentication returns true when the user provider returns null | Confirmed authentication-state gap on both fresh authentication and re-authentication: the previous local user is cleared, but `authenticate()`/`validate()` still return true; an `Authenticated` event is also dispatched with a null user. Strict regression assertions retained. |
| A previously authenticated user remains set after credentials disappear or profile lookup fails | Confirmed stale-authentication-state gap. |
| Invalid scalar role shape causes `array_merge()` type error | Confirmed malformed-claims robustness gap. |
| Scalar `realm_access.roles` is accepted inconsistently | Confirmed cross-runtime authorization defect: PHP 7.4 treats scalar `administrator` as a role and grants access; PHP 8.2/8.4 throw `TypeError` from `array_merge()`. Strict fail-closed regression retained. |
| Numeric role entries are coerced to strings by role comparison and can satisfy a string role check (for example, integer `123` matching requested role `'123'`), including when mixed with valid string roles | Confirmed type-coercion authorization gap; both numeric-only and mixed-array regression assertions remain strict. |

The empty-role requirement for an authenticated user is a separate vacuous
truth case and is currently passing. It is not counted as a failure.

## Test-harness and contract caveats

- The HTTP runner uses a fake Guzzle client. It proves request sequencing and
  response handling against controlled doubles, not network/TLS behavior or a
  real Keycloak server.
- The guard and callback runners use Laravel facades/framework doubles. They
  do not prove real AuthManager multi-guard registration or full session
  middleware integration.
- JWT fixtures are deliberately unsigned or carry forged signature markers.
  They prove that unverified claims must not be trusted, but they are not
  positive cryptographic verification fixtures.
- `getKey()` is a package-level model method, not a method required by
  Laravel's `Authenticatable` contract. `getAuthIdentifier()` is part of that
  contract; because `getAuthIdentifierName()` returns `email`, the model must
  return the corresponding profile identifier rather than `null`.
- No failing assertion is removed or weakened merely to obtain a green CI run.
  If a future contract review shows an assertion is invalid, document the
  rationale and replace it with a better test rather than silently deleting it.

## Scope

All findings are recorded without changing `src/`, the default branch, or
production behavior. The test branch remains test-only; no pull request or
merge is created.


Harness optimization verification (CI run [47964983856](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47964983856)): all 156 registered scenario names and ordering are unchanged from baseline `db973ee`; per-runner exit statuses correctly reflect failing vs clean runners on PHP 7.4, 8.2 and 8.4. No production changes or assertion weakening.


### Laravel 12 real-framework integration — 8 failures

CI run [47980353849](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47980353849)
executed 12 tests / 43 assertions under Laravel 12 / Testbench 10 / PHP 8.2.
Four tests pass (real AuthManager guard resolution, configured-default-guard
event control, the real middleware/session route pipeline, and invalid-state
cleanup); eight strict assertions fail:

| Finding | Evidence |
|---|---|
| Named-guard event reports the default guard | Authenticated::$guard is web, not keycloak-integration. |
| Named-guard event omits the authenticated user | Authenticated::$user is null, not the KeycloakUser returned by the named guard. |
| Successful callback does not consume OAuth state | _keycloak_state remains in the real session after a successful authorization callback. |
| Provider-error callback does not consume OAuth state | _keycloak_state remains after the provider returns access_denied. |
| Token-exchange exception does not consume OAuth state | _keycloak_state remains after getAccessToken() throws. |
| Failed authentication does not consume OAuth state | _keycloak_state remains when Laravel Auth::validate() returns false. |
| Missing authorization code does not consume OAuth state | A valid state with no code redirects to login but leaves _keycloak_state in session. |
| Provider error is handled before state validation | With no state, callback throws the provider's Cancelled error rather than rejecting the callback as Invalid state. |

The invalid-state control passes and confirms the existing invalid-state branch
clears the stored state. The missing-code branch is a confirmed additional
lifecycle gap. The provider-error ordering test independently confirms that
untrusted provider error text is processed before CSRF state validation. The default dependency-free callback runner separately has a
strict replay regression. In the Laravel integration success test, the
state-retention assertion fails before the subsequent replay assertion can
execute. No production code or security assertion was changed.


### Callback replay and session-isolation harness status

The independent replay test passes in both the dependency-free callback runner
and Laravel 12 integration CI: the second callback request is executed
separately from the state-cleanup assertion and is not accepted as a successful
/admin redirect.

The attempted in-process two-session test was removed after Testbench
exposed state written in session A through a request carrying a different
session ID for session B. That result is ambiguous and is not classified as a
package cross-session defect.

The Testbench 10 source was inspected before choosing the replacement harness.
Its `createApplication()` method creates a fresh Laravel application, but
`resolveApplicationFacades()` assigns it to Laravel's process-global Facade
application. A Testbench test case itself refreshes and retains one
`$this->app` per test. Consequently, concurrently driving two facade-backed
applications inside one PHP process would still share process-global facade
state. The relevant upstream implementation is documented in
[Testbench Core CreatesApplication](https://github.com/orchestral/testbench-core/blob/10.x/src/Concerns/CreatesApplication.php)
and [Testbench Core TestCase](https://github.com/orchestral/testbench-core/blob/10.x/src/TestCase.php).

A process-isolated replacement has now been added. The parent integration test
starts two independent PHPUnit worker processes sequentially, both using the
same file-session directory: the first creates OAuth state through the real
login route; the second submits a callback with its own fresh session. The
assertions require different process IDs and session IDs, no state in the
second process, and rejection of the callback. This is a test-harness check,
not a claim that the earlier ambiguous observation proved a product defect.
The new case passes in CI run [47983977815](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47983977815): the parent suite reports 14 tests / 60 assertions, 6 passing / 8 failing. The two workers have distinct process and session IDs; session A's OAuth state is absent in B, and B's callback is rejected.

Latest confirmed integration run
[47982642029](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47982642029):
14 tests / 60 assertions, 6 passed / 8 failed in run [47983977815](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47983977815). Remaining failures are the two
named-guard event payload assertions, five callback state-consumption paths,
and provider-error handling before state validation. No production files or
security assertions were changed.


### Refresh partial-session update audit — 2026-12-08

The refresh path persists the returned token response in the session inside
`refreshTokenIfNeeded()` before `getUserProfile()` constructs and validates the
replacement `KeycloakAccessToken`, validates ID Token claims, requests
UserInfo, and checks the UserInfo subject. The later validation and UserInfo
failure paths return an empty profile but do not roll back or clear the newly
stored session credentials.

Two focused strict regressions were added and reproduced on PHP 7.4, 8.2 and
8.4 in CI run [48001607651](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48001607651):

- A successful refresh returns an ID Token with an issuer different from the
  configured Discovery issuer. Profile retrieval fails, but the refreshed
  access/refresh/ID tokens remain in `_keycloak_token`.
- A valid replacement ID Token is stored, then UserInfo returns HTTP 503.
  Profile retrieval fails, but the refreshed credentials remain in session.

Both tests expect fail-closed session cleanup and currently fail with
`Expected NULL, got array`. This is a package session-integrity/security
expectation, not an OAuth requirement. The existing refresh transport/non-200
failure path already clears the session; the newly demonstrated gap is the
post-refresh validation/UserInfo phase. Test lint passes and executable-line
coverage remains 100% on all three PHP versions. No production source was
changed.


### Test fixture optimization and re-verification — 2026-12-08

The two partial-refresh session tests now share
`httpExpiredSessionCredentials()` and `httpReplacementTokenResponse()`.
The shared setup preserves the key distinction: the invalid-ID-Token case
stops after the token response (two requests), while the UserInfo failure case
makes a third GET with `Bearer refreshed-access` before returning an empty
profile. This verifies the failure is post-refresh rather than a failed token
exchange. CI run [48116186646](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48116186646)
reproduces the expected session-retention failures on PHP 7.4, 8.2 and 8.4;
lint passes and executable-line coverage remains 100%. The default suite
is now 219 cases / 135 passed / 84 failed per runtime; Laravel 12 integration
remains 15 tests / 63 assertions / 6 passed / 9 failed.
