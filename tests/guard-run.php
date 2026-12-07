<?php

namespace Illuminate\Contracts\Auth {
    interface Guard
    {
    }
}

namespace Illuminate\Auth\Events {
    class Authenticated
    {
        public function __construct($guard, $user)
        {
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
        public static function getDefaultDriver()
        {
            return 'web';
        }

        public static function user()
        {
            return null;
        }
    }
}

namespace Vizir\KeycloakWebGuard\Facades {
    class KeycloakWeb
    {
        public static function retrieveToken()
        {
            return null;
        }

        public static function forgetToken()
        {
        }
    }
}

namespace {
    require __DIR__ . '/IlluminateAuthStub.php';
    require __DIR__ . '/IlluminateServiceStubs.php';
    require __DIR__ . '/../src/Auth/KeycloakAccessToken.php';
    require __DIR__ . '/../src/Auth/Guard/KeycloakWebGuard.php';

    function event($event)
    {
    }

    function Auth()
    {
        return new \Illuminate\Support\Facades\Auth();
    }

    $passed = 0;
    $failed = 0;

    function guardTest(string $name, callable $callback): void
    {
        global $passed, $failed;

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
    $guard = new \Vizir\KeycloakWebGuard\Auth\Guard\KeycloakWebGuard(
        $provider,
        new \Illuminate\Http\Request()
    );

    guardTest('does not grant an empty role requirement to a guest', function () use ($guard): void {
        guardAssertSame(false, $guard->hasRole([]));
    });

    guardTest('does not grant a named role to a guest', function () use ($guard): void {
        guardAssertSame(false, $guard->hasRole(['administrator']));
    });

    echo "\nGuard result: {$passed} passed, {$failed} failed\n";
    exit($failed === 0 ? 0 : 1);
}
