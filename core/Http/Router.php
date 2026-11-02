<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Http;

use Psr\Container\ContainerInterface;
use Zap\Core\Container\Container;
use Zap\Core\Utils\AssetsLoader;
use Zap\Core\Utils\CacheManager;

final class Router
{
    private static ?self $active = null;
    private array $exact = [];
    private array $dynamic = [];
    private array $routes = [];
    private array $named = [];
    private array $middlewareAliases = [];
    private array $groups = [];
    private string $basePath = '';
    private ?CacheManager $cache = null;
    private bool $routesCacheEnabled = false;
    private bool $controllerCacheEnabled = false;
    private ?array $controllerMap = null;

    public function __construct(private ?Container $container = null)
    {
        $this->container ??= new Container();
        self::$active = $this;
    }

    public function enableRoutesCache(?CacheManager $cache = null): void
    {
        $this->cache ??= $cache ?? new CacheManager();
        $this->routesCacheEnabled = true;
    }

    public function enableControllerCache(?CacheManager $cache = null): void
    {
        $this->cache ??= $cache ?? new CacheManager();
        $this->controllerCacheEnabled = true;
    }

    public function isRoutesCacheEnabled(): bool
    {
        return $this->routesCacheEnabled;
    }

    public function isControllerCacheEnabled(): bool
    {
        return $this->controllerCacheEnabled;
    }

    public function setCacheManager(CacheManager $cache): void
    {
        $this->cache = $cache;
    }

    public function loadRoutesCache(array $definitions): void
    {
        foreach ($definitions as $definition) {
            if (
                !is_array($definition)
                || !isset($definition['method'], $definition['path'], $definition['action'])
                || !is_string($definition['method'])
                || !is_string($definition['path'])
                || (!is_string($definition['action']) && !$this->isControllerAction($definition['action']))
                || !is_array($definition['constraints'] ?? [])
                || !is_array($definition['middleware'] ?? [])
            ) {
                throw new \RuntimeException('The routes cache contains an invalid route definition.');
            }

            $route = $this->add($definition['method'], $definition['path'], $definition['action']);
            $constraints = $definition['constraints'] ?? [];
            foreach ($constraints as $name => $pattern) {
                if (!is_string($name) || !is_string($pattern)) {
                    throw new \RuntimeException('The routes cache contains an invalid route constraint.');
                }
            }
            if ($constraints !== []) {
                $route->where($constraints);
            }

            $routeName = $definition['name'] ?? null;
            if ($routeName !== null) {
                if (!is_string($routeName)) {
                    throw new \RuntimeException('The routes cache contains an invalid route name.');
                }
                $route->name($routeName);
            }

            foreach ($definition['middleware'] ?? [] as $middleware) {
                if (
                    !is_array($middleware)
                    || !is_string($middleware['reference'] ?? null)
                    || !is_array($middleware['params'] ?? [])
                ) {
                    throw new \RuntimeException('The routes cache contains an invalid middleware definition.');
                }
                $route->middleware($middleware['reference'], $middleware['params'] ?? []);
            }
        }
    }

    public function routeCacheData(): array
    {
        $definitions = [];
        foreach ($this->routes as $route) {
            $action = $route->action();
            if (!is_string($action) && !$this->isControllerAction($action)) {
                throw new \RuntimeException(
                    "Cannot cache route {$route->method()} {$route->path()}: route actions must be strings or controller class/method pairs."
                );
            }
            foreach ($route->middlewareList() as $middleware) {
                if (
                    !is_string($middleware['reference'])
                    || !$this->isCacheableValue($middleware['params'])
                ) {
                    throw new \RuntimeException(
                        "Cannot cache route {$route->method()} {$route->path()}: middleware must use string aliases and serializable parameters."
                    );
                }
            }
            $definitions[] = [
                'method' => $route->method(),
                'path' => $route->path(),
                'action' => $action,
                'constraints' => $route->constraints(),
                'name' => $route->routeName(),
                'middleware' => $route->middlewareList(),
            ];
        }

        return $definitions;
    }

    public static function buildControllerMap(): array
    {
        $controllerRoot = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Controllers';
        if (!is_dir($controllerRoot)) {
            throw new \RuntimeException("Controller directory not found: {$controllerRoot}");
        }

        $map = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($controllerRoot, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($controllerRoot) + 1, -4);
            $class = 'Zap\\App\\Controllers\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
            if (!class_exists($class)) {
                continue;
            }
            $map[strtolower($file->getBasename('.php'))][] = $class;
        }
        foreach ($map as &$classes) {
            sort($classes, SORT_STRING);
        }
        unset($classes);

        return $map;
    }

    public static function current(): self
    {
        if (self::$active === null) {
            throw new \RuntimeException('The application router has not been initialized.');
        }
        return self::$active;
    }

    public function get(string $path, mixed $action): Route
    {
        return $this->add('GET', $path, $action);
    }

    public function post(string $path, mixed $action): Route
    {
        return $this->add('POST', $path, $action);
    }

    public function put(string $path, mixed $action): Route
    {
        return $this->add('PUT', $path, $action);
    }

    public function patch(string $path, mixed $action): Route
    {
        return $this->add('PATCH', $path, $action);
    }

    public function delete(string $path, mixed $action): Route
    {
        return $this->add('DELETE', $path, $action);
    }

    public function any(string $path, mixed $action): array
    {
        $routes = [];
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $routes[] = $this->add($method, $path, $action);
        }
        return $routes;
    }

    public function add(string $method, string $path, mixed $action): Route
    {
        $method = strtoupper($method);
        if (preg_match('/^[A-Z]+$/', $method) !== 1) {
            throw new \InvalidArgumentException("Invalid HTTP method: {$method}");
        }

        $prefix = '';
        $inheritedMiddleware = [];
        foreach ($this->groups as $group) {
            $prefix .= $group['prefix'];
            $inheritedMiddleware = array_merge($inheritedMiddleware, $group['middleware']);
        }
        $path = Request::normalizePath($prefix . '/' . trim($path, '/'));

        $route = new Route($method, $path, $action, function (Route $changed): void {
            $this->refresh($changed);
        });
        foreach ($inheritedMiddleware as $middleware) {
            $route->middleware($middleware);
        }
        $this->refresh($route);
        return $route;
    }

    public function group(array $attributes, callable $callback): void
    {
        $prefix = trim((string) ($attributes['prefix'] ?? ''), '/');
        $this->groups[] = [
            'prefix' => $prefix === '' ? '' : '/' . $prefix,
            'middleware' => (array) ($attributes['middleware'] ?? []),
        ];

        try {
            $callback($this);
        } finally {
            array_pop($this->groups);
        }
    }

    public function aliasMiddleware(string $name, string|callable $middleware): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Invalid middleware alias: {$name}");
        }
        if (is_string($middleware) && !class_exists($middleware) && !is_callable($middleware)) {
            throw new \InvalidArgumentException("Middleware target for alias {$name} is not a class or callable.");
        }
        $this->middlewareAliases[$name] = $middleware;
    }

    public function registerMiddlewareAliases(array $aliases): void
    {
        foreach ($aliases as $name => $middleware) {
            if (!is_string($name) || (!is_string($middleware) && !is_callable($middleware))) {
                throw new \InvalidArgumentException('Middleware aliases must map alias strings to class names or callables.');
            }
            $this->aliasMiddleware($name, $middleware);
        }
    }

    public function dispatch(Request $request): Response
    {
        $this->container->instance(Request::class, $request);
        $this->container->instance(AssetsLoader::class, new AssetsLoader($request));
        $this->basePath = $request->basePath();
        $method = $request->method();
        $path = $request->path();
        $route = $this->exact[$method][$path] ?? null;
        $parameters = [];

        if ($route === null && $method === 'HEAD') {
            $route = $this->exact['GET'][$path] ?? null;
        }

        if ($route === null) {
            $searchMethods = $method === 'HEAD' ? ['HEAD', 'GET'] : [$method];
            foreach ($searchMethods as $searchMethod) {
                foreach ($this->dynamic[$searchMethod] ?? [] as $candidate) {
                    $matches = [];
                    if ($candidate->regex() !== null && preg_match($candidate->regex(), $path, $matches) === 1) {
                        $route = $candidate;
                        foreach ($candidate->parameterNames() as $name) {
                            $parameters[$name] = rawurldecode($matches[$name]);
                        }
                        break 2;
                    }
                }
            }
        }

        if ($route === null) {
            return Response::text('Not Found', 404);
        }

        $destination = fn (Request $current): Response => $this->runAction($route->action(), $current, $parameters);
        foreach (array_reverse($route->middlewareList()) as $middlewareEntry) {
            $next = $destination;
            $middlewareReference = $middlewareEntry['reference'];
            $middlewareParams = $middlewareEntry['params'];
            $destination = function (Request $current) use ($middlewareReference, $middlewareParams, $next): Response {
                $middleware = $this->resolveMiddleware($middlewareReference);
                if (is_callable($middleware) && !method_exists($middleware, 'process')) {
                    $result = $middleware($current, $next, ...$middlewareParams);
                } elseif (is_object($middleware) && method_exists($middleware, 'process')) {
                    $result = $middleware->process($current, $next, ...$middlewareParams);
                } else {
                    throw new \RuntimeException('Middleware must be callable or implement process().');
                }
                if (!$result instanceof Response) {
                    throw new \RuntimeException('Middleware must return a Response.');
                }
                return $result;
            };
        }

        return $destination($request);
    }

    public function url(string $name, array $parameters = []): string
    {
        if (!isset($this->named[$name])) {
            throw new \InvalidArgumentException("Route not found: {$name}");
        }
        return $this->basePath . $this->named[$name]->url($parameters);
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return array_values($this->routes);
    }

    private function refresh(Route $route): void
    {
        $key = $route->method() . ' ' . $route->path();
        foreach ($this->routes as $existingKey => $existing) {
            if ($existingKey !== $key) {
                continue;
            }
            unset($this->exact[$existing->method()][$existing->path()]);
            $this->dynamic[$existing->method()] = array_values(array_filter(
                $this->dynamic[$existing->method()] ?? [],
                static fn (Route $item): bool => $item !== $existing
            ));
        }

        if ($route->routeName() !== null) {
            $this->named[$route->routeName()] = $route;
        }
        $this->routes[$key] = $route;

        if ($route->regex() === null) {
            $this->exact[$route->method()][$route->path()] = $route;
        } else {
            $this->dynamic[$route->method()][] = $route;
        }
    }

    private function resolveMiddleware(string|callable $reference): mixed
    {
        $resolved = is_string($reference) && isset($this->middlewareAliases[$reference])
            ? $this->middlewareAliases[$reference]
            : $reference;

        if (is_string($resolved) && class_exists($resolved)) {
            return $this->container->get($resolved);
        }
        if (is_callable($resolved)) {
            return $resolved;
        }
        throw new \RuntimeException("Middleware {$reference} is not registered or callable.");
    }

    private function runAction(mixed $action, Request $request, array $routeParameters): Response
    {
        if (is_string($action) && str_contains($action, '@')) {
            [$controllerName, $method] = explode('@', $action, 2);
            $action = [$this->resolveController($controllerName), $method];
        }

        $controller = null;
        if (is_array($action) && count($action) === 2 && is_string($action[0])) {
            $controller = $this->container->get($action[0]);
            $reflection = new \ReflectionMethod($controller, (string) $action[1]);
        } else {
            $reflection = new \ReflectionFunction(\Closure::fromCallable($action));
        }

        $arguments = [];
        $remaining = array_values($routeParameters);
        foreach ($reflection->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $class = $type->getName();
                if ($class === Request::class) {
                    $arguments[] = $request;
                    continue;
                }
                if ($class === Container::class || $class === ContainerInterface::class) {
                    $arguments[] = $this->container;
                    continue;
                }
                if (class_exists($class) || interface_exists($class) && $this->container->has($class)) {
                    $arguments[] = $this->container->get($class);
                    continue;
                }
            }

            if (array_key_exists($parameter->getName(), $routeParameters)) {
                $value = $routeParameters[$parameter->getName()];
            } elseif ($remaining !== []) {
                $value = array_shift($remaining);
            } elseif ($parameter->isDefaultValueAvailable()) {
                $value = $parameter->getDefaultValue();
            } elseif ($parameter->allowsNull()) {
                $value = null;
            } else {
                throw new \RuntimeException("Cannot resolve action parameter \${$parameter->getName()}.");
            }

            if ($type instanceof \ReflectionNamedType && $type->isBuiltin()) {
                $value = match ($type->getName()) {
                    'int' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)
                        ?? throw new \InvalidArgumentException("Route parameter {$parameter->getName()} must be an integer."),
                    'float' => (float) $value,
                    'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                        ?? throw new \InvalidArgumentException("Route parameter {$parameter->getName()} must be boolean."),
                    'string' => (string) $value,
                    default => $value,
                };
            }
            $arguments[] = $value;
        }

        $result = $reflection instanceof \ReflectionMethod
            ? $reflection->invokeArgs($controller, $arguments)
            : $reflection->invokeArgs($arguments);
        if ($result instanceof Response) {
            return $result;
        }
        if (is_string($result) || is_numeric($result)) {
            return Response::html((string) $result);
        }
        if ($result === null) {
            return Response::html('');
        }
        throw new \RuntimeException('Route actions must return a Response, string, number, or null.');
    }

    private function resolveController(string $name): string
    {
        if (class_exists($name)) {
            return $name;
        }

        if ($this->controllerCacheEnabled && $this->cache !== null) {
            if ($this->controllerMap === null) {
                $this->controllerMap = $this->cache->exists('controllers.php')
                    ? $this->validateControllerMap($this->cache->require('controllers.php'))
                    : self::buildControllerMap();
            }
            $matches = $this->controllerMap[strtolower($name)] ?? [];
        } else {
            $controllerRoot = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Controllers';
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($controllerRoot, \FilesystemIterator::SKIP_DOTS)
            );
            $matches = [];
            foreach ($files as $file) {
                if (!$file->isFile() || strcasecmp($file->getBasename('.php'), $name) !== 0) {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($controllerRoot) + 1, -4);
                $class = 'Zap\\App\\Controllers\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
                if (class_exists($class)) {
                    $matches[] = $class;
                }
            }
        }

        if (count($matches) !== 1) {
            throw new \RuntimeException(count($matches) === 0
                ? "Controller {$name} was not found."
                : "Controller name {$name} is ambiguous; use its fully qualified class name.");
        }
        return $matches[0];
    }

    private function isControllerAction(mixed $action): bool
    {
        return is_array($action)
            && array_keys($action) === [0, 1]
            && count($action) === 2
            && is_string($action[0])
            && is_string($action[1]);
    }

    private function isCacheableValue(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if ((!is_int($key) && !is_string($key)) || !$this->isCacheableValue($item)) {
                    return false;
                }
            }
            return true;
        }
        return is_scalar($value) || $value === null;
    }

    private function validateControllerMap(mixed $map): array
    {
        if (!is_array($map)) {
            throw new \RuntimeException('The controllers cache must return an array.');
        }
        foreach ($map as $name => $classes) {
            if (!is_string($name) || strtolower($name) !== $name || !is_array($classes)) {
                throw new \RuntimeException('The controllers cache contains an invalid entry.');
            }
            foreach ($classes as $class) {
                if (!is_string($class) || !str_starts_with($class, 'Zap\\App\\Controllers\\')) {
                    throw new \RuntimeException('The controllers cache contains an invalid controller class.');
                }
            }
        }
        return $map;
    }
}