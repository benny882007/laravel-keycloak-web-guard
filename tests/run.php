<?php

require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';
require_once __DIR__ . '/TestFixtures.php';

require __DIR__ . '/IlluminateAuthStub.php';
require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
require __DIR__ . '/../src/Models/KeycloakUser.php';
require __DIR__ . '/../src/Auth/KeycloakWebUserProvider.php';

use Vizir\KeycloakWebGuard\Auth\KeycloakAccessToken;

class Auth
{
    public static $roleCalls = [];

    public static function hasRole($roles, $resource = '')
    {
        self::$roleCalls[] = [$roles, $resource];
        return true;
    }
}

$passed = 0;
$failed = 0;

function test(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        $callback();
        $passed++;
        \TestReporter::passed($name);
    } catch (Throwable $exception) {
        $failed++;
        \TestReporter::failed($name, $exception);
    }
}

function assertSameValue($expected, $actual, string $message = ''): void
{
    TestAssertions::same($expected, $actual, $message);
}

function assertThrows(callable $callback, string $message = ''): void
{
    try {
        $callback();
    } catch (Throwable $exception) {
        return;
    }

    throw new RuntimeException($message ?: 'Expected an exception, none was thrown');
}

function jwt(array $claims): string
{
    return TestFixtures::unsignedJwt($claims, 'signature');
}

test('reads access, refresh and ID tokens', function (): void {
    $data = [
        'access_token' => 'access',
        'refresh_token' => 'refresh',
        'id_token' => 'identity',
        'expires_in' => 300,
    ];
    $token = new KeycloakAccessToken($data);

    assertSameValue('access', $token->getAccessToken());
    assertSameValue('refresh', $token->getRefreshToken());
    assertSameValue('identity', $token->getIdToken());
});

test('parses access token claims', function (): void {
    $token = new KeycloakAccessToken([
        'access_token' => jwt(['sub' => 'user-1', 'realm_access' => ['roles' => ['reader']]]),
    ]);

    assertSameValue('user-1', $token->parseAccessToken()['sub'] ?? null);
    assertSameValue(['reader'], $token->parseAccessToken()['realm_access']['roles'] ?? null);
});

test('returns empty claims when an access token is not a string', function (): void {
    $token = new KeycloakAccessToken([
        'access_token' => ['not', 'a', 'compact-token'],
    ]);

    assertSameValue([], $token->parseAccessToken());
});

test('detects an unexpired access token', function (): void {
    $token = new KeycloakAccessToken([
        'access_token' => jwt(['exp' => time() + 300]),
    ]);

    assertSameValue(false, $token->hasExpired());
});

test('detects an expired access token', function (): void {
    $token = new KeycloakAccessToken([
        'access_token' => jwt(['exp' => time() - 300]),
    ]);

    assertSameValue(true, $token->hasExpired());
});

test('accepts ID token with matching issuer and audience', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iat' => time(),
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    $token->validateIdToken([
        'iss' => 'https://id.example/realms/demo',
        'aud' => 'web-client',
    ]);
    assertSameValue(true, $token->validateSub('user-1'));
});

test('rejects ID token with wrong issuer', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://wrong.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    });
});

test('rejects expired ID token', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() - 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    });
});

test('rejects an ID token when the expected issuer is empty', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken(['aud' => 'web-client']);
    });
});

test('rejects an ID token when the expected audience is empty', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken(['iss' => 'https://id.example/realms/demo']);
    });
});

test('rejects an ID token when its audience does not match the requested client', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'another-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    });
});

test('rejects ID tokens issued in the future', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token issued in the future must not be accepted');
});

test('rejects ID tokens without the required issued-at claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token without the required iat claim must not be accepted');
});

test('rejects ID tokens with a non-numeric issued-at claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => 'not-a-numeric-date',
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with a non-numeric iat claim must not be accepted');
});

test('rejects ID tokens with a string expiration claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => (string) (time() + 600),
            'iat' => time(),
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with a string exp claim must not be accepted');
});

test('rejects ID tokens with a numeric-string issued-at claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => (string) time(),
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with a string iat claim must not be accepted');
});

test('rejects ID tokens with a non-numeric not-before claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => time(),
            'nbf' => 'not-a-numeric-date',
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with a non-numeric nbf claim must not be accepted');
});

test('rejects ID tokens without a subject claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => time(),
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token without the required sub claim must not be accepted');
});

test('rejects ID tokens with an empty subject claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => time(),
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => '',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with an empty sub claim must not be accepted');
});

test('rejects ID tokens with a non-string subject claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 600,
            'iat' => time(),
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => ['user-1'],
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with a non-string sub claim must not be accepted');
});

test('rejects ID tokens that are not yet valid', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'nbf' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token must not be accepted before its nbf time');
});

test('rejects malformed compact token without emitting PHP warnings', function (): void {
    set_error_handler(function ($severity, $message, $file, $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        $token = new KeycloakAccessToken(['access_token' => 'not-a-compact-jwt']);
        assertSameValue([], $token->parseAccessToken());
    } finally {
        restore_error_handler();
    }
});


test('rejects compact tokens with missing payload segment without warnings', function (): void {
    set_error_handler(function ($severity, $message, $file, $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        $token = new KeycloakAccessToken(['access_token' => 'header.signature']);
        assertSameValue([], $token->parseAccessToken());
    } finally {
        restore_error_handler();
    }
});

test('rejects non-JSON JWT payloads as an empty claims array', function (): void {
    $payload = rtrim(strtr(base64_encode('not-json'), '+/', '-_'), '=');
    $token = new KeycloakAccessToken(['access_token' => 'header.' . $payload . '.signature']);

    assertSameValue([], $token->parseAccessToken());
});

test('rejects scalar JSON JWT payloads as invalid claims', function (): void {
    $payload = rtrim(strtr(base64_encode('true'), '+/', '-_'), '=');
    $token = new KeycloakAccessToken(['id_token' => 'header.' . $payload . '.signature']);

    assertSameValue([], $token->parseIdToken());
});

test('rejects compact tokens with extra segments', function (): void {
    $token = new KeycloakAccessToken([
        'access_token' => jwt(['sub' => 'user-1']) . '.unexpected',
    ]);

    assertSameValue([], $token->parseAccessToken());
});

test('rejects ID tokens with an empty payload', function (): void {
    $token = new KeycloakAccessToken(['id_token' => '']);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    });
});


test('KeycloakUser exposes allowlisted profile name through its accessor', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'name' => 'Example User',
        'email' => 'user@example.test',
    ]);

    assertSameValue('Example User', $user->name);
});

test('KeycloakUser exposes profile email through its public accessor', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'email' => 'user@example.test',
    ]);

    assertSameValue('user@example.test', $user->email);
});

test('KeycloakUser returns profile email as its key', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'email' => 'user@example.test',
    ]);

    assertSameValue('user@example.test', $user->getKey());
});

test('KeycloakUser returns profile email as its authentication identifier', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'email' => 'user@example.test',
    ]);

    assertSameValue('user@example.test', $user->getAuthIdentifier());
});

test('KeycloakUser names email as its authentication identifier field', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'email' => 'user@example.test',
    ]);

    assertSameValue('email', $user->getAuthIdentifierName());
});

test('KeycloakUser does not expose unapproved profile fields', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'name' => 'Example User',
        'email' => 'user@example.test',
        'preferred_username' => 'must-not-be-exposed',
    ]);

    assertSameValue(null, $user->preferred_username);
});


test('KeycloakUser delegates role checks to the Auth facade', function (): void {
    Auth::$roleCalls = [];
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'email' => 'user@example.test',
    ]);

    assertSameValue(true, $user->hasRole(['editor', 'reviewer'], 'reports-client'));
    assertSameValue([[['editor', 'reviewer'], 'reports-client']], Auth::$roleCalls);
});

test('KeycloakUser keeps email as the identifier when email is absent', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'sub' => 'subject-123',
        'name' => 'Example User',
    ]);

    assertSameValue('email', $user->getAuthIdentifierName());
    assertSameValue(null, $user->getAuthIdentifier());
    assertSameValue(null, $user->getKey());
});

test('KeycloakUser rejects password retrieval', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);
    try {
        $user->getAuthPassword();
    } catch (\BadMethodCallException $exception) {
        return;
    }
    throw new RuntimeException('Expected BadMethodCallException from getAuthPassword');
});

test('KeycloakUser rejects remember-token retrieval', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);
    try {
        $user->getRememberToken();
    } catch (\BadMethodCallException $exception) {
        return;
    }
    throw new RuntimeException('Expected BadMethodCallException from getRememberToken');
});

test('KeycloakUser rejects remember-token updates', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);
    try {
        $user->setRememberToken('remember-token');
    } catch (\BadMethodCallException $exception) {
        return;
    }
    throw new RuntimeException('Expected BadMethodCallException from setRememberToken');
});

test('KeycloakUser rejects remember-token name retrieval', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);
    try {
        $user->getRememberTokenName();
    } catch (\BadMethodCallException $exception) {
        return;
    }
    throw new RuntimeException('Expected BadMethodCallException from getRememberTokenName');
});

test('KeycloakUser rejects password attribute name retrieval', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);
    try {
        $user->getAuthPasswordName();
    } catch (\BadMethodCallException $exception) {
        return;
    }
    throw new RuntimeException('Expected BadMethodCallException from getAuthPasswordName');
});

test('KeycloakUser maps multiple allowlisted profile fields and discards extras', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([
        'name' => 'Example User',
        'email' => 'user@example.test',
        'admin' => true,
    ]);
    assertSameValue('Example User', $user->name);
    assertSameValue('user@example.test', $user->email);
    assertSameValue(false, isset($user->admin));
});

test('KeycloakUser handles an empty profile without creating attributes', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);
    assertSameValue(null, $user->name);
    assertSameValue(null, $user->email);
    assertSameValue(null, $user->getKey());
});

test('KeycloakUser returns null for allowlisted attributes absent from an incomplete profile', function (): void {
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);

    assertSameValue(null, $user->name);
    assertSameValue(null, $user->email);
    assertSameValue(null, $user->getAuthIdentifier());
});

test('rejects ID tokens whose signature has not been verified', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    // The test JWT helper deliberately uses a non-cryptographic signature.
    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token with an unverified signature must not be trusted');
});

test('rejects ID tokens declaring the unsecured none algorithm', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => TestFixtures::compactJwt(
            ['alg' => 'none', 'typ' => 'JWT'],
            [
                'exp' => time() + 300,
                'iat' => time(),
                'iss' => 'https://id.example/realms/demo',
                'aud' => 'web-client',
                'sub' => 'user-1',
            ],
            ''
        ),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An unsecured ID Token must not be accepted');
});

test('rejects ID tokens with a forged signature despite a plausible JOSE header', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => TestFixtures::compactJwt(
            ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'trusted-key'],
            [
                'exp' => time() + 300,
                'iat' => time(),
                'iss' => 'https://id.example/realms/demo',
                'aud' => 'web-client',
                'sub' => 'user-1',
            ],
            'forged-signature'
        ),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'A forged ID Token signature must not be accepted');
});


test('rejects an ID token when userinfo subject does not match', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'sub' => 'expected-subject',
        ]),
    ]);

    assertSameValue(false, $token->validateSub('different-subject'));
});

test('rejects an ID token without the required subject claim', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An ID token without the required sub claim must not be accepted');
});

test('treats a token without exp as expired', function (): void {
    $token = new KeycloakAccessToken([
        'access_token' => jwt(['sub' => 'user-1']),
    ]);

    assertSameValue(true, $token->hasExpired());
});


test('user provider resolves a configured model class with a leading namespace separator', function (): void {
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider(
        '\\' . \Vizir\KeycloakWebGuard\Models\KeycloakUser::class
    );

    $user = $provider->retrieveByCredentials([
        'name' => 'Example User',
        'email' => 'user@example.test',
        'preferred_username' => 'ignored',
    ]);

    assertSameValue('Example User', $user->name);
    assertSameValue(null, $user->preferred_username);
});

test('user provider passes the complete profile to its configured model', function (): void {
    $model = new class ([]) {
        public $profile;

        public function __construct(array $profile)
        {
            $this->profile = $profile;
        }
    };
    $modelClass = get_class($model);
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider($modelClass);
    $profile = [
        'sub' => 'subject-123',
        'email' => 'user@example.test',
        'custom_claim' => ['scope' => 'reports'],
    ];

    $user = $provider->retrieveByCredentials($profile);

    assertSameValue($profile, $user->profile);
    assertSameValue($modelClass, get_class($user));
});


test('user provider explicitly rejects lookup by identifier', function (): void {
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider(
        \Vizir\KeycloakWebGuard\Models\KeycloakUser::class
    );

    assertThrows(function () use ($provider): void {
        $provider->retrieveById('user-1');
    }, 'Expected retrieveById to remain unsupported');
});

test('user provider explicitly rejects remember-token lookup', function (): void {
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider(
        \Vizir\KeycloakWebGuard\Models\KeycloakUser::class
    );

    assertThrows(function () use ($provider): void {
        $provider->retrieveByToken('user-1', 'remember-token');
    }, 'Expected retrieveByToken to remain unsupported');
});

test('user provider explicitly rejects remember-token updates', function (): void {
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider(
        \Vizir\KeycloakWebGuard\Models\KeycloakUser::class
    );
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);

    assertThrows(function () use ($provider, $user): void {
        $provider->updateRememberToken($user, 'remember-token');
    }, 'Expected updateRememberToken to remain unsupported');
});

test('user provider explicitly rejects password credential validation', function (): void {
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider(
        \Vizir\KeycloakWebGuard\Models\KeycloakUser::class
    );
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);

    assertThrows(function () use ($provider, $user): void {
        $provider->validateCredentials($user, ['password' => 'secret']);
    }, 'Expected validateCredentials to remain unsupported');
});

test('user provider explicitly rejects password rehashing', function (): void {
    $provider = new \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider(
        \Vizir\KeycloakWebGuard\Models\KeycloakUser::class
    );
    $user = new \Vizir\KeycloakWebGuard\Models\KeycloakUser([]);

    assertThrows(function () use ($provider, $user): void {
        $provider->rehashPasswordIfRequired($user, ['password' => 'secret'], true);
    }, 'Expected rehashPasswordIfRequired to remain unsupported');
});

test('accepts multiple ID token audiences only with matching azp', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => ['account', 'web-client'],
            'azp' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    $token->validateIdToken([
        'iss' => 'https://id.example/realms/demo',
        'aud' => 'web-client',
    ]);
    // No exception means the audience and authorized party are accepted.
});

test('rejects multiple ID token audiences without azp', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => ['account', 'web-client'],
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    });
});

test('rejects ID token with an azp different from the client ID', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => ['account', 'web-client'],
            'azp' => 'another-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    });
});


test('rejects object-shaped ID token audience claims', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => (object) ['client' => 'web-client'],
            'azp' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'An object-shaped aud claim must not be accepted as an audience array');
});

test('rejects ID token audience arrays containing non-string entries', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => ['web-client', 123],
            'azp' => 'web-client',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'Every entry in an aud array must be a string');
});


test('rejects an empty authorized-party claim even with a single audience', function (): void {
    $token = new KeycloakAccessToken([
        'id_token' => jwt([
            'exp' => time() + 300,
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
            'azp' => '',
            'sub' => 'user-1',
        ]),
    ]);

    assertThrows(function () use ($token): void {
        $token->validateIdToken([
            'iss' => 'https://id.example/realms/demo',
            'aud' => 'web-client',
        ]);
    }, 'A present but empty azp claim must not be treated as if it were absent');
});

\TestReporter::summary('Token/Model/Provider', $passed, $failed);
exit($failed === 0 ? 0 : 1);
