<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Http;

final class Request
{
    private array $query;
    private array $body;
    private array $server;
    private array $files;
    private array $headers;
    private string $method;
    private string $path;
    private string $basePath;

    public function __construct(
        array $query = [],
        array $body = [],
        array $server = [],
        array $files = [],
        array $headers = []
    ) {
        $this->query = $query;
        $this->body = $body;
        $this->server = $server;
        $this->files = $files;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));

        if ($this->method === 'POST' && isset($body['_method']) && is_string($body['_method'])) {
            $override = strtoupper($body['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $this->method = $override;
            }
        }

        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $this->basePath = self::detectBasePath((string) ($server['SCRIPT_NAME'] ?? ''));
        $normalizedPath = self::normalizePath(is_string($path) ? $path : '/');
        if ($this->basePath !== '' && $normalizedPath === $this->basePath) {
            $normalizedPath = '/';
        } elseif ($this->basePath !== '' && str_starts_with($normalizedPath, $this->basePath . '/')) {
            $normalizedPath = substr($normalizedPath, strlen($this->basePath)) ?: '/';
        }
        $this->path = self::normalizePath($normalizedPath);
    }

    public static function capture(): self
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $raw = file_get_contents('php://input');
        $body = $_POST;

        if (str_contains(strtolower($contentType), 'application/json') && $raw !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $body = $decoded;
            }
        } elseif (in_array(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['PUT', 'PATCH', 'DELETE'], true)
            && str_contains(strtolower($contentType), 'application/x-www-form-urlencoded')
            && $raw !== false
        ) {
            parse_str($raw, $body);
        }

        return new self($_GET, $body, $_SERVER, $_FILES, is_array($headers) ? $headers : []);
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->query : ($this->query[$key] ?? $default);
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        $input = array_replace($this->query, $this->body);
        return $key === null ? $input : ($input[$key] ?? $default);
    }

    public function all(): array
    {
        return array_replace($this->query, $this->body);
    }

    public function file(?string $key = null): mixed
    {
        return $key === null ? $this->files : ($this->files[$key] ?? null);
    }

    public function header(string $name, mixed $default = null): mixed
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function wantsJson(): bool
    {
        return str_contains(strtolower((string) $this->header('accept', '')), 'application/json');
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function ip(): ?string
    {
        $ip = $this->server['REMOTE_ADDR'] ?? null;
        return is_string($ip) ? $ip : null;
    }

    private static function detectBasePath(string $scriptName): string
    {
        $scriptPath = self::normalizePath(parse_url($scriptName, PHP_URL_PATH) ?: '');
        foreach (['/public/index.php', '/index.php', '/dev-server.php'] as $suffix) {
            if ($scriptPath === $suffix) {
                return '';
            }
            if (str_ends_with($scriptPath, $suffix)) {
                return self::normalizePath(substr($scriptPath, 0, -strlen($suffix)));
            }
        }
        return '';
    }
}
