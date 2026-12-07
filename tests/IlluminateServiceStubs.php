<?php

namespace GuzzleHttp {
    interface ClientInterface
    {
    }
}

namespace GuzzleHttp\Exception {
    interface GuzzleException
    {
    }
}

namespace Illuminate\Support {
    class Arr
    {
        public static function get($array, $key, $default = null)
        {
            if (! is_array($array)) {
                return $default;
            }

            return array_key_exists($key, $array) ? $array[$key] : $default;
        }
    }
}

namespace Illuminate\Support\Facades {
    class Log
    {
        public static function error($message)
        {
        }
    }

    class Cache
    {
        public static function get($key, $default = null)
        {
            return $default;
        }

        public static function put($key, $value)
        {
        }
    }

    class Config
    {
        public static function get($key, $default = null)
        {
            $values = [
                'keycloak-web.base_url' => 'https://identity.example/',
                'keycloak-web.realm' => 'test',
                'keycloak-web.client_id' => 'web-client',
                'keycloak-web.client_secret' => null,
                'keycloak-web.cache_openid' => false,
                'keycloak-web.redirect_logout' => null,
                'keycloak-web.scopes' => [],
            ];

            return array_key_exists($key, $values) ? $values[$key] : $default;
        }
    }
}

namespace {
    class KeycloakTestSession
    {
        private $values = [];

        public function get($key)
        {
            return $this->values[$key] ?? null;
        }

        public function put($key, $value)
        {
            $this->values[$key] = $value;
        }

        public function forget($key)
        {
            unset($this->values[$key]);
        }

        public function save()
        {
        }
    }

    function session()
    {
        static $session;

        if ($session === null) {
            $session = new KeycloakTestSession();
        }

        return $session;
    }

    function route($name)
    {
        return 'https://application.example/auth/callback';
    }
}
