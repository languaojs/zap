<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Http;

final class Route
{
    private array $middleware = [];
    private array $constraints = [];
    private ?string $routeName = null;
    private ?string $regex = null;
    private array $parameterNames = [];

    public function __construct(
        private string $method,
        private string $path,
        private mixed $action,
        private \Closure $changed
    ) {
        $this->compile();
    }

    public static function get(string $path, mixed $action): self
    {
        return Router::current()->get($path, $action);
    }

    public static function post(string $path, mixed $action): self
    {
        return Router::current()->post($path, $action);
    }

    public static function put(string $path, mixed $action): self
    {
        return Router::current()->put($path, $action);
    }

    public static function patch(string $path, mixed $action): self
    {
        return Router::current()->patch($path, $action);
    }

    public static function delete(string $path, mixed $action): self
    {
        return Router::current()->delete($path, $action);
    }

    public static function any(string $path, mixed $action): array
    {
        return Router::current()->any($path, $action);
    }

    public static function group(array $attributes, callable $callback): void
    {
        Router::current()->group($attributes, $callback);
    }

    public function whereNumber(string $parameter): self
    {
        return $this->where($parameter, '[0-9]+');
    }

    public function whereAlpha(string $parameter): self
    {
        return $this->where($parameter, '[A-Za-z]+');
    }

    public function whereAlphaNumeric(string $parameter): self
    {
        return $this->where($parameter, '[A-Za-z0-9]+');
    }

    public function whereUuid(string $parameter): self
    {
        return $this->where($parameter, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}');
    }

    public function name(string $name): self
    {
        $this->routeName = $name;
        ($this->changed)($this);
        return $this;
    }

    public function middleware(string|array $middleware, mixed ...$params): self
    {
        if (count($params) === 1 && is_array($params[0])) {
            $params = $params[0];
        }

        foreach ((array) $middleware as $reference) {
            $this->middleware[] = [
                'reference' => $reference,
                'params' => $params,
            ];
        }
        return $this;
    }

    public function where(string|array $name, ?string $pattern = null): self
    {
        $this->constraints = array_merge(
            $this->constraints,
            is_array($name) ? $name : [$name => $pattern]
        );
        $this->compile();
        ($this->changed)($this);
        return $this;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function action(): mixed
    {
        return $this->action;
    }

    public function middlewareList(): array
    {
        return $this->middleware;
    }

    public function constraints(): array
    {
        return $this->constraints;
    }

    public function routeName(): ?string
    {
        return $this->routeName;
    }

    public function regex(): ?string
    {
        return $this->regex;
    }

    public function parameterNames(): array
    {
        return $this->parameterNames;
    }

    public function url(array $parameters = []): string
    {
        $path = preg_replace_callback('/\{([A-Za-z_][A-Za-z0-9_]*)(?::[^}]+)?\}/', function (array $matches) use (&$parameters): string {
            $key = $matches[1];
            if (!array_key_exists($key, $parameters)) {
                throw new \InvalidArgumentException("Missing route parameter: {$key}");
            }
            $value = rawurlencode((string) $parameters[$key]);
            unset($parameters[$key]);
            return $value;
        }, $this->path);
        if ($parameters !== []) {
            $path .= '?' . http_build_query($parameters);
        }
        return $path;
    }

    private function compile(): void
    {
        $this->parameterNames = [];
        if (!str_contains($this->path, '{')) {
            $this->regex = null;
            return;
        }

        $pattern = '';
        $offset = 0;
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)(?::([^}]+))?\}/', $this->path, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as $index => [$token, $position]) {
            $pattern .= preg_quote(substr($this->path, $offset, $position - $offset), '~');
            $name = $matches[1][$index][0];
            $constraint = $matches[2][$index][0] ?? '';
            $constraint = $constraint !== '' ? $constraint : ($this->constraints[$name] ?? '[^/]+');
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
                throw new \InvalidArgumentException("Invalid route parameter name: {$name}");
            }
            $this->parameterNames[] = $name;
            $pattern .= '(?P<' . $name . '>' . $constraint . ')';
            $offset = $position + strlen($token);
        }

        $pattern .= preg_quote(substr($this->path, $offset), '~');
        $this->regex = '~^' . $pattern . '$~D';
        if (@preg_match($this->regex, '') === false) {
            throw new \InvalidArgumentException("Invalid regular expression in route {$this->method} {$this->path}.");
        }
    }
}
