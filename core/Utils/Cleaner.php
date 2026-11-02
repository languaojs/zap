<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

class Cleaner
{
    protected string $logFile;
    protected string $sessionPath;
    protected string $cachePath;

    public function __construct(
        string $logFile = BASE_PATH . '/storage/logs/errors.log',
        string $sessionPath = BASE_PATH . '/storage/sessions',
        string $cachePath = BASE_PATH . '/storage/cache'
    ) {
        $this->logFile = $logFile;
        $this->sessionPath = $sessionPath;
        $this->cachePath = $cachePath;
    }

    public function clearLogs(): array
    {
        if (!is_file($this->logFile)) {
            return ['success' => false, 'message' => 'Log file not found', 'size' => 0];
        }

        $size = filesize($this->logFile);
        if ($size === false) {
            return ['success' => false, 'message' => 'Unable to read log file size', 'size' => 0];
        }

        $handle = @fopen($this->logFile, 'w');
        if ($handle === false) {
            return ['success' => false, 'message' => 'Unable to clear log file', 'size' => 0];
        }

        fclose($handle);

        return ['success' => true, 'message' => 'Logs cleared', 'size' => $size];
    }

    public function clearSessions(): array
    {
        if (!is_dir($this->sessionPath) && !mkdir($this->sessionPath, 0775, true) && !is_dir($this->sessionPath)) {
            return ['success' => false, 'message' => 'Unable to create session directory', 'count' => 0];
        }
        return $this->clearDirectory($this->sessionPath);
    }

    public function clearCache(): array
    {
        if (!is_dir($this->cachePath)) {
            if (!mkdir($this->cachePath, 0775, true) && !is_dir($this->cachePath)) {
                return ['success' => false, 'message' => 'Unable to create cache directory', 'count' => 0];
            }
        }
        return $this->clearDirectory($this->cachePath);
    }

    public function clearViewCache(): array
    {
        $viewCachePath = $this->cachePath . DIRECTORY_SEPARATOR . 'views';

        if (!is_dir($viewCachePath)) {
            if (!mkdir($viewCachePath, 0775, true) && !is_dir($viewCachePath)) {
                return ['success' => false, 'message' => 'Unable to create view cache directory', 'count' => 0];
            }
        }

        return $this->clearDirectory($viewCachePath);
    }

    public function clearAll(): array
    {
        $logsResult = $this->clearLogs();
        $sessionsResult = $this->clearSessions();
        $cacheResult = $this->clearCache();
        $success = $logsResult['success'] && $sessionsResult['success'] && $cacheResult['success'];

        return [
            'success' => $success,
            'message' => $success
                ? 'Logs, sessions, and cache cleared'
                : 'One or more cleanup operations failed',
            'details' => [
                'logs'     => $logsResult,
                'sessions' => $sessionsResult,
                'cache'    => $cacheResult,
            ]
        ];
    }


    public function clearDirectory(string $dir): array
    {
        $storageRoot = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'storage');
        $candidate = $this->isAbsolutePath($dir)
            ? $dir
            : BASE_PATH . DIRECTORY_SEPARATOR . $dir;
        $realDirectory = realpath($candidate);
        if (
            $storageRoot === false
            || $realDirectory === false
            || !$this->pathWithin($realDirectory, $storageRoot)
            || $realDirectory === $storageRoot
            || !is_dir($realDirectory)
        ) {
            return ['success' => false, 'message' => 'Directory must be an existing subdirectory of storage', 'count' => 0];
        }

        if (!is_dir($realDirectory)) {
            return ['success' => false, 'message' => 'Directory not found', 'count' => 0];
        }

        $count = 0;
        $success = true;

        $files = scandir($realDirectory);
        if ($files === false) {
            return ['success' => false, 'message' => 'Unable to read directory', 'count' => 0];
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;

            $path = $realDirectory . DIRECTORY_SEPARATOR . $file;

            if (is_link($path)) {
                continue;
            }

            if (is_dir($path)) {

                $result = $this->clearDirectory($path);
                $count += $result['count'];
                $success = $success && $result['success'];
            } elseif ($file !== '.gitkeep' && $file !== 'index.html') {
                if (@unlink($path)) {
                    $count++;
                }
            }
        }

        return [
            'success' => $success,
            'message' => $success ? 'Directory cleared' : 'Some directory contents could not be cleared',
            'count' => $count,
        ];
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 2) . ' KB';
        return round($bytes / 1048576, 2) . ' MB';
    }

    private function isAbsolutePath(string $path): bool
    {
        return preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/]{2}|[\\\\\/])/', $path) === 1;
    }

    private function pathWithin(string $path, string $root): bool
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