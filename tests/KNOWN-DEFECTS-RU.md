# Реестр известных регрессионных дефектов

Русскоязычная версия [KNOWN-DEFECTS.md](KNOWN-DEFECTS.md). Подробные точные имена и статусы каждого теста находятся в [TEST-CATALOG.md](TEST-CATALOG.md). Общая методика запуска описана в [TESTING-RU.md](../TESTING-RU.md).

Документ описывает дефекты, обнаруженные тестовым baseline. Это не разрешение на изменение production-кода.

## Область и доказательная база

- Репозиторий: `benny882007/laravel-keycloak-web-guard`.
- Рабочая ветка: `test/unit-baseline`.
- Проверка тестовой логики: commit [2f7ecaa](https://github.com/benny882007/laravel-keycloak-web-guard/commit/2f7ecaa68d978c1709e87f1dac777298fbd47cb7), [CI 48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199).

- 83 XFAIL в семи автономных runner и 9 XFAIL в Laravel 12/Testbench: всего **92 ожидаемых отказа**.
- Автономные XFAIL сопоставляются с [ExpectedFailures.json](ExpectedFailures.json). Интеграционные — с точными ожидаемыми PHPUnit assertion message в [Integration/KeycloakGuardIntegrationTest.php](Integration/KeycloakGuardIntegrationTest.php).

Успешное завершение CI означает, что зарегистрированные дефекты воспроизвелись ожидаемым образом, а новых неожиданных отказов нет. Оно не означает, что дефекты исправлены. Приоритет — порядок разбора по потенциальному влиянию на безопасность и идентичность; он не утверждает, что все тесты группы имеют одну первопричину.

## Сводка

| Приоритет | Область | XFAIL | Суть |
|---|---|---:|---|
| P0 | Подлинность токенов | 5 | Нельзя принимать неподписанные/поддельные токены или роли из них |
| P0 | OAuth callback и state | 13 | Проверка state, защита от replay и очистка сессии |
| P1 | Структура JWT и claims | 18 | Строгая форма токена и проверка claims |
| P1 | Discovery и доверие endpoint | 12 | Проверка metadata и URL до HTTP-запросов |
| P1 | Token, refresh и UserInfo | 28 | Непрерывность токенов, привязка identity и безопасное обновление сессии |
| P1 | Guard, роли и состояние identity | 11 | Запрет доступа по некорректным ролям и очистка устаревшего пользователя |
| P1 | Laravel named-guard events | 2 | Корректные guard/user в framework events |
| P2 | Идентификатор модели пользователя | 2 | Контракт Laravel user key/authentication identifier |
| P2 | Объединение URL query | 1 | Декодирование и слияние параметров |
| **Всего** | | **92** | |

## P0 — подлинность токенов (5)

**Риск:** неподтверждённый JWT может установить личность пользователя или предоставить роли, что создаёт возможность подмены identity и повышения привилегий.

Тесты требуют отклонять неподписанный ID Token, алгоритм `none`, поддельную подпись с правдоподобным JOSE header, а также не извлекать разрешающие роли из неподписанного или поддельного access token.

**Что установлено при чтении исходников:**
- `KeycloakAccessToken::parseToken()` декодирует payload-сегмент compact JWT, но не проверяет JOSE header и подпись.
- `validateIdToken()` проверяет часть claims после разбора, не вызывая проверку подписи.
- Настройка `realm_public_key` объявлена в конфигурации и описана в README, но проверенный production validator её не использует.
- `KeycloakWebGuard::roles()` извлекает роли из payload access token без криптографической проверки.

**Что требуется:** согласовать поддерживаемый алгоритм и точный формат статического `KEYCLOAK_REALM_PUBLIC_KEY`, затем реализовать проверку подписи и добавить положительный тест с валидным подписанным токеном. Нельзя автоматически предполагать поддержку JWKS, удалённого получения ключей или ротации `kid`.

## P0 — OAuth callback и state (13)

**Риск:** повторное использование state, отсутствие очистки состояния сессии или обработка provider error до проверки CSRF state.

**Что установлено при чтении исходников:**
- `AuthController::callback()` обрабатывает параметр provider `error` и выбрасывает исключение до проверки возвращённого `state`.
- На обычном пути state проверяется, но не удаляется после успешной проверки и последующих терминальных исходов callback.
- `KeycloakService::validateState()` сравнивает значения, а `forgetState()` удаляет состояние отдельно. В контроллере удаление вызывается только в ветке неверного state.

**Что требуется:** сначала проверять state, связать его с инициировавшей сессией и потреблять на каждом терминальном пути. Отдельно проверять успех, provider error, отсутствие code, ошибку обмена токена, неуспешную аутентификацию и повтор callback. Проверки replay и удаления state должны оставаться самостоятельными.

## P1 — JWT structure и claims (18)

Проверки фиксируют некорректную структуру compact JWT и неверные значения/типы `exp`, `iat`, `nbf`, `sub`, `aud`, `azp`. В частности, выявлено отсутствие обязательного `sub`, проверок `iat`/ `nbf` и строгой типизации некоторых claims. Проверка подписи должна предшествовать доверию к claims.

## P1 — Discovery и доверие endpoint (12)

Проверяются некорректный JSON и HTTP status Discovery, отсутствие обязательных endpoint, неверные типы значений, несоответствие issuer, невалидные cache entries, относительные URL и небезопасные HTTP endpoint для token/UserInfo.

Требуется проверять статус, JSON shape, issuer и абсолютные HTTPS URL до выполнения последующих запросов. Не следует без протокольного основания запрещать валидный HTTPS endpoint только из-за отличия hostname.

## P1 — Token, refresh и UserInfo (28)

Проверки охватывают malformed/scalar token responses, обязательные поля, refresh rotation, сохранение прежних refresh token и scope при отсутствии новых значений, continuity ID Token (`sub`, `iat`, `aud`, `auth_time`, `nonce`), очистку credentials при ошибке, форму UserInfo и совпадение `sub`.

Требуется раздельно валидировать authorization-code и refresh responses, обновлять session credentials атомарно и не оставлять частично обновлённую/недействительную сессию.

## P1 — Guard, роли и состояние identity (11)

Проверки требуют отказа гостю, строгих типов role claims, запрета numeric coercion, корректного поведения при отсутствии/повреждении credentials и очистки прежнего пользователя, если provider больше не может разрешить профиль.

**Подтверждённое поведение исходников:** при исчезновении credentials `KeycloakWebGuard::authenticate()` возвращает false, но не очищает уже установленного пользователя. Ошибка разрешения профиля также может оставить устаревшую identity.

## P1 — Laravel named-guard events (2)

Тесты Testbench проверяют, что событие аутентификации содержит имя используемого named guard и пользователя именно этого guard. Проверенный код использует default guard и `Auth()->user()`, что объясняет несоответствие.

## P2 — User model identifier (2) и URL query (1)

Два теста фиксируют контракт `KeycloakUser` для `getKey()` и `getAuthIdentifier()`. Ещё один тест выявляет некорректное объединение query-параметров, если существующий ключ URL percent-encoded. Эти вопросы ниже по приоритету, но assertions также нельзя ослаблять.

## Дополнительные пробелы, не включённые в 92 XFAIL

В `KeycloakService::getLoginUrl()` обнаружен state, но не обнаружены OIDC `nonce` и PKCE `code_challenge`. Это отдельные не покрытые/не реализованные протокольные пробелы, а не часть текущих 92 ожидаемых отказов. Не следует заявлять их покрытие или добавлять тесты на не согласованный контракт без отдельного решения.

Также не заявлены как реализованные или покрытые: JWKS discovery, ротация ключей/`kid`, token revocation и полная внешняя OpenID conformance.

## Проверенные причины на уровне production-кода

Ниже приведены результаты чтения исходников в рамках аудита. Это read-only анализ: production-файлы не изменялись.

### P0 — Подлинность токенов

- `src/Auth/KeycloakAccessToken.php::parseToken()` разделяет compact JWT и декодирует только второй сегмент (payload). JOSE header не проверяется, третий сегмент (signature) не аутентифицируется.
- `validateIdToken()` проверяет часть claims (`exp`, `iss`, `aud`, ограниченное условие `azp`) уже после разбора payload и не вызывает verifier подписи.
- `realm_public_key` объявлен в `config/keycloak-web.php` и документирован в README, но проверенная реализация в `src/` его не читает.
- `KeycloakWebGuard::roles()` извлекает роли из payload access token без предварительной проверки подписи.

Следствие: синтаксически правдоподобный unsigned/forged JWT может попасть в проверку claims или извлечение ролей. Это дефект границы доверия, а не просто недостаток покрытия.

Пока не определены точная кодировка строки публичного ключа для поддерживаемых версий Keycloak, библиотека проверки подписи, политика clock skew и возможная будущая поддержка JWKS/key rotation. Не вводить эти контракты предположением в тестовой ветке.

### P0 — OAuth callback и state

- `AuthController::callback()` обрабатывает provider-параметр `error` и выбрасывает исключение до проверки возвращённого `state`. Поэтому callback с неверным state и provider error не отклоняется до обработки текста ошибки.
- На обычном пути контроллер проверяет state, затем продолжает token exchange/authentication, но не вызывает `forgetState()` после успешной проверки или последующих терминальных исходов.
- `KeycloakService::validateState()` сравнивает переданное значение с session value, но не удаляет его. `forgetState()` — отдельный метод; контроллер вызывает его только в ветке неверного state.

Следствие: на границе контроллера state не становится одноразовым, а provider error обрабатывается до проверки CSRF state. Это соответствует регрессиям replay и очистки.

### P1 — JWT claims

`validateIdToken()` проверяет expiration, issuer, audience и ограниченное условие `azp`. Обязательные `iat`, `nbf` и `sub` не обеспечиваются; `exp` приводится к integer до сравнения. Криптографическая проверка подписи должна предшествовать доверию к claims.

### P1 — Guard identity и Laravel event

- `KeycloakWebGuard::authenticate()` немедленно возвращает false, если credentials отсутствуют. Этот путь не очищает уже установленного in-memory пользователя, что соответствует stale-user регрессии.
- Guard отправляет `Authenticated(Auth::getDefaultDriver(), Auth()->user())`, а не имя и пользователя собственного guard. Это объясняет две Testbench-регрессии при использовании named guard.

### Дополнительные пробелы, не входящие в 92 XFAIL

`KeycloakService::getLoginUrl()` включает `state`, но проверенный список параметров не содержит OIDC `nonce` и PKCE `code_challenge`. Это отдельные непокрытые протокольные пробелы, а не часть текущих 92 XFAIL. Добавлять соответствующие тесты следует только вместе с отдельно согласованной реализацией протокола.

## Рекомендуемый порядок исправления

1. **Подлинность токенов:** согласовать формат статического ключа и политику алгоритмов; затем реализовать проверку подписи. Не добавлять JWKS/key rotation без отдельного решения.
2. **OAuth state:** проверять до обработки provider error/code, привязывать к инициирующей сессии и удалять при любом терминальном результате callback.
3. **Discovery/HTTP trust boundary:** валидировать metadata, issuer, обязательные endpoint и HTTPS до запросов.
4. **Token/session lifecycle:** проверять ответы разных grant, refresh rotation, ID Token continuity и UserInfo subject; обновлять credentials атомарно.
5. **Guard/Laravel integration:** fail-closed роли, очистка stale user и правильный named-guard event payload.
6. **P2:** исправить identifier mapping и объединение URL query.

## Ограничения текущей ветки

- Ветка остаётся test-only. Не менять `src/`, production manifests и default branches.
- Не ослаблять security assertions ради получения зелёного CI.
- XFAIL — зарегистрированный дефект, а не допустимое поведение production.
- После исправления в отдельно согласованной ветке тест должен стать PASS; XPASS требует проверки и удаления конкретной записи XFAIL.
- Положительный тест подписи должен использовать криптографически валидный signed token. Unsigned fixture не доказывает проверку подписи.
- Не заявлять покрытие PKCE, JWKS/key rotation, revocation или внешней conformance без принятого контракта и тестов.

## Последняя проверка и оговорки

В baseline 92 XFAIL воспроизводятся без XPASS и неожиданных FAIL. Guard runner преобразует PHP warnings/notices в `ErrorException`; только точные зарегистрированные fingerprints могут быть XFAIL. На PHP 7.4 некорректные role claims дают warning, на PHP 8.2/8.4 соответствующие случаи приводят к `TypeError`.

Тест `accepts ID token with matching issuer and audience` проходит только проверку claims: его JWT fixture не подписан. Он не подтверждает криптографическую аутентификацию. Положительный signed-token test заблокирован до определения и реализации production-контракта проверки подписи.

CI также показывает deprecation notices Node.js 20 для закреплённых major-версий actions. Runner использует Node.js 24, jobs проходят. Это отдельная задача обслуживания CI, не PHP-регрессия.
