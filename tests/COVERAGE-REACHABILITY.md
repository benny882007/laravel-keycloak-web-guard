# Residual Xdebug branch/path reachability audit

Audit run: [47971868591](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/47971868591), commit 2c36e115867ecbee69acb697affb08ad4882eee5.

## Current measured coverage

| PHP | Executable lines | Raw Xdebug edges | Multi-exit edges | Paths |
|---|---:|---:|---:|---:|
| 7.4 | 386/386 (100%) | 236/305 (77.38%) | 174/182 (95.60%) | 166/431 (38.52%) |
| 8.2 | 394/394 (100%) | 236/305 (77.38%) | 174/182 (95.60%) | 166/431 (38.52%) |
| 8.4 | 394/394 (100%) | 252/337 (74.78%) | 182/198 (91.92%) | 166/531 (31.26%) |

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

PHP 8.4 reports eight additional residual edges compared with PHP 7.4/8.2. They occur in:

- KeycloakAccessToken.php:204-206 (base64UrlDecode)
- KeycloakAccessToken.php:132 (validateIdToken)
- KeycloakService.php:201-202 (getRegisterUrl)
- KeycloakService.php:113 (__construct)
- KeycloakService.php:155-157 (getLoginUrl)
- KeycloakService.php:437 and 460-461 (buildUrl)

The corresponding methods and normal/negative cases are already executed. These extra edges may reflect PHP 8.4 opcode graph differences; inspect the exact Xdebug branch metadata before writing more tests or excluding anything.

## Path coverage interpretation

Path coverage is 38.52% on PHP 7.4/8.2 and 31.26% on PHP 8.4. Xdebug path counts enumerate runtime-specific opcode paths, including combinations across multiple conditions and exception/loop transitions. A path percentage alone does not distinguish feasible user-visible scenarios from mutually exclusive or exception-only paths.

Continue to add tests for a source-level path when its input/condition combination is feasible and currently untested. Do not invent test cases solely to make the denominator reach 100%, and do not alter production source or coverage-ignore annotations on this branch.

## Coverage-ignore handling

All five KeycloakUser methods marked @codeCoverageIgnore are explicitly invoked by named tests and verified to throw BadMethodCallException. They remain excluded from Xdebug executable-line percentages because the annotations are in production source, which this test-only branch must not modify.
