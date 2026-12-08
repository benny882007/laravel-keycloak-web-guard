# Test and quality roadmap

## Scope and rules

This roadmap applies to the regression-only branch test/unit-baseline. Production source under src/ remains unchanged. Do not modify upstream master, create a PR or merge without explicit approval. Do not weaken security assertions to make the current implementation green. Do not claim tests passed unless executed in a PHP runtime. Keep tests deterministic, isolated and free of real network calls or Keycloak credentials.

## Phase 0 — Baseline and inventory (in progress)

- [x] Add dependency-free runners for token/model/provider, service helpers, HTTP, callback, Guard and role middleware.
- [x] Add composer test as the single suite entry point.
- [x] Document inventory and static findings in TESTING.md and AUDIT.md.
- [x] Execute all seven runners and lint in GitHub Actions on PHP 7.4, 8.2 and 8.4; record exact pass/fail totals in TESTING.md and tests/FAILURE-TRIAGE.md.
- [ ] Establish the package's supported PHP/Laravel version matrix.

Exit: inventory reconciled with executable counts; runtime status distinguished from static inspection.

## Phase 1 — Harness reliability and maintainability (in progress)

- [x] Reset Guard token, profile, Auth facade and event fixtures before every Guard case.
- [x] Add provider-miss and stale-identity regression cases.
- [ ] Review all runners for fixture leakage, global function collisions, brittle assertions and duplicated helpers.
- [ ] Standardize output and exit behavior without adding a test-framework dependency.
- [x] Add PHP syntax/lint checks for all test files and run them before the test suite.
- [x] Verify root-directory and Composer invocation through the Actions matrix.

Exit: isolated, deterministic tests and one reliable suite command.

## Phase 2 — Authentication and authorization security (critical)

- [x] Cover provider null, token loss, profile failure and repeated check caching.
- [ ] Cover explicit re-authentication after a changed profile and token.
- [x] Add isolated checks for absent and malformed role claims, alongside guest/empty/mixed resource and realm role cases.
- [x] Add regression cases for scalar resource/realm containers and non-string role entries.
- [ ] Verify malformed nested objects, mixed numeric/string role arrays and empty resource names.
- [ ] Verify Authenticated event user and guard name with default and non-default guards using Laravel AuthManager.
- [ ] Verify and fix model/provider/Guard identifier consistency (static audit found `KeycloakUser` returns an uninitialized email property).
- [x] Cover incomplete Keycloak user profiles and verify that the configured user provider passes all profile fields unchanged to its model, including a leading namespace separator in the configured class name; the identifier defect remains a strict failing regression expectation.
- [x] Add an expected-failure regression for an ID token whose `nbf` is in the future; the current validator ignores this claim.
- [x] Add expected-failure parser regressions for scalar JSON payloads and compact tokens with extra segments.
- [x] Add an expected-failure Guard regression proving that unsigned access-token role claims cannot grant authorization.
- [x] Add expected-failure ID-token regressions for missing/future/non-numeric/string `iat`, string `exp`, future/non-numeric `nbf`, missing/empty/non-string `sub`, unverified signatures, object-shaped `aud`, and non-string audience-array entries.
- [ ] Establish whether signing keys are intended to come from configured `realm_public_key` or Discovery `jwks_uri`; then test signature verification, algorithm policy, `kid` selection and rotation. Production currently implements neither JWKS retrieval nor static-key verification.
- [ ] Ensure role claims are trusted only after signature verification.

Exit: fail-closed authz/authn and cryptographic token trust demonstrated.

## Phase 3 — OAuth callback and session lifecycle (high)

- [x] Add regression coverage for provider-error state ordering and replay after successful callback.
- [x] Add isolated state creation, matching, mismatch, missing-state and one-time-consumption expectations for terminal callback paths; current controller still fails several of them.
- [ ] Add replay and CSRF/session-fixation scenarios.
- [ ] Verify redirects and errors for provider errors, missing code, exchange failure and invalid ID token.
- [ ] Verify cleanup on logout, refresh rejection and callback failure.

Exit: callback/session transitions are one-time and fail closed.

## Phase 4 — HTTP, Discovery and refresh (high)

- [x] Add regression coverage for scalar Discovery JSON, invalid token endpoint types and malformed cached Discovery values.
- [x] Add a strict regression proving that Discovery issuer substitution can redirect UserInfo to an untrusted endpoint; the current implementation fails this expectation.
- [x] Add regression coverage for missing and non-string UserInfo endpoint values.\n- [x] Add strict regression coverage for HTTP token/UserInfo endpoints and a relative token endpoint; all three currently fail.
- [ ] Validate Discovery object shape, issuer consistency and all required endpoint URLs before use.
- [x] Cover cache hit/miss and malformed cached configuration.
- [ ] Define and implement an explicit Discovery cache lifetime; current production code uses Cache::put without a TTL and the lightweight fake does not model expiry.
- [ ] Add clock-aware cache expiry, invalidation and recovery tests after the lifetime policy is agreed.
- [x] Add malformed/scalar authorization token response and missing-access-token regression cases.
- [x] Add refresh failure cleanup tests for transport exceptions and malformed JSON, plus rejection of non-string replacement access tokens.
- [ ] Validate token, refresh and UserInfo JSON shapes and field types comprehensively.
- [ ] Cover status codes, transport exceptions, timeouts and malformed bodies.
- [ ] Verify refresh persistence/cleanup and UserInfo subject/profile validation.

Exit: malformed remote responses never become trusted credentials or profiles.

## Phase 5 — Service helpers and middleware (medium)

- [x] Cover absolute URLs, explicit ports and query-bearing URL joins; relative and scheme-less host semantics remain to be specified.
- [ ] Cover state/session helper edge cases.
- [ ] Test all-role/any-role middleware through a Laravel route pipeline.
- [ ] Verify guard selection, exception rendering and guest behavior.

Exit: helper semantics and middleware behavior verified beyond isolated doubles.

## Phase 6 — Framework compatibility and integration (high before release)

- [x] Inventory README-advertised Laravel versions and missing Composer platform/framework constraints; record source syntax floor and framework minimum-PHP matrix from official upgrade documentation.
- [ ] Establish verified supported PHP/Laravel combinations from actual dependency resolution and runtime evidence; the source-level framework PHP floors are documented in TESTING.md but are not yet package compatibility claims.
- [ ] Add a minimal Laravel integration matrix for each confirmed supported major version (README currently advertises 5.8 and 7–11; Composer does not enforce this matrix).
- [x] Add isolated service-provider regression coverage for Auth extension/provider registration, user-provider factory/model construction, Gate callback decisions, service binding, config publishing/merging, routes and middleware group/aliases.
- [ ] Keep the default unit/regression suite framework-independent; do not add Laravel to production requirements.
- [ ] Add a separate, optional Laravel integration layer only for framework-owned behavior: auto-discovery, ServiceProvider lifecycle, AuthManager/named guards, facade/container resolution, real routes/middleware/session pipeline and events.
- [ ] Choose Laravel/Testbench versions only after the supported PHP/Laravel matrix is evidenced; if necessary, use version-specific integration jobs.
- [ ] Boot a real Laravel app in that separate layer and verify provider auto-discovery, AuthManager guard construction, facade resolution, route registration, middleware pipeline and events.
- [ ] Verify a non-default guard reports its own name and authenticated user in Authenticated events; provider currently discards the Auth::extend callback's $name.
- [ ] Cover Guzzle 6/7 behavior where both are supported; Composer currently permits either major, but selected versions and runtime compatibility are not verified.
- [x] Add a GitHub Actions PHP matrix that runs every regression runner independently and uploads logs, even when assertions fail.

Exit: advertised compatibility backed by repeatable integration results, while the core regression suite remains runnable without Laravel.

## Phase 7 — Defect triage and implementation handoff (separate approval)

- [ ] Group confirmed defects by security impact and compatibility risk.
- [ ] Link each production fix to a failing regression case and passing verification.
- [ ] Implement production fixes on a separate branch, never on this test-only branch.
- [ ] Re-run the suite and integration matrix after each logical fix.
- [ ] Review final diff for unrelated behavior and public API changes.

Exit: each production change has regression evidence and documented compatibility impact.

## Current execution status

The inventory currently contains 155 defined cases across seven runners: token/model/provider 47, service 9, HTTP/OIDC 43, callback 12, Guard 27, middleware 6 and service-provider 11. This is a source-level count, not a passing-test count.

Latest completed matrix: [47962639714](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47962639714), commit `4b95f09c9d11caf5ad1333fcf7622419767717c6`. PHP 7.4, 8.2 and 8.4 all completed lint and all seven runners with 95 passed / 60 failed across 155 cases. Runner totals: token/model/provider 27/20, Service 9/0, HTTP/OIDC 18/25, Callback 6/6, Guard 18/9, Middleware 6/0 and Provider 11/0. Observed line coverage: PHP 7.4 88.78% (348/392); PHP 8.2/8.4 88.25% (353/400). Branch coverage is not measured. The new audience-shape regressions fail on all three runtimes, as expected from source inspection. No production files were changed; the workflow is red because strict regression assertions remain failing.
### Contract compatibility follow-up

- [x] Compare Guard, Authenticatable and UserProvider contract method sets in Laravel 5.8, 7, 8, 9, 10 and 11 source.
- [x] Confirm `hasUser()` was added to Guard after Laravel 8 and is implemented by the package.
- [x] Confirm Laravel 11 additions `getAuthPasswordName()` and `rehashPasswordIfRequired()` are declared by the package.
- [x] Compare the package's Guzzle call surface against Guzzle 6.5.8 and Guzzle 7.x source.
- [ ] Add Laravel 11 integration checks for fluent `Guard::setUser()`, password-name and provider rehash call paths; package methods currently return nothing / throw.
- [ ] Run optional integration tests against real Guzzle 6 and 7 clients rather than the current interface-free fake.
- [ ] Revisit the verified support matrix after Composer resolution and real-runtime tests.
