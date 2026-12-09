<?php

namespace Illuminate\Auth\Events {
    class Logout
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

        public static function getDefaultDriver()
        {
            return 'web';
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
        public static $savedState = false;
        public static $forgottenToken = false;

        public static function getLoginUrl()
        {
            return 'https://identity.example/login';
        }

        public static function saveState()
        {
            self::$savedState = true;
        }

        public static function getLogoutUrl()
        {
            return 'https://identity.example/logout';
        }

        public static function forgetToken()
        {
            self::$forgottenToken = true;
        }

        public static function getRegisterUrl()
        {
            return 'https://identity.example/register';
        }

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
    require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';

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

    function Auth()
    {
        return new class {
            public function user()
            {
                return 'current-user';
            }
        };
    }

    function event($event)
    {
        $GLOBALS['callbackEvents'][] = $event;
    }

    function resetCallbackFakes()
    {
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$validState = true;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateAvailable = true;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateValidationCalls = 0;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$stateForgotten = false;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$token = ['access_token' => 'callback-access'];
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$requestedCode = null;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$savedState = false;
        \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$forgottenToken = false;
        \Illuminate\Support\Facades\Auth::$valid = true;
        $GLOBALS['callbackEvents'] = [];
    }

    $passed = 0;
    $failed = 0;

    function callbackTest(string $name, callable $callback): void
    {
        global $passed, $failed;

        resetCallbackFakes();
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

    function callbackAssertSame($expected, $actual, string $message = ''): void
    {
        \TestAssertions::same($expected, $actual, $message);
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

    callbackTest('login redirects to the provider and saves callback state', function () use ($controller): void {
        $response = $controller->login();

        callbackAssertSame('https://identity.example/login', $response->target);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$savedState);
    });

    callbackTest('register redirects to the provider registration URL', function () use ($controller): void {
        $response = $controller->register();

        callbackAssertSame('https://identity.example/register', $response->target);
    });

    callbackTest('logout clears the token, emits a logout event and redirects', function () use ($controller): void {
        $response = $controller->logout();

        callbackAssertSame('https://identity.example/logout', $response->target);
        callbackAssertSame(true, \Vizir\KeycloakWebGuard\Facades\KeycloakWeb::$forgottenToken);
        callbackAssertSame(1, count($GLOBALS['callbackEvents']));
        callbackAssertSame('web', $GLOBALS['callbackEvents'][0]->guard);
        callbackAssertSame('current-user', $GLOBALS['callbackEvents'][0]->user);
    });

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

    \TestReporter::summary('Callback', $passed, $failed);
    exit(\\TestReporter::exitCode());
}
