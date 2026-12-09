# Test and quality roadmap

## Scope and rules

This roadmap applies to the regression-only branch test/unit-baseline. Production source under src/ remains unchanged. Do not modify upstream master, create a PR or merge without explicit approval. Do not weaken security assertions to make the current implementation green. Do not claim tests passed unless executed in a PHP runtime. Keep tests deterministic, isolated and free of real network calls or Keycloak credentials.

## Test-suite optimization roadmap

This workstream optimizes maintainability, runtime, diagnostic quality and confidence without changing production code or weakening assertions.

### Optimization principles

- Preserve every existing behavioral expectation and regression case unless a duplicate is proven by comparing setup, action, and asserted outcome.
- Keep security regressions strict even when they make the matrix red.
- Keep the default suite dependency-free and compatible with PHP 7.4 syntax.
- Keep runner processes isolated where their framework stubs define overlapping global classes.
- Prefer measured runtime and output evidence over speculative micro-optimizations.
- Any shared helper must remain PHP 7.4-compatible and must not hide individual failures.

### Optimization phases

**O1 — Baseline and documentation integrity**
- [x] Capture the current per-runner counts, pass/fail totals, lint status and observed line coverage from the latest completed matrix.
- [x] Reconcile the test inventory with the runner summaries.
- [x] Fix malformed Markdown table rows and stale case counts.
- [x] Add an actionable optimization roadmap and acceptance criteria.
- [x] Add a concise per-PHP job summary while retaining full logs as artifacts.

**O2 — Harness duplication and isolation**
- [x] Inventory repeated runner/assertion helpers and namespace/global-state dependencies.
- [x] Introduce a small shared PHP 7.4-compatible strict-assertion implementation while retaining runner-local wrappers and isolated processes.
- [x] Standardize PASS/FAIL output, exception reporting and runner summaries.
- [x] Verify every runner exits non-zero on assertion failure and resets its mutable fixtures/state between cases; verify temporary error handlers are restored with `finally`.
- [x] Compare case names and outcomes before/after; no case may silently disappear.

**O3 — Test quality and fixture efficiency**
- [x] Identify genuinely duplicate cases by behavior, not merely similar names; the cross-runner audit found no exact duplicates.
- [x] Review repetitive data variants for table-driven conversion; retain separate named cases because each malformed-input/security variant needs an independently visible result and triage entry.
- [x] Centralize the byte-identical unsigned JWT encoder; review HTTP response/config/user fixtures and retain runner-local implementations where semantics or usage are not shared.
- [x] Audit and remove unused test helpers, dead fixtures and redundant setup.
- [x] Audit mutable state and per-case reset paths in all seven runners; document why permuting isolated runner processes is not an in-process order test.

**O4 — CI efficiency and observability**
- [ ] Measure baseline and optimized wall-clock duration on the same PHP matrix.
- [x] Avoid running the same lint/test command twice within a job.
- [x] Preserve independent runner execution so one red runner does not hide later results.
- [x] Preserve isolated coverage snapshots and fail the job if coverage collection itself is broken.
- [x] Publish per-runner counts, lint status and coverage summary in the Actions job summary.

**O5 — Coverage and completion review**
- [x] Reconcile source-file inventory against files loaded by tests; list unobserved files explicitly (13/13 observed; none unobserved).
- [x] Add branch coverage; Xdebug branch-edge and path data are available and validated on PHP 7.4, 8.2 and 8.4.
- [x] Re-run the complete matrix and compare test inventory, failures and coverage with baseline; duration comparison remains tracked in O4.
- [x] Review final diff: tests/config/docs only; no `src/`, no default-branch changes, no PR/merge.

### Acceptance criteria

- All baseline cases remain represented, with any intentional consolidation traceable to equivalent setup/action/assertions.
- No security assertion is weakened or removed to improve CI status.
- Each runner reports deterministic individual outcomes and a summary; failures remain non-zero exit status.
- All seven runners execute on PHP 7.4, 8.2 and 8.4 even when one fails.
- Lint and coverage tooling failures remain distinguishable from expected regression failures.
- Final branch diff contains only test infrastructure, tests, CI and documentation.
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
- [x] Inventory runner isolation, duplicated strict-equality assertions, custom exception assertions and per-runner fixture resets; shared assertion extraction remains a separate change.
- [x] Standardize output and exit behavior without adding a test-framework dependency.
- [x] Add PHP syntax/lint checks for all test files and run them before the test suite.
- [x] Verify root-directory and Composer invocation through the Actions matrix.

Exit: isolated, deterministic tests and one reliable suite command.

## Phase 2 — Authentication and authorization security (critical)

- [x] Cover provider null, token loss, profile failure and repeated check caching.
- [ ] Cover explicit re-authentication after a changed profile and token.
- [x] Add isolated checks for absent and malformed role claims, alongside guest/empty/mixed resource and realm role cases.
- [x] Add regression cases for scalar resource/realm containers and non-string role entries.
- [x] Verify malformed nested role shapes, mixed numeric/string role arrays and empty resource names; the mixed-array regression exposes the same PHP role-comparison coercion defect.
- [ ] Verify Authenticated event user and guard name with default and non-default guards using Laravel AuthManager.
- [ ] Verify and fix model/provider/Guard identifier consistency (static audit found `KeycloakUser` returns an uninitialized email property).
- [x] Cover incomplete Keycloak user profiles and verify that the configured user provider passes all profile fields unchanged to its model, including a leading namespace separator in the configured class name; the identifier defect remains a strict failing regression expectation.
- [x] Add an expected-failure regression for an ID token whose `nbf` is in the future; the current validator ignores this claim.
- [x] Add expected-failure parser regressions for scalar JSON payloads and compact tokens with extra segments.
- [x] Add expected-failure Guard regressions proving that unsigned and forged RS256-shaped access-token role claims cannot grant authorization.
- [x] Add expected-failure ID-token regressions for missing/future/non-numeric/string `iat`, string `exp`, future/non-numeric `nbf`, missing/empty/non-string `sub`, missing expected issuer/audience, unverified signatures, `alg: none`, forged RS256-shaped signatures, object-shaped `aud`, non-string audience-array entries, and empty `azp`.
- [x] Establish the documented signing-key contract from config/README: static Keycloak Realm public key via `KEYCLOAK_REALM_PUBLIC_KEY`, specifically RS256. The production code does not read it or verify signatures.
- [ ] Verify the accepted encoding for `KEYCLOAK_REALM_PUBLIC_KEY`. README says it is a string copied from the Realm Settings RS256 Public Key field; Keycloak 23.0.7's legacy adapter guide gives a base64-looking example without PEM markers but describes that separate adapter option as PEM; this ambiguity does not settle this package's contract. Only then add signed-fixture tests for matching key, wrong key, forged signature and disallowed algorithm.
- [ ] Keep JWKS discovery, `kid` selection and key rotation as optional future scope unless the package explicitly adopts a JWKS contract.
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

- [x] Cover absolute, relative, scheme-less, host-only URLs, explicit ports, query merging (including embedded equals signs), and login/register/logout URL construction.
- [x] Cover state/session creation, validation, mismatch, missing state and removal cases.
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

The current inventory contains **214 defined cases** across seven runners: token/model/provider 59, service 16, HTTP/OIDC 76, callback 12, Guard 32, middleware 7 and service-provider 12. This is a source-level count, not a passing-test count.

Latest completed matrix: [48002650481](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47996915412), test commit `7011e3879d22295173cc0e2fe7671c8037fa23ff`. PHP 7.4, 8.2 and 8.4 completed lint and all seven runners with **134 passed / 80 failed** across 214 cases. Runner totals (passed/failed): token/model/provider 38/21, Service 15/1, HTTP/OIDC 36/40, Callback 6/6, Guard 20/12, Middleware 7/0 and Provider 12/0. New regressions confirm that empty `refresh_token` and array-valued `scope` are accepted and UserInfo is still requested; both fail on all three PHP versions. Earlier array-valued refresh_token/token_type and five OIDC Core §12.2 refresh ID Token continuity regressions also remain failing. Explicit scope replacement passes. Contract expectations are grounded in OAuth 2.0 §§5.1, 6 and 7.1 and OpenID Connect Core §12.2. Line coverage remains 100% on all runtimes: PHP 7.4 386/386, PHP 8.2 394/394, PHP 8.4 394/394. The Laravel 12 integration job completed with 15 tests / 63 assertions: 6 passed, 9 failed. No production files were changed; CI remains red because strict expectations expose existing defects.
## Coverage completion roadmap — current workstream

The test-only branch has reached 100% executable-line coverage. Completion now means closing every feasible source-level conditional outcome and documenting runtime-specific Xdebug paths that are not distinct business scenarios. Production source, master and PR/merge scope remain prohibited.

### C0 — Measurement baseline <complete>

- [x] Observe all 13 production PHP files.
- [x] Correct the executable-line denominator: exclude Xdebug -1 (non-executable) and -2 (dead code).
- [x] Reach 100% measured executable-line coverage on PHP 7.4, 8.2 and 8.4.
- [x] Exercise all five KeycloakUser methods excluded by @codeCoverageIgnore through named tests without changing the production annotations.

### C1 — Source-level branch inventory <complete; maintain as tests evolve>

- [x] Inventory conditional/loop families in all 13 source files.
- [x] Map each meaningful input/condition outcome to named regression scenarios in tests/BRANCH-MATRIX.md.
- [x] Cover URL construction variants, route enable/disable combinations, refresh response status, token validation shapes, user-profile iteration and middleware role outcomes.
- [x] Reconcile the branch matrix after each coverage-focused test batch; continue maintaining it as tests evolve.

### C2 — Residual Xdebug edge classification <complete>

- [x] Add source-line-aware edge output and distinguish raw Xdebug edges from the multi-exit heuristic.
- [x] Document the remaining 8 multi-exit edges on PHP 7.4/8.2 and 16 on PHP 8.4 in tests/COVERAGE-REACHABILITY.md.
- [x] Inspect residual edge opcode metadata and classify exception-to-exit edges, loop transitions, straight-line opcode artifacts and PHP-runtime-specific graph differences; see tests/COVERAGE-REACHABILITY.md.
- [x] Add tests for previously unrepresented feasible outcomes: disabled Discovery cache, successful HTTP 204 refresh-token invalidation, and refresh-token invalidation without a configured client secret; all pass on PHP 7.4, 8.2 and 8.4.

### C3 — Feasible path expansion <complete>

- [x] Enumerate finite input combinations for KeycloakService Discovery, token exchange, refresh, invalidation and UserInfo flows in tests/PATH-MATRIX.md.
- [x] Enumerate Guard authentication/role state transitions and callback state/code/error transitions in tests/PATH-MATRIX.md.
- [x] Add separately named cases for repeated Guard authentication with changed credentials when UserProvider cannot resolve the new subject; confirms the prior local user is cleared but `validate()` incorrectly returns true, and that the null-provider path emits an `Authenticated` event with a null user. Keep both strict regressions; production changes remain out of scope.
- [x] Keep impossible, mutually exclusive and combinatorially unbounded Xdebug paths documented rather than manufacturing cases solely to raise a percentage.

### C4 — Repeatable matrix validation

- [x] Run all seven runners and lint on PHP 7.4, 8.2 and 8.4 after each logical test batch.
- [x] Confirm every new test is executed on all three runtimes; document strict expected failures separately from harness/runtime failures.
- [x] Track line, raw branch-edge, multi-exit and path metrics independently; compare within each PHP runtime.
- [ ] Add repeatable timing samples separately; hosted-runner single samples are not a performance result.

### C5 — Completion gate

- [x] 100% measured executable-line coverage on all three PHP runtimes.
- [x] 100% of feasible source-level conditional outcomes have named test evidence; residual Xdebug-only edges are classified and justified.
- [x] All finite feasible path combinations identified by C3 have explicit test evidence; residual Xdebug paths are documented with reachability rationale.
- [x] Final diff review confirms tests/config/docs only, no src changes, no master changes, no PR and no merge.

Current checkpoint: 218 cases, 135 passed / 83 strict regression failures on PHP 7.4, 8.2 and 8.4; 100% executable-line coverage. CI [48212039513](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48212039513) verifies the de-duplicated suite and the missing-client-secret invalidation branch on all three runtimes. Xdebug metrics are unchanged: PHP 7.4 236/305 edges, 174/182 multi-exit edges and 168/431 paths; PHP 8.2 identical; PHP 8.4 252/337 edges, 182/198 multi-exit edges and 168/531 paths.

### Contract compatibility follow-up

- [x] Compare Guard, Authenticatable and UserProvider contract method sets in Laravel 5.8, 7, 8, 9, 10 and 11 source.
- [x] Confirm `hasUser()` was added to Guard after Laravel 8 and is implemented by the package.
- [x] Confirm Laravel 11 additions `getAuthPasswordName()` and `rehashPasswordIfRequired()` are declared by the package.
- [x] Compare the package's Guzzle call surface against Guzzle 6.5.8 and Guzzle 7.x source.
- [ ] Add Laravel 11 integration checks for fluent `Guard::setUser()`, password-name and provider rehash call paths; package methods currently return nothing / throw.
- [ ] Run optional integration tests against real Guzzle 6 and 7 clients rather than the current interface-free fake.
- [ ] Revisit the verified support matrix after Composer resolution and real-runtime tests.


### O2 execution note — shared strict assertions

- Added `tests/TestAssertions.php` with a PHP 7.4-compatible strict identity assertion.
- Seven runners retain their local assertion function names and call the shared implementation; this avoids broad call-site churn and preserves runner-specific exception/forbidden assertions.
- Added the shared helper to Composer lint. Runner processes remain separate because their framework doubles define overlapping global classes.
- Verification on PHP 7.4, 8.2 and 8.4: lint exit 0; all seven runner summaries unchanged at 95 passed / 61 failed across 156 cases. Coverage remained 88.78% (348/392) on PHP 7.4 and 88.25% (353/400) on PHP 8.2/8.4. The matrix remains red only because strict regression expectations still expose existing production defects.
- Runner lifecycle audit: all seven runner exit codes were checked from CI logs on PHP 7.4/8.2/8.4. The four runners containing failures returned 1; the three clean runners returned 0. `tests/run.php` restores temporary error handlers in `finally`; service/HTTP/callback/Guard/middleware runners reset mutable state before each case; provider tests reset through `providerFixture()` (the final exception-only case does not use mutable fixture state). All 156 case names and their order match the pre-refactor baseline exactly, runner by runner.
- [x] O2: standardize PASS/FAIL output, exception reporting and runner summaries; audit all seven runners' per-case resets and process boundaries. No concrete in-process order-dependent leak was found; do not rewrite immediate-execution runners solely to shuffle callbacks.


### O2 execution note — runner lifecycle and scenario parity

- Compared the seven runner files at baseline `db973ee` and post-refactor `44bded6` using their registered test names, in order: exact match in every file (48 + 9 + 43 + 12 + 27 + 6 + 11 = 156 cases; no additions, removals or reorderings).
- Audited per-case resets: service and HTTP reset session/cache; callback resets facade/auth fakes and event state; Guard resets token/profile/auth/config/event state; middleware resets auth state; provider fixture resets provider/router/config state. Main runner's temporary error handlers are restored in `finally` blocks.
- Verified actual `RUNNER_EXIT` values in CI run [47964983856](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47964983856) on PHP 7.4, 8.2 and 8.4: run.php/http/callback/guard return 1 for failing assertions; service/middleware/provider return 0. Lint and coverage-report exit 0 on all three versions.
- This confirms failure propagation and the existing isolation/reset design. It does not yet prove alternate-order independence; that remains an explicit O2 item.


### O3 execution note — shared unsigned JWT fixture encoder

- Extracted the byte-identical base64url/compact-token construction duplicated by `tests/run.php::jwt()` and `tests/http-run.php::httpJwt()` into `tests/TestFixtures.php`.
- The wrappers and their distinct final-segment markers are preserved, so existing fixture strings and test intent remain unchanged. The shared method is deliberately named `unsignedJwt`; its documentation states that the final segment is only a marker, not a cryptographic signature. Real signature-verification positives must use separately signed fixtures.
- Added the fixture helper to Composer lint. No test cases or production files changed.


O3 fixture refactor verification — CI run [47966362179](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47966362179), commit `5e4112e934ed0799905c8ac8e9b730f45f13918a`: PHP 7.4/8.2/8.4 lint exit 0; all seven runner counts unchanged (95 passed / 61 failed total); coverage unchanged at 88.78% (PHP 7.4) and 88.25% (PHP 8.2/8.4). The shared unsigned-token encoder preserved all test outcomes. CI remains red due to the pre-existing strict regression expectations.


### O3 execution note — HTTP/config/user fixture review

- Reviewed the HTTP response doubles, configuration stubs and user/provider fixture construction across all seven runners.
- The HTTP body/response classes are only used by `http-run.php`; there is no cross-runner response helper to extract.
- The service configuration stub exposes fixed package defaults, while the provider runner's config fake is mutable and supports package-provider registration/config-merge scenarios. Their contracts differ, so combining them would obscure or change test behavior.
- User/provider fixtures are scenario-specific anonymous implementations with intentionally different capabilities (credential lookup, counters, null resolution, and event identity). No common factory can replace them without adding indirection or hiding scenario setup.
- No code changes were made for these candidates. This is a deliberate no-op based on usage/semantic review, not an unfinished extraction. The shared JWT encoder remains the only confirmed safe fixture consolidation in this pass.


### O3 execution note — behavioral scenario audit

- Compared the action and asserted outcome, not just test names, across all seven runners (156 cases).
- No exact duplicate scenario was found. Similar-looking groups cover different contracts or layers: service state helpers versus callback-controller state lifecycle; Guard role authorization versus middleware delegation; direct user-provider behavior versus service-provider factory registration; and distinct malformed JWT/Discovery/UserInfo variants.
- Kept the malformed-input variants as separately named cases. Their individual failure identity is useful for security triage, and folding them into opaque loops would reduce diagnostic clarity without removing meaningful duplication.
- No test cases, runner code, fixtures, or production files were changed in this audit. Case inventory remains 156; baseline outcomes are unchanged.


### O2 execution note — standardized runner reporting

- Added `tests/TestReporter.php` and routed all seven runners through the shared PASS/FAIL/summary formatter. Failure lines now include the exception class and message.
- Kept runner-local test wrappers, fixture resets, exception assertions, and process boundaries unchanged.
- Updated Composer lint and the Actions summary parser for the common runner labels; the parser now handles binary-safe log input.
- CI verification: [47967449811](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47967449811), commit `214f7052bdf2be8ce760ffa20b055ab64758cc93`. PHP 7.4/8.2/8.4 lint exit 0; each runner emitted the standardized summary and correct exit status. Counts stayed at 95 passed / 61 failed across 156 cases. Coverage: PHP 7.4 88.78% (348/392); PHP 8.2/8.4 88.25% (353/400). The workflow remains red only because the unchanged strict regression expectations expose existing production defects.
- O2 final audit supersedes earlier alternate-order checklist notes: runners execute cases immediately, not registered callbacks; process permutation would not test shared state. Keep the lightweight reset audit and reopen only if a future case introduces mutable shared state without a matching reset or demonstrates an order-sensitive failure.


### O2/O4 follow-up verification

- Case inventory/outcome parity: the 156 named cases remain present in the same seven runners. After the reporting-only refactor, the matrix still reports the same 95 passed / 61 failed totals and per-runner counts; no case was removed or reordered.
- O4 runner independence: the workflow uses non-fail-fast shell handling around each runner, records each exit code, and continues through all seven runners even after failures. CI logs confirm all seven were executed on PHP 7.4/8.2/8.4.
- Coverage isolation: each runner writes a distinct serialized snapshot; the combined report runs after all runners, and a non-zero coverage-report status marks the job failed. The reporting verification matrix confirmed coverage collection succeeded on all three PHP versions.
- The duplicate Phase 1 output/exit checklist is now marked complete. Remaining harness work includes dead-helper inventory and a meaningful in-process order-dependence strategy; simply permuting separate PHP processes would not test shared state.


### O3 execution note — dead helper/fixture audit

- Scanned function declarations and fixture classes across all seven runners and shared test support files, then checked candidate references across the complete test harness.
- Found one unreferenced helper: `assertTrueValue()` in `tests/run.php`. Removed it; all active assertions already use `assertSameValue()` / `TestAssertions::same()`.
- No dead fixture class or removable stub method was confirmed. Methods such as session `save()` and HTTP body accessors are called indirectly by production code under test, so they were retained despite having no direct test-file call site.
- CI [47967775247](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47967775247) verified the removal on PHP 7.4/8.2/8.4: lint exit 0; all seven runner summaries unchanged at 95 passed / 61 failed; coverage unchanged (88.78% PHP 7.4, 88.25% PHP 8.2/8.4). No production source changed.


### O4/O5 execution note — CI cost and source inventory

- The workflow runs `composer lint` once per PHP job, then invokes each of the seven runners once as a separate PHP process. It does not invoke `composer test` in addition, so there is no duplicate lint/test pass within a job.
- Single-sample wall-clock comparison from GitHub job metadata: baseline run [47963575973](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47963575973) (commit `86d22ad`) completed PHP jobs in 9–10 s; reporting/fixture-refactor run [47967775247](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47967775247) (commit `a9453df`) completed them in 10–12 s. This does not demonstrate a speedup; hosted-runner setup/scheduling noise is larger than the measured difference. The duration task remains open pending repeated, instrumented measurements.
- Source inventory reconciliation: the recursive `src/` tree contains 13 PHP files, and the coverage report observes all 13/13. No source file is currently unobserved; branch coverage remains unmeasured.


### O5 execution note — branch/path coverage

- Enabled `XDEBUG_CC_BRANCH_CHECK` alongside the existing unused/dead-code flags and extended the snapshot merger to combine line, branch-edge and path data across isolated runner processes.
- The report accepts both Xdebug's branch-aware `lines/functions` shape and the line-only shape, unions hits across snapshots, and fails coverage collection if no branch/path data is present.
- Verified in [CI run 47968273720](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47968273720): lint exit 0 and coverage-report exit 0 on all three PHP versions. PHP 7.4: 202/337 branch edges (59.94%), 134/531 paths (25.24%). PHP 8.2 and 8.4: 192/305 edges (62.95%), 134/431 paths (31.09%). Line coverage remains 88.78% on PHP 7.4 and 88.25% on PHP 8.2/8.4.
- Branch/path denominators differ by PHP runtime because they reflect runtime-specific opcode/control-flow graphs; report them per PHP version and do not compare raw denominators across versions. No coverage threshold was introduced.


### Final scope check (current branch state)

- Compared `master...test/unit-baseline`: 324 commits ahead, 0 behind.
- Changed paths are limited to `tests/**`, `composer.json`, `ROADMAP.md`, `TESTING.md`, `AUDIT.md`, and `.github/workflows/php-tests.yml`. No `src/` or other production files appear in the comparison.
- No pull request exists for this branch. No merge was performed. The default branch was not changed.
- This scope check does not close the remaining timing/order-dependence items or replace the final repeatable performance comparison.
### O2 execution note — in-process order/state audit

- Audited all seven runner wrappers and mutable fixture declarations. No runner permutation was claimed as an in-process test: the seven runners are intentionally separate PHP processes because they define overlapping global classes and functions.
- tests/run.php: per-case objects are constructed locally; the two temporary error handlers are restored in finally; the shared Auth::$roleCalls observation is explicitly reset before its assertion. No cross-case mutable fixture leak was found.
- tests/guard-run.php: guardTest() resets Keycloak token/profile/saved-token state, default Auth driver/user, debug config and dispatched events before every case.
- tests/callback-run.php: callbackTest() calls resetCallbackFakes() before every case, including callback state, token, Auth result and event history.
- tests/http-run.php and tests/service-run.php: cache and session fakes are reset before each case; HTTP clients/responses are created by case-local fixtures.
- tests/middleware-run.php: authentication state, allowed roles and recorded calls are reset before each case.
- tests/provider-run.php: each stateful case calls providerFixture(), which resets Auth provider/guard registries, config, Gate abilities and provider publication/merge observations before constructing a fresh container/provider. The facade-accessor reflection and exception-type cases do not mutate that fixture.
- No confirmed in-process order leak was found in the current 156-case harness. This is a source-level reset audit, not a randomized execution proof. The runners execute cases immediately rather than registering callbacks, and permuting runner processes cannot reveal shared PHP state; a full registration/reordering rewrite is not justified solely to simulate that.
- Outcome: order/state audit complete; retain process isolation and per-case reset checks. Reopen only if a future test adds mutable shared state without a matching reset or demonstrates an order-sensitive failure.

### Current coverage execution — 2026-12-08

- Corrected the line denominator: Xdebug status `-1` (non-executable) and `-2` (dead code) are excluded. The earlier 88.78% / 88.25% figures counted non-executable lines; the corrected report is 100% of measured executable lines across all 13 source files.
- Added exact uncovered-line, raw branch-edge, multi-exit branch-edge and path diagnostics. The multi-exit metric is a derived heuristic (branches with at least two outgoing edges), not a replacement for raw Xdebug edge totals or a claim that every edge is a source-level boolean decision.
- Manually exercised all five methods in KeycloakUser marked `@codeCoverageIgnore`; those methods remain excluded from Xdebug line percentages by their source annotations.
- New tests now cover preconfigured service constructor properties, relative/scheme-less/host-only URL handling, query fragments, login/register/logout URL construction, client-secret branches, Guzzle exception logging with/without request accessors, provider route enable/disable combinations, authenticated empty-role middleware behavior, empty user profiles, missing issuer/audience expectations, refresh token states and unsupported KeycloakUser methods.
- The default dependency-free matrix currently has 129 passed / 62 strict regression failures (191 total), verified on PHP 7.4, 8.2 and 8.4 in CI run [47979653673](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47979653673). No production defect was fixed or masked; the optional Laravel integration suite is reported separately.
- Remaining coverage work is concentrated in KeycloakService control-flow combinations, the remaining Xdebug multi-exit edges, and feasible path combinations. Exception-to-exit edges and loop exit paths must be assessed for actual reachability before adding tests solely to chase a percentage.
- The latest raw Xdebug report still has 8 multi-exit edges not hit on PHP 7.4/8.2 and 16 on PHP 8.4. Several are exception-to-exit or loop-exit edges even though corresponding exception/no-match/empty-and-multi-item tests execute; see tests/COVERAGE-REACHABILITY.md before adding more tests solely to chase these counters.
- Full line coverage is now achieved. The remaining coverage phase targets every feasible source-level conditional edge and the explicitly enumerated feasible path combinations. Xdebug path percentages remain diagnostic until runtime-specific opcode paths have been classified; do not treat every Xdebug path as a distinct business scenario.
- Source-level branch outcomes are tracked separately from Xdebug opcode edges in tests/BRANCH-MATRIX.md; new tests must close a real input/condition gap, not just target an unclassified Xdebug edge.


## Integration work continuation — Laravel 12

- [x] Add an optional integration job isolated from the dependency-free PHP 7.4/8.2/8.4 regression matrix.
- [x] Install Laravel 12 through Orchestra Testbench 10 and PHPUnit 11 only in the CI job; do not add Laravel as a production dependency.
- [x] Add a real AuthManager guard-resolution test.
- [x] Add a strict named-guard Authenticated-event regression using Laravel's real event dispatcher. The assertion is expected to fail against the current event payload implementation; do not alter production source on this branch.
- [x] Execute the optional job; Testbench 10 / Laravel 12 resolves and boots successfully on PHP 8.2. The real AuthManager resolution, default-guard event control, and HTTP/session route-pipeline tests pass (3/5). Both strict named-guard event assertions fail as expected: event guard is `web` and event user is `null`. The Laravel 11 / Testbench 9 attempt is separately documented as blocked by Packagist advisories.
- [x] Add and validate a real HTTP-kernel/session route test for the package middleware group (Laravel 12 / Testbench 10).
- [x] Add callback state lifecycle expectations through the real session and route pipeline for success/replay, provider error, token-exchange exception, failed authentication, missing code and invalid state. CI run [47980353849](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47980353849) executed 12 integration tests / 43 assertions: 4 passed, 8 failed. Five terminal paths (success, provider error, token-exchange exception, failed authentication and missing code) leave _keycloak_state in session; invalid state correctly clears it. A provider error is also processed before state validation (the callback returns the provider's Cancelled error instead of Invalid state when no state exists). The two named-guard event payload assertions also fail. The dependency-free callback runner independently retains its strict replay regression.
- [ ] Expand the integration matrix to Laravel 5.8 and 7–10 only after each Testbench/PHP combination resolves and runs successfully.

Laravel 11 / Testbench 9 dependency resolution was blocked by Packagist security advisories. The only real-framework integration runtime currently verified is Laravel 12 / Testbench 10 / PHP 8.2.

The optional integration layer is deliberately separate: the default suite remains
dependency-free and retains its PHP 7.4 syntax/runtime coverage. Installing
Testbench in CI is a test-only operation; it does not change package runtime
requirements or production source.


### Callback integration follow-up

- [x] Verify OAuth session isolation in separate PHP processes. Two
      independent PHPUnit workers share only the file-session directory: the
      login worker creates state, and the callback worker cannot see it.
      Process IDs and session IDs differ; the second callback is rejected.
      Verified in Laravel 12 integration run
      [47983977815](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47983977815).
- [x] Add a separate repeated-callback test that is not blocked by the
      state-consumption assertion; it passes in Laravel 12 integration CI.
- [x] Record exact Laravel integration results: 14 tests / 60 assertions,
      6 passed / 8 failed in run
      [47983977815](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47983977815).


### Refresh/session test maintenance — 2026-12-08

- [x] Add separate regressions for a replacement ID Token rejected after refresh and a UserInfo HTTP 503 after refresh; both assert that the session does not retain partially accepted replacement credentials.
- [x] Deduplicate the shared expired-session and replacement-token fixtures without hiding scenario-specific behavior.
- [x] Strengthen the UserInfo failure test to assert the third HTTP request uses the rotated access token, proving refresh succeeded and the failure occurred after the session update.
- [x] Re-run all seven runners on PHP 7.4, 8.2 and 8.4. CI [48002650481](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48002650481): 214 cases, 134 passed / 80 strict failures on each runtime; lint passes and executable-line coverage remains 100%.
- [ ] Production session commit/rollback behavior remains unmodified and requires separate authorization before any fix.

## Standards-based security test roadmap

Detailed recommendation matrix: [tests/RECOMMENDED-TESTS.md](tests/RECOMMENDED-TESTS.md).

- [x] Audit the HTTP runner for repeated expired-token setup; extract one PHP 7.4-compatible fixture helper.
- [x] Compare HTTP test names and order before/after: 76/76 identical; no scenario removed or renamed.
- [x] Re-run PHP 7.4/8.2/8.4 CI; HTTP result remained 36 passed / 40 failed, with no change in expected regression outcomes.
- [x] Compare the test plan with PHPUnit, Orchestra Testbench, OpenID Connect Core, RFC 9700, OWASP WSTG and OpenID Foundation RP conformance guidance.
- [x] Add expected-failure regressions for unsecured `alg: none` and forged RS256-shaped ID Token signatures, plus a forged RS256-shaped access-token role claim; all fail closed only after a cryptographic verifier is implemented.
- [x] Add an explicit missing-`sub` ID Token regression; it fails because the current validator does not require the OIDC subject claim.
- [ ] Add valid signed ID Token fixtures and cryptographic/JWKS verification tests only with a separately authorized production implementation.
- [ ] Add PKCE S256 flow tests only with a separately authorized PKCE implementation; the current authorization URL does not send a code challenge.
- [ ] Expand real Laravel/Testbench and real Guzzle contract coverage after confirming the package's supported version matrix.
- [ ] Run OpenID Foundation RP conformance tests against a disposable Keycloak realm/test client.

Do not turn unsupported features into passing tests by relaxing assertions. Keep protocol requirements, package security policy and future feature proposals separately labeled.

## Dependency compatibility follow-up

- [x] Add real Guzzle 7 request/response contract tests, independently of the dependency-free fake-client runner.
- [x] Verify Composer security policy for the declared Guzzle 6.5 range.
- [ ] Resolve the declared Guzzle 6.5 support policy with explicit approval: either remove that production compatibility claim or identify a safe maintained alternative. Do not bypass Composer security advisories to keep the old range installable.
- [ ] Extend the real-client contract suite to any future supported Guzzle major/minor range after dependency review.

## Latest verification — 2026-12-09

- [x] Re-run the complete regression workflow after the audit update: [48212039513](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48212039513). All seven runners and lint execute on PHP 7.4, 8.2 and 8.4; 218 cases report 135 passed / 83 strict failures per runtime. All three real Guzzle 7 contract jobs pass. Laravel 12 / Testbench 10 integration remains 15 tests / 63 assertions, 6 passed / 9 failed. The invalidation-without-client-secret branch test passes on all three runtimes; one duplicate missing-subject test was removed without reducing source-level coverage.
- [x] Confirm the 84 failures remain test findings, not test-runner crashes: the coverage report exits successfully and the runner process exits non-zero because strict regression assertions fail.
- [x] Reconfirm O2's final status: mutable fixture resets and process boundaries are audited in all seven runners; no concrete order-dependent leak was found. Keep the lightweight reset audit; do not rewrite immediate-execution runners solely to shuffle callbacks.
- [x] C3/C5 closed after source-level audit: all 13 source files' feasible conditional outcomes and finite path combinations map to named tests; remaining Xdebug-only edges are explained in tests/COVERAGE-REACHABILITY.md. Strict regressions remain intentionally red and were not weakened.
- [ ] OpenID Foundation RP conformance suite remains unrun; requires a disposable Keycloak realm/client and a separately provisioned test environment.
- [ ] Signed JWT/JWKS and PKCE tests remain gated on separately authorized production implementations. No production source is in scope for this branch.

This update is test/documentation status only. Production source, default branch, pull requests and merge state are unchanged.
