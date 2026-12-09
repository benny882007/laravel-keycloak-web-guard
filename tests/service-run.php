<?php

require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';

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
        \Illuminate\Support\Facades\Cache::reset();
        $callback();
                    $status = \\TestReporter::passed($name);
        } catch (\\Throwable $exception) {
            $status = \\TestReporter::failed($name, $exception);
        }

        if ($status === 'PASS' || $status === 'XFAIL') {
            $passed++;
        } else {
            $failed++;
        }
}

function serviceAssertSame($expected, $actual, string $message = ''): void
{
    TestAssertions::same($expected, $actual, $message);
}

function newKeycloakService(): KeycloakService
{
    return new KeycloakService(new class implements \GuzzleHttp\ClientInterface {
    });
}

serviceTest('preserves constructor configuration supplied by a subclass', function (): void {
    $service = new class(new class implements \GuzzleHttp\ClientInterface {}) extends KeycloakService {
        protected $baseUrl = 'https://configured.example/';
        protected $realm = 'configured-realm';
        protected $clientId = 'configured-client';
        protected $clientSecret = 'configured-secret';
        protected $cacheOpenid = true;
        protected $callbackUrl = 'https://application.example/custom-callback';
        protected $redirectLogout = 'https://application.example/after-logout';
    };
    $expected = [
        'baseUrl' => 'https://configured.example/',
        'realm' => 'configured-realm',
        'clientId' => 'configured-client',
        'clientSecret' => 'configured-secret',
        'cacheOpenid' => true,
        'callbackUrl' => 'https://application.example/custom-callback',
        'redirectLogout' => 'https://application.example/after-logout',
    ];
    foreach ($expected as $name => $value) {
        $property = new ReflectionProperty(KeycloakService::class, $name);
        $property->setAccessible(true);
        serviceAssertSame($value, $property->getValue($service), 'Unexpected constructor override for ' . $name);
    }
});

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

serviceTest('decodes percent-encoded existing query keys before merging supplied parameters', function (): void {
    $service = newKeycloakService();

    serviceAssertSame(
        'https://identity.example/authorize?client_id=web-client',
        $service->buildUrl('https://identity.example/authorize?%63lient_id=old', [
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

serviceTest('builds a relative URL without requiring an authority', function (): void {
    $service = newKeycloakService();
    serviceAssertSame('/authorize?client_id=web-client', $service->buildUrl('/authorize?', ['client_id' => 'web-client']));
});

serviceTest('defaults a scheme-less authority URL to HTTPS', function (): void {
    $service = newKeycloakService();
    serviceAssertSame('https://identity.example/authorize?client_id=web-client', $service->buildUrl('//identity.example/authorize', ['client_id' => 'web-client']));
});

serviceTest('builds an absolute URL without a path', function (): void {
    $service = newKeycloakService();
    serviceAssertSame('https://identity.example?client_id=web-client', $service->buildUrl('https://identity.example', ['client_id' => 'web-client']));
});

serviceTest('skips existing query fragments without an equals sign', function (): void {
    $service = newKeycloakService();
    serviceAssertSame('https://identity.example/authorize?prompt=none&client_id=web-client', $service->buildUrl('https://identity.example/authorize?flag&prompt=none', ['client_id' => 'web-client']));
});

serviceTest('preserves equals signs inside existing query values', function (): void {
    $service = newKeycloakService();
    serviceAssertSame(
        'https://identity.example/authorize?next=a%3Db&prompt=none&client_id=web-client',
        $service->buildUrl('https://identity.example/authorize?next=a=b&prompt=none', ['client_id' => 'web-client'])
    );
});

\TestReporter::summary('Service', $passed, $failed);
exit(\\TestReporter::exitCode());
