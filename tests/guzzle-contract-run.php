<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';
require_once __DIR__ . '/TestFixtures.php';
require_once __DIR__ . '/IlluminateServiceStubs.php';
require_once __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
require_once __DIR__ . '/../src/Services/KeycloakService.php';

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\HandlerStack;
use Vizir\KeycloakWebGuard\Services\KeycloakService;

$passed = 0;
$failed = 0;

function guzzleContractTest(string $name, callable $callback): void
{
    global $passed, $failed;

    try {

        \Illuminate\Support\Facades\Cache::reset();
        session()->reset();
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

function guzzleContractClient(array $queue, array &$history): Client
{
    $stack = HandlerStack::create(new MockHandler($queue));
    $stack->push(Middleware::history($history));

    return new Client(['handler' => $stack]);
}

function guzzleContractDiscovery(): array
{
    return [
        'issuer' => 'https://identity.example/realms/test',
        'authorization_endpoint' => 'https://identity.example/realms/test/protocol/openid-connect/auth',
        'token_endpoint' => 'https://identity.example/realms/test/protocol/openid-connect/token',
        'userinfo_endpoint' => 'https://identity.example/realms/test/protocol/openid-connect/userinfo',
        'end_session_endpoint' => 'https://identity.example/realms/test/protocol/openid-connect/logout',
    ];
}

guzzleContractTest('real Guzzle client performs Discovery and authorization-code exchange', function (): void {
    $history = [];
    $client = guzzleContractClient([
        new Response(200, [], json_encode(guzzleContractDiscovery())),
        new Response(200, [], json_encode([
            'access_token' => 'opaque-access-token',
            'refresh_token' => 'opaque-refresh-token',
            'token_type' => 'Bearer',
        ])),
    ], $history);

    $service = new KeycloakService($client);
    $token = $service->getAccessToken('authorization-code');

    TestAssertions::same('opaque-access-token', $token['access_token'] ?? null);
    TestAssertions::same(2, count($history));
    TestAssertions::same('GET', $history[0]['request']->getMethod());
    TestAssertions::same('/realms/test/.well-known/openid-configuration', $history[0]['request']->getUri()->getPath());
    TestAssertions::same('POST', $history[1]['request']->getMethod());
    $form = [];
    parse_str((string) $history[1]['request']->getBody(), $form);
    TestAssertions::same('authorization_code', $form['grant_type'] ?? null);
    TestAssertions::same('authorization-code', $form['code'] ?? null);
});

guzzleContractTest('real Guzzle client sends the bearer token to UserInfo', function (): void {
    $history = [];
    $client = guzzleContractClient([
        new Response(200, [], json_encode(guzzleContractDiscovery())),
        new Response(200, [], json_encode(['sub' => 'user-123', 'name' => 'Test User'])),
    ], $history);

    $now = time();
    $credentials = [
        'access_token' => TestFixtures::unsignedJwt(['exp' => $now + 300], 'access-fixture'),
        'id_token' => TestFixtures::unsignedJwt([
            'exp' => $now + 300,
            'iss' => 'https://identity.example/realms/test',
            'aud' => 'web-client',
            'sub' => 'user-123',
        ], 'id-fixture'),
    ];

    $profile = (new KeycloakService($client))->getUserProfile($credentials);

    TestAssertions::same('user-123', $profile['sub'] ?? null);
    TestAssertions::same(2, count($history));
    TestAssertions::same('GET', $history[1]['request']->getMethod());
    TestAssertions::same('Bearer ' . $credentials['access_token'], $history[1]['request']->getHeaderLine('Authorization'));
    TestAssertions::same('', $history[1]['request']->getUri()->getQuery());
    TestAssertions::same(false, strpos((string) $history[1]['request']->getBody(), $credentials['access_token']) !== false);
});

guzzleContractTest('real Guzzle HTTP errors are caught at the token endpoint', function (): void {
    $history = [];
    $client = guzzleContractClient([
        new Response(200, [], json_encode(guzzleContractDiscovery())),
        new Response(503, [], 'upstream unavailable'),
    ], $history);

    $token = (new KeycloakService($client))->getAccessToken('authorization-code');

    TestAssertions::same([], $token);
    TestAssertions::same(2, count($history));
    TestAssertions::same(503, $history[1]['response']->getStatusCode());
});

guzzleContractTest('real Guzzle connection errors are translated at Discovery', function (): void {
    $history = [];
    $request = new Request('GET', 'https://identity.example/realms/test/.well-known/openid-configuration');
    $client = guzzleContractClient([
        new ConnectException('connection unavailable', $request),
    ], $history);

    $thrown = null;
    try {
        (new KeycloakService($client))->getAccessToken('authorization-code');
    } catch (Exception $exception) {
        $thrown = $exception;
    }

    TestAssertions::same(true, $thrown instanceof Exception);
    TestAssertions::same(true, strpos($thrown->getMessage(), 'It was not possible to load OpenId configuration') !== false);
    TestAssertions::same(1, count($history));
});

TestReporter::summary('Guzzle contract', $passed, $failed);
exit(\\TestReporter::exitCode());
