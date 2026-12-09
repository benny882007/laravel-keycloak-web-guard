# Initial audit notes

This document records static findings from the current `master` snapshot and
the regression branch. Findings are not a substitute for runtime reproduction.

**Execution update (2026-12-09):** latest completed workflow [48212039513](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48212039513) ran the seven runners and lint on PHP 7.4, 8.2 and 8.4. The 218-case matrix reports 135 passed / 83 strict regression failures on each runtime; all three real Guzzle 7 contract jobs passed. The Laravel 12 integration job remains 15 tests / 63 assertions, 6 passed / 9 failed. Runner totals (passed/failed): token/model/provider 38/23, service 15/1, HTTP/OIDC 37/40, callback 6/6, Guard 20/13, middleware 7/0 and provider 12/0. HTTP/OIDC contains 77 cases. The new test for refresh-token invalidation without a configured client secret passes on all three PHP versions; it closes the last source-level branch gap found during the 13-file audit. PHP-version behavior still differs for malformed scalar role claims: PHP 7.4 can coerce them into authorization results, while PHP 8.2/8.4 throw `TypeError`; neither satisfies the fail-closed regression expectation. The latest strict JWT regressions prove that ID Tokens with `alg: none`, forged RS256-shaped signatures, or no `sub` are accepted; a separate forged RS256-shaped access token also grants a privileged role. These assertions remain strict. Executable-line coverage is 100% across all 13 source files (386/386 on PHP 7.4; 394/394 on PHP 8.2/8.4). One duplicate missing-`sub` test with identical behavior was removed; the retained regression still fails as expected. No production source or security assertion was changed. Current per-finding status is in tests/FAILURE-TRIAGE.md.

## Confirmed from source inspection

### Critical: authorization trusts unsigned access-token role claims

`KeycloakWebGuard::roles()` decodes the session's access token and reads
`resource_access` / `realm_access` directly. It does not authenticate the
JWT signature or verify its issuer before using the claims for authorization.
A crafted token payload can therefore supply roles to `hasRole()` without
being cryptographically trusted. A new expected-failure Guard regression
requires an unsigned token to be denied. Production code remains unchanged.

### High: JWT parser accepts malformed payload shapes and extra segments

`KeycloakAccessToken::parseToken()` decodes the payload without requiring an
associative JSON object and reads only segment 1 without requiring exactly
three compact-JWT segments. A scalar JSON payload can escape as a scalar
claims value, while extra segments are silently ignored. New expected-failure
regressions cover both cases. This branch records the defect but does not
change production parsing code.

### High: ID-token not-before claim is not validated

`KeycloakAccessToken::validateIdToken()` checks `exp`, issuer and audience,
but does not validate `nbf`, the required `iat` claim, NumericDate types, or
required `sub` shape. Audience validation also loses the distinction between
JSON objects and arrays (`json_decode(..., true)`), and does not ensure every
array member is a string. A token with future/missing/string `iat`, string-valued
`exp`, non-numeric `nbf`, or empty/non-string `sub` can therefore pass when its
other checked claims match. Strict expected-failure regressions cover these
claim-validation gaps, including an explicit missing-`sub` case;
no production code was changed on this branch.

### Critical: JWT signatures are not verified

`KeycloakAccessToken::validateIdToken()` decodes the JWT payload and checks
expiration, issuer and audience. It does not verify the JWT signature, inspect
the signing algorithm against an allow-list, or use the configured realm public
key. The `realm_public_key` setting is documented in `config/keycloak-web.php`,
but there is no corresponding read of that setting in the production source.
A token with forged claims can therefore pass this method if its payload
contains the expected values. Strict regressions now distinguish an unsecured
`alg: none` token with an empty signature from an RS256-shaped token carrying a
forged signature and plausible `kid`; both are currently accepted.

The documented signing-key contract is a static Keycloak Realm public
key: `config/keycloak-web.php` exposes `realm_public_key`, the environment
variable is `KEYCLOAK_REALM_PUBLIC_KEY`, and the config/README identify the
Keycloak Realm Settings RS256 public key. The production source does not read
this setting or verify with it. Static RS256 verification is therefore the
documented but unimplemented contract.

A source/dependency inspection confirms there is no existing key parser or
verification consumer from which to infer the input encoding. `composer.json`
declares Guzzle as the package's only runtime dependency, and `composer.lock`
contains no dedicated JWT/JWS/JWK or PHP cryptography library. The current
`KeycloakAccessToken::parseToken()` only splits the compact token, Base64URL-
decodes its second segment and JSON-decodes the payload; it does not parse the
JOSE header or signature. The configured static key is not passed to any
parser or verifier. Consequently, the repository itself provides no evidence
that `KEYCLOAK_REALM_PUBLIC_KEY` should be bare base64, PEM, or another form.

The source also has no `jwks_uri` retrieval, key-set cache or rotation
handling; those are not current package requirements. README calls the
environment value a string copied from Realm Settings > Keys > RS256 > Public
Key. That wording does not define whether the copied value is bare base64 or
PEM. Keycloak 23.0.7's legacy adapter guide is itself ambiguous: its example shows a base64-looking value without PEM markers, while the option description calls the value PEM. That adapter setting is separate from this package's environment variable, so it does not settle this package's input contract. Keep the encoding unresolved until verified against the package's intended consumer/API; do not generate positive signed fixtures from an assumed conversion. Do not impose JWKS rotation or mandatory `kid` selection on the static-key contract.

Keycloak's current Server Administration Guide documents active and passive
realm keys and recommends regular rotation; passive keys remain available to
verify tokens issued before rotation. The package's single
`realm_public_key` setting does not represent that key set. Once static
signature verification is implemented, rotation behavior must be an explicit
limitation or a separately designed multi-key/JWKS feature. See the
[Keycloak 26.3.5 Server Administration Guide — Configuring realm keys](https://www.keycloak.org/docs/26.3.5/server_admin/#_configuring_realm_keys).

The access-token parser is also used to read role claims. Those claims are
decoded, not cryptographically authenticated by this class. A Guard regression
now verifies that an RS256-shaped access token with a forged signature and
privileged role claim is denied; the current guard grants the role.

### High: Keycloak user identifier is not populated

`KeycloakUser::__construct()` stores the email in `$attributes['email']`,
but `getKey()` and `getAuthIdentifier()` return the separate protected
property `$email`, which is never assigned. The model's authentication
identifier is therefore null for ordinary profiles.

### High: OpenID Discovery issuer and UserInfo endpoint are not bound to the configured realm

`KeycloakService::getOpenIdConfiguration()` trusts the Discovery document's
`issuer` and endpoint values. `getUserProfile()` then uses that returned
issuer as the expected ID-token issuer and sends the UserInfo request to the
returned endpoint. A substituted Discovery response can therefore provide an
attacker-controlled issuer and UserInfo endpoint; a token carrying the same
untrusted issuer claim passes the current comparison and the returned profile
is accepted. A strict regression test reproduces this behavior. Production
code remains unchanged on the test-only branch.

### High: userinfo subject mismatch is ignored

`KeycloakService::getUserProfile()` calls `validateSub()` but does not check
its boolean return value. A mismatch between the ID token subject and the
userinfo subject does not cause the profile to be rejected.

### Medium: compact JWT parsing is not defensive

`KeycloakAccessToken::parseToken()` assumes that segment 1 exists and returns
the result of `json_decode()` without validating that it is an array. Malformed
tokens can emit warnings or return null instead of a predictable empty result.

### Medium: role checks mishandle unauthenticated and empty-role cases

`KeycloakWebGuard::roles()` returns `false` when no user is authenticated or
when no token is available. `hasRole()` passes that result directly to
`array_diff()`, whose arguments must be arrays. On PHP 8.2/8.4 this raises a
TypeError; on PHP 7.4 scalar coercion can make a guest appear to hold a
requested role. An empty requirement also passes vacuously. Separately, an empty requested role list always produces an
empty difference for an authenticated user, so `hasRole([])` returns true.
The guard runner covers guest checks, authenticated empty-role checks,
all-required matching and combined resource/realm role extraction.

### Medium: guard event uses the default facade guard

`KeycloakWebGuard::authenticate()` dispatches the Authenticated event using
`Auth::getDefaultDriver()` and `Auth()->user()`, rather than the user held by
this guard. This needs a regression test with multiple guards before changing
the implementation.

## Further tests required

- Establish the intended signing-key contract (the documented static `realm_public_key` setting versus OIDC `jwks_uri` discovery); then test trusted-key selection, signature verification, algorithm policy, `kid` handling and rotation. Current production code implements none of these.
- UserInfo regression cases cover scalar JSON and missing, empty and non-string `sub` values, as well as subject mismatch; broader validation of required profile claims remains open.
- Refresh-token regression cases now cover malformed JSON, scalar JSON,
  missing replacement access token and transport failure; execute them in a
  PHP runtime and add coverage for invalid field types and session cleanup.
- Callback regression assertions now cover state consumption on provider errors, successful and unsuccessful authentication, and missing code; run them and add Laravel-level replay/CSRF coverage.
- Guard regression cases now cover guest denial expectations, authenticated empty-role rejection, all-required matching and combined role extraction. Middleware regression cases cover all-role/any-role decisions and guest denial; real Laravel route-pipeline integration and non-default guard event payloads still need tests.

## Scope

No production implementation fixes are included in this branch. Tests and
fixes should remain separate so each defect is demonstrated before it is
changed. The upstream `master` branch is not modified.

### Medium: callback state is not consumed on terminal paths

`AuthController::callback()` clears state when the supplied state is invalid,
but does not clear it when Keycloak returns an authorization error, when a
valid callback completes successfully, when token validation fails, or when
the callback has no authorization code. The challenge can therefore remain
reusable in the session after these terminal paths. The callback regression runner asserts state consumption for each path.
Actions run 47906340567 executed the runner on PHP 7.4, 8.2 and 8.4; it
reported 3 passed and 6 failed on each version, consistent with the controller
paths described above.

### Medium: OpenID discovery data is not validated before use

`getOpenIdConfiguration()` returns decoded discovery content without checking
that it is an array or that required endpoint fields are present. A malformed
document, a non-200 response, or a missing `token_endpoint` can therefore
leave subsequent service methods attempting requests with a null endpoint.
The HTTP regression runner now covers malformed JSON, non-200 responses and
missing token endpoint as expected-failure cases, and separately checks cache
miss storage and cache hit reuse.

### Medium: HTTP JSON responses are not shape-checked

Authorization-code, refresh-token and userinfo methods decode response
bodies directly with `json_decode(..., true)`. Invalid JSON or a valid JSON
scalar can escape the methods as `null` or a scalar despite their
array-oriented contracts. Refresh-token responses also need a non-empty
replacement `access_token`; otherwise the caller must not treat a partial
response as usable credentials. The userinfo path should require an
object/associative array and a non-empty string `sub` before using it as a
profile. New HTTP regression cases cover scalar JSON, missing, empty and
non-string `sub` values; these assertions were executed in the PHP 7.4/8.2/8.4 CI matrix.

### Medium: scheme-less absolute URLs are treated as relative paths

`KeycloakService::buildUrl()` uses `parse_url()` and checks for a parsed
host. For an input such as `identity.example/authorize`, PHP parses the
value as a path because it has no scheme; the method therefore takes its
relative-URL branch and returns a URL without adding `https://`. This remains
a static finding; the current Service runner no longer claims to test this
ambiguous input and instead verifies preservation of explicit ports on valid
absolute URLs. A future regression should define scheme-less authority versus
relative-path semantics before asserting the desired behavior.


### Medium: empty role requirements can authorize access

`KeycloakWebGuard::hasRole()` returns the result of
`empty(array_diff((array) $roles, $this->roles($resource)))`. When the
authenticated user's role lookup returns an array, an empty requested list
makes `array_diff([], roles)` empty and `empty([])` true, so the guard
authorizes an empty requirement. For a guest, `roles()` returns boolean
`false`; passing that to `array_diff()` raises a PHP `TypeError` instead
of returning a clean denial. The guard regression runner now covers both
guest and authenticated empty-role calls. This is a static finding; the regression runner has not
been executed in a PHP runtime.

### Role middleware behavior has isolated regression coverage

`KeycloakCan` delegates the entire supplied role list to `Auth::hasRole()`,
which implies all-required semantics. `KeycloakCanOne` loops over individual
roles and implies any-required semantics. The middleware runner covers
pipe-delimited role lists, all/any success and denial, and guest behavior with
no role arguments. Full Laravel route-pipeline integration, guard selection,
and exception rendering remain untested.


### Medium: invalid OpenID discovery data is not rejected before use

`getOpenIdConfiguration()` returns an empty array for non-200 responses and
can return `null` for malformed JSON. It does not validate that the decoded
document is an array containing required endpoint URLs. A later
`getAccessToken()` call can therefore continue with a missing
`token_endpoint` and attempt an HTTP request with an invalid endpoint.
Regression cases now cover malformed JSON, non-200 discovery responses and a
missing token endpoint. Discovery cache hit/miss behavior and validation of
the remaining required OpenID fields still need coverage.


### Medium: authenticated event can report another guard's user

The new guard regression case configures the default Auth facade with a user
that differs from the user returned by this guard's provider. It expects the
Authenticated event to carry the provider-resolved user held by this guard.
The current implementation dispatches `Auth()->user()`, which reads the
facade's default guard and therefore reports the other user in this scenario.
The test is an expected-failure regression assertion and was run in the PHP 7.4/8.2/8.4 CI matrix. The event's guard-name argument is still derived from
`Auth::getDefaultDriver()`; validating the registered name of a non-default
Keycloak guard requires a Laravel AuthManager integration test.


### Guard state and identity regression coverage

The guard runner now also checks the local `hasUser()` state transitions,
`check()`/`guest()` behavior without stored credentials, `id()` for an
assigned authenticated user, and cleanup when profile lookup returns an empty
result. These tests exercise the guard class with doubles; they do not prove
Laravel session persistence, provider integration or multi-guard manager
registration. The failed-profile case expects stored credentials to be
forgotten and no user to remain assigned.


### High: provider miss can be treated as successful authentication

A new Guard regression case supplies a profile while the user provider returns null. The expected contract is fail-closed: authentication must return false, leave no local user and dispatch no Authenticated event. The assertion was executed in the PHP 7.4/8.2/8.4 CI matrix and remains a failing regression expectation.

### High: stale local identity can survive credential loss

Two new Guard regression cases first authenticate a user, then simulate missing stored credentials or a failed profile lookup. Both expect the local user to be cleared; the profile-failure path also expects stored credentials to be forgotten. Retaining a previously authenticated user after its credentials are invalid risks stale authorization state. These assertions were executed in the PHP 7.4/8.2/8.4 CI matrix.

### Test harness isolation improvement

The Guard runner now resets the profile fixture, default Auth facade driver/user and event log before each case, in addition to the stored token. This prevents cross-case fixture leakage. The runner still uses doubles and does not replace Laravel integration tests.


### Medium: malformed role claim shapes can raise runtime errors

The Guard runner now checks that a token with no role claims yields an empty role list and that a scalar role value is denied safely. The current roles() implementation passes decoded claim values directly to array_merge(); a scalar roles value can therefore raise a TypeError rather than produce a clean authorization denial. These are isolated regression assertions and were executed in the PHP 7.4/8.2/8.4 CI matrix.


### Medium: malformed nested role claims are not normalized

Additional Guard cases now exercise scalar `resource_access`, scalar `realm_access`, and non-string values inside role arrays. The implementation currently indexes nested claim values and passes role arrays directly to `array_merge()`/`array_diff()` without validating their container and element types. These inputs can throw, emit warnings or produce unsafe comparisons. The assertions require safe denial and were executed in the PHP 7.4/8.2/8.4 CI matrix; malformed scalar shapes and numeric role coercion remain failing regression cases.

### High: KeycloakUser authentication identifier is not initialized

Static inspection of `KeycloakUser` shows that profile email is stored in `$attributes['email']`, but `getKey()` and `getAuthIdentifier()` return the separate `$email` property, which the constructor never assigns. The existing model test expects the profile email to be returned and should expose this defect when executed. The same constructor assigns `$id = $this->getKey()`, so the cached ID is also null. Production code remains untouched on this branch.

### Guard repeated-check behavior

A new regression case verifies that a second `check()` after successful lazy authentication reuses the already assigned user and does not call the provider again. This protects the intended per-request lazy-authentication behavior against accidental repeated provider work.


### Critical: OAuth error callbacks bypass state validation

The controller currently checks the provider `error` parameter before validating the callback `state`. An attacker can therefore cause an untrusted error response to be surfaced without proving possession of the saved state. A new regression case requires state validation before trusting the provider error fields. This is a security-sensitive ordering defect; the test has not been executed in a PHP runtime.

### High: callback state is not consumed on all terminal paths

The callback controller calls `forgetState()` for missing or mismatched state, but not after a provider error, successful authentication, failed token validation or missing authorization code. The replay case models a one-time state value and requires a second callback using the same state to be rejected. Actions run 47906340567 confirmed the callback runner's 3 passed / 6 failed result on all three PHP versions, including the missing state-consumption and replay assertions. The fake resets state availability and validation-call counters before every test.


### High: Discovery document shape and endpoint values are not validated

Three new HTTP regression cases cover a scalar JSON document, a non-string `token_endpoint`, and malformed cached Discovery data. `getOpenIdConfiguration()` currently decodes JSON without requiring an associative object or validating endpoint field types; a non-empty cache entry is returned as-is. The caller can consequently pass null or an array as an HTTP URL, or use stale/malformed endpoint data. The expected behavior is to reject invalid configuration before token exchange and avoid trusting malformed cache entries. These tests are regression expectations and were executed in the PHP 7.4/8.2/8.4 CI matrix.

### Test isolation: HTTP cache and session fixtures

The HTTP runner now clears its fake cache and in-memory session before each case. The session stub exposes an explicit reset method. This prevents cached discovery metadata and token state from leaking across independent scenarios while retaining within-test persistence coverage.


### High: successful token HTTP status is not sufficient validation

Two additional HTTP regression cases require an authorization-code token response to be a JSON object containing a non-empty access token. The current `getAccessToken()` returns decoded JSON without checking its shape or required fields; a scalar such as `true` or an object containing only a refresh token can escape as if it were a token result. The same general validation concern applies to refresh responses. These authorization-code cases were executed in the PHP 7.4/8.2/8.4 matrix.


### High: Discovery endpoints are not restricted to absolute HTTPS URLs

Three additional HTTP regressions prove that the current service passes an
insecure HTTP `token_endpoint`, a relative `token_endpoint` path, and an
insecure HTTP `userinfo_endpoint` to the HTTP client. The first two cases
still attempt token exchange using untrusted endpoint values; the third sends
the bearer-token UserInfo request over HTTP. The expected behavior is to
reject non-HTTPS and non-absolute endpoint URLs before any token or UserInfo
request. All three tests fail on PHP 7.4, 8.2 and 8.4. This is a test-only
finding; production code remains unchanged.

### High: UserInfo endpoint is not validated before use

Two new HTTP regression cases require profile lookup to stop before the UserInfo request when `userinfo_endpoint` is missing or is not a string URL. `getUserProfile()` currently retrieves the value from Discovery and passes it directly to the HTTP client. This means malformed or incomplete Discovery metadata reaches the transport layer instead of failing closed at configuration validation. The tests intentionally assert that no UserInfo request is sent. They were executed in the PHP 7.4/8.2/8.4 CI matrix.

### Test harness syntax correction

A source review found two doubled namespace separators in the HTTP runner's new cache reset and malformed-cache fixture. They have been corrected to ordinary PHP fully-qualified names. The runner now has 76 declared HTTP cases; syntax validation and execution have completed on PHP 7.4, 8.2 and 8.4. The latest HTTP runner reports 36 passed / 40 strict regression failures.


### High: refreshed credentials are only checked for a non-empty access-token value

`refreshTokenIfNeeded()` checks `empty($credentials['access_token'])`, then saves the entire refresh response to session. It does not require the replacement access token to be a string or validate the response shape before persistence. A non-empty array/object can therefore be saved as an access token and later reach the bearer-header path. A new regression case requires rejection, session cleanup and no UserInfo request for a non-string access token. Additional cases require stale session credentials to be cleared on refresh transport exceptions and malformed JSON. The HTTP runner and these cases were executed in the PHP 7.4/8.2/8.4 matrix; current per-runner totals are 36 passed / 40 strict regression failures.

### Medium: OpenID Discovery cache has no explicit expiration

`getOpenIdConfiguration()` writes cached metadata with `Cache::put($cacheKey, $configuration)` and no lifetime argument. The current test double does not model TTL, and the production implementation does not declare an explicit expiry policy. Cache expiration cannot be meaningfully tested until a deliberate lifetime is selected and implemented compatibly with the supported Laravel versions. This is recorded as a design gap rather than an invented expiry test.


### High: Authenticated event is not associated with the guard being constructed

The service provider's `Auth::extend('keycloak-web', ...)` callback receives Laravel's `$name` argument but discards it when constructing `KeycloakWebGuard`. The guard later dispatches `Authenticated(Auth::getDefaultDriver(), Auth()->user())`. In a multi-guard application this reports the default guard name and default facade user, not necessarily the guard instance and user that completed authentication. The isolated Guard runner covers the wrong-user behavior, but cannot prove named-guard registration because the guard constructor has no name and no Laravel AuthManager is booted. Add a real AuthManager integration test for a non-default guard before changing the constructor/event contract.

### Medium: advertised framework support is not enforced by Composer

README advertises Laravel 5.8 and 7–11, but composer.json declares no PHP or Illuminate/Laravel requirements. Composer therefore cannot reject unsupported PHP/framework combinations or define an enforceable compatibility matrix. The source contains nullable parameter syntax requiring PHP 7.1 or newer. This is a minimum syntax floor, not proof that all runtime dependencies support every PHP 7.1+ version. Establish the exact PHP/Laravel matrix from supported dependency versions and CI/runtime evidence before adding constraints; do not infer a supported minimum solely from syntax.


### Provider wiring has isolated coverage; Laravel boot remains unverified

A new provider runner exercises the real `KeycloakWebGuardServiceProvider` against small test doubles. It checks guard-extension registration, the service binding, session/auth middleware group order, role middleware aliases, configured/disabled routes, Auth user-provider and Gate registration, and config publishing/merging. This narrows the gap between static inspection and provider behavior, but it is not a real Laravel application boot and does not verify package auto-discovery, AuthManager guard construction, facade resolution through Laravel's container, or compatibility across Laravel majors.


### Provider callback behavior has isolated regression coverage

The provider runner now invokes the registered `keycloak-users` factory and verifies that the resulting package provider constructs the configured model from profile credentials. It also invokes the registered Gate ability and checks the allow/deny mapping. These cases validate the package callbacks with doubles; they do not prove Laravel AuthManager, Gate, container or event behavior in a booted application.


### Framework PHP floors and UserProvider contract transition

The README advertises Laravel 5.8 and 7–11, but Composer declares no PHP or Illuminate/Laravel constraints. Official framework documentation gives minimum PHP versions of 7.1.3 (Laravel 5.8), 7.2.5 (7), 7.3.0 (8), 8.0.2 (9), 8.1.0 (10) and 8.2.0 (11). These are framework floors only, not verified compatibility claims for this package. The package's `KeycloakWebUserProvider` contains `rehashPasswordIfRequired()`, and `KeycloakUser` contains `getAuthPasswordName()`; Laravel 11 added these methods to the `UserProvider` and `Authenticatable` contracts respectively. Their presence as extra methods is compatible with older interfaces, and the source signatures match the Laravel 11 contract shapes. Verify all advertised combinations through Composer resolution and real runtime tests before adding package constraints or changing README support claims.

### Medium: Laravel 11 Guard fluent setter contract

Laravel 11's `Illuminate\Contracts\Auth\Guard::setUser()` documents a `$this` return, while the package's implementation sets the property and returns nothing. Laravel 5.8–10 document a void return, and none of the inspected contract versions declare a native PHP return type, so this is not a class-loading signature failure. It is nevertheless a Laravel 11 behavioral contract mismatch for callers that chain `setUser()`. Keep production changes out of this branch; add a Laravel 11-specific integration assertion before deciding whether to return the guard instance.

### Medium: Laravel 11 password contract methods are placeholders

The package declares the Laravel 11 additions `KeycloakUser::getAuthPasswordName()` and `KeycloakWebUserProvider::rehashPasswordIfRequired()`, but both throw `BadMethodCallException`. The methods satisfy method-presence checks but not their operational contracts. The model also intentionally throws from legacy password and remember-token methods. Verify the reachable framework call paths in real Laravel 11 integration tests; do not label method presence as full compatibility.

### Guzzle 6/7 source-level assessment

The package's visible HTTP call surface is compatible by inspection with the inspected Guzzle 6.5.8 and Guzzle 7.x interfaces: request methods are passed as strings, response handling uses common PSR-7 methods, and exception-specific response/request access is guarded with `method_exists()`. The current fake HTTP client does not implement either real interface. This is not a runtime compatibility claim; Composer resolution and tests against real Guzzle 6 and 7 remain outstanding.

### High: refresh responses discard omitted credential fields and skip token-type validation

The refresh path saves the response as a complete replacement credentials array. Three strict refresh-path regressions now show that this loses the previously granted `scope` when the refresh request omits a scope override, loses the still-valid prior ID Token when the OpenID Connect refresh response omits an optional `id_token`, and accepts a successful OAuth token response without the required `token_type`. All three fail on PHP 7.4, 8.2 and 8.4. OAuth 2.0 §6 treats an omitted refresh-request scope as the originally granted scope; RFC 6749 §5.1 makes `token_type` required; OpenID Connect Core §12.2 permits a refresh response to omit `id_token`. The current valid ID Token is therefore retained in the test expectation only while it remains unexpired. `expires_in` is recommended, not required, and is a relative lifetime; no test requires carrying an old `expires_in` value to the replacement token. Production source remains unchanged. A fourth response-contract regression confirms that the authorization-code exchange also accepts a successful response without the required `token_type`; this path is tested separately from refresh.

### Medium: token response accepts a non-string `token_type`

RFC 6749 §§5.1 and 7.1 define `token_type` as a required token-type value (case-insensitive), not an arbitrary JSON value. Two new strict regressions return an array instead of a string: one from the authorization-code exchange and one from a successful refresh response. Both are accepted by the current implementation; the refresh path proceeds to UserInfo. The failures reproduce on PHP 7.4, 8.2 and 8.4. A separate positive test confirms that an explicitly returned replacement `scope` overwrites the previously granted scope; this passes on all three runtimes. No assertion requires retaining arbitrary unknown extension parameters.

### High: refreshed ID Token subject is not bound to the original authentication

OpenID Connect Core §12.2 requires a returned ID Token's `sub` to equal the `sub` in the ID Token issued at original authentication. A new strict regression starts with original subject `user-123`, refreshes to an otherwise valid ID Token for `user-456`, and returns matching UserInfo for `user-456`. The current service accepts the replacement identity because it validates the new ID Token against issuer/audience and compares UserInfo only with that new token; it never compares the refreshed subject with the original ID Token. This account-switching gap reproduces on PHP 7.4, 8.2 and 8.4. The test uses unsigned fixtures and therefore does not claim cryptographic signature validation.

### High: refreshed ID Token is not bound to the original authentication context

OpenID Connect Core §12.2 requires a returned ID Token to preserve the original `iss`, `sub`, and `aud`; its `iat` must represent issuance of the new ID Token; and, when `auth_time` is present, it must continue to represent the original authentication time. A refreshed `nonce`, if present, must equal the original value. Five strict regressions now cover changed `sub`, stale `iat`, changed `aud`, changed `auth_time`, and changed `nonce`. All five fail on PHP 7.4, 8.2 and 8.4. The service validates the new ID Token only against the configured issuer/client and compares UserInfo to the new token's subject; it does not compare the refreshed claims with the original ID Token. The tests use unsigned JWT fixtures and do not claim cryptographic signature verification.

### `expires_in` handling is not an independent expiry clock

`KeycloakAccessToken::__construct()` copies `expires_in` into the protected `$expires` property, but no method reads that property. `hasExpired()` derives expiration exclusively from the access-token JWT's `exp` claim. For the current Keycloak JWT flow, tests therefore treat JWT `exp` as the expiry source and do not carry a previous relative `expires_in` value across refreshes. If support for opaque access tokens is ever claimed, a receipt timestamp/absolute expiry contract must be designed first; repeatedly applying a relative lifetime after reconstructing the object would be incorrect. This is recorded as a boundary/unused-state observation, not as a confirmed defect in the current Keycloak JWT flow.


### Partial refresh/session consistency audit

Confirmed ordering in `KeycloakService::getUserProfile()`:

1. `refreshTokenIfNeeded()` obtains the replacement token response.
2. It immediately calls `saveToken()` and writes the replacement credentials
   to `_keycloak_token`.
3. Only afterward does `getUserProfile()` construct `KeycloakAccessToken`,
   validate the ID Token, call UserInfo, and validate the UserInfo subject.
4. Exceptions in the later phases are converted to an empty profile, without
   session rollback or `forgetToken()`.

Strict tests prove two partial-update cases: invalid replacement ID Token
(issuer mismatch) and UserInfo HTTP 503. In both, profile retrieval returns an
empty result while the new credentials remain in session. Both regressions
fail on PHP 7.4, 8.2 and 8.4 in
[CI run 48001607651](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48001607651).

The expected remediation, when production changes are separately authorized,
is to validate the full replacement credential set before committing it to the
session, or to clear the newly committed credentials on any subsequent failure.
The current branch remains test-only; no production implementation was
modified.


**Refresh/session test maintenance update (2026-12-08):** CI run
[48002650481](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48002650481)
reconfirmed the 214-case matrix on PHP 7.4/8.2/8.4 (134/80 per runtime),
with lint passing and 100% executable-line coverage. The two partial-refresh
session regressions remain independently reproducible. Their shared fixture
setup was extracted into focused HTTP-runner helpers; the UserInfo failure case
now additionally verifies that the request was made with the rotated access
token. This is test-only deduplication and stronger sequence evidence; no
production source or expected security assertion changed. Laravel 12 remains
15 tests / 63 assertions, 6 passing / 9 failing.

### Additional standards-based coverage gaps (2026-12-08)

The Authorization Code login URL currently includes `response_type=code`, client ID, redirect URI, scope and state, but no PKCE `code_challenge` and no OIDC `nonce`. RFC 9700 recommends PKCE for confidential clients and requires it for public clients. Record PKCE as an unimplemented security improvement; add verifier/challenge tests only when its implementation is separately authorized. The absence of a nonce is not, by itself, a confirmed defect in this Authorization Code flow: nonce is optional here, and tests are required if the package adopts nonce-based transaction binding.

The current JWT fixtures are unsigned or deliberately forged by design. Existing ID Token claim tests do not establish signature authenticity. The documented contract is a static Keycloak Realm RS256 public key through `KEYCLOAK_REALM_PUBLIC_KEY`; production does not use it. A future cryptographic test suite should use signed fixtures against that configured key, with negative cases for bad signatures, a different key, disallowed algorithms and malformed JWS. README calls the value a string copied from the Realm Settings RS256 Public Key field. The Keycloak 23.0.7 legacy adapter guide is internally ambiguous: its example looks like bare base64, while its option description says PEM. That is a different adapter setting and does not establish this package's input format. The package README identifies Keycloak 18.0.0 as its compatibility version, but the archived 18.0.0 server-administration page could not be retrieved in this audit. Do not infer the format from current Keycloak documentation; keep it unresolved until verified against the 18.0.0 UI/API or the intended PHP key parser. JWKS discovery, `kid` selection and rotation are optional future scope, not requirements of the documented static-key contract. Keep the existing unsigned/forged tests for negative verification and claim-continuity checks, but label their scope accurately.

OpenID Foundation RP conformance testing is an additional external interoperability layer, not a replacement for deterministic unit/integration tests. Start with the Basic RP profile for the package's Authorization Code Flow; test logout profiles only to the extent logout behavior is claimed.

### Guzzle compatibility and dependency-security finding (2026-12-08)

A real-client contract runner was added for Guzzle 7, using the actual Guzzle client and PSR-7 objects rather than the minimal fake `ClientInterface`. It checks Discovery/token exchange request order and form data, UserInfo bearer header, HTTP error handling and a connection exception.

Composer refused to install any candidate matching the declared Guzzle `^6.5` constraint because those versions are covered by multiple security advisories. The CI job must not bypass Composer's advisory blocking or ignore the advisories merely to make a compatibility test run. The package manifest still declares Guzzle 6.5 support, but that support is now unverified and should be reviewed separately as a production dependency-policy decision.
