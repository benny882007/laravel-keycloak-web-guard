<?php

namespace Illuminate\Contracts\Auth {
    interface Guard
    {
    }
}

namespace Illuminate\Auth\Events {
    class Authenticated
    {
        public $guard;
        public $user;

        public function __construct($guard, $user)
        {
            $this->guard = $guard;
            $this->user = $user;
        }
    }
}

namespace Illuminate\Http {
    class Request
    {
    }
}

namespace Illuminate\Support\Facades {
    class Auth
    {
        public static $defaultDriver = 'web';
        public static $defaultUser = null;

        public static function getDefaultDriver()
        {
            return self::$defaultDriver;
        }

        public static function user()
        {
            return self::$defaultUser;
        }
    }
}

namespace Vizir\KeycloakWebGuard\Facades {
    class KeycloakWeb
    {
        public static $storedToken = null;
        public static $profile = [];
        public static $savedToken = null;

        public static function saveToken($credentials)
        {
            self::$savedToken = $credentials;
            self::$storedToken = $credentials;
        }

        public static function getUserProfile($credentials)
        {
            return self::$profile;
        }

        public static function retrieveToken()
        {
            return self::$storedToken;
        }

        public static function forgetToken()
        {
            self::$storedToken = null;
        }
    }
}

namespace {
    require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';

    require __DIR__ . '/IlluminateAuthStub.php';
    require __DIR__ . '/IlluminateServiceStubs.php';
    require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
    require __DIR__ . '/../src/Exceptions/KeycloakCallbackException.php';
    require __DIR__ . '/../src/Auth/Guard/KeycloakWebGuard.php';

    class GuardReauthenticationUser implements \Illuminate\Contracts\Auth\Authenticatable
    {
    }

    class GuardReauthenticationProvider implements \Illuminate\Contracts\Auth\UserProvider
    {
        private $knownUser;

        public function __construct($knownUser)
        {
            $this->knownUser = $knownUser;
        }

        public function retrieveByCredentials($credentials)
        {
            return ($credentials['sub'] ?? null) === 'known-subject'
                ? $this->knownUser
                : null;
        }
    }

    $dispatchedEvents = [];

    function event($event)
    {
        global $dispatchedEvents;
        $dispatchedEvents[] = $event;
    }

    function Auth()
    {
        return new \Illuminate\Support\Facades\Auth();
    }

    function roleToken(
        array $claims,
        array $header = ['alg' => 'none'],
        string $signature = 'signature'
    ): array {
        $encode = function (array $value): string {
            return rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');
        };

        return [
            'access_token' => $encode($header) . '.' . $encode($claims) . '.' . $signature,
        ];
    }

    function newGuard(\Illuminate\Contracts\Auth\UserProvider $provider)
    {
        return new \Vizir\KeycloakWebGuard\Auth\Guard\KeycloakWebGuard(
            $provider,
            new \Illuminate\Http\Request()
        );
    }

    $passed = 0;
    $failed = 0;

    function guardTest(string $name, callable $callback): void
    {
        global $passed, $failed;

        global $dispatchedEvents;

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = null;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = [];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$savedToken = null;
        \Illuminate\Support\Facades\Auth::$defaultDriver = 'web';
        \Illuminate\Support\Facades\Auth::$defaultUser = null;
        \Illuminate\Support\Facades\Config::$debug = false;
        $dispatchedEvents = [];

        $caught = null;
        set_error_handler(function ($severity, $message, $file, $line) {
            $captured = E_WARNING | E_USER_WARNING | E_NOTICE | E_USER_NOTICE;
            if (($severity & $captured) === 0 || (error_reporting() & $severity) === 0) {
                return false;
            }

            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $callback();
        } catch (\Throwable $exception) {
            $caught = $exception;
        } finally {
            restore_error_handler();
        }

        $status = $caught === null
            ? \TestReporter::passed($name)
            : \TestReporter::failed($name, $caught);

        if ($status === 'PASS' || $status === 'XFAIL') {
            $passed++;
        } else {
            $failed++;
        }
    }

    function guardAssertSame($expected, $actual, string $message = ''): void
    {
        \TestAssertions::same($expected, $actual, $message);
    }

    $provider = new class implements \Illuminate\Contracts\Auth\UserProvider {};

    guardTest('does not grant an empty role requirement to a guest', function () use ($provider): void {
        guardAssertSame(false, newGuard($provider)->hasRole([]));
    });

    guardTest('does not grant a named role to a guest', function () use ($provider): void {
        guardAssertSame(false, newGuard($provider)->hasRole(['administrator']));
    });

    guardTest('matches every requested role against token roles', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => ['administrator', 'editor']]],
            'realm_access' => ['roles' => ['reader']],
        ]);

        guardAssertSame(true, $guard->hasRole(['administrator', 'reader']));
        guardAssertSame(false, $guard->hasRole(['administrator', 'missing']));
    });

    guardTest('does not authorize roles from an unsigned access token', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'realm_access' => ['roles' => ['administrator']],
        ]);

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('does not authorize roles from an access token with a forged signature', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken(
            ['realm_access' => ['roles' => ['administrator']]],
            ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'trusted-key'],
            'forged-signature'
        );

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('an empty role requirement matches vacuously for an authenticated user', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => ['administrator']]],
        ]);

        guardAssertSame(true, $guard->hasRole([]));
    });

    guardTest('returns resource and realm roles together', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => ['administrator']]],
            'realm_access' => ['roles' => ['reader']],
        ]);

        guardAssertSame(['administrator', 'reader'], $guard->roles());
    });

    guardTest('check and guest report unauthenticated state without stored credentials', function () use ($provider): void {
        $guard = newGuard($provider);

        guardAssertSame(false, $guard->check());
        guardAssertSame(true, $guard->guest());
    });

    guardTest('hasUser reflects only the locally assigned user', function () use ($provider): void {
        $guard = newGuard($provider);

        guardAssertSame(false, $guard->hasUser());
        $user = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $guard->setUser($user);
        guardAssertSame(true, $guard->hasUser());
        $guard->setUser(null);
        guardAssertSame(false, $guard->hasUser());
    });

    guardTest('id returns the authenticated user identifier', function () use ($provider): void {
        $guard = newGuard($provider);
        $user = new class implements \Illuminate\Contracts\Auth\Authenticatable {
            public $id = 731;
        };
        $guard->setUser($user);

        guardAssertSame(731, $guard->id());
    });

    guardTest('viaRemember is always false', function () use ($provider): void {
        guardAssertSame(false, newGuard($provider)->viaRemember());
    });

    guardTest('id returns null for a guest', function () use ($provider): void {
        guardAssertSame(null, newGuard($provider)->id());
    });

    guardTest('roles denies when credentials or access token are missing', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = null;
        guardAssertSame(false, $guard->roles());

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['refresh_token' => 'refresh-only'];
        guardAssertSame(false, $guard->roles());
    });

    guardTest('validate stores complete credentials and authenticates the resolved user', function (): void {
        $user = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $providerWithUser = new class($user) implements \Illuminate\Contracts\Auth\UserProvider {
            private $user;
            public function __construct($user) { $this->user = $user; }
            public function retrieveByCredentials($credentials) { return $this->user; }
        };

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'validated-user'];
        $guard = newGuard($providerWithUser);
        guardAssertSame(true, $guard->validate([
            'access_token' => 'access-token',
            'id_token' => 'identity-token',
        ]));
        guardAssertSame([
            'access_token' => 'access-token',
            'id_token' => 'identity-token',
            'refresh_token' => '',
        ], \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$savedToken);
        guardAssertSame(true, $guard->hasUser());
    });

    guardTest('validate rejects incomplete credentials without authenticating', function () use ($provider): void {
        $guard = newGuard($provider);

        guardAssertSame(false, $guard->validate(['access_token' => 'access-only']));
        guardAssertSame(false, $guard->validate(['id_token' => 'identity-only']));
        guardAssertSame(false, $guard->hasUser());
        guardAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken);
    });

    guardTest('roles selects the explicitly requested resource client', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => [
                'web-client' => ['roles' => ['default-role']],
                'reports-client' => ['roles' => ['report-reader']],
            ],
        ]);

        guardAssertSame(['report-reader'], $guard->roles('reports-client'));
    });

    guardTest('debug mode throws a callback exception after clearing invalid credentials', function () use ($provider): void {
        \Illuminate\Support\Facades\Config::$debug = true;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = [];
        $guard = newGuard($provider);

        try {
            $guard->authenticate();
        } catch (\Vizir\KeycloakWebGuard\Exceptions\KeycloakCallbackException $exception) {
            guardAssertSame('[Keycloak Error] User cannot be authenticated.', $exception->getMessage());
            guardAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken);
            return;
        }

        throw new \RuntimeException('Expected KeycloakCallbackException in debug mode.');
    });

    guardTest('failed profile lookup clears stored credentials and denies authentication', function () use ($provider): void {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = [];

        $guard = newGuard($provider);
        guardAssertSame(false, $guard->authenticate());
        guardAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken);
        guardAssertSame(false, $guard->hasUser());
    });

    guardTest('Authenticated event carries the user authenticated by this guard', function (): void {
        $guardUser = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $providerWithUser = new class($guardUser) implements \Illuminate\Contracts\Auth\UserProvider {
            private $user;

            public function __construct($user)
            {
                $this->user = $user;
            }

            public function retrieveByCredentials($credentials)
            {
                return $this->user;
            }
        };

        \Illuminate\Support\Facades\Auth::$defaultDriver = 'web';
        $otherGuardUser = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        \Illuminate\Support\Facades\Auth::$defaultUser = $otherGuardUser;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'guard-user'];

        $guard = newGuard($providerWithUser);

        guardAssertSame(true, $guard->authenticate());

        global $dispatchedEvents;
        guardAssertSame(1, count($dispatchedEvents));
        guardAssertSame('web', $dispatchedEvents[0]->guard);
        guardAssertSame($guardUser, $dispatchedEvents[0]->user);
    });


    guardTest('denies authentication when the user provider cannot resolve a profile', function (): void {
        $providerWithoutUser = new class implements \Illuminate\Contracts\Auth\UserProvider {
            public function retrieveByCredentials($credentials) { return null; }
        };

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'unknown-user'];
        $guard = newGuard($providerWithoutUser);

        $authenticated = $guard->authenticate();
        guardAssertSame(false, $guard->hasUser());
        global $dispatchedEvents;
        guardAssertSame(0, count($dispatchedEvents));
        guardAssertSame(false, $authenticated);
    });

    guardTest('clears a previously authenticated user when stored credentials disappear', function (): void {
        $user = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $providerWithUser = new class($user) implements \Illuminate\Contracts\Auth\UserProvider {
            private $user;
            public function __construct($user) { $this->user = $user; }
            public function retrieveByCredentials($credentials) { return $this->user; }
        };

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'known-user'];
        $guard = newGuard($providerWithUser);
        guardAssertSame(true, $guard->authenticate());
        guardAssertSame(true, $guard->hasUser());

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = null;
        guardAssertSame(false, $guard->authenticate());
        guardAssertSame(false, $guard->hasUser());
    });

    guardTest('clears a previously authenticated user when profile lookup fails', function (): void {
        $user = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $providerWithUser = new class($user) implements \Illuminate\Contracts\Auth\UserProvider {
            private $user;
            public function __construct($user) { $this->user = $user; }
            public function retrieveByCredentials($credentials) { return $this->user; }
        };

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'known-user'];
        $guard = newGuard($providerWithUser);
        guardAssertSame(true, $guard->authenticate());

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = [];
        guardAssertSame(false, $guard->authenticate());
        guardAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken);
        guardAssertSame(false, $guard->hasUser());
    });


    guardTest('returns an empty role list when token role claims are absent', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'sub' => 'user-without-roles',
        ]);

        guardAssertSame([], $guard->roles());
        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('fails closed when role claims have an invalid scalar shape', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => 'administrator']],
            'realm_access' => ['roles' => ['reader']],
        ]);

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });


    guardTest('rejects a scalar resource_access container safely', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => 'invalid',
            'realm_access' => [],
        ]);

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('rejects a scalar realm_access container safely', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => [],
            'realm_access' => 'invalid',
        ]);

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('rejects a scalar resource client role container safely', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => 'invalid'],
            'realm_access' => [],
        ]);

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('rejects scalar realm roles safely', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => [],
            'realm_access' => ['roles' => 'administrator'],
        ]);

        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    guardTest('does not coerce numeric role claims into string role grants', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => [123]]],
            'realm_access' => [],
        ]);

        guardAssertSame(false, $guard->hasRole(['123']));
    });

    guardTest('re-authenticates the same Guard instance with changed credentials and replaces its user', function (): void {
        $firstUser = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $secondUser = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $providerWithUsers = new class($firstUser, $secondUser) implements \Illuminate\Contracts\Auth\UserProvider {
            private $users;

            public function __construct($firstUser, $secondUser)
            {
                $this->users = [
                    'first-subject' => $firstUser,
                    'second-subject' => $secondUser,
                ];
            }

            public function retrieveByCredentials($credentials)
            {
                return $this->users[$credentials['sub']] ?? null;
            }
        };

        $guard = newGuard($providerWithUsers);
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'first-subject'];
        guardAssertSame(true, $guard->validate([
            'access_token' => 'first-access',
            'id_token' => 'first-id',
        ]));
        guardAssertSame($firstUser, $guard->user());

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'second-subject'];
        guardAssertSame(true, $guard->validate([
            'access_token' => 'second-access',
            'id_token' => 'second-id',
        ]));
        guardAssertSame($secondUser, $guard->user());
        guardAssertSame('second-access', \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$savedToken['access_token'] ?? null);
    });

    guardTest('denies re-authentication and clears the previous user when the provider cannot resolve changed credentials', function (): void {
        $firstUser = new GuardReauthenticationUser();
        $providerWithConditionalUser = new GuardReauthenticationProvider($firstUser);

        $guard = newGuard($providerWithConditionalUser);
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'known-subject'];
        guardAssertSame(true, $guard->validate([
            'access_token' => 'known-access',
            'id_token' => 'known-id',
        ]));
        guardAssertSame($firstUser, $guard->user());

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'unknown-subject'];
        $authenticated = $guard->validate([
            'access_token' => 'unknown-access',
            'id_token' => 'unknown-id',
        ]);
        guardAssertSame(false, $guard->hasUser());
        guardAssertSame(null, $guard->user());
        guardAssertSame(false, $authenticated);
    });

    guardTest('does not coerce numeric entries in mixed role arrays into string grants', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => [123, 'reader']]],
            'realm_access' => [],
        ]);

        guardAssertSame(false, $guard->hasRole(['123']));
    });

    guardTest('reuses a successfully authenticated user on repeated check calls', function (): void {
        $user = new class implements \Illuminate\Contracts\Auth\Authenticatable {};
        $providerWithCounter = new class($user) implements \Illuminate\Contracts\Auth\UserProvider {
            public $calls = 0;
            private $user;
            public function __construct($user) { $this->user = $user; }
            public function retrieveByCredentials($credentials) {
                $this->calls++;
                return $this->user;
            }
        };

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = ['access_token' => 'access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$profile = ['sub' => 'known-user'];
        $guard = newGuard($providerWithCounter);

        guardAssertSame(true, $guard->check());
        guardAssertSame(true, $guard->check());
        guardAssertSame(1, $providerWithCounter->calls);
    });

    \TestReporter::summary('Guard', $passed, $failed);
    exit(\TestReporter::exitCode());
}
