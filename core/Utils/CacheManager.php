<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

final class CacheManager
{
    private string $cachePath;

    public function __construct(?string $cachePath = null)
    {
        $this->cachePath = $cachePath ?? BASE_PATH
            . DIRECTORY_SEPARATOR . 'storage'
            . DIRECTORY_SEPARATOR . 'cache';
    }

    /**
     * Resolve a cache file path relative to the cache root.
     */
    public function path(string $name): string
    {
        $clean = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($name, '/\\'));
        if ($clean === '' || str_contains($clean, "\0") || preg_match('#(^|[\\\\/])\.\.?([\\\\/]|$)#', $clean) === 1) {
            throw new \InvalidArgumentException("Invalid cache name: {$name}");
        }
        return $this->cachePath . DIRECTORY_SEPARATOR . $clean;
    }

    /**
     * Ensure the directory for a cache file exists.
     */
    public function ensureDirectory(string $name): string
    {
        $path = $this->path($name);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("Unable to create cache directory: {$directory}");
        }
        return $path;
    }

    /**
     * Write a PHP cache file atomically using a temporary file + rename.
     */
    public function put(string $name, string $content): bool
    {
        $path = $this->ensureDirectory($name);
        $tmp = $path . '.tmp.' . getmypid();
        $written = @file_put_contents($tmp, $content, LOCK_EX);
        if ($written === false) {
            @unlink($tmp);
            return false;
        }
        return @rename($tmp, $path);
    }

    /**
     * Read a cache file's contents, or return false if missing.
     */
    public function get(string $name): string|false
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            return false;
        }
        $contents = @file_get_contents($path);
        return $contents === false ? false : $contents;
    }

    /**
     * Require a PHP cache file and return its value.
     */
    public function require(string $name): mixed
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            return null;
        }
        return require $path;
    }

    /**
     * Check whether a cache file exists.
     */
    public function exists(string $name): bool
    {
        return is_file($this->path($name));
    }

    /**
     * Delete a cache file if present.
     */
    public function forget(string $name): bool
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            return true;
        }
        return @unlink($path);
    }

    /**
     * Remove all files inside a cache subdirectory (recursively).
     */
    public function clearDirectory(string $subdir): int
    {
        $root = realpath($this->cachePath);
        $target = realpath($this->path($subdir));
        if ($root === false || $target === false || !is_dir($target)) {
            return 0;
        }
        if (!$this->within($target, $root) || $target === $root) {
            return 0;
        }

        $count = 0;
        $files = @scandir($target);
        if (!is_array($files)) {
            return 0;
        }
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $target . DIRECTORY_SEPARATOR . $file;
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                $count += $this->clearDirectory($subdir . DIRECTORY_SEPARATOR . $file);
                @rmdir($path);
            } elseif (@unlink($path)) {
                $count++;
            }
        }
        return $count;
    }

    private function within(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }
        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}