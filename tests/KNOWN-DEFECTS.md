# Known regression defects and triage

Русская версия: [KNOWN-DEFECTS-RU.md](KNOWN-DEFECTS-RU.md). Общее руководство по тестированию на русском: [../TESTING-RU.md](../TESTING-RU.md).

This is a test-only triage inventory, not a diagnosis of every production root cause
and not authorization to change production code.

## Scope and evidence

- Branch: `test/unit-baseline`.
- Baseline commit: `2f7ecaa68d978c1709e87f1dac777298fbd47cb7`.
- CI: [run 48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199).
- 83 XFAIL cases from the seven standalone runners plus 9 XFAIL cases from
  Laravel 12/Testbench integration: **92 known failing expectations**.
- The standalone runner entries are matched through
  [ExpectedFailures.json](ExpectedFailures.json). Integration entries are
  guarded by exact PHPUnit assertion-message checks in
  [Integration/KeycloakGuardIntegrationTest.php](Integration/KeycloakGuardIntegrationTest.php).
- Each XFAIL was observed on the current baseline. A green CI means these
  registered defects were reproduced as expected; it does not mean they are fixed.

Priority is a triage order based on potential security/identity impact, not a
claim that every item in a group has the same root cause. Test names are exact
source identifiers. See [TEST-CATALOG.md](TEST-CATALOG.md) for each check's
individual purpose and expected behavior.

## Priority summary

| Priority | Area | XFAIL | Reason |
|---|---|---:|---|
| P0 | Token authenticity | 5 | Forged or unsigned tokens must never establish identity or roles |
| P0 | OAuth callback and state | 13 | State validation, replay protection and session cleanup protect the login transaction |
| P1 | JWT structure and claims | 18 | Strict protocol claim and token-shape validation |
| P1 | Discovery and endpoint trust | 12 | Metadata must be validated before using remote endpoints |
| P1 | Token, refresh and UserInfo | 28 | Token continuity, identity binding and safe session updates |
| P1 | Guard authorization and identity state | 11 | Fail-closed role decisions and stale-user cleanup |
| P1 | Laravel named-guard events | 2 | Correct guard/user identity in framework events |
| P2 | User model identifier mapping | 2 | Laravel user-key/authentication identifier contract |
| P2 | URL query parameter merging | 1 | Correct decoding and merging of query parameters |
| **Total** | | **92** | |

## Triage details

### P0 — Token authenticity — 5

**Риск:** пакет принимает токен без доказанной подлинности или извлекает роли из неподтверждённого access token. Это может привести к подмене пользователя или повышению привилегий. **Что требуется:** определить точный контракт проверки подписи, формат `KEYCLOAK_REALM_PUBLIC_KEY` и допустимый алгоритм; затем добавить положительный signed fixture и негативные проверки подписи. Текущий документированный статический ключ не даёт оснований автоматически предполагать JWKS/kid rotation.

| Runner | Exact test name |
|---|---|
| `run.php` | `rejects ID tokens whose signature has not been verified` |
| `run.php` | `rejects ID tokens declaring the unsecured none algorithm` |
| `run.php` | `rejects ID tokens with a forged signature despite a plausible JOSE header` |
| `guard-run.php` | `does not authorize roles from an unsigned access token` |
| `guard-run.php` | `does not authorize roles from an access token with a forged signature` |

### P0 — OAuth callback and state — 13

**Риск:** нарушение одноразовости или проверки OAuth state, обработка ошибки провайдера до проверки state либо неочищенное состояние сессии после завершения callback. **Что требуется:** проверить привязку state к инициировавшей сессии, проверку до доверия callback-параметрам и удаление state на каждом терминальном пути. Нужны независимые сценарии успеха, provider error, отсутствующего code, token-exchange failure, authentication failure и replay.

| Runner | Exact test name |
|---|---|
| `callback-run.php` | `surfaces Keycloak authorization errors and consumes saved state` |
| `callback-run.php` | `exchanges callback code and redirects after successful authentication` |
| `callback-run.php` | `redirects to login when token validation fails and consumes state` |
| `callback-run.php` | `redirects to login when callback has no authorization code and consumes state` |
| `callback-run.php` | `rejects a provider error callback with invalid state before trusting its error` |
| `callback-run.php` | `rejects replay of a callback state after successful authentication` |
| `Laravel integration` | `test_callback_consumes_state_after_success_and_rejects_replay` |
| `Laravel integration` | `test_callback_consumes_state_when_provider_returns_an_error` |
| `Laravel integration` | `test_callback_replay_after_provider_error_is_rejected_as_invalid_state` |
| `Laravel integration` | `test_callback_consumes_state_when_token_exchange_throws` |
| `Laravel integration` | `test_callback_consumes_state_when_authentication_fails` |
| `Laravel integration` | `test_provider_error_is_not_processed_before_state_validation` |
| `Laravel integration` | `test_callback_consumes_state_when_authorization_code_is_missing` |

### P1 — JWT structure and claims — 18

**Риск:** некорректная структура compact JWT или недопустимые значения `exp`, `iat`, `nbf`, `sub`, `aud` и `azp` могут пройти дальше валидации. **Что требуется:** строгая проверка формы claims и временных границ после криптографической аутентификации токена.

| Runner | Exact test name |
|---|---|
| `run.php` | `rejects ID tokens issued in the future` |
| `run.php` | `rejects ID tokens without the required issued-at claim` |
| `run.php` | `rejects ID tokens with a non-numeric issued-at claim` |
| `run.php` | `rejects ID tokens with a string expiration claim` |
| `run.php` | `rejects ID tokens with a numeric-string issued-at claim` |
| `run.php` | `rejects ID tokens with a non-numeric not-before claim` |
| `run.php` | `rejects ID tokens without a subject claim` |
| `run.php` | `rejects ID tokens with an empty subject claim` |
| `run.php` | `rejects ID tokens with a non-string subject claim` |
| `run.php` | `rejects ID tokens that are not yet valid` |
| `run.php` | `rejects malformed compact token without emitting PHP warnings` |
| `run.php` | `rejects compact tokens with missing payload segment without warnings` |
| `run.php` | `rejects non-JSON JWT payloads as an empty claims array` |
| `run.php` | `rejects scalar JSON JWT payloads as invalid claims` |
| `run.php` | `rejects compact tokens with extra segments` |
| `run.php` | `rejects object-shaped ID token audience claims` |
| `run.php` | `rejects ID token audience arrays containing non-string entries` |
| `run.php` | `rejects an empty authorized-party claim even with a single audience` |

### P1 — Discovery and endpoint trust — 12

**Риск:** malformed или недоверенный Discovery metadata может направить token/UserInfo запрос на неподходящий endpoint либо продолжить flow при несоответствии issuer. **Что требуется:** валидировать статус, JSON shape, issuer и endpoint URI до последующих HTTP-запросов; не требовать совпадения hostname без отдельного протокольного основания.

| Runner | Exact test name |
|---|---|
| `http-run.php` | `rejects malformed OpenID discovery JSON before token exchange` |
| `http-run.php` | `rejects non-200 OpenID discovery responses before token exchange` |
| `http-run.php` | `rejects discovery documents without a token endpoint` |
| `http-run.php` | `rejects an insecure HTTP token endpoint before token exchange` |
| `http-run.php` | `rejects a relative token endpoint before token exchange` |
| `http-run.php` | `rejects an insecure HTTP UserInfo endpoint before profile retrieval` |
| `http-run.php` | `rejects a scalar OpenID discovery document` |
| `http-run.php` | `rejects a discovery document with a non-string token endpoint` |
| `http-run.php` | `rejects a Discovery issuer that does not match the configured realm` |
| `http-run.php` | `does not trust a malformed cached discovery value` |
| `http-run.php` | `does not request UserInfo when Discovery omits userinfo endpoint` |
| `http-run.php` | `rejects a Discovery document whose UserInfo endpoint is not a URL string` |

### P1 — Token, refresh and UserInfo contracts — 28

**Риск:** некорректный token response, потеря refresh-token/scope, нарушение непрерывности ID Token, несоответствие UserInfo subject или сохранение частично обновлённых credentials. **Что требуется:** раздельно валидировать authorization-code и refresh responses; обновлять session атомарно и очищать credentials при неуспешной проверке.

| Runner | Exact test name |
|---|---|
| `http-run.php` | `returns an empty result when the authorization response is malformed JSON` |
| `http-run.php` | `returns an empty result for malformed refresh-token JSON` |
| `http-run.php` | `returns an empty result when refresh-token JSON is not an object` |
| `http-run.php` | `rejects refresh-token responses without a replacement access token` |
| `http-run.php` | `preserves the existing refresh token when a successful refresh response omits rotation` |
| `http-run.php` | `preserves the originally granted scope when a refresh response omits scope` |
| `http-run.php` | `rejects a successful refresh response without the required token type` |
| `http-run.php` | `rejects a successful refresh response with a non-string token type` |
| `http-run.php` | `rejects a successful refresh response with a non-string refresh token` |
| `http-run.php` | `retains the current ID token when a successful OIDC refresh response omits it` |
| `http-run.php` | `rejects a refreshed ID token whose subject differs from the original ID token` |
| `http-run.php` | `rejects a refreshed ID token whose issued-at time is not the refresh issuance time` |
| `http-run.php` | `rejects a refreshed ID token whose audience differs from the original ID token` |
| `http-run.php` | `rejects a refreshed ID token whose auth_time differs from the original authentication` |
| `http-run.php` | `rejects a refreshed ID token whose nonce differs from the original ID token` |
| `http-run.php` | `clears refreshed session credentials when the replacement ID Token is invalid` |
| `http-run.php` | `clears refreshed session credentials when UserInfo retrieval fails` |
| `http-run.php` | `rejects UserInfo when its subject differs from the ID token subject` |
| `http-run.php` | `returns an empty profile for malformed UserInfo JSON` |
| `http-run.php` | `rejects a scalar UserInfo JSON response` |
| `http-run.php` | `rejects UserInfo responses without a subject` |
| `http-run.php` | `rejects UserInfo responses with an empty subject` |
| `http-run.php` | `rejects UserInfo responses with a non-string subject` |
| `http-run.php` | `rejects a scalar authorization token response` |
| `http-run.php` | `rejects an authorization token response without the required token type` |
| `http-run.php` | `rejects an authorization token response with a non-string token type` |
| `http-run.php` | `rejects an authorization token response without an access token` |
| `http-run.php` | `does not use a refreshed token with a non-string access token` |

### P1 — Guard authorization and identity state — 11

**Риск:** доступ гостю, неверная интерпретация role claims, numeric coercion либо сохранение прежнего пользователя после потери credentials/provider profile. **Что требуется:** fail-closed semantics, строгие типы ролей и сброс устаревшей аутентификации.

| Runner | Exact test name |
|---|---|
| `guard-run.php` | `does not grant an empty role requirement to a guest` |
| `guard-run.php` | `does not grant a named role to a guest` |
| `guard-run.php` | `Authenticated event carries the user authenticated by this guard` |
| `guard-run.php` | `denies authentication when the user provider cannot resolve a profile` |
| `guard-run.php` | `clears a previously authenticated user when stored credentials disappear` |
| `guard-run.php` | `clears a previously authenticated user when profile lookup fails` |
| `guard-run.php` | `fails closed when role claims have an invalid scalar shape` |
| `guard-run.php` | `rejects scalar realm roles safely` |
| `guard-run.php` | `does not coerce numeric role claims into string role grants` |
| `guard-run.php` | `denies re-authentication and clears the previous user when the provider cannot resolve changed credentials` |
| `guard-run.php` | `does not coerce numeric entries in mixed role arrays into string grants` |

### P1 — Laravel named-guard event integration — 2

**Риск:** событие аутентификации может сообщить default guard или неверного пользователя вместо фактического named guard. **Что требуется:** подтвердить event payload через реальный Laravel AuthManager и Testbench.

| Runner | Exact test name |
|---|---|
| `Laravel integration` | `test_authenticated_event_uses_the_named_guard` |
| `Laravel integration` | `test_authenticated_event_contains_the_named_guards_user` |

### P2 — User model identifier mapping — 2

**Риск:** `KeycloakUser` может возвращать неверный authentication identifier/key. **Что требуется:** согласовать контракт с Laravel Authenticatable и закрепить поведение отдельными тестами.

| Runner | Exact test name |
|---|---|
| `run.php` | `KeycloakUser returns profile email as its key` |
| `run.php` | `KeycloakUser returns profile email as its authentication identifier` |

### P2 — URL query parameter merging — 1

**Риск:** percent-encoded ключи существующей query string могут дублироваться или перезаписываться неверно. **Что требуется:** проверить декодирование ключей до объединения параметров и сохранить остальные query values.

| Runner | Exact test name |
|---|---|
| `service-run.php` | `decodes percent-encoded existing query keys before merging supplied parameters` |

## Source-level root-cause findings (read-only audit)

The following findings were checked against the production source on this branch.
No production file was modified.

### P0 — Token authenticity

**Confirmed source behavior:**

- `src/Auth/KeycloakAccessToken.php::parseToken()` splits the compact token and
  Base64URL-decodes only segment 2 (the payload). It does not parse the JOSE
  header or verify segment 3 (the signature).
- `validateIdToken()` checks selected payload claims (`exp`, `iss`, `aud`,
  `azp`) after parsing. It does not call a signature verifier.
- The configured `realm_public_key` is declared in
  `config/keycloak-web.php` and documented in README, but the inspected
  `src/` implementation does not read it.
- `KeycloakWebGuard::roles()` parses the access-token payload and extracts
  role arrays without verifying the token signature first.

**Consequence:** a syntactically plausible forged/unsigned JWT can reach ID
Token claim checks or role extraction. The five P0 authenticity regressions
therefore expose a real trust-boundary defect, not merely a missing edge case.

**Not yet established:** the precise public-key string encoding accepted by
Keycloak versions, signature-library choice, clock-skew policy and any future
JWKS/key-rotation behavior. Do not invent these contracts in the test branch.

### P0 — OAuth callback and state

**Confirmed source behavior:**

- `AuthController::callback()` processes the provider's `error` parameter and
  throws before it validates the returned `state`. Thus an invalid-state
  provider-error callback is not rejected before its error text is trusted.
- On the ordinary path, the controller validates state and proceeds to token
  exchange/authentication, but does not call `forgetState()` on successful
  validation or after those later terminal outcomes.
- `KeycloakService::validateState()` compares the supplied state with the
  session value; it does not consume it. `forgetState()` is a separate method.
  In the controller, that removal is called only in the invalid-state branch.

**Consequence:** valid state is not one-time at the controller boundary, and
provider-error parameters are inspected before CSRF state validation. The
state replay and cleanup regressions are consistent with this source path.

### P1 — JWT claim validation

`validateIdToken()` currently checks expiration, issuer, audience and a limited
`azp` condition. It does not enforce required `iat`, `nbf` or `sub`, and casts
expiration to integer before comparing it. The registered claim regressions
cover these missing/weak checks. Signature verification must precede trusting
any of these claims.

### P1 — Guard identity and Laravel event payload

- `KeycloakWebGuard::authenticate()` returns false immediately when stored
  credentials are empty; that path does not clear an already-set in-memory
  user. This matches the stale-user regression.
- The guard dispatches `Authenticated(Auth::getDefaultDriver(), Auth()->user())`
  rather than using its own guard name and authenticated user. This explains
  the two named-guard Testbench regressions when a non-default guard is used.

### P0-adjacent gaps not counted among the 92 XFAIL cases

The login URL built by `KeycloakService::getLoginUrl()` includes `state`, but
the inspected parameter list does not include OIDC `nonce` or PKCE
`code_challenge`. These are uncovered protocol/security gaps, not current
XFAIL tests and not implemented features. Add explicit tests only with a
separately authorized protocol implementation; do not imply they are covered
by the current baseline.

## Recommended implementation order

1. **Token authenticity contract.** First settle the supported static-key format and
   algorithm policy. Do not silently add JWKS discovery, `kid` rotation, or remote
   key URLs; those require a separate feature decision. Add a valid signed fixture
   only after the accepted key format is unambiguous.
2. **OAuth state lifecycle.** Validate state before processing provider errors or
   authorization codes; bind it to the initiating session; consume it on every
   terminal callback path. Keep replay-only and state-removal assertions separate.
3. **Discovery and HTTP trust boundaries.** Validate metadata/issuer/endpoint shape
   and HTTPS policy before token or UserInfo requests. Preserve support for valid
   HTTPS endpoints on a different host where the OIDC metadata contract allows it.
4. **Token and session lifecycle.** Validate grant-specific responses, refresh
   rotation, ID Token continuity and UserInfo subject. Make session credential
   replacement atomic and clear stale credentials on failure.
5. **Guard and Laravel integration.** Enforce guest denial, role claim types,
   provider-miss cleanup and correct named-guard event payloads.
6. **P2 compatibility details.** Resolve the Laravel user identifier contract and
   URL query merge behavior.

## Constraints for this branch

- This branch remains test-only. Do not edit `src/`, production manifests, or
  `master`; do not weaken security assertions.
- XFAIL is a tracked defect, not an accepted production behavior.
- When a defect is fixed in a separately authorized implementation, the matching
  test must become PASS. XPASS deliberately makes CI non-zero until the test's
  XFAIL marker is reviewed and removed.
- Add a positive signed-token test before treating signature verification as
  implemented. Unsigned parser fixtures cannot establish cryptographic coverage.
- Do not mark PKCE, JWKS/key rotation, token revocation, or external OpenID
  conformance as covered until those features/contracts are explicitly adopted
  and tested.


## Latest verification notes

The current baseline is commit `2f7ecaa68d978c1709e87f1dac777298fbd47cb7`,
CI run [48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199).
The 92 XFAIL expectations (83 standalone + 9 Laravel integration) reproduce
without XPASS or unexpected FAIL.

The positive ID-token test that accepts matching issuer/audience is claim-only:
its compact JWT fixture is unsigned. It does not establish that the package
accepts a valid cryptographically signed token. Signature verification remains
a P0 production defect; a meaningful positive signed fixture is blocked until
the supported algorithm/key contract is implemented and specified. The
documented static Realm public key is the existing contract reference; do not
assume JWKS/kid rotation.

The Guard runner now promotes PHP warning/notice levels to ErrorException.
This exposes PHP 7.4 malformed-role warnings instead of allowing a later
assertion to hide them. Only the exact registered warning fingerprints are
XFAIL; unexpected warning messages remain FAIL. PHP 8.2/8.4 produce TypeError
for corresponding malformed arguments.
