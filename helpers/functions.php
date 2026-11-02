<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Base\BaseView;
use Zap\Core\Container\Container;
use Zap\Core\Http\Request;
use Zap\Core\Http\Response;
use Zap\Core\Http\Router;
use Zap\Core\Utils\Envy;
use Zap\Core\Utils\AssetsLoader;
use Zap\Core\Utils\Vite;
use Zap\Core\Utils\File;

if (!function_exists('app')) {
    function app(?string $id = null): mixed
    {
        $container = $GLOBALS['zap_container'] ?? null;
        if (!$container instanceof Container) {
            throw new RuntimeException('The application container has not been bootstrapped.');
        }
        return $id === null ? $container : $container->get($id);
    }
}

if (!function_exists('model')) {
    function model(string $name): mixed
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid model name: {$name}");
        }

        $class = str_contains($name, '\\')
            ? $name
            : 'Zap\\App\\Models\\' . $name;

        if (!str_starts_with($class, 'Zap\\App\\Models\\')) {
            throw new InvalidArgumentException('Models must be inside the Zap\\App\\Models namespace.');
        }
        if (!class_exists($class)) {
            throw new RuntimeException("Model {$name} was not found in app/Models.");
        }

        $instance = app($class);
        if (!is_object($instance) || !is_a($instance, $class)) {
            throw new RuntimeException("The container did not resolve {$name} to an instance of {$class}.");
        }
        return $instance;
    }
}

if (!function_exists('load_env')) {
    function load_env(?string $location = null, bool $override = false): Envy
    {
        return Envy::load($location ?? BASE_PATH . DIRECTORY_SEPARATOR . '.env', $override);
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Envy::get($key, $default);
    }
}

if (!function_exists('set_env')) {
    function set_env(string $key, mixed $value): void
    {
        Envy::set($key, $value);
    }
}

if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        static $loaded = [];

        if ($key === null || $key === '') {
            return $key === null ? $loaded : $default;
        }
        $segments = explode('.', $key);
        $file = array_shift($segments);
        if ($file === null || preg_match('/^[A-Za-z0-9_-]+$/', $file) !== 1) {
            throw new InvalidArgumentException('Config keys must start with a valid config file name.');
        }

        if (!array_key_exists($file, $loaded)) {
            $path = BASE_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . $file . '.php';
            if (!is_file($path)) {
                throw new RuntimeException("Config file not found: {$file}");
            }
            $values = require $path;
            if (!is_array($values)) {
                throw new RuntimeException("Config file {$file}.php must return an array.");
            }
            $loaded[$file] = $values;
        }

        $value = $loaded[$file];
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

if (!function_exists('view')) {
    function view(string $name, array $data = [], array $assets = []): Response
    {
        return BaseView::render($name, $data, $assets);
    }
}

if (!function_exists('json')) {
    function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }
}

if (!function_exists('xml')) {
    function xml(string|\SimpleXMLElement|array $data, int $status = 200, string $root = 'root'): Response
    {
        return Response::xml($data, $status, [], $root);
    }
}

if (!function_exists('sitemap')) {
    function sitemap(array $urls, int $status = 200): Response
    {
        return Response::sitemap($urls, $status);
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url, int $status = 302): Response
    {
        return Response::redirect($url, $status);
    }
}

if (!function_exists('route')) {
    function route(string $name, array $parameters = []): string
    {
        $router = $GLOBALS['zap_router'] ?? null;
        if (!$router instanceof Router) {
            throw new RuntimeException('The application router has not been bootstrapped.');
        }
        return $router->url($name, $parameters);
    }
}

if (!function_exists('get_protocol')) {
    function get_protocol(): string
    {
        $server = $_SERVER;
        $container = $GLOBALS['zap_container'] ?? null;
        if ($container instanceof Container && $container->has(Request::class)) {
            $request = $container->get(Request::class);
            if ($request instanceof Request) {
                $server = [
                    'HTTPS' => $request->server('HTTPS'),
                    'REQUEST_SCHEME' => $request->server('REQUEST_SCHEME'),
                    'SERVER_PORT' => $request->server('SERVER_PORT'),
                ];
            }
        }

        $https = strtolower((string) ($server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return 'https';
        }
        if (strtolower((string) ($server['REQUEST_SCHEME'] ?? '')) === 'https'
            || (string) ($server['SERVER_PORT'] ?? '') === '443'
        ) {
            return 'https';
        }
        return 'http';
    }
}

if (!function_exists('base_url')) {
    function base_url(string $path = ''): string
    {
        if (str_contains($path, "\r") || str_contains($path, "\n")) {
            throw new InvalidArgumentException('Base URL path contains invalid characters.');
        }
        if (preg_match('#^[A-Za-z][A-Za-z0-9+.-]*:#', $path) === 1 || str_starts_with($path, '//')) {
            throw new InvalidArgumentException('Base URL accepts a relative path, not an absolute URL.');
        }

        $server = $_SERVER;
        $basePath = '';
        $container = $GLOBALS['zap_container'] ?? null;
        if ($container instanceof Container && $container->has(Request::class)) {
            $request = $container->get(Request::class);
            if ($request instanceof Request) {
                $server = [
                    'HTTP_HOST' => $request->server('HTTP_HOST'),
                    'SERVER_NAME' => $request->server('SERVER_NAME'),
                    'SERVER_PORT' => $request->server('SERVER_PORT'),
                    'HTTPS' => $request->server('HTTPS'),
                    'REQUEST_SCHEME' => $request->server('REQUEST_SCHEME'),
                ];
                $basePath = $request->basePath();
            }
        }

        $host = (string) ($server['HTTP_HOST'] ?? $server['SERVER_NAME'] ?? '');
        if ($host === '' || preg_match('/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:]+\])(?::[0-9]{1,5})?$/', $host) !== 1) {
            throw new RuntimeException('Cannot generate a base URL: the request host is missing or invalid.');
        }

        if (preg_match('/:(\d+)$/', $host, $portMatch) === 1 && (int) $portMatch[1] > 65535) {
            throw new RuntimeException('Cannot generate a base URL: the request port is invalid.');
        }

        $prefix = $basePath === '' ? '' : '/' . trim($basePath, '/');
        $relativePath = ltrim($path, '/');
        $url = get_protocol() . '://' . $host . $prefix;
        if ($relativePath === '') {
            return rtrim($url, '/') . '/';
        }
        return rtrim($url, '/') . '/' . $relativePath;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $container = $GLOBALS['zap_container'] ?? null;
        $request = $container instanceof Container && $container->has(Request::class)
            ? $container->get(Request::class)
            : null;
        return (new AssetsLoader($request))->url($path);
    }
}

if (!function_exists('vite')) {
    function vite(array|string|null $entries = null): string
    {
        return Vite::render($entries);
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if( !function_exists('get_media')) {
    function get_media(string $path): string
    {
        $file = new File();
        return $file->get_media($path);
    }
}

if (!function_exists('service')) {
    function service(string $name, mixed ...$params)
    {
        if (class_exists($name)) {
            return new $name(...$params);
        } else {
            throw new Exception("Class {$name} not found!");
        }
    }
}

if (!function_exists('arrToObject')) {
    function arrToObject(array $array): object
    {
        return json_decode(json_encode($array));
    }
}