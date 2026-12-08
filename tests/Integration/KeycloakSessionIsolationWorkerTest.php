<?php

use Illuminate\Support\Facades\Auth;
use Orchestra\Testbench\TestCase;
use Vizir\KeycloakWebGuard\KeycloakWebGuardServiceProvider;
use Vizir\KeycloakWebGuard\Models\KeycloakUser;

class KeycloakSessionIsolationWorkerTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [KeycloakWebGuardServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $sessionPath = getenv('KEYCLOAK_SESSION_ISOLATION_DIR');
        if (! is_string($sessionPath) || $sessionPath === '') {
            throw new RuntimeException('Missing shared session directory.');
        }

        $this->app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $this->app['config']->set('session.driver', 'file');
        $this->app['config']->set('session.files', $sessionPath);
        $this->app['config']->set('auth.defaults.guard', 'keycloak-integration');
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

        $service = new class {
            public function getLoginUrl()
            {
                return 'https://identity.example/auth?state=integration-state';
            }

            public function saveState()
            {
                session()->put('_keycloak_state', 'integration-state');
                session()->save();
            }

            public function validateState($state)
            {
                return ! empty($state) && session()->get('_keycloak_state') === $state;
            }

            public function forgetState()
            {
                session()->forget('_keycloak_state');
                session()->save();
            }

            public function getAccessToken($code)
            {
                return ['access_token' => 'integration-access', 'id_token' => 'integration-id'];
            }

            public function saveToken($credentials)
            {
                session()->put('_keycloak_token', $credentials);
                session()->save();
            }

            public function retrieveToken()
            {
                return session()->get('_keycloak_token');
            }

            public function getUserProfile(array $credentials)
            {
                return ['name' => 'Process Isolation User', 'email' => 'process-isolation@example.test'];
            }
        };

        $this->app->instance('keycloak-web', $service);
    }

    public function test_worker_runs_one_independent_session_request(): void
    {
        $mode = getenv('KEYCLOAK_SESSION_ISOLATION_MODE');
        $resultPath = getenv('KEYCLOAK_SESSION_ISOLATION_RESULT');

        if ($mode === 'login') {
            $response = $this->get('/login');
            $response->assertRedirect();
            $this->assertSame('integration-state', session()->get('_keycloak_state'));
        } elseif ($mode === 'callback') {
            $response = $this->get('/callback?state=integration-state&code=integration-code');
            $response->assertServerError();
            $this->assertNull(session()->get('_keycloak_state'));
        } else {
            $this->fail('Unknown session-isolation worker mode.');
        }

        $result = [
            'pid' => getmypid(),
            'session_id' => session()->getId(),
            'state_after' => session()->get('_keycloak_state'),
            'status' => $response->getStatusCode(),
        ];

        file_put_contents($resultPath, json_encode($result, JSON_UNESCAPED_SLASHES));
    }
}
