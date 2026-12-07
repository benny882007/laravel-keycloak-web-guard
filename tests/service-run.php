<?php

require __DIR__ . '/IlluminateServiceStubs.php';
require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
require __DIR__ . '/../src/Services/KeycloakService.php';

use Vizir\KeycloakWebGuard\Services\KeycloakService;

$passed = 0;
$failed = 0;

function serviceTest(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        session()->reset();
        \\Illuminate\\Support\\Facades\\Cache::reset();
        $callback();
        $passed++;
        echo "PASS: {$name}\n";
    } catch (Throwable $exception) {
        $failed++;
        echo "FAIL: {$name} — {$exception->getMessage()}\n";
    }
}

function serviceAssertSame($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message ?: 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function newKeycloakService(): KeycloakService
{
    return new KeycloakService(new class implements \GuzzleHttp\ClientInterface {
    });
}

serviceTest('saves generated state in session', function (): void {
    $service = newKeycloakService();
    $service->saveState();

    $state = session()->get(KeycloakService::KEYCLOAK_SESSION_STATE);
    serviceAssertSame(true, is_string($state) && strlen($state) === 32);
});

serviceTest('validates the state saved in session', function (): void {
    $service = newKeycloakService();
    $service->saveState();

    $state = session()->get(KeycloakService::KEYCLOAK_SESSION_STATE);
    serviceAssertSame(true, $service->validateState($state));
});

serviceTest('rejects an empty callback state', function (): void {
    $service = newKeycloakService();
    $service->saveState();

    serviceAssertSame(false, $service->validateState(''));
});

serviceTest('rejects a callback state that differs from the session state', function (): void {
    $service = newKeycloakService();
    $service->saveState();

    serviceAssertSame(false, $service->validateState('not-the-session-state'));
});

serviceTest('rejects validation when no state was saved', function (): void {
    session()->forget(KeycloakService::KEYCLOAK_SESSION_STATE);
    $service = newKeycloakService();

    serviceAssertSame(false, $service->validateState('some-state'));
});

serviceTest('forgets state from session', function (): void {
    $service = newKeycloakService();
    $service->saveState();
    $service->forgetState();

    serviceAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION_STATE));
});

serviceTest('builds an absolute URL with query parameters', function (): void {
    $service = newKeycloakService();

    serviceAssertSame(
        'https://identity.example/authorize?client_id=web-client&response_type=code',
        $service->buildUrl('https://identity.example/authorize', [
            'client_id' => 'web-client',
            'response_type' => 'code',
        ])
    );
});

serviceTest('preserves existing query parameters and lets supplied values override them', function (): void {
    $service = newKeycloakService();

    serviceAssertSame(
        'https://identity.example/authorize?prompt=none&client_id=web-client',
        $service->buildUrl('https://identity.example/authorize?prompt=none&client_id=old', [
            'client_id' => 'web-client',
        ])
    );
});

serviceTest('preserves the port of an absolute endpoint URL', function (): void {
    $service = newKeycloakService();

    serviceAssertSame(
        'https://identity.example:8443/authorize?client_id=web-client',
        $service->buildUrl('https://identity.example:8443/authorize', ['client_id' => 'web-client'])
    );
});

echo "\nService result: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
