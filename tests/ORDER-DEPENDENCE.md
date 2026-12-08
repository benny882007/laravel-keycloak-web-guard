# Test order and mutable-state audit

Audit target: test/unit-baseline, 156 named cases across seven isolated PHP runners.

## Scope and method

The runners execute test callbacks immediately. Several define overlapping global functions/classes, so each runner is intentionally launched as a separate PHP process. Reordering those processes does not test shared in-process state. This audit therefore checks the mutable fixture declarations, each runner's per-case wrapper, and explicit cleanup paths instead of claiming a randomized in-process run.

## Findings

| Runner | Mutable state | Reset / isolation |
|---|---|---|
| tests/run.php | Auth::$roleCalls; temporary PHP error handler | Role-call history is reset before its assertion. Both temporary error handlers are restored in finally. Other cases use local token/model/provider objects. |
| tests/guard-run.php | Keycloak token/profile/saved token; default Auth driver/user; debug config; dispatched events | guardTest() resets all listed values before each case. |
| tests/callback-run.php | Callback state, token, Auth result, request observations and event history | callbackTest() invokes resetCallbackFakes() before every case. |
| tests/http-run.php | Cache and session fakes | httpTest() resets both before every case; clients and response fixtures are case-local. |
| tests/service-run.php | Cache and session fakes | serviceTest() resets both before every case; service/client fixtures are case-local. |
| tests/middleware-run.php | Authentication flag, allowed roles and call history | middlewareTest() resets all three before every case. |
| tests/provider-run.php | Auth provider/guard registries, config, Gate abilities and provider boot observations | Each stateful case calls providerFixture(), which resets all listed values and constructs a fresh container/provider. Reflection/exception-only cases do not mutate that fixture. |

## Result

- No confirmed mutable-state leak or order-dependent defect was found in the current runner source.
- The two temporary error handlers are protected by finally.
- All seven runners remain process-isolated; their output and exit statuses are independently collected.
- This is a source-level reset audit, not a randomized execution proof. The current immediate-execution test style does not support safe callback shuffling without a substantial harness rewrite. Such a rewrite is not warranted without evidence of a real order problem.
- Do not interpret the result as proof that all production behaviors are correct. Existing strict regression failures remain tracked in tests/FAILURE-TRIAGE.md.

## Maintenance rule

Any future mutable static/global fixture must have an explicit per-case reset or be scoped to a fresh object/process. If a new test fails only after another test, preserve the failing order as a regression case before changing the harness.
