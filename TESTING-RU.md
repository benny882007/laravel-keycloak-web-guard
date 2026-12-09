# Тестирование и регрессионная проверка

Русскоязычное руководство для ветки `test/unit-baseline`. Английская версия: [TESTING.md](TESTING.md). Подробный перечень каждого теста: [tests/TEST-CATALOG.md](tests/TEST-CATALOG.md). Реестр известных дефектов: [tests/KNOWN-DEFECTS-RU.md](tests/KNOWN-DEFECTS-RU.md) и [английская версия](tests/KNOWN-DEFECTS.md).

> Ветка предназначена только для тестов и документации. Производственный код не исправляется в рамках этой ветки.

## Текущее состояние проверок

Последняя проверенная версия тестовой логики: commit [2f7ecaa](https://github.com/benny882007/laravel-keycloak-web-guard/commit/2f7ecaa68d978c1709e87f1dac777298fbd47cb7), CI [48223434199](https://github.com/benny882007/laravel-keycloak-web-guard/actions/runs/48223434199).

| Набор | Проверок | PASS | XFAIL | XPASS | Неожиданный FAIL |
|---|---:|---:|---:|---:|---:|
| Семь автономных PHP-runner | 218 | 135 | 83 | 0 | 0 |
| Контракт Guzzle 7 | 4 | 4 | 0 | 0 | 0 |
| Laravel 12 / Testbench | 15 | 6 | 9 | 0 | 0 |

Автономные результаты одинаковы на PHP 7.4, 8.2 и 8.4.

| Runner | Всего | PASS | XFAIL | XPASS | FAIL |
|---|---:|---:|---:|---:|---:|
| Token / Model / Provider | 61 | 38 | 23 | 0 | 0 |
| Service | 16 | 15 | 1 | 0 | 0 |
| HTTP / OIDC | 77 | 37 | 40 | 0 | 0 |
| Callback | 12 | 6 | 6 | 0 | 0 |
| Guard | 33 | 20 | 13 | 0 | 0 |
| Middleware | 7 | 7 | 0 | 0 | 0 |
| Service Provider | 12 | 12 | 0 | 0 | 0 |
| **Итого на одну версию PHP** | **218** | **135** | **83** | **0** | **0** |

 Guzzle-набор также проходит 4/4 на каждой версии PHP. Laravel-интеграция выполняет 15 тестов и 72 assertions. Всего зарегистрировано 92 ожидаемых отказа: 83 автономных и 9 интеграционных. **XFAIL — воспроизводимый дефект, а не успешно работающая функциональность.** Зелёный CI означает, что известные отказы классифицированы ожидаемым образом и новых неожиданных сбоев нет.

## Запуск локально

Автономные регрессионные runner не требуют `composer install`, Laravel-приложения, PHPUnit, сервера Keycloak или сети. Composer используется только как оболочка для команд:

```sh
composer lint
composer test
```

`composer lint` выполняет синтаксическую проверку PHP-файлов. `composer test` запускает наборы по отдельности. Команды Composer заданы массивами, поэтому оболочка не передаёт операторы вроде `&&` в PHP как имя файла.

Для ручного запуска отдельных наборов:

```sh
php tests/run.php
php tests/service-run.php
php tests/http-run.php
php tests/callback-run.php
php tests/guard-run.php
php tests/middleware-run.php
php tests/provider-run.php
```

## Проверка дублирования тестов

9 декабря 2026 года удалён один доказанно дублирующий тест отсутствующего `sub` в ID Token: он проходил тот же `validateIdToken()` путь, с теми же issuer/audience и тем же ожидаемым исключением, что и оставленный тест. Различался только несущественный сдвиг будущего `exp`. Проверка обязательного `sub` сохранена, assertion не ослаблен.

Похожие по названию проверки оставлены, если различаются протокольный путь или контракт: authorization-code и refresh responses, отдельные claims при refresh, resource и realm roles, Guard и Middleware, HTTP UserInfo и token endpoint, публичные методы `KeycloakUser`, а также изолированные provider tests и Laravel/Testbench integration. Проверки callback replay и отдельное подтверждение удаления state также не дублируют друг друга.

Других доказанных поведенческих дублей не найдено. Не следует объединять независимые проверки в один data provider только ради сокращения строк: автономные runner не являются PHPUnit-набором, а отдельные результаты облегчают диагностику.

## Состав автономных runner

| Runner | Количество | Область проверки |
|---|---:|---|
| `tests/run.php` | 61 | Access/refresh/ID token, JWT claims, пользовательская модель и UserProvider |
| `tests/service-run.php` | 16 | OAuth state, сессия и построение URL |
| `tests/http-run.php` | 77 | OIDC Discovery, cache, token exchange/refresh, UserInfo и HTTP-ошибки |
| `tests/callback-run.php` | 12 | Callback, state, ошибки провайдера, обмен code и redirect |
| `tests/guard-run.php` | 33 | Guest/authenticated, идентичность, роли, credentials и очистка пользователя |
| `tests/middleware-run.php` | 7 | Проверки ролей any/all и запрет доступа гостю |
| `tests/provider-run.php` | 12 | Регистрация provider, guard, Gate, middleware, routes, config и facade |

Подробное назначение, точные имена и базовый статус каждого теста перечислены в [каталоге тестов](tests/TEST-CATALOG.md). Имена тестов намеренно оставлены на языке исходного кода, чтобы их можно было искать без перевода.

## Дополнительные интеграционные наборы

- **Guzzle 7 (4 проверки):** использует настоящий Guzzle 7 и PSR-7 с MockHandler. Проверяет контракт HTTP-клиента без обращения к Keycloak или внешней сети.
- **Laravel 12 / Testbench (15 проверок):** запускает реальные framework-компоненты, включая session-backed routes, middleware pipeline и изоляцию процессов. Это не доказывает совместимость пакета со всеми заявленными версиями Laravel.
- **Dependency-free runner:** используют небольшие doubles для Laravel/Guzzle. Проверяют логику классов и изолированные контракты, но не заменяют интеграционные тесты с реальным framework.

## Статусы тестов и политика XFAIL

- **PASS** — тест прошёл.
- **XFAIL** — тест выявил известный дефект и совпал с зарегистрированным fingerprint: runner, точное имя теста, класс исключения и фрагмент сообщения.
- **XPASS** — ранее ожидаемый отказ больше не воспроизводится. Runner завершится с ошибкой, пока результат не проверят и не удалят устаревшую запись XFAIL.
- **FAIL** — неожиданный сбой, несовпадение fingerprint, ошибка тестовой инфраструктуры или окружения.

Автономные XFAIL зарегистрированы в [ExpectedFailures.json](tests/ExpectedFailures.json). Для Laravel integration применяется аналогичная проверка ожидаемого PHPUnit assertion message. У Guzzle-набора нет ожидаемых отказов.

Нельзя регистрировать общий fingerprint, который скрывает новые сбои. Исправление реализации должно превратить соответствующий тест в PASS; после проверки удаляется только его конкретная запись XFAIL. Lint/setup/coverage ошибки не классифицируются как XFAIL.

## Предупреждения PHP

В `tests/guard-run.php` уровни PHP Warning/Notice преобразуются в `ErrorException` с учётом `error_reporting()`. Это не позволяет предупреждению остаться незамеченным за последующей проверкой.

На PHP 7.4 некоторые некорректные role claims вызывают warning; на PHP 8.2/8.4 соответствующие аргументы приводят к `TypeError`. Только четыре конкретных сценария гостя/неверной структуры ролей могут быть XFAIL при совпадении зарегистрированных типа и сообщения. Любое новое предупреждение или несовпадающий текст остаётся FAIL. Обработчик восстанавливается в `finally`.

## Покрытие кода

Xdebug наблюдает все 13 PHP-файлов в `src/`; наблюдаемое покрытие исполняемых строк составляет 100%. Это **не** означает полного покрытия ветвлений и путей:

| Метрика | PHP 7.4 / 8.2 | PHP 8.4 |
|---|---:|---:|
| Ветви (branch edges) | 77,38% | 74,78% |
| Множественные выходы (multi-exit edges) | 95,60% | 91,92% |
| Пути (paths) | 38,98% | 31,64% |

Пять методов с аннотацией `@codeCoverageIgnore` исключены из знаменателя исполняемых строк; их поведение отдельно проверяется тестами. Метрики информативны и не должны использоваться для ослабления assertions или искусственного добавления тестов ради процента.

Локальный сбор покрытия при установленном Xdebug:

```sh
mkdir -p /tmp/keycloak-coverage
for test_file in tests/run.php tests/service-run.php tests/http-run.php \
  tests/callback-run.php tests/guard-run.php tests/middleware-run.php \
  tests/provider-run.php; do
  snapshot="/tmp/keycloak-coverage/$(basename "$test_file" .php).ser"
  COVERAGE_OUTPUT="$snapshot" php \
    -d auto_prepend_file=tests/coverage-bootstrap.php "$test_file"
done
php tests/coverage-report.php /tmp/keycloak-coverage
```

## Подтверждённые ограничения и непокрытые контракты

1. **Проверка JWT-подписи отсутствует в production-коде.** Текущий валидатор декодирует payload, но не проверяет криптографическую подпись и не использует документированный статический ключ Realm. Отрицательные тесты фиксируют принятие unsigned/forged токенов. Положительный тест с настоящей RS256-подписью нельзя считать реализуемым до согласования контракта алгоритма и формата ключа.
2. **OAuth callback/state.** Тесты фиксируют обработку provider error до проверки state и отсутствие потребления state на некоторых терминальных путях callback.
3. **JWT claims.** Есть регрессии на обязательный `sub`, `iat`, `nbf`, типы и форму claims; часть требований пока не выполняется.
4. **Discovery и HTTP trust boundary.** Проверяются структура metadata, issuer, наличие и тип endpoint, HTTPS и обработка cache. Это не доказывает безопасность всех сетевых сценариев.
5. **Refresh/UserInfo.** Проверяются типы token response, rotation, сохранение session values, continuity ID Token и привязка UserInfo к subject.
6. **Guard.** Проверяются fail-closed роли, guest denial, типы role claims и очистка устаревшей identity; часть этих проверок остаётся XFAIL.
7. **Не заявленные функции.** PKCE, JWKS discovery/key rotation, token revocation и внешняя OpenID conformance не считаются покрытыми. Не добавляйте такие утверждения без отдельного согласования контракта и тестов.

## Совместимость и ограничения окружения

README пакета перечисляет Laravel 5.8 и 7–11, но текущая Laravel integration матрица использует Laravel 12/Testbench. Это не является доказательством совместимости со всеми версиями из README. Автономные doubles также не доказывают работу service-provider auto-discovery, реального AuthManager или session middleware во всех версиях Laravel.

GitHub Actions сообщает предупреждения о deprecation Node.js 20 для закреплённых major-версий actions. Runner принудительно использует Node.js 24; текущие jobs проходят. Обновление major-версий actions — отдельная задача обслуживания, не причина менять тестовые assertions.

## Правила ветки

- Работать только в `test/unit-baseline`.
- Разрешены тесты, test doubles/stubs, тестовая документация и CI-конфигурация.
- Запрещены изменения `src/`, production manifests и default branches.
- Не ослаблять security assertions ради зелёного CI.
- Дефекты, обнаруженные тестами, документировать; не исправлять production-код в этой ветке.
- Не создавать PR и не выполнять merge без отдельного запроса.
