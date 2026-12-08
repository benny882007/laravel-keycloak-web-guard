<?php

namespace GuzzleHttp {
    if (! interface_exists(ClientInterface::class)) {
        interface ClientInterface
        {
        }
    }
}

namespace GuzzleHttp\Exception {
    if (! interface_exists(GuzzleException::class)) {
        interface GuzzleException
        {
        }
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
        public static $values = [];
        public static $gets = [];
        public static $puts = [];

        public static function get($key, $default = null)
        {
            self::$gets[] = $key;
            return array_key_exists($key, self::$values) ? self::$values[$key] : $default;
        }

        public static function put($key, $value)
        {
            self::$puts[] = [$key, $value];
            self::$values[$key] = $value;
        }

        public static function reset()
        {
            self::$values = [];
            self::$gets = [];
            self::$puts = [];
        }
    }

    class Config
    {
        public static $debug = false;

        public static function get($key, $default = null)
        {
            if ($key === 'app.debug') {
                return self::$debug;
            }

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

        public function reset()
        {
            $this->values = [];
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

    function url($path = '')
    {
        return 'https://application.example' . ($path === '/' ? '/' : $path);
    }
}
