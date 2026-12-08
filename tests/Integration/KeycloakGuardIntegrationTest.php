<?php

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Orchestra\Testbench\TestCase;
use Vizir\KeycloakWebGuard\Auth\Guard\KeycloakWebGuard;
use Vizir\KeycloakWebGuard\KeycloakWebGuardServiceProvider;
use Vizir\KeycloakWebGuard\Models\KeycloakUser;

class KeycloakGuardIntegrationTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [KeycloakWebGuardServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('auth.defaults.guard', 'web');
        $this->app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'keycloak-guard-integration-' . uniqid('', true);
        if (! is_dir($sessionPath)) {
            mkdir($sessionPath, 0700, true);
        }
        $this->app['config']->set('session.driver', 'file');
        $this->app['config']->set('session.files', $sessionPath);
        $this->app['config']->set('auth.guards.keycloak-integration', [
            'driver' => 'keycloak-web',
            'provider' => 'keycloak-integration-users',
        ]);
        $this->app['config']->set('auth.providers.keycloak-integration-users', [
            'driver' => 'keycloak-users',
            'model' => KeycloakUser::class,
        ]);
        $this->app['config']->set('keycloak-web.routes', [
            'login' => 'sso/login',
            'logout' => false,
            'register' => false,
            'callback' => false,
        ]);
    }

    public function test_named_guard_is_created_by_the_real_auth_manager(): void
    {
        $guard = Auth::guard('keycloak-integration');

        $this->assertInstanceOf(KeycloakWebGuard::class, $guard);
        $this->assertSame($guard, Auth::guard('keycloak-integration'));
    }

    private function authenticateNamedGuardAndCaptureEvent()
    {
        $service = new class {
            public function retrieveToken()
            {
                return ['access_token' => 'integration-token'];
            }

            public function getUserProfile(array $credentials)
            {
                return [
                    'name' => 'Integration User',
                    'email' => 'integration@example.test',
                ];
            }
        };

        $this->app->instance('keycloak-web', $service);

        $captured = null;
        Event::listen(Authenticated::class, function (Authenticated $event) use (&$captured): void {
            $captured = $event;
        });

        $guard = Auth::guard('keycloak-integration');
        $this->assertTrue($guard->authenticate());
        $this->assertInstanceOf(Authenticated::class, $captured);

        return $captured;
    }

    public function test_authenticated_event_uses_the_named_guard(): void
    {
        $event = $this->authenticateNamedGuardAndCaptureEvent();

        $this->assertSame('keycloak-integration', $event->guard);
    }

    public function test_authenticated_event_contains_the_named_guards_user(): void
    {
        $event = $this->authenticateNamedGuardAndCaptureEvent();

        $this->assertInstanceOf(KeycloakUser::class, $event->user);
        $this->assertSame('Integration User', $event->user->name);
    }

    public function test_authenticated_event_uses_the_configured_default_guard_and_user(): void
    {
        $this->app['config']->set('auth.defaults.guard', 'keycloak-integration');

        $event = $this->authenticateNamedGuardAndCaptureEvent();

        $this->assertSame('keycloak-integration', $event->guard);
        $this->assertInstanceOf(KeycloakUser::class, $event->user);
    }


    private function bindSessionBackedCallbackService(bool $throwOnTokenExchange = false): void
    {
        $service = new class($throwOnTokenExchange) {
            private $throwOnTokenExchange;

            public function __construct(bool $throwOnTokenExchange)
            {
                $this->throwOnTokenExchange = $throwOnTokenExchange;
            }
            public function getLoginUrl() { return 'https://identity.example/auth?state=integration-state'; }
            public function saveState() { session()->put('_keycloak_state', 'integration-state'); session()->save(); }
            public function validateState($state) { return ! empty($state) && session()->get('_keycloak_state') === $state; }
            public function forgetState() { session()->forget('_keycloak_state'); session()->save(); }
            public function getAccessToken($code) {
                if ($this->throwOnTokenExchange) {
                    throw new \RuntimeException('Token exchange failed');
                }
                return ['access_token' => 'integration-access', 'id_token' => 'integration-id'];
            }
            public function saveToken($credentials) { session()->put('_keycloak_token', $credentials); session()->save(); }
            public function retrieveToken() { return session()->get('_keycloak_token'); }
            public function getUserProfile(array $credentials) { return ['name' => 'Callback Integration User', 'email' => 'callback-integration@example.test']; }
        };
        $this->app->instance('keycloak-web', $service);
        $this->app['config']->set('auth.defaults.guard', 'keycloak-integration');
    }

    public function test_session_cookie_helper_really_selects_independent_sessions(): void
    {
        \Illuminate\Support\Facades\Route::middleware('web')->get('/integration/session-id', function () {
            return response()->json(['id' => session()->getId()]);
        });

        $cookie = $this->app['config']->get('session.cookie');

        $sessionA = $this->withUnencryptedCookie($cookie, 'integration-session-a')
            ->get('/integration/session-id')
            ->assertOk()
            ->json('id');

        $sessionB = $this->withUnencryptedCookie($cookie, 'integration-session-b')
            ->get('/integration/session-id')
            ->assertOk()
            ->json('id');

        $this->assertNotSame($sessionA, $sessionB, 'The test client must select different session IDs for different cookies.');
    }

    public function test_callback_state_is_isolated_between_independent_sessions(): void
    {
        $this->bindSessionBackedCallbackService();
        $cookie = $this->app['config']->get('session.cookie');

        \Illuminate\Support\Facades\Route::middleware('web')->get('/integration/session-state', function () {
            return response()->json([
                'id' => session()->getId(),
                'state' => session()->get('_keycloak_state'),
            ]);
        });

        $this->withUnencryptedCookie($cookie, 'integration-session-a')
            ->get('/login')
            ->assertRedirect();

        $sessionA = $this->withUnencryptedCookie($cookie, 'integration-session-a')
            ->get('/integration/session-state')
            ->assertOk()
            ->json();

        $sessionB = $this->withUnencryptedCookie($cookie, 'integration-session-b')
            ->get('/integration/session-state')
            ->assertOk()
            ->json();

        $this->assertNotSame($sessionA['id'], $sessionB['id'], 'The callback test must use distinct session IDs.');
        $this->assertNull($sessionB['state'], 'Session B must not inherit OAuth state created in session A.');

        $this->withUnencryptedCookie($cookie, 'integration-session-b')
            ->get('/callback?state=integration-state&code=integration-code')
            ->assertServerError();

        $this->withUnencryptedCookie($cookie, 'integration-session-a')
            ->get('/callback?state=integration-state&code=integration-code')
            ->assertRedirect('/admin');
    }

    public function test_callback_replay_is_rejected_independently_of_state_cleanup_assertion(): void
    {
        $this->bindSessionBackedCallbackService();
        $this->get('/login')->assertRedirect();

        $first = $this->get('/callback?state=integration-state&code=integration-code');
        $first->assertRedirect('/admin');

        $replay = $this->get('/callback?state=integration-state&code=integration-code');

        $this->assertNotSame('/admin', $replay->headers->get('Location'));
    }

    public function test_callback_consumes_state_after_success_and_rejects_replay(): void
    {
        $this->bindSessionBackedCallbackService();
        $this->get('/login')->assertRedirect();
        $this->assertSame('integration-state', session()->get('_keycloak_state'));
        $this->get('/callback?state=integration-state&code=integration-code')->assertRedirect('/admin');
        $this->assertNull(session()->get('_keycloak_state'));
        $replay = $this->get('/callback?state=integration-state&code=integration-code');
        $this->assertNotSame('/admin', $replay->headers->get('Location'));
    }

    public function test_callback_consumes_state_when_provider_returns_an_error(): void
    {
        $this->bindSessionBackedCallbackService();
        $this->get('/login')->assertRedirect();
        $this->assertSame('integration-state', session()->get('_keycloak_state'));
        $this->get('/callback?error=access_denied&error_description=Cancelled')->assertServerError();
        $this->assertNull(session()->get('_keycloak_state'));
    }

    public function test_callback_consumes_state_when_token_exchange_throws(): void
    {
        $this->bindSessionBackedCallbackService(true);
        $this->get('/login')->assertRedirect();
        $this->assertSame('integration-state', session()->get('_keycloak_state'));

        $this->get('/callback?state=integration-state&code=integration-code')->assertServerError();

        $this->assertNull(session()->get('_keycloak_state'));
    }

    public function test_callback_consumes_state_when_authentication_fails(): void
    {
        $this->bindSessionBackedCallbackService();
        Auth::shouldReceive('validate')->once()->andReturn(false);

        $this->get('/login')->assertRedirect();
        $this->assertSame('integration-state', session()->get('_keycloak_state'));

        $this->get('/callback?state=integration-state&code=integration-code')
            ->assertRedirect(route('keycloak.login'));

        $this->assertNull(session()->get('_keycloak_state'));
    }

    public function test_provider_error_is_not_processed_before_state_validation(): void
    {
        $this->bindSessionBackedCallbackService();
        $this->withoutExceptionHandling();

        try {
            $this->get('/callback?error=access_denied&error_description=Cancelled');
            $this->fail('A provider error without a valid state must be rejected as invalid state.');
        } catch (\Vizir\KeycloakWebGuard\Exceptions\KeycloakCallbackException $exception) {
            $this->assertSame('[Keycloak Error] Invalid state', $exception->getMessage());
        }
    }

    public function test_callback_consumes_state_when_authorization_code_is_missing(): void
    {
        $this->bindSessionBackedCallbackService();
        $this->get('/login')->assertRedirect();
        $this->assertSame('integration-state', session()->get('_keycloak_state'));

        $this->get('/callback?state=integration-state')
            ->assertRedirect(route('keycloak.login'));

        $this->assertNull(session()->get('_keycloak_state'));
    }

    public function test_callback_clears_state_when_returned_state_is_invalid(): void
    {
        $this->bindSessionBackedCallbackService();
        $this->get('/login')->assertRedirect();
        $this->assertSame('integration-state', session()->get('_keycloak_state'));

        $this->get('/callback?state=attacker-controlled&code=integration-code')
            ->assertServerError();

        $this->assertNull(session()->get('_keycloak_state'));
    }

    public function test_keycloak_middleware_group_uses_the_real_session_and_route_pipeline(): void
    {
        \Illuminate\Support\Facades\Route::middleware('keycloak-web')
            ->get('/integration/protected', function () {
                return 'protected';
            });

        $this->get('/integration/protected')
            ->assertRedirect(route('keycloak.login'));
    }
}
