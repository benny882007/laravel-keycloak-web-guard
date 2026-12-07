<?php

namespace Illuminate\Contracts\Auth {
    interface Guard {}
}

namespace Illuminate\Auth\Events {
    class Authenticated { public function __construct($guard, $user) {} }
}

namespace Illuminate\Http {
    class Request {}
}

namespace Illuminate\Support\Facades {
    class Auth {
        public static function getDefaultDriver() { return 'web'; }
        public static function user() { return null; }
    }
}

namespace Vizir\KeycloakWebGuard\Facades {
    class KeycloakWeb {
        public static $storedToken = null;
        public static function retrieveToken() { return self::$storedToken; }
        public static function forgetToken() {}
    }
}

namespace {
    require __DIR__ . '/IlluminateAuthStub.php';
    require __DIR__ . '/IlluminateServiceStubs.php';
    require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
    require __DIR__ . '/../src/Auth/Guard/KeycloakWebGuard.php';

    function event($event) {}
    function Auth() { return new \Illuminate\Support\Facades\Auth(); }

    $passed = 0;
    $failed = 0;

    function guardTest(string $name, callable $callback): void {
        global $passed, $failed;
        try { $callback(); $passed++; echo "PASS: {$name}\n"; }
        catch (\Throwable $exception) { $failed++; echo "FAIL: {$name} — {$exception->getMessage()}\n"; }
    }

    function guardAssertSame($expected, $actual): void {
        if ($expected !== $actual) {
            throw new \RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    function newGuard($provider) {
        return new \Vizir\KeycloakWebGuard\Auth\Guard\KeycloakWebGuard(
            $provider,
            new \Illuminate\Http\Request()
        );
    }

    function roleToken(array $claims): array {
        $encode = function (array $value): string {
            return rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');
        };
        return ['access_token' => $encode(['alg' => 'none']) . '.' . $encode($claims) . '.signature'];
    }

    $provider = new class implements \Illuminate\Contracts\Auth\UserProvider {};

    guardTest('does not grant an empty role requirement to a guest', function () use ($provider): void {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = null;
        guardAssertSame(false, newGuard($provider)->hasRole([]));
    });

    guardTest('does not grant a named role to a guest', function () use ($provider): void {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$storedToken = null;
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
