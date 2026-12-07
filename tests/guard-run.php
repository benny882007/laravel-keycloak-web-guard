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
    require __DIR__ . '/IlluminateAuthStub.php';
    require __DIR__ . '/IlluminateServiceStubs.php';
    require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
    require __DIR__ . '/../src/Auth/Guard/KeycloakWebGuard.php';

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

    function roleToken(array $claims): array
    {
        $encode = function (array $value): string {
            return rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');
        };

        return [
            'access_token' => $encode(['alg' => 'none']) . '.' . $encode($claims) . '.signature',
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

        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = null;

        try {
            $callback();
            $passed++;
            echo "PASS: {$name}\n";
        } catch (\Throwable $exception) {
            $failed++;
            echo "FAIL: {$name} — {$exception->getMessage()}\n";
        }
    }

    function guardAssertSame($expected, $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($message ?: 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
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

    guardTest('does not authorize an empty role requirement for an authenticated user', function () use ($provider): void {
        $guard = newGuard($provider);
        $guard->setUser(new class implements \Illuminate\Contracts\Auth\Authenticatable {});
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = roleToken([
            'resource_access' => ['web-client' => ['roles' => ['administrator']]],
        ]);

        guardAssertSame(false, $guard->hasRole([]));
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

    echo "\nGuard result: {$passed} passed, {$failed} failed\n";
    exit($failed === 0 ? 0 : 1);
}
