<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

final class Envy
{
    private array $values = [];

    public static function load(string $location, bool $override = false): self
    {
        $instance = new self();
        $instance->loadFile($location, $override);
        return $instance;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }
        $value = getenv($key);
        return $value === false ? $default : $value;
    }

    public static function set(string $key, mixed $value): void
    {
        self::validateKey($key);
        $stringValue = self::stringify($value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key . '=' . $stringValue);
    }

    public function all(): array
    {
        return $this->values;
    }

    private function loadFile(string $location, bool $override): void
    {
        $path = is_dir($location) ? rtrim($location, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env' : $location;
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException("Environment file does not exist or cannot be read: {$path}");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException("Unable to read environment file: {$path}");
        }

        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }
        $lines = preg_split('/\r\n|\n|\r/', $contents);
        if ($lines === false) {
            throw new \RuntimeException("Unable to parse environment file: {$path}");
        }

        $raw = [];
        $count = count($lines);
        for ($index = 0; $index < $count; $index++) {
            $lineNumber = $index + 1;
            $line = trim($lines[$index]);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/s', $line, $matches) !== 1) {
                throw new \RuntimeException("Invalid environment assignment on line {$lineNumber} of {$path}.");
            }

            $key = $matches[1];
            $source = $matches[2];
            if ($source !== '' && ($source[0] === '"' || $source[0] === "'")) {
                [$value, $index] = $this->readQuotedValue($source, $lines, $index, $lineNumber, $path);
                $raw[$key] = ['value' => $value, 'quoted' => $source[0]];
            } else {
                $value = preg_replace('/\s+#.*$/', '', $source);
                $raw[$key] = ['value' => trim((string) $value), 'quoted' => null];
            }
        }

        $resolved = [];
        foreach ($raw as $key => $entry) {
            $resolved[$key] = $this->resolve($key, $raw, $resolved, [], $override);
        }

        foreach ($resolved as $key => $value) {
            if (!$override && self::get($key, null) !== null) {
                continue;
            }
            self::set($key, $value);
            $this->values[$key] = $value;
        }
    }

    private function readQuotedValue(
        string $source,
        array $lines,
        int $lineIndex,
        int $lineNumber,
        string $path
    ): array {
        $quote = $source[0];
        $buffer = substr($source, 1);

        while (true) {
            $closing = $this->findClosingQuote($buffer, $quote);
            if ($closing !== null) {
                $tail = trim(substr($buffer, $closing + 1));
                if ($tail !== '' && !str_starts_with($tail, '#')) {
                    throw new \RuntimeException("Unexpected text after quoted environment value on line {$lineNumber} of {$path}.");
                }

                $value = substr($buffer, 0, $closing);
                if ($quote === '"') {
                    $value = stripcslashes($value);
                } else {
                    $value = str_replace(["\\\\", "\\'"], ["\\", "'"], $value);
                }
                return [$value, $lineIndex];
            }

            $lineIndex++;
            if (!array_key_exists($lineIndex, $lines)) {
                throw new \RuntimeException("Unterminated quoted environment value starting on line {$lineNumber} of {$path}.");
            }
            $buffer .= "\n" . $lines[$lineIndex];
        }
    }

    private function findClosingQuote(string $value, string $quote): ?int
    {
        $length = strlen($value);
        for ($index = 0; $index < $length; $index++) {
            if ($value[$index] !== $quote) {
                continue;
            }

            $slashes = 0;
            for ($back = $index - 1; $back >= 0 && $value[$back] === '\\'; $back--) {
                $slashes++;
            }
            if ($slashes % 2 === 0) {
                return $index;
            }
        }
        return null;
    }

    private function resolve(
        string $key,
        array $raw,
        array &$resolved,
        array $resolving,
        bool $override
    ): mixed {
        if (array_key_exists($key, $resolved)) {
            return $resolved[$key];
        }
        if (isset($resolving[$key])) {
            throw new \RuntimeException("Circular environment variable reference involving {$key}.");
        }

        if (!$override && self::get($key, null) !== null) {
            return self::get($key);
        }
        if (!array_key_exists($key, $raw)) {
            return self::get($key, '');
        }

        $entry = $raw[$key];
        $resolving[$key] = true;
        $value = $entry['value'];
        if ($entry['quoted'] !== "'") {
            $value = preg_replace_callback(
                '/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/',
                fn (array $matches): string => self::stringify(
                    $this->resolve($matches[1], $raw, $resolved, $resolving, $override)
                ),
                $value
            );
        }

        if ($entry['quoted'] === null) {
            $value = match (strtolower($value)) {
                'true', '(true)' => true,
                'false', '(false)' => false,
                'null', '(null)' => null,
                default => $value,
            };
        }

        $resolved[$key] = $value;
        return $value;
    }

    private static function stringify(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return '';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        throw new \InvalidArgumentException('Environment values must be scalar or null.');
    }

    private static function validateKey(string $key): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
            throw new \InvalidArgumentException("Invalid environment variable name: {$key}");
        }
    }
}
