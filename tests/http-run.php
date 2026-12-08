<?php

require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';
require_once __DIR__ . '/TestFixtures.php';

require __DIR__ . '/IlluminateServiceStubs.php';
require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
require __DIR__ . '/../src/Services/KeycloakService.php';

use Vizir\KeycloakWebGuard\Services\KeycloakService;

class FakeKeycloakBody
{
    private $content;

    public function __construct($content)
    {
        $this->content = $content;
    }

    public function getContents()
    {
        return $this->content;
    }
}

class FakeKeycloakResponse
{
    private $status;
    private $body;

    public function __construct($status, $body)
    {
        $this->status = $status;
        $this->body = new FakeKeycloakBody($body);
    }

    public function getStatusCode()
    {
        return $this->status;
    }

    public function getBody()
    {
        return $this->body;
    }
}

class FakeKeycloakHttpException extends RuntimeException implements \GuzzleHttp\Exception\GuzzleException
{
}


class FakeKeycloakHttpExceptionWithResponse extends RuntimeException implements \GuzzleHttp\Exception\GuzzleException
{
    private $response;

    public function __construct($response)
    {
        $this->response = $response;
    }

    public function getResponse()
    {
        return $this->response;
    }
}

class FakeKeycloakHttpExceptionWithRequest extends FakeKeycloakHttpExceptionWithResponse
{
    public function getRequest()
    {
        return 'fake-request';
    }
}

class ConfiguredLogoutKeycloakService extends KeycloakService
{
    protected $redirectLogout = 'https://application.example/custom-logout';

    public function __construct(FakeKeycloakHttpClient $client)
    {
        parent::__construct($client);
    }
}

class ClientSecretKeycloakService extends KeycloakService
{
    protected $clientSecret = 'configured-secret';

    public function __construct(FakeKeycloakHttpClient $client)
    {
        parent::__construct($client);
    }
}

class FakeKeycloakHttpClient implements \GuzzleHttp\ClientInterface
{
    public $queue = [];
    public $requests = [];

    public function __construct(array $queue = [])
    {
        $this->queue = $queue;
    }

    public function request($method, $url, array $options = [])
    {
        $this->requests[] = [$method, $url, $options];

        if (empty($this->queue)) {
            throw new RuntimeException('Unexpected HTTP request');
        }

        $next = array_shift($this->queue);

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }
}

$passed = 0;
$failed = 0;

function httpTest(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        \Illuminate\Support\Facades\Cache::reset();
        session()->reset();
        $callback();
        $passed++;
        \TestReporter::passed($name);
    } catch (Throwable $exception) {
        $failed++;
        \TestReporter::failed($name, $exception);
    }
}

function httpAssertSame($expected, $actual, string $message = ''): void
{
    TestAssertions::same($expected, $actual, $message);
}

function httpService(FakeKeycloakHttpClient $client): KeycloakService
{
    return new KeycloakService($client);
}

function httpAssertRefreshRejectsChangedIdTokenClaims(array $originalClaims, array $refreshedClaims, string $refreshToken): void
{
    $baseClaims = [
        'exp' => time() + 300,
        'iat' => time() - 60,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ];
    $originalIdToken = httpJwt(array_merge($baseClaims, $originalClaims));
    $refreshedIdToken = httpJwt(array_merge($baseClaims, ['iat' => time()], $refreshedClaims));

    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = $originalIdToken;

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'refreshed-claims-access',
            'token_type' => 'Bearer',
            'id_token' => $refreshedIdToken,
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => $refreshedClaims['sub'] ?? 'user-123',
            'email' => 'must-not-accept-invalid-refreshed-id-token@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => $refreshToken,
    ])));
}


class CachedKeycloakService extends KeycloakService
{
    public function __construct(FakeKeycloakHttpClient $client)
    {
        $this->cacheOpenid = true;
        parent::__construct($client);
    }
}

function discoveryResponse(): FakeKeycloakResponse
{
    return new FakeKeycloakResponse(200, json_encode([
        'token_endpoint' => 'https://identity.example/token',
        'issuer' => 'https://identity.example/realms/test',
        'userinfo_endpoint' => 'https://identity.example/userinfo',
    ]));
}


httpTest('builds login and registration URLs from the Discovery authorization endpoint', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'authorization_endpoint' => 'https://identity.example/auth',
        ])),
    ]);
    $service = httpService($client);

    $loginUrl = $service->getLoginUrl();
    httpAssertSame(true, strpos($loginUrl, 'https://identity.example/auth?') === 0);
    parse_str(parse_url($loginUrl, PHP_URL_QUERY), $loginQuery);
    httpAssertSame('web-client', $loginQuery['client_id'] ?? null);
    httpAssertSame('code', $loginQuery['response_type'] ?? null);
    httpAssertSame('openid', $loginQuery['scope'] ?? null);
    httpAssertSame(true, is_string($loginQuery['state'] ?? null) && strlen($loginQuery['state']) === 32);

    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'authorization_endpoint' => 'https://identity.example/auth',
        ])),
    ]);
    $service = httpService($client);
    httpAssertSame(true, strpos($service->getRegisterUrl(), 'https://identity.example/registrations?') === 0);
});

httpTest('builds logout URL with the default redirect and stored ID token', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'end_session_endpoint' => 'https://identity.example/logout',
        ])),
    ]);
    $service = httpService($client);
    $service->saveToken(['id_token' => 'id-token']);

    $url = $service->getLogoutUrl();
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    httpAssertSame('https://application.example/', $query['post_logout_redirect_uri'] ?? null);
    httpAssertSame('id-token', $query['id_token_hint'] ?? null);
});

httpTest('builds logout URL with a configured redirect and no ID token', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'end_session_endpoint' => 'https://identity.example/logout',
        ])),
    ]);
    $service = new ConfiguredLogoutKeycloakService($client);

    $url = $service->getLogoutUrl();
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    httpAssertSame(['client_id' => 'web-client'], $query);
});


httpTest('uses a configured post-logout redirect with a stored ID token', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'end_session_endpoint' => 'https://identity.example/logout',
        ])),
    ]);
    $service = new ConfiguredLogoutKeycloakService($client);
    $service->saveToken(['id_token' => 'custom-id-token']);

    $url = $service->getLogoutUrl();
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    httpAssertSame('https://application.example/custom-logout', $query['post_logout_redirect_uri'] ?? null);
    httpAssertSame('custom-id-token', $query['id_token_hint'] ?? null);
});

httpTest('includes the configured client secret in authorization token exchange', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode(['access_token' => 'secret-client-access', 'token_type' => 'Bearer'])),
    ]);
    $service = new ClientSecretKeycloakService($client);

    httpAssertSame(['access_token' => 'secret-client-access', 'token_type' => 'Bearer'], $service->getAccessToken('authorization-code'));
    httpAssertSame('configured-secret', $client->requests[1][2]['form_params']['client_secret'] ?? null);
});

httpTest('includes the configured client secret in refresh and invalidation requests', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode(['access_token' => 'refreshed-access', 'token_type' => 'Bearer'])),
    ]);
    $service = new ClientSecretKeycloakService($client);
    httpAssertSame(['access_token' => 'refreshed-access', 'token_type' => 'Bearer'], $service->refreshAccessToken(['refresh_token' => 'refresh-value']));
    httpAssertSame('configured-secret', $client->requests[1][2]['form_params']['client_secret'] ?? null);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(204, ''),
    ]);
    $service = new ClientSecretKeycloakService($client);
    httpAssertSame(true, $service->invalidateRefreshToken('refresh-value'));
    httpAssertSame('configured-secret', $client->requests[1][2]['form_params']['client_secret'] ?? null);
});

httpTest('logs Guzzle errors with a response when the exception has no request accessor', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpExceptionWithResponse(new FakeKeycloakResponse(400, '{"error":"invalid_grant"}')),
    ]);
    $service = httpService($client);
    httpAssertSame([], $service->getAccessToken('authorization-code'));
});

httpTest('logs Guzzle errors with both request and response details', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpExceptionWithRequest(new FakeKeycloakResponse(400, '{"error":"invalid_grant"}')),
    ]);
    $service = httpService($client);
    httpAssertSame([], $service->getAccessToken('authorization-code'));
});

httpTest('rejects malformed OpenID discovery JSON before token exchange', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, 'not-json'),
        new FakeKeycloakResponse(200, json_encode(['access_token' => 'unexpected'])),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
});

httpTest('rejects non-200 OpenID discovery responses before token exchange', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(503, '{"error":"unavailable"}'),
        new FakeKeycloakResponse(200, json_encode(['access_token' => 'unexpected'])),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
});

httpTest('rejects discovery documents without a token endpoint', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'issuer' => 'https://identity.example/realms/test',
        ])),
        new FakeKeycloakResponse(200, json_encode(['access_token' => 'unexpected'])),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
});

httpTest('rejects an insecure HTTP token endpoint before token exchange', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => 'http://identity.example/token',
            'issuer' => 'https://identity.example/realms/test',
            'userinfo_endpoint' => 'https://identity.example/userinfo',
        ])),
        new FakeKeycloakResponse(200, '{"access_token":"must-not-be-requested"}'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
    httpAssertSame('GET', $client->requests[0][0]);
});

httpTest('rejects a relative token endpoint before token exchange', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => '/token',
            'issuer' => 'https://identity.example/realms/test',
            'userinfo_endpoint' => 'https://identity.example/userinfo',
        ])),
        new FakeKeycloakResponse(200, '{"access_token":"must-not-be-requested"}'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
});

httpTest('rejects an insecure HTTP UserInfo endpoint before profile retrieval', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => 'https://identity.example/token',
            'issuer' => 'https://identity.example/realms/test',
            'userinfo_endpoint' => 'http://identity.example/userinfo',
        ])),
        new FakeKeycloakResponse(200, '{"sub":"user-123","email":"untrusted@example.test"}'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
    httpAssertSame(1, count($client->requests));
    httpAssertSame('GET', $client->requests[0][0]);
});

httpTest('loads discovery configuration on a cache miss and stores it', function (): void {
    \Illuminate\Support\Facades\Cache::reset();
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"cached-miss-access"}'),
    ]);

    $token = (new CachedKeycloakService($client))->getAccessToken('auth-code');

    httpAssertSame('cached-miss-access', $token['access_token'] ?? null);
    httpAssertSame(2, count($client->requests));
    httpAssertSame('GET', $client->requests[0][0]);
    httpAssertSame(1, count(\Illuminate\Support\Facades\Cache::$puts));
});

httpTest('reuses cached discovery configuration without another discovery request', function (): void {
    \Illuminate\Support\Facades\Cache::reset();
    $firstClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"first-access"}'),
    ]);
    (new CachedKeycloakService($firstClient))->getAccessToken('first-code');

    $secondClient = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, '{"access_token":"second-access"}'),
    ]);
    $token = (new CachedKeycloakService($secondClient))->getAccessToken('second-code');

    httpAssertSame('second-access', $token['access_token'] ?? null);
    httpAssertSame(1, count($secondClient->requests));
    httpAssertSame('POST', $secondClient->requests[0][0]);
    httpAssertSame(1, count(\Illuminate\Support\Facades\Cache::$puts));
});

httpTest('does not reuse cached Discovery data across different realms', function (): void {
    \Illuminate\Support\Facades\Cache::reset();

    $firstClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"first-realm-access"}'),
    ]);
    (new CachedKeycloakService($firstClient))->getAccessToken('first-code');

    $secondClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"second-realm-access"}'),
    ]);
    $secondService = new class($secondClient) extends CachedKeycloakService {
        protected $realm = 'different-realm';
    };

    $token = $secondService->getAccessToken('second-code');

    httpAssertSame('second-realm-access', $token['access_token'] ?? null);
    httpAssertSame(['GET', 'POST'], array_column($secondClient->requests, 0));
    httpAssertSame(
        'https://identity.example/realms/different-realm/.well-known/openid-configuration',
        $secondClient->requests[0][1]
    );
    httpAssertSame(2, count(\Illuminate\Support\Facades\Cache::$puts));
});

httpTest('does not reuse cached Discovery data across different base URLs', function (): void {
    $firstClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"first-base-access"}'),
    ]);
    (new CachedKeycloakService($firstClient))->getAccessToken('first-code');

    $secondClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"second-base-access"}'),
    ]);
    $secondService = new class($secondClient) extends CachedKeycloakService {
        public function __construct(FakeKeycloakHttpClient $client)
        {
            $this->baseUrl = 'https://alternate.example';
            parent::__construct($client);
        }
    };
    $token = $secondService->getAccessToken('second-code');

    httpAssertSame('second-base-access', $token['access_token'] ?? null);
    httpAssertSame(2, count($secondClient->requests));
    httpAssertSame(
        'https://alternate.example/realms/test/.well-known/openid-configuration',
        $secondClient->requests[0][1]
    );
});


httpTest('does not read or write shared discovery cache when caching is disabled', function (): void {
    \Illuminate\Support\Facades\Cache::reset();

    $firstClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"first-access"}'),
    ]);
    $firstToken = httpService($firstClient)->getAccessToken('first-code');

    $secondClient = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"second-access"}'),
    ]);
    $secondToken = httpService($secondClient)->getAccessToken('second-code');

    httpAssertSame('first-access', $firstToken['access_token'] ?? null);
    httpAssertSame('second-access', $secondToken['access_token'] ?? null);
    httpAssertSame(['GET', 'POST'], array_column($firstClient->requests, 0));
    httpAssertSame(['GET', 'POST'], array_column($secondClient->requests, 0));
    httpAssertSame([], \Illuminate\Support\Facades\Cache::$gets);
    httpAssertSame([], \Illuminate\Support\Facades\Cache::$puts);
});

httpTest('wraps discovery transport failures and stops before token exchange', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakHttpException('discovery connection failed'),
    ]);

    $thrown = false;
    try {
        httpService($client)->getAccessToken('auth-code');
    } catch (Exception $exception) {
        $thrown = strpos($exception->getMessage(), 'load OpenId configuration') !== false;
    }

    httpAssertSame(true, $thrown);
    httpAssertSame(1, count($client->requests));
    httpAssertSame('GET', $client->requests[0][0]);
    httpAssertSame(
        'https://identity.example/realms/test/.well-known/openid-configuration',
        $client->requests[0][1]
    );
});

httpTest('exchanges an authorization code and sends expected form fields', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'access-value',
            'token_type' => 'Bearer',
            'refresh_token' => 'refresh-value',
            'id_token' => 'id-value',
            'expires_in' => 300,
        ])),
    ]);

    $token = httpService($client)->getAccessToken('auth-code');

    httpAssertSame('access-value', $token['access_token'] ?? null);
    httpAssertSame('refresh-value', $token['refresh_token'] ?? null);
    httpAssertSame(2, count($client->requests));
    httpAssertSame('GET', $client->requests[0][0]);
    httpAssertSame('POST', $client->requests[1][0]);
    httpAssertSame('auth-code', $client->requests[1][2]['form_params']['code'] ?? null);
    httpAssertSame('authorization_code', $client->requests[1][2]['form_params']['grant_type'] ?? null);
    httpAssertSame('web-client', $client->requests[1][2]['form_params']['client_id'] ?? null);
});

httpTest('returns an empty token result for a non-200 token response', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(400, '{"error":"invalid_grant"}'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('expired-code'));
});

httpTest('returns an empty token result when the token endpoint throws a Guzzle exception', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpException('connection failed'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
});

httpTest('returns an empty result when the authorization response is malformed JSON', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'not-json'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
});

httpTest('does not make an HTTP request when refresh token is empty', function (): void {
    $client = new FakeKeycloakHttpClient();

    httpAssertSame([], httpService($client)->refreshAccessToken([]));
    httpAssertSame(0, count($client->requests));
});

httpTest('refreshes an access token and sends refresh grant fields', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'new-access',
            'token_type' => 'Bearer',
            'refresh_token' => 'new-refresh',
            'expires_in' => 600,
        ])),
    ]);

    $token = httpService($client)->refreshAccessToken(['refresh_token' => 'old-refresh']);

    httpAssertSame('new-access', $token['access_token'] ?? null);
    httpAssertSame('refresh_token', $client->requests[1][2]['form_params']['grant_type'] ?? null);
    httpAssertSame('old-refresh', $client->requests[1][2]['form_params']['refresh_token'] ?? null);
});

httpTest('returns an empty result for a non-200 refresh-token response', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(400, '{"error":"invalid_grant"}'),
    ]);

    httpAssertSame([], httpService($client)->refreshAccessToken(['refresh_token' => 'old-refresh']));
});

httpTest('returns an empty result for malformed refresh-token JSON', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'not-json'),
    ]);

    httpAssertSame([], httpService($client)->refreshAccessToken(['refresh_token' => 'old-refresh']));
});

httpTest('returns an empty result when refresh-token JSON is not an object', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'true'),
    ]);

    httpAssertSame([], httpService($client)->refreshAccessToken(['refresh_token' => 'old-refresh']));
});

httpTest('rejects refresh-token responses without a replacement access token', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode(['refresh_token' => 'rotated-refresh'])),
    ]);

    httpAssertSame([], httpService($client)->refreshAccessToken(['refresh_token' => 'old-refresh']));
});

httpTest('returns an empty result when refresh-token request throws a Guzzle exception', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpException('refresh connection failed'),
    ]);

    httpAssertSame([], httpService($client)->refreshAccessToken(['refresh_token' => 'old-refresh']));
});

httpTest('returns true when refresh-token invalidation receives HTTP 204', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(204, ''),
    ]);

    httpAssertSame(true, httpService($client)->invalidateRefreshToken('refresh-value'));
    httpAssertSame(2, count($client->requests));
    httpAssertSame('POST', $client->requests[1][0]);
    httpAssertSame('refresh-value', $client->requests[1][2]['form_params']['refresh_token'] ?? null);
});

httpTest('returns false when refresh-token invalidation is not accepted', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, ''),
    ]);

    httpAssertSame(false, httpService($client)->invalidateRefreshToken('refresh-value'));
});

httpTest('returns false when refresh-token invalidation receives a Guzzle exception', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpException('connection failed'),
    ]);

    httpAssertSame(false, httpService($client)->invalidateRefreshToken('refresh-value'));
});


function httpJwt(array $claims): string
{
    return TestFixtures::unsignedJwt($claims, 'unverified-signature');
}

function userInfoToken(string $subject): array
{
    return [
        'access_token' => 'access-value',
        'id_token' => httpJwt([
            'exp' => time() + 300,
            'iss' => 'https://identity.example/realms/test',
            'aud' => 'web-client',
            'sub' => $subject,
        ]),
    ];
}


httpTest('does not refresh an unexpired access token when a refresh token is present', function (): void {
    $credentials = userInfoToken('user-123');
    $credentials['access_token'] = httpJwt(['exp' => time() + 300]);
    $credentials['refresh_token'] = 'still-valid-refresh';
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'unexpired@example.test',
        ])),
    ]);

    $profile = httpService($client)->getUserProfile($credentials);
    httpAssertSame('unexpired@example.test', $profile['email'] ?? null);
    httpAssertSame(2, count($client->requests));
    httpAssertSame('GET', $client->requests[1][0]);
});

httpTest('does not attempt refresh when credentials have no access token', function (): void {
    $credentials = userInfoToken('user-123');
    unset($credentials['access_token']);
    $credentials['refresh_token'] = 'refresh-without-access';
    $client = new FakeKeycloakHttpClient();

    httpAssertSame([], httpService($client)->getUserProfile($credentials));
    httpAssertSame(0, count($client->requests));
});

httpTest('does not attempt refresh when an expired access token has no refresh token', function (): void {
    $credentials = userInfoToken('user-123');
    $credentials['access_token'] = httpJwt(['exp' => time() - 60]);
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'without-refresh@example.test',
        ])),
    ]);

    $profile = httpService($client)->getUserProfile($credentials);

    httpAssertSame('without-refresh@example.test', $profile['email'] ?? null);
    httpAssertSame(['GET', 'GET'], array_column($client->requests, 0));
    httpAssertSame('Bearer ' . $credentials['access_token'], $client->requests[1][2]['headers']['Authorization'] ?? null);
});

httpTest('rejects non-array user credentials before making an HTTP request', function (): void {
    $client = new FakeKeycloakHttpClient();
    httpAssertSame([], httpService($client)->getUserProfile('not-an-array'));
    httpAssertSame(0, count($client->requests));
});

httpTest('preserves the existing refresh token when a successful refresh response omits rotation', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'replacement-access',
            'token_type' => 'Bearer',
            'id_token' => $expired['id_token'],
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'refreshed-without-rotation@example.test',
        ])),
    ]);

    $profile = httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'existing-refresh',
    ]));

    httpAssertSame('refreshed-without-rotation@example.test', $profile['email'] ?? null);
    httpAssertSame('Bearer replacement-access', $client->requests[2][2]['headers']['Authorization'] ?? null);
    httpAssertSame('existing-refresh', session()->get(KeycloakService::KEYCLOAK_SESSION)['refresh_token'] ?? null);
});

httpTest('preserves the originally granted scope when a refresh response omits scope', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['scope'] = 'openid profile email';
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'scope-preserving-access',
            'token_type' => 'Bearer',
            'id_token' => $expired['id_token'],
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'scope-preserved@example.test',
        ])),
    ]);

    httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'scope-refresh',
    ]));

    httpAssertSame(
        'openid profile email',
        session()->get(KeycloakService::KEYCLOAK_SESSION)['scope'] ?? null
    );
});

httpTest('uses the replacement scope when a refresh response explicitly returns one', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['scope'] = 'openid profile email';
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'reduced-scope-access',
            'token_type' => 'Bearer',
            'scope' => 'openid profile',
            'id_token' => $expired['id_token'],
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'replacement-scope@example.test',
        ])),
    ]);

    httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'scope-replacement-refresh',
    ]));

    httpAssertSame(
        'openid profile',
        session()->get(KeycloakService::KEYCLOAK_SESSION)['scope'] ?? null
    );
});

httpTest('rejects a successful refresh response without the required token type', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'missing-type-access',
            'id_token' => $expired['id_token'],
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'must-not-be-requested@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'missing-type-refresh',
    ])));
    httpAssertSame(2, count($client->requests));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
});

httpTest('rejects a successful refresh response with a non-string token type', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'malformed-type-refresh-access',
            'token_type' => ['Bearer'],
            'id_token' => $expired['id_token'],
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'must-not-be-requested@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'malformed-type-refresh',
    ])));
    httpAssertSame(2, count($client->requests));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
});

httpTest('rejects a successful refresh response with a non-string refresh token', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'malformed-refresh-token-access',
            'token_type' => 'Bearer',
            'refresh_token' => ['not-a-token'],
            'id_token' => $expired['id_token'],
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'must-not-be-requested@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'old-refresh-token',
    ])));
    httpAssertSame(2, count($client->requests));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
});

httpTest('retains the current ID token when a successful OIDC refresh response omits it', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $originalIdToken = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);
    $expired['id_token'] = $originalIdToken;

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'id-token-omitted-access',
            'token_type' => 'Bearer',
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'retained-id-token@example.test',
        ])),
    ]);

    $profile = httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'id-token-omitted-refresh',
    ]));

    httpAssertSame('retained-id-token@example.test', $profile['email'] ?? null);
    httpAssertSame('Bearer id-token-omitted-access', $client->requests[2][2]['headers']['Authorization'] ?? null);
    httpAssertSame(
        $originalIdToken,
        session()->get(KeycloakService::KEYCLOAK_SESSION)['id_token'] ?? null
    );
});

httpTest('rejects a refreshed ID token whose subject differs from the original ID token', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iat' => time() - 60,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $replacementIdToken = httpJwt([
        'exp' => time() + 300,
        'iat' => time(),
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-456',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'changed-subject-access',
            'token_type' => 'Bearer',
            'id_token' => $replacementIdToken,
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-456',
            'email' => 'must-not-switch-account@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'changed-subject-refresh',
    ])));
});

httpTest('rejects a refreshed ID token whose issued-at time is not the refresh issuance time', function (): void {
    $oldIat = time() - 600;
    httpAssertRefreshRejectsChangedIdTokenClaims(
        ['iat' => $oldIat],
        ['iat' => $oldIat],
        'old-iat-refresh'
    );
});

httpTest('rejects a refreshed ID token whose audience differs from the original ID token', function (): void {
    httpAssertRefreshRejectsChangedIdTokenClaims(
        ['aud' => 'web-client'],
        ['aud' => ['web-client', 'another-client'], 'azp' => 'web-client'],
        'changed-audience-refresh'
    );
});

httpTest('rejects a refreshed ID token whose auth_time differs from the original authentication', function (): void {
    httpAssertRefreshRejectsChangedIdTokenClaims(
        ['auth_time' => time() - 3600],
        ['auth_time' => time() - 60],
        'changed-auth-time-refresh'
    );
});

httpTest('rejects a refreshed ID token whose nonce differs from the original ID token', function (): void {
    httpAssertRefreshRejectsChangedIdTokenClaims(
        ['nonce' => 'original-refresh-nonce'],
        ['nonce' => 'different-refresh-nonce'],
        'changed-nonce-refresh'
    );
});

httpTest('refreshes an expired session token, persists the replacement and uses it for UserInfo', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);
    $replacement = userInfoToken('user-123');
    $replacement['access_token'] = 'new-access';
    $replacement['token_type'] = 'Bearer';
    $replacement['refresh_token'] = 'rotated-refresh';

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode($replacement)),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'refreshed@example.test',
        ])),
    ]);

    $profile = httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'old-refresh',
    ]));

    httpAssertSame('refreshed@example.test', $profile['email'] ?? null);
    httpAssertSame('refresh_token', $client->requests[1][2]['form_params']['grant_type'] ?? null);
    httpAssertSame('rotated-refresh', session()->get(KeycloakService::KEYCLOAK_SESSION)['refresh_token'] ?? null);
    httpAssertSame('GET', $client->requests[2][0]);
    httpAssertSame('Bearer new-access', $client->requests[2][2]['headers']['Authorization'] ?? null);
});

httpTest('clears the stored session token when refresh fails', function (): void {
    session()->put(KeycloakService::KEYCLOAK_SESSION, ['access_token' => 'stale']);

    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(400, '{"error":"invalid_grant"}'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'revoked-refresh',
    ])));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
});

httpTest('clears refreshed session credentials when the replacement ID Token is invalid', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['refresh_token'] = 'old-refresh';
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);
    session()->put(KeycloakService::KEYCLOAK_SESSION, $expired);

    $replacement = userInfoToken('user-123');
    $replacement['access_token'] = 'refreshed-access';
    $replacement['refresh_token'] = 'rotated-refresh';
    $replacement['token_type'] = 'Bearer';
    $replacement['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://attacker.example/realms/other',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode($replacement)),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile($expired));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
    httpAssertSame(2, count($client->requests));
});

httpTest('clears refreshed session credentials when UserInfo retrieval fails', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    $expired['refresh_token'] = 'old-refresh';
    $expired['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://identity.example/realms/test',
        'aud' => 'web-client',
        'sub' => 'user-123',
    ]);
    session()->put(KeycloakService::KEYCLOAK_SESSION, $expired);

    $replacement = userInfoToken('user-123');
    $replacement['access_token'] = 'refreshed-access';
    $replacement['refresh_token'] = 'rotated-refresh';
    $replacement['token_type'] = 'Bearer';

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode($replacement)),
        new FakeKeycloakResponse(503, '{"error":"temporarily_unavailable"}'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile($expired));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
    httpAssertSame(3, count($client->requests));
});

httpTest('returns UserInfo when its subject matches the ID token subject', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'user@example.test',
        ])),
    ]);

    $profile = httpService($client)->getUserProfile(userInfoToken('user-123'));

    httpAssertSame('user-123', $profile['sub'] ?? null);
    httpAssertSame('user@example.test', $profile['email'] ?? null);
    httpAssertSame('GET', $client->requests[1][0]);
    httpAssertSame('Bearer access-value', $client->requests[1][2]['headers']['Authorization'] ?? null);
});

httpTest('rejects UserInfo when its subject differs from the ID token subject', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'attacker-controlled-subject',
            'email' => 'attacker@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('expected-user')));
});

httpTest('rejects a non-200 UserInfo response', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(401, '{"error":"invalid_token"}'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});

httpTest('returns an empty profile for malformed UserInfo JSON', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'not-json'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});

httpTest('rejects a scalar UserInfo JSON response', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'true'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});

httpTest('rejects UserInfo responses without a subject', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode(['email' => 'user@example.test'])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});

httpTest('rejects UserInfo responses with an empty subject', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => '',
            'email' => 'user@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});

httpTest('rejects UserInfo responses with a non-string subject', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 123,
            'email' => 'user@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});

httpTest('returns an empty profile when the UserInfo request throws a Guzzle exception', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpException('userinfo connection failed'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
});


httpTest('rejects a scalar OpenID discovery document', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, 'true'),
        new FakeKeycloakResponse(200, '{"access_token":"unexpected"}'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
});

httpTest('rejects a discovery document with a non-string token endpoint', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => ['https://identity.example/token'],
            'issuer' => 'https://identity.example/realms/test',
        ])),
        new FakeKeycloakResponse(200, '{"access_token":"unexpected"}'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
    httpAssertSame(1, count($client->requests));
});

httpTest('rejects a Discovery issuer that does not match the configured realm', function (): void {
    $token = userInfoToken('subject-123');
    $token['id_token'] = httpJwt([
        'exp' => time() + 300,
        'iss' => 'https://attacker.example/realms/other',
        'aud' => 'web-client',
        'sub' => 'subject-123',
    ]);
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => 'https://attacker.example/token',
            'issuer' => 'https://attacker.example/realms/other',
            'userinfo_endpoint' => 'https://attacker.example/userinfo',
        ])),
        new FakeKeycloakResponse(200, '{"sub":"subject-123","email":"untrusted@example.test"}'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile($token));
    httpAssertSame(1, count($client->requests));
});

httpTest('does not trust a malformed cached discovery value', function (): void {
    $cacheKey = 'keycloak_web_guard_openid-test-' . md5('https://identity.example');
    \Illuminate\Support\Facades\Cache::$values[$cacheKey] = ['token_endpoint' => ['invalid']];

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, '{"access_token":"fresh-discovery-access"}'),
    ]);

    $token = (new CachedKeycloakService($client))->getAccessToken('auth-code');

    httpAssertSame('fresh-discovery-access', $token['access_token'] ?? null);
    httpAssertSame('GET', $client->requests[0][0]);
    httpAssertSame('POST', $client->requests[1][0]);
});


httpTest('rejects a scalar authorization token response', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'true'),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
});

httpTest('rejects an authorization token response without the required token type', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'missing-type-authorization-access',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
});

httpTest('rejects an authorization token response with a non-string token type', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => 'malformed-type-authorization-access',
            'token_type' => ['Bearer'],
        ])),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
});

httpTest('rejects an authorization token response without an access token', function (): void {
    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'refresh_token' => 'refresh-without-access',
            'expires_in' => 300,
        ])),
    ]);

    httpAssertSame([], httpService($client)->getAccessToken('auth-code'));
});


httpTest('does not request UserInfo when Discovery omits userinfo endpoint', function (): void {
    $expiredOrValid = userInfoToken('user-123');
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => 'https://identity.example/token',
            'issuer' => 'https://identity.example/realms/test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile($expiredOrValid));
    httpAssertSame(1, count($client->requests));
    httpAssertSame('GET', $client->requests[0][0]);
});

httpTest('rejects a Discovery document whose UserInfo endpoint is not a URL string', function (): void {
    $client = new FakeKeycloakHttpClient([
        new FakeKeycloakResponse(200, json_encode([
            'token_endpoint' => 'https://identity.example/token',
            'issuer' => 'https://identity.example/realms/test',
            'userinfo_endpoint' => ['https://identity.example/userinfo'],
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(userInfoToken('user-123')));
    httpAssertSame(1, count($client->requests));
});


httpTest('clears session credentials when refresh transport fails', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    session()->put(KeycloakService::KEYCLOAK_SESSION, ['access_token' => 'stale']);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakHttpException('refresh transport unavailable'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'revoked-refresh',
    ])));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
    httpAssertSame(2, count($client->requests));
});

httpTest('clears session credentials when refresh response JSON is malformed', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);
    session()->put(KeycloakService::KEYCLOAK_SESSION, ['access_token' => 'stale']);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, 'not-json'),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'old-refresh',
    ])));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
    httpAssertSame(2, count($client->requests));
});

httpTest('does not use a refreshed token with a non-string access token', function (): void {
    $expired = userInfoToken('user-123');
    $expired['access_token'] = httpJwt(['exp' => time() - 60]);

    $client = new FakeKeycloakHttpClient([
        discoveryResponse(),
        new FakeKeycloakResponse(200, json_encode([
            'access_token' => ['not-a-token'],
            'refresh_token' => 'rotated-refresh',
        ])),
        new FakeKeycloakResponse(200, json_encode([
            'sub' => 'user-123',
            'email' => 'should-not-be-requested@example.test',
        ])),
    ]);

    httpAssertSame([], httpService($client)->getUserProfile(array_merge($expired, [
        'refresh_token' => 'old-refresh',
    ])));
    httpAssertSame(2, count($client->requests));
    httpAssertSame(null, session()->get(KeycloakService::KEYCLOAK_SESSION));
});

\TestReporter::summary('HTTP', $passed, $failed);
exit($failed === 0 ? 0 : 1);
