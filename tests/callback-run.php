<?php

namespace Illuminate\Auth\Events {
    class Logout
    {
        public function __construct($guard, $user)
        {
        }
    }
}

namespace Illuminate\Http {
    class Request
    {
        private $input;

        public function __construct(array $input = [])
        {
            $this->input = $input;
        }

        public function input($key, $default = null)
        {
            return array_key_exists($key, $this->input) ? $this->input[$key] : $default;
        }
    }

    class RedirectResponse
    {
        public $target;

        public function __construct($target)
        {
            $this->target = $target;
        }
    }
}

namespace Illuminate\Routing {
    class Controller
    {
    }
}

namespace Illuminate\Support\Facades {
    class Auth
    {
        public static $valid = true;

        public static function validate($credentials)
        {
            return self::$valid;
        }
    }
}

namespace Vizir\KeycloakWebGuard\Facades {
    class KeycloakWeb
    {
        public static $validState = true;
        public static $stateAvailable = true;
        public static $stateValidationCalls = 0;
        public static $stateForgotten = false;
        public static $token = ['access_token' => 'callback-access'];
        public static $requestedCode = null;

        public static function validateState($state)
        {
            self::$stateValidationCalls++;
            return self::$validState && self::$stateAvailable && $state === 'expected-state';
        }

        public static function forgetState()
        {
            self::$stateForgotten = true;
            self::$stateAvailable = false;
        }

        public static function getAccessToken($code)
        {
            self::$requestedCode = $code;
            return self::$token;
        }
    }
}

namespace {
    require __DIR__ . '/../src/Exceptions/KeycloakCallbackException.php';
    require __DIR__ . '/../src/Controllers/AuthController.php';

    class CallbackTestRedirector
    {
        public function intended($url)
        {
            return new \Illuminate\Http\RedirectResponse('intended:' . $url);
        }
    }

    function redirect($url = null)
    {
        return $url === null
            ? new CallbackTestRedirector()
            : new \Illuminate\Http\RedirectResponse($url);
    }

    function route($name)
    {
        return 'route:' . $name;
    }

    function config($key, $default = null)
    {
        return $default;
    }

    function resetCallbackFakes()
    {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$validState = true;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateAvailable = true;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateValidationCalls = 0;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten = false;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$token = ['access_token' => 'callback-access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$requestedCode = null;
        \Illuminate\Support\Facades\Auth::$valid = true;
    }

    $passed = 0;
    $failed = 0;

    function callbackTest(string $name, callable $callback): void
    {
        global $passed, $failed;

        resetCallbackFakes();
        try {
            $callback();
            $passed++;
            echo "PASS: {$name}\n";
        } catch (\Throwable $exception) {
            $failed++;
            echo "FAIL: {$name} — {$exception->getMessage()}\n";
        }
    }

    function callbackAssertSame($expected, $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($message ?: 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    function callbackAssertThrows(callable $callback, string $messagePart): void
    {
        try {
            $callback();
        } catch (\Vizir\KeycloakWebGuard\Exceptions\KeycloakCallbackException $exception) {
            if (strpos($exception->getMessage(), $messagePart) !== false) {
                return;
            }

            throw new \RuntimeException('Unexpected callback exception: ' . $exception->getMessage());
        }

        throw new \RuntimeException('Expected KeycloakCallbackException');
    }

    $controller = new \Vizir\KeycloakWebGuard\Controllers\AuthController();

    callbackTest('rejects callback state mismatch and consumes saved state', function () use ($controller): void {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$validState = false;
        callbackAssertThrows(function () use ($controller): void {
            $controller->callback(new \Illuminate\Http\Request(['state' => 'attacker-state', 'code' => 'auth-code']));
        }, 'Invalid state');
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
        callbackAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$requestedCode);
    });

    callbackTest('rejects missing callback state and consumes saved state', function () use ($controller): void {
        callbackAssertThrows(function () use ($controller): void {
            $controller->callback(new \Illuminate\Http\Request(['code' => 'auth-code']));
        }, 'Invalid state');
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
    });

    callbackTest('surfaces Keycloak authorization errors and consumes saved state', function () use ($controller): void {
        callbackAssertThrows(function () use ($controller): void {
            $controller->callback(new \Illuminate\Http\Request([
                'error' => 'access_denied',
                'error_description' => 'User cancelled',
            ]));
        }, 'User cancelled');
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
        callbackAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$requestedCode);
    });

    callbackTest('uses the provider error code when error description is absent', function () use ($controller): void {
        callbackAssertThrows(function () use ($controller): void {
            $controller->callback(new \Illuminate\Http\Request([
                'error' => 'login_required',
            ]));
        }, 'login_required');
    });

    callbackTest('exchanges callback code and redirects after successful authentication', function () use ($controller): void {
        $response = $controller->callback(new \Illuminate\Http\Request([
            'state' => 'expected-state',
            'code' => 'auth-code',
        ]));

        callbackAssertSame('auth-code', \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$requestedCode);
        callbackAssertSame('intended:/admin', $response->target);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
    });

    callbackTest('redirects to login when token validation fails and consumes state', function () use ($controller): void {
        \Illuminate\Support\Facades\Auth::$valid = false;
        $response = $controller->callback(new \Illuminate\Http\Request([
            'state' => 'expected-state',
            'code' => 'auth-code',
        ]));

        callbackAssertSame('route:keycloak.login', $response->target);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
    });

    callbackTest('redirects to login when callback has no authorization code and consumes state', function () use ($controller): void {
        $response = $controller->callback(new \Illuminate\Http\Request([
            'state' => 'expected-state',
        ]));

        callbackAssertSame('route:keycloak.login', $response->target);
        callbackAssertSame(null, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$requestedCode);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
    });


    callbackTest('rejects a provider error callback with invalid state before trusting its error', function () use ($controller): void {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$validState = false;
        callbackAssertThrows(function () use ($controller): void {
            $controller->callback(new \Illuminate\Http\Request([
                'state' => 'attacker-state',
                'error' => 'access_denied',
                'error_description' => 'Untrusted error text',
            ]));
        }, 'Invalid state');
        callbackAssertSame(1, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateValidationCalls);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);
    });

    callbackTest('rejects replay of a callback state after successful authentication', function () use ($controller): void {
        $request = new \Illuminate\Http\Request([
            'state' => 'expected-state',
            'code' => 'auth-code',
        ]);

        $controller->callback($request);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten);

        callbackAssertThrows(function () use ($controller, $request): void {
            $controller->callback($request);
        }, 'Invalid state');
    });

    echo "\nCallback result: {$passed} passed, {$failed} failed\n";
    exit($failed === 0 ? 0 : 1);
}
