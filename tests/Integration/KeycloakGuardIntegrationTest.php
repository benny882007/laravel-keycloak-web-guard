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
