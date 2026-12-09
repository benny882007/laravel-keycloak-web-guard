<?php

namespace Illuminate\Auth\Access {
    class AuthorizationException extends \RuntimeException
    {
    }
}

namespace Illuminate\Auth\Middleware {
    class Authenticate
    {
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
        public static $authenticated = false;
        public static $allowedRoles = [];
        public static $calls = [];

        public static function check()
        {
            return self::$authenticated;
        }

        public static function hasRole($roles)
        {
            self::$calls[] = $roles;

            if (is_array($roles)) {
                return count(array_diff($roles, self::$allowedRoles)) === 0;
            }

            return in_array($roles, self::$allowedRoles, true);
        }
    }
}

namespace {
    require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';

    require __DIR__ . '/../src/Middleware/KeycloakAuthenticated.php';
    require __DIR__ . '/../src/Middleware/KeycloakCan.php';
    require __DIR__ . '/../src/Middleware/KeycloakCanOne.php';

    $passed = 0;
    $failed = 0;

    function middlewareTest(string $name, callable $callback): void
    {
        global $passed, $failed;

        \Illuminate\Support\Facades\Auth::$authenticated = false;
        \Illuminate\Support\Facades\Auth::$allowedRoles = [];
        \Illuminate\Support\Facades\Auth::$calls = [];

        try {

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

    function middlewareAssertSame($expected, $actual, string $message = ''): void
    {
        \TestAssertions::same($expected, $actual, $message);
    }

    function middlewareAssertForbidden(callable $callback): void
    {
        try {
            $callback();
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return;
        }

        throw new \RuntimeException('Expected AuthorizationException');
    }

    $request = new \Illuminate\Http\Request();
    $next = function ($request) {
        return 'continued';
    };
    $all = new \Vizir\KeycloakWebGuard\Middleware\KeycloakCan();
    $one = new \Vizir\KeycloakWebGuard\Middleware\KeycloakCanOne();

    middlewareTest('KeycloakCan requires every listed role', function () use ($all, $request, $next): void {
        \Illuminate\Support\Facades\Auth::$allowedRoles = ['reader', 'editor'];
        $result = $all->handle($request, $next, 'reader|editor');

        middlewareAssertSame('continued', $result);
        middlewareAssertSame(['reader', 'editor'], \Illuminate\Support\Facades\Auth::$calls[0] ?? null);
    });

    middlewareTest('KeycloakCan denies when one required role is missing', function () use ($all, $request, $next): void {
        \Illuminate\Support\Facades\Auth::$allowedRoles = ['reader'];
        middlewareAssertForbidden(function () use ($all, $request, $next): void {
            $all->handle($request, $next, 'reader|editor');
        });
    });

    middlewareTest('KeycloakCanOne accepts any matching role', function () use ($one, $request, $next): void {
        \Illuminate\Support\Facades\Auth::$allowedRoles = ['editor'];
        $result = $one->handle($request, $next, 'reader|editor');

        middlewareAssertSame('continued', $result);
        middlewareAssertSame('reader', \Illuminate\Support\Facades\Auth::$calls[0] ?? null);
        middlewareAssertSame('editor', \Illuminate\Support\Facades\Auth::$calls[1] ?? null);
    });

    middlewareTest('KeycloakCanOne denies when no listed role matches', function () use ($one, $request, $next): void {
        \Illuminate\Support\Facades\Auth::$allowedRoles = ['viewer'];
        middlewareAssertForbidden(function () use ($one, $request, $next): void {
            $one->handle($request, $next, 'reader|editor');
        });
    });

    middlewareTest('KeycloakCan allows an authenticated request when no roles are specified', function () use ($all, $request, $next): void {
        \Illuminate\Support\Facades\Auth::$authenticated = true;
        middlewareAssertSame('continued', $all->handle($request, $next));
        middlewareAssertSame([], \Illuminate\Support\Facades\Auth::$calls);
    });

    middlewareTest('KeycloakCanOne denies a guest when no roles are specified', function () use ($one, $request, $next): void {
        middlewareAssertForbidden(function () use ($one, $request, $next): void {
            $one->handle($request, $next);
        });
    });

    middlewareTest('KeycloakCanOne allows an authenticated request when no roles are specified', function () use ($one, $request, $next): void {
        \Illuminate\Support\Facades\Auth::$authenticated = true;
        middlewareAssertSame('continued', $one->handle($request, $next));
        middlewareAssertSame([], \Illuminate\Support\Facades\Auth::$calls);
    });

    \TestReporter::summary('Middleware', $passed, $failed);
    exit(\\TestReporter::exitCode());
}
