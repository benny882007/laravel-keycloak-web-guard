# Каталог тестов: проверка, назначение и ожидаемый результат

Общее руководство по тестированию на русском: [../TESTING-RU.md](../TESTING-RU.md). Реестр дефектов на русском: [KNOWN-DEFECTS-RU.md](KNOWN-DEFECTS-RU.md).

Каталог перечисляет каждый автоматизированный тест отдельно. Названия сохранены
точно как в исходном коде, чтобы их можно было найти поиском по репозиторию.
Колонка «Проверка» указывает конкретный сценарий; «Назначение» описывает риск
или контракт, который он защищает; «Ожидаемый результат» описывает требуемое
поведение, а не текущее поведение реализации.

## Обозначения результатов

- **PASS** — проверка сейчас выполняется успешно.
- **XFAIL** — тест воспроизводит известный дефект; CI принимает его только при
  совпадении имени теста, класса исключения и зарегистрированного фрагмента сообщения.
- **XPASS** — известный дефект больше не воспроизводится. CI останавливается
  для проверки и удаления XFAIL-маркера после подтверждения исправления.
- **FAIL** — неожиданный сбой теста, тестового кода, окружения или несовпадение
  с ожидаемым fingerprint. CI остаётся красным.

Последняя проверенная база: [CI run 48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199),
commit `2f7ecaa68d978c1709e87f1dac777298fbd47cb7`, PHP 7.4 / 8.2 / 8.4.
В нём: 218 dependency-free проверок (135 PASS, 83 XFAIL), 4 Guzzle contract
проверки (4 PASS), 15 Laravel 12/Testbench проверок (6 PASS, 9 XFAIL).

## Token / model / provider — 61 проверок

Проверяет разбор токенов, OIDC claims, пользовательскую модель и UserProvider; защищает от принятия некорректной или недоверенной идентичности и от нарушения Laravel auth-контракта.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `reads access, refresh and ID tokens` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `parses access token claims` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns empty claims when an access token is not a string` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `detects an unexpired access token` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `detects an expired access token` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `accepts ID token with matching issuer and audience` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects ID token with wrong issuer` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects expired ID token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects an ID token when the expected issuer is empty` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects an ID token when the expected audience is empty` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects an ID token when its audience does not match the requested client` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects ID tokens issued in the future` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens without the required issued-at claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with a non-numeric issued-at claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with a string expiration claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with a numeric-string issued-at claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with a non-numeric not-before claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens without a subject claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with an empty subject claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with a non-string subject claim` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens that are not yet valid` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects malformed compact token without emitting PHP warnings` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects compact tokens with missing payload segment without warnings` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects non-JSON JWT payloads as an empty claims array` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects scalar JSON JWT payloads as invalid claims` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects compact tokens with extra segments` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with an empty payload` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `KeycloakUser exposes allowlisted profile name through its accessor` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser exposes profile email through its public accessor` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser returns profile email as its key` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `KeycloakUser returns profile email as its authentication identifier` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `KeycloakUser names email as its authentication identifier field` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser does not expose unapproved profile fields` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser delegates role checks to the Auth facade` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser keeps email as the identifier when email is absent` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser rejects password retrieval` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser rejects remember-token retrieval` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser rejects remember-token updates` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser rejects remember-token name retrieval` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser rejects password attribute name retrieval` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser maps multiple allowlisted profile fields and discards extras` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser handles an empty profile without creating attributes` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakUser returns null for allowlisted attributes absent from an incomplete profile` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects ID tokens whose signature has not been verified` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens declaring the unsecured none algorithm` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID tokens with a forged signature despite a plausible JOSE header` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an ID token when userinfo subject does not match` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `treats a token without exp as expired` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider resolves a configured model class with a leading namespace separator` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider passes the complete profile to its configured model` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider explicitly rejects lookup by identifier` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider explicitly rejects remember-token lookup` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider explicitly rejects remember-token updates` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider explicitly rejects password credential validation` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user provider explicitly rejects password rehashing` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `accepts multiple ID token audiences only with matching azp` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects multiple ID token audiences without azp` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects ID token with an azp different from the client ID` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects object-shaped ID token audience claims` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects ID token audience arrays containing non-string entries` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an empty authorized-party claim even with a single audience` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |

## Service state / URL — 16 проверок

Проверяет хранение и одноразовую проверку OAuth state, а также корректное построение URL; защищает от CSRF-повторов и повреждения параметров авторизации.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `preserves constructor configuration supplied by a subclass` | Исходное значение сохраняется, если протокол не требует его замены. | **PASS** |
| `saves generated state in session` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `validates the state saved in session` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects an empty callback state` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects a callback state that differs from the session state` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects validation when no state was saved` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `forgets state from session` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **PASS** |
| `builds an absolute URL with query parameters` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `preserves existing query parameters and lets supplied values override them` | Исходное значение сохраняется, если протокол не требует его замены. | **PASS** |
| `decodes percent-encoded existing query keys before merging supplied parameters` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `preserves the port of an absolute endpoint URL` | Исходное значение сохраняется, если протокол не требует его замены. | **PASS** |
| `builds a relative URL without requiring an authority` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `defaults a scheme-less authority URL to HTTPS` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `builds an absolute URL without a path` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `skips existing query fragments without an equals sign` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `preserves equals signs inside existing query values` | Исходное значение сохраняется, если протокол не требует его замены. | **PASS** |

## HTTP / OIDC — 77 проверок

Проверяет Discovery, endpoint, token exchange, refresh, UserInfo, кэш и очистку сессии; предотвращает отправку credentials на недоверенные endpoint и принятие некорректных OAuth/OIDC ответов.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `builds login and registration URLs from the Discovery authorization endpoint` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `builds logout URL with the default redirect and stored ID token` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `builds logout URL with a configured redirect and no ID token` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `uses a configured post-logout redirect with a stored ID token` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `includes the configured client secret in authorization token exchange` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `includes the configured client secret in refresh and invalidation requests` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `omits the client secret from refresh-token invalidation when it is not configured` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `logs Guzzle errors with a response when the exception has no request accessor` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `logs Guzzle errors with both request and response details` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects malformed OpenID discovery JSON before token exchange` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects non-200 OpenID discovery responses before token exchange` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects discovery documents without a token endpoint` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an insecure HTTP token endpoint before token exchange` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a relative token endpoint before token exchange` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an insecure HTTP UserInfo endpoint before profile retrieval` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `loads discovery configuration on a cache miss and stores it` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `reuses cached discovery configuration without another discovery request` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `does not reuse cached Discovery data across different realms` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **PASS** |
| `does not reuse cached Discovery data across different base URLs` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **PASS** |
| `does not read or write shared discovery cache when caching is disabled` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **PASS** |
| `wraps discovery transport failures and stops before token exchange` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `exchanges an authorization code and sends expected form fields` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns an empty token result for a non-200 token response` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns an empty token result when the token endpoint throws a Guzzle exception` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns an empty result when the authorization response is malformed JSON` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `does not make an HTTP request when refresh token is empty` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **PASS** |
| `refreshes an access token and sends refresh grant fields` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns an empty result for a non-200 refresh-token response` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns an empty result for malformed refresh-token JSON` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `returns an empty result when refresh-token JSON is not an object` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `rejects refresh-token responses without a replacement access token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `returns an empty result when refresh-token request throws a Guzzle exception` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns true when refresh-token invalidation receives HTTP 204` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns false when refresh-token invalidation is not accepted` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns false when refresh-token invalidation receives a Guzzle exception` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `does not refresh an unexpired access token when a refresh token is present` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `does not attempt refresh when credentials have no access token` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **PASS** |
| `does not attempt refresh when an expired access token has no refresh token` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **PASS** |
| `rejects non-array user credentials before making an HTTP request` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `preserves the existing refresh token when a successful refresh response omits rotation` | Исходное значение сохраняется, если протокол не требует его замены. | **XFAIL** |
| `preserves the originally granted scope when a refresh response omits scope` | Исходное значение сохраняется, если протокол не требует его замены. | **XFAIL** |
| `uses the replacement scope when a refresh response explicitly returns one` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects a successful refresh response without the required token type` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a successful refresh response with a non-string token type` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a successful refresh response with a non-string refresh token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `retains the current ID token when a successful OIDC refresh response omits it` | Исходное значение сохраняется, если протокол не требует его замены. | **XFAIL** |
| `rejects a refreshed ID token whose subject differs from the original ID token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a refreshed ID token whose issued-at time is not the refresh issuance time` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a refreshed ID token whose audience differs from the original ID token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a refreshed ID token whose auth_time differs from the original authentication` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a refreshed ID token whose nonce differs from the original ID token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `refreshes an expired session token, persists the replacement and uses it for UserInfo` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `clears the stored session token when refresh fails` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **PASS** |
| `clears refreshed session credentials when the replacement ID Token is invalid` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **XFAIL** |
| `clears refreshed session credentials when UserInfo retrieval fails` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **XFAIL** |
| `returns UserInfo when its subject matches the ID token subject` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects UserInfo when its subject differs from the ID token subject` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a non-200 UserInfo response` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `returns an empty profile for malformed UserInfo JSON` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `rejects a scalar UserInfo JSON response` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects UserInfo responses without a subject` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects UserInfo responses with an empty subject` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects UserInfo responses with a non-string subject` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `returns an empty profile when the UserInfo request throws a Guzzle exception` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects a scalar OpenID discovery document` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a discovery document with a non-string token endpoint` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a Discovery issuer that does not match the configured realm` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `does not trust a malformed cached discovery value` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `rejects a scalar authorization token response` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an authorization token response without the required token type` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an authorization token response with a non-string token type` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects an authorization token response without an access token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `does not request UserInfo when Discovery omits userinfo endpoint` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **XFAIL** |
| `rejects a Discovery document whose UserInfo endpoint is not a URL string` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `clears session credentials when refresh transport fails` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **PASS** |
| `clears session credentials when refresh response JSON is malformed` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **PASS** |
| `does not use a refreshed token with a non-string access token` | Запрещённый запрос или повторное использование не происходит; побочные действия отсутствуют. | **XFAIL** |

## Callback lifecycle — 12 проверок

Проверяет login/register/logout и callback lifecycle; предотвращает обработку callback без state, повторное использование state и потерю корректного redirect.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `login redirects to the provider and saves callback state` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `register redirects to the provider registration URL` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `logout clears the token, emits a logout event and redirects` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `rejects callback state mismatch and consumes saved state` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects missing callback state and consumes saved state` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `surfaces Keycloak authorization errors and consumes saved state` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `uses the provider error code when error description is absent` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `exchanges callback code and redirects after successful authentication` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `redirects to login when token validation fails and consumes state` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `redirects to login when callback has no authorization code and consumes state` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `rejects a provider error callback with invalid state before trusting its error` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects replay of a callback state after successful authentication` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |

## Guard / roles — 33 проверок

Проверяет состояние аутентификации, повторную аутентификацию, пользователя, события и роли; предотвращает выдачу доступа гостю, по неподписанным claims или некорректным типам ролей.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `does not grant an empty role requirement to a guest` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `does not grant a named role to a guest` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `matches every requested role against token roles` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `does not authorize roles from an unsigned access token` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `does not authorize roles from an access token with a forged signature` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `an empty role requirement matches vacuously for an authenticated user` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `returns resource and realm roles together` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `check and guest report unauthenticated state without stored credentials` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `hasUser reflects only the locally assigned user` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `id returns the authenticated user identifier` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `viaRemember is always false` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `id returns null for a guest` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `roles denies when credentials or access token are missing` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `validate stores complete credentials and authenticates the resolved user` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `validate rejects incomplete credentials without authenticating` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `roles selects the explicitly requested resource client` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `debug mode throws a callback exception after clearing invalid credentials` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `failed profile lookup clears stored credentials and denies authentication` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `Authenticated event carries the user authenticated by this guard` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `denies authentication when the user provider cannot resolve a profile` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `clears a previously authenticated user when stored credentials disappear` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **XFAIL** |
| `clears a previously authenticated user when profile lookup fails` | Состояние/секрет удалён; устаревшие credentials не остаются активными. | **XFAIL** |
| `returns an empty role list when token role claims are absent` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `fails closed when role claims have an invalid scalar shape` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `rejects a scalar resource_access container safely` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects a scalar realm_access container safely` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects a scalar resource client role container safely` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **PASS** |
| `rejects scalar realm roles safely` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `does not coerce numeric role claims into string role grants` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `re-authenticates the same Guard instance with changed credentials and replaces its user` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `denies re-authentication and clears the previous user when the provider cannot resolve changed credentials` | Некорректные данные/действие отвергаются; доступ не предоставляется, запрос не продолжается либо выдаётся предусмотренное исключение. | **XFAIL** |
| `does not coerce numeric entries in mixed role arrays into string grants` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **XFAIL** |
| `reuses a successfully authenticated user on repeated check calls` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |

## Middleware — 7 проверок

Проверяет правила any/all для ролей и запрет гостевого доступа; гарантирует остановку запросов без требуемой авторизации.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `KeycloakCan requires every listed role` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCan denies when one required role is missing` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCanOne accepts any matching role` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCanOne denies when no listed role matches` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCan allows an authenticated request when no roles are specified` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCanOne denies a guest when no roles are specified` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCanOne allows an authenticated request when no roles are specified` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |

## Service provider — 12 проверок

Проверяет регистрацию guard/provider, facade, middleware, routes, config и Gate; предотвращает поломку интеграции пакета с Laravel.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `registers the custom Keycloak guard driver` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `binds the Keycloak service facade accessor` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `registers the middleware group with session startup first` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `registers both role middleware aliases` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `registers configured routes and skips disabled routes` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `registers only routes enabled by a sparse route configuration` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `registers the Keycloak user provider and authorization gate` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `user-provider callback creates the configured provider and model` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `Gate callback preserves allow and deny decisions` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `publishes and merges the package configuration` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `facade exposes the registered service accessor` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `KeycloakCanException remains catchable as an authentication exception` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |

## Real Guzzle contract — 4 проверок

Проверяет фактическое взаимодействие KeycloakService с Guzzle 7 и PSR-7 через MockHandler; подтверждает формат запросов и обработку сетевых ошибок без внешней сети.

| Проверка (точное имя теста) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `real Guzzle client performs Discovery and authorization-code exchange` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `real Guzzle client sends the bearer token to UserInfo` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `real Guzzle HTTP errors are caught at the token endpoint` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |
| `real Guzzle connection errors are translated at Discovery` | Положительный сценарий: значение/поведение соответствует контракту, указанному в названии проверки. | **PASS** |

## Laravel 12 / Testbench integration — 15 проверок

Проверяется фактическая интеграция с Laravel 12/Testbench: AuthManager, события,
session middleware, HTTP routes, callback state и изоляция независимых PHP-процессов.

| Проверка (PHPUnit method) | Ожидаемый результат | Базовый статус |
|---|---|---|
| `test_named_guard_is_created_by_the_real_auth_manager` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **PASS** |
| `test_authenticated_event_uses_the_named_guard` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_authenticated_event_contains_the_named_guards_user` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_authenticated_event_uses_the_configured_default_guard_and_user` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **PASS** |
| `test_callback_replay_is_rejected_independently_of_state_cleanup_assertion` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **PASS** |
| `test_callback_consumes_state_after_success_and_rejects_replay` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_callback_consumes_state_when_provider_returns_an_error` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_callback_replay_after_provider_error_is_rejected_as_invalid_state` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_callback_consumes_state_when_token_exchange_throws` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_callback_consumes_state_when_authentication_fails` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_provider_error_is_not_processed_before_state_validation` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_callback_consumes_state_when_authorization_code_is_missing` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **XFAIL** |
| `test_callback_clears_state_when_returned_state_is_invalid` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **PASS** |
| `test_oauth_state_is_isolated_between_independent_php_processes` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **PASS** |
| `test_keycloak_middleware_group_uses_the_real_session_and_route_pipeline` | Поведение соответствует сценарию на реальном Laravel/Testbench pipeline. | **PASS** |

## Ограничения тестового покрытия

- Семь dependency-free runners используют doubles Laravel/Guzzle. Они проверяют
  поведение классов пакета и детерминированные HTTP/session контракты, но не
  подключаются к реальному Keycloak и не доказывают сетевое/TLS-поведение.
- Четыре Guzzle проверки используют настоящий Guzzle 7 и PSR-7 с MockHandler.
  Они проверяют интеграцию клиента, но не обращаются к внешнему identity provider.
- 15 Laravel integration тестов выполняются через Laravel 12 и Testbench.
  Они покрывают регистрацию framework-компонентов, session-backed routes и
  process isolation, но не гарантируют совместимость со всеми версиями Laravel.
- JWT signature rejection cases — security regression expectations. Fixtures
  с unsigned/forged tokens не являются реализацией криптографической проверки
  и не заменяют positive signed-token fixture.
- XFAIL означает, что контракт пока не выполняется. Это не подтверждение
  безопасности реализации и не основание ослаблять проверку.
- Ветка остаётся test-only: запрещено менять `src/`, default branches и
  production behavior. Исправления реализации выполняются только в отдельно
  согласованном workflow.


## Интерпретация криптографических проверок

Проверка `accepts ID token with matching issuer and audience` подтверждает
только проверку claims (issuer/audience/expiration) текущим методом. Тестовый
JWT не подписан криптографически; PASS этой проверки не подтверждает
подлинность подписи. Три отрицательных ID-token теста и две отрицательных
Guard проверки отдельно фиксируют принятие неподписанных/поддельных токенов
как P0-дефект. Положительный тест валидной RS256-подписи нельзя считать
содержательным до реализации и определения контракта проверки подписи в
production-коде.

## Интерпретация предупреждений PHP

В Guard runner предупреждения и notices преобразуются в `ErrorException`.
На PHP 7.4 некорректные role claims вызывают зарегистрированные warning
fingerprints; на PHP 8.2/8.4 те же аргументы приводят к `TypeError`.
Только совпадение теста, типа ошибки и сообщения принимается как XFAIL.
