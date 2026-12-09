<?php

namespace Illuminate\Auth {
    class AuthenticationException extends \Exception
    {
    }
}

namespace Illuminate\Support {
    class ServiceProvider
    {
        protected $app;

        public function __construct($app)
        {
            $this->app = $app;
        }

        protected function publishes($paths, $group = null)
        {
            \TestProviderState::$published = [$paths, $group];
        }

        protected function mergeConfigFrom($path, $key)
        {
            \TestProviderState::$merged = [$path, $key];
        }
    }
}

namespace Illuminate\Support\Facades {
    class Facade
    {
        protected static function getFacadeAccessor()
        {
            return null;
        }
    }

    class Auth
    {
        public static $providers = [];
        public static $guards = [];

        public static function provider($name, $callback)
        {
            self::$providers[$name] = $callback;
        }

        public static function extend($name, $callback)
        {
            self::$guards[$name] = $callback;
        }
    }

    class Config
    {
        public static $values = [];

        public static function get($key, $default = null)
        {
            return array_key_exists($key, self::$values) ? self::$values[$key] : $default;
        }
    }

    class Gate
    {
        public static $abilities = [];

        public static function define($name, $callback)
        {
            self::$abilities[$name] = $callback;
        }
    }
}

namespace Illuminate\Session\Middleware {
    class StartSession
    {
    }
}

namespace {
    require_once __DIR__ . '/TestAssertions.php';
require_once __DIR__ . '/TestReporter.php';

    use Vizir\KeycloakWebGuard\KeycloakWebGuardServiceProvider;

    require __DIR__ . '/IlluminateAuthStub.php';
    require __DIR__ . '/../src/Auth/KeycloakWebUserProvider.php';
    require __DIR__ . '/../src/KeycloakWebGuardServiceProvider.php';
    require __DIR__ . '/../src/Facades/KeycloakWeb.php';
    require __DIR__ . '/../src/Exceptions/KeycloakCanException.php';

    class TestProviderModel
    {
        public $attributes;

        public function __construct($attributes)
        {
            $this->attributes = $attributes;
        }
    }

    class TestGateUser
    {
        private $result;

        public function __construct($result)
        {
            $this->result = $result;
        }

        public function hasRole($roles, $resource)
        {
            return $this->result;
        }
    }

    class TestProviderState
    {
        public static $published = null;
        public static $merged = null;
    }

    class TestRouter
    {
        public $groups = [];
        public $aliases = [];
        public $routes = [];
        private $middleware = [];

        public function middlewareGroup($name, $middleware)
        {
            $this->groups[$name] = $middleware;
        }

        public function aliasMiddleware($name, $class)
        {
            $this->aliases[$name] = $class;
        }

        public function middleware($name)
        {
            $this->middleware = [$name];
            return $this;
        }

        public function get($uri, $action)
        {
            $route = new TestRoute($uri, $action, $this->middleware);
            $this->routes[] = $route;
            $this->middleware = [];
            return $route;
        }
    }

    class TestRoute
    {
        public $uri;
        public $action;
        public $middleware;
        public $routeName = null;

        public function __construct($uri, $action, $middleware)
        {
            $this->uri = $uri;
            $this->action = $action;
            $this->middleware = $middleware;
        }

        public function name($name)
        {
            $this->routeName = $name;
            return $this;
        }
    }

    class TestContainer implements ArrayAccess
    {
        public $router;
        public $bindings = [];
        public $conditional = [];

        public function __construct()
        {
            $this->router = new TestRouter();
        }

        public function bind($abstract, $concrete)
        {
            $this->bindings[$abstract] = $concrete;
        }

        public function when($concrete)
        {
            $this->conditional['concrete'] = $concrete;
            return new TestConditionalBinding($this);
        }

        public function make($abstract)
        {
            if ($abstract === 'router') {
                return $this->router;
            }

            throw new RuntimeException('Unexpected make: ' . $abstract);
        }

        public function offsetExists($offset): bool
        {
            return $offset === 'router';
        }

        public function offsetGet($offset)
        {
            return $offset === 'router' ? $this->router : null;
        }

        public function offsetSet($offset, $value): void
        {
        }

        public function offsetUnset($offset): void
        {
        }
    }

    class TestConditionalBinding
    {
        private $app;

        public function __construct($app)
        {
            $this->app = $app;
        }

        public function needs($abstract)
        {
            $this->app->conditional['needs'] = $abstract;
            return $this;
        }

        public function give($resolver)
        {
            $this->app->conditional['resolver'] = $resolver;
        }
    }

    $passed = 0;
    $failed = 0;

    function providerTest($name, callable $callback)
    {
        global $passed, $failed;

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

    function providerAssertSame($expected, $actual, $message = '')
    {
        \TestAssertions::same($expected, $actual, (string) $message);
    }

    function config_path($path)
    {
        return '/application/config/' . $path;
    }

    function providerFixture($routes = null)
    {
        \Illuminate\Support\Facades\Auth::$providers = [];
        \Illuminate\Support\Facades\Auth::$guards = [];
        \Illuminate\Support\Facades\Config::$values = [
            'keycloak-web.routes' => $routes === null ? [
                'login' => 'sso/login',
                'logout' => 'sso/logout',
                'register' => false,
                'callback' => 'sso/callback',
            ] : $routes,
        ];
        \Illuminate\Support\Facades\Gate::$abilities = [];
        TestProviderState::$published = null;
        TestProviderState::$merged = null;

        $app = new TestContainer();
        $provider = new KeycloakWebGuardServiceProvider($app);

        return [$provider, $app];
    }

    providerTest('registers the custom Keycloak guard driver', function () {
        list($provider, $app) = providerFixture();
        $provider->register();

        providerAssertSame(true, isset(\Illuminate\Support\Facades\Auth::$guards['keycloak-web']));
        providerAssertSame('keycloak-web', array_keys(\Illuminate\Support\Facades\Auth::$guards)[0]);
    });

    providerTest('binds the Keycloak service facade accessor', function () {
        list($provider, $app) = providerFixture();
        $provider->register();

        providerAssertSame(true, isset($app->bindings['keycloak-web']));
        providerAssertSame('keycloak-web', array_keys($app->bindings)[0]);
    });

    providerTest('registers the middleware group with session startup first', function () {
        list($provider, $app) = providerFixture();
        $provider->register();

        providerAssertSame([
            \Illuminate\Session\Middleware\StartSession::class,
            \Vizir\KeycloakWebGuard\Middleware\KeycloakAuthenticated::class,
        ], $app->router->groups['keycloak-web']);
    });

    providerTest('registers both role middleware aliases', function () {
        list($provider, $app) = providerFixture();
        $provider->register();

        providerAssertSame(\Vizir\KeycloakWebGuard\Middleware\KeycloakCan::class, $app->router->aliases['keycloak-web-can']);
        providerAssertSame(\Vizir\KeycloakWebGuard\Middleware\KeycloakCanOne::class, $app->router->aliases['keycloak-web-can-one']);
    });

    providerTest('registers configured routes and skips disabled routes', function () {
        list($provider, $app) = providerFixture();
        $provider->register();

        providerAssertSame(3, count($app->router->routes));
        providerAssertSame(['keycloak.login', 'keycloak.logout', 'keycloak.callback'], array_map(function ($route) {
            return $route->routeName;
        }, $app->router->routes));
        providerAssertSame(['web'], $app->router->routes[0]->middleware);
        providerAssertSame('sso/login', $app->router->routes[0]->uri);
    });

    providerTest('registers only routes enabled by a sparse route configuration', function () {
        list($provider, $app) = providerFixture([
            'login' => false,
            'logout' => false,
            'register' => 'sso/register',
            'callback' => false,
        ]);
        $provider->register();
        providerAssertSame(['keycloak.register'], array_map(function ($route) {
            return $route->routeName;
        }, $app->router->routes));
    });

    providerTest('registers the Keycloak user provider and authorization gate', function () {
        list($provider, $app) = providerFixture();
        $provider->boot();

        providerAssertSame(true, isset(\Illuminate\Support\Facades\Auth::$providers['keycloak-users']));
        providerAssertSame(true, isset(\Illuminate\Support\Facades\Gate::$abilities['keycloak-web']));
    });

    providerTest('user-provider callback creates the configured provider and model', function () {
        list($provider, $app) = providerFixture();
        $provider->boot();

        $factory = \Illuminate\Support\Facades\Auth::$providers['keycloak-users'];
        $userProvider = $factory($app, ['model' => TestProviderModel::class]);

        providerAssertSame(true, $userProvider instanceof \Vizir\KeycloakWebGuard\Auth\KeycloakWebUserProvider);

        $user = $userProvider->retrieveByCredentials(['sub' => 'subject-123']);
        providerAssertSame(true, $user instanceof TestProviderModel);
        providerAssertSame(['sub' => 'subject-123'], $user->attributes);
    });

    providerTest('Gate callback preserves allow and deny decisions', function () {
        list($provider, $app) = providerFixture();
        $provider->boot();

        $gate = \Illuminate\Support\Facades\Gate::$abilities['keycloak-web'];

        providerAssertSame(true, $gate(new TestGateUser(true), ['editor'], 'client-a'));
        providerAssertSame(null, $gate(new TestGateUser(false), ['editor'], 'client-a'));
    });

    providerTest('publishes and merges the package configuration', function () {
        list($provider, $app) = providerFixture();
        $provider->boot();

        providerAssertSame('config', TestProviderState::$published[1]);
        providerAssertSame(dirname(__DIR__) . '/src/../config/keycloak-web.php', array_keys(TestProviderState::$published[0])[0]);
        providerAssertSame('keycloak-web', TestProviderState::$merged[1]);
    });

    providerTest('facade exposes the registered service accessor', function () {
        $method = new ReflectionMethod(\Vizir\KeycloakWebGuard\Facades\KeycloakWeb::class, 'getFacadeAccessor');
        $method->setAccessible(true);

        providerAssertSame('keycloak-web', $method->invoke(null));
    });

    providerTest('KeycloakCanException remains catchable as an authentication exception', function () {
        $exception = new \Vizir\KeycloakWebGuard\Exceptions\KeycloakCanException('Access denied');

        providerAssertSame(true, $exception instanceof \Illuminate\Auth\AuthenticationException);
        providerAssertSame('Access denied', $exception->getMessage());
    });

    \TestReporter::summary('Provider', $passed, $failed);
    exit(\\TestReporter::exitCode());
}
