# Residual Xdebug branch/path reachability audit

Latest metric confirmation: [48212039513](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48212039513), commit `366f4e97b1495ef8e7972ff043ad2584e7d3b848`. The new client-secret-absent invalidation test adds source-level branch evidence without changing the Xdebug graph denominators; source-level outcomes are tracked in tests/BRANCH-MATRIX.md.

## Current measured coverage

| PHP | Executable lines | Raw Xdebug edges | Multi-exit edges | Paths |
|---|---:|---:|---:|---:|
| 7.4 | 386/386 (100%) | 236/305 (77.38%) | 174/182 (95.60%) | 168/431 (38.98%) |
| 8.2 | 394/394 (100%) | 236/305 (77.38%) | 174/182 (95.60%) | 166/431 (38.52%) |
| 8.4 | 394/394 (100%) | 252/337 (74.78%) | 182/198 (91.92%) | 168/531 (31.64%) |

The raw edge metric includes all Xdebug edges. The multi-exit metric is a diagnostic heuristic that counts only branch nodes with at least two outgoing edges; it is not guaranteed to equal source-level boolean decision coverage. Opcode graphs and path denominators differ by PHP runtime.

## Residual multi-exit edges on PHP 7.4 and 8.2

Eight edges remain unhit:

| Source location | Current test evidence | Assessment |
|---|---|---|
| KeycloakService.php:538 | Discovery transport exception regression | Catch/throw-to-exit edge; behavior is exercised, Xdebug does not record the exception exit edge |
| KeycloakService.php:273 | Refresh transport exception regression | Catch-to-return edge is exercised; residual is an exception control-flow edge |
| KeycloakService.php:301 | Invalidation transport exception regression | Catch-to-return edge is exercised; residual is an exception control-flow edge |
| KeycloakService.php:354 | UserInfo transport and validation failures | Catch-to-return edges are exercised; residual is exception control flow |
| KeycloakService.php:233 | Authorization token transport exception regression | Catch-to-return edge is exercised; residual is an exception control-flow edge |
| KeycloakService.php:451-453 | Relative, absolute, query-bearing, empty-fragment and embedded-equals URL cases | Remaining opcode edge needs further source-level classification; do not assume a missing business scenario |
| KeycloakCanOne.php:25-26 | Matching, non-matching and empty-role middleware cases | Loop/throw exit is exercised by denial cases; residual edge needs Xdebug control-flow classification |
| KeycloakUser.php:42-44 | Empty, single-field and multi-field profile tests | Loop entry/exit and allowlist behavior are exercised; residual edge needs opcode-level classification |

## Additional PHP 8.4-only graph edges

PHP 8.4 reports eight additional residual edges compared with PHP 7.4/8.2. The latest run's edge locations are classified as follows:

- `KeycloakAccessToken.php:204-206` (`base64UrlDecode`) is a straight-line Base64URL transformation, not a source-level conditional.
- `KeycloakAccessToken.php:132` is the audience missing/mismatch guard; missing, wrong and malformed audience cases are already present.
- `KeycloakService.php:201-202` (`getRegisterUrl`) and `:155-157` (`getLoginUrl`) are straight-line URL delegation/replacement methods; normal URL construction is exercised.
- `KeycloakService.php:113` is the constructor's null/default selection; default and subclass-preconfigured service fixtures exercise both outcomes.
- `KeycloakService.php:437` is the hostless-vs-host URL split; relative and absolute/scheme-less URL cases exercise both.
- `KeycloakService.php:451-453` covers empty/populated query iteration; `:460-461` covers query fragments without `=` and values containing embedded `=`.
- `KeycloakUser.php:44-45` is the fillable-field allowlist; accepted profile fields and extra rejected fields are both exercised.

Together with the eight PHP 7.4/8.2 residual edges already classified below, the remaining Xdebug transitions are exception exits, loop exits or opcode-shape artifacts rather than missing feasible source-level conditions. No production coverage-ignore annotation was changed.

## Path coverage interpretation

Path coverage is 38.98% on PHP 7.4/8.2 and 31.64% on PHP 8.4. Xdebug path counts enumerate runtime-specific opcode paths, including combinations across multiple conditions and exception/loop transitions. A path percentage alone does not distinguish feasible user-visible scenarios from mutually exclusive or exception-only paths.

The source-level path audit is complete: finite feasible combinations are enumerated in `tests/PATH-MATRIX.md`, and every identified source-level condition has named test evidence. Do not invent test cases solely to make the Xdebug denominator reach 100%, and do not alter production source or coverage-ignore annotations on this branch.

## Coverage-ignore handling

All five KeycloakUser methods marked @codeCoverageIgnore are explicitly invoked by named tests and verified to throw BadMethodCallException. They remain excluded from Xdebug executable-line percentages because the annotations are in production source, which this test-only branch must not modify.


## Opcode-level classification notes

The report now prints source line ranges, opcode ranges and outgoing target indexes for every residual multi-exit edge.

- The five KeycloakService edges targeting 2147483645 are exception-to-function-exit transitions. The corresponding Discovery, authorization-token, refresh-token, invalidation and UserInfo exception scenarios are already tested; they are not missing exception test cases.
- KeycloakService getLoginUrl() and getRegisterUrl() are straight-line URL delegation/replacement methods. Their reported multi-exit edges do not correspond to source-level if/else conditions.
- KeycloakAccessToken base64UrlDecode() is a straight-line transformation and contains no source-level branch. The PHP 8.4 edge at its body is not a reason to add an artificial test or modify the production helper.
- KeycloakService buildUrl() has explicit tests for relative URLs, scheme-less authority URLs, missing paths, ports, empty and populated query strings, query fragments without equals signs, embedded equals signs and parameter overrides. Residual loop/edge targets require opcode-level review rather than assuming an untested URL case.
- KeycloakCanOne::handle() has matching-role, no-match, empty-role guest and empty-role authenticated tests. KeycloakUser::__construct() has empty, single-field, multi-field and extra-field profiles. Residual foreach edges remain despite exercising zero, one and multiple iterations.
- KeycloakService::__construct() has default-null and subclass-preconfigured property tests. The remaining PHP 8.4 edge at line 113 needs Xdebug opcode interpretation; do not add redundant constructor tests unless a concrete missing input is identified.

No production code, annotations or coverage-ignore markers were changed.

## Latest run verification — 2026-12-09

The latest completed matrix is [48209731818](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48209731818), commit `5ea7e56`. It reports:

| PHP | Executable lines | Raw Xdebug edges | Multi-exit edges | Paths |
|---|---:|---:|---:|---:|
| 7.4 | 386/386 (100%) | 236/305 (77.38%) | 174/182 (95.60%) | 168/431 (38.98%) |
| 8.2 | 394/394 (100%) | 236/305 (77.38%) | 174/182 (95.60%) | 168/431 (38.98%) |
| 8.4 | 394/394 (100%) | 252/337 (74.78%) | 182/198 (91.92%) | 168/531 (31.64%) |

All seven runners execute and the coverage-report step exits successfully. The overall job is red because strict regression assertions fail, not because coverage collection or the runner harness aborts. PHP 8.4 exposes a different opcode graph and denominator; do not compare its raw path percentage directly with PHP 7.4/8.2 as if it represented fewer tested business scenarios.

No new source-level scenario was identified merely from the changed path counts. Preserve the existing rule: add tests for feasible untested source behavior, not to inflate opcode/path percentages.
