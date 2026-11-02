<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

final class Logger
{
    public function __construct(private ?string $path = null)
    {
        $this->path ??= BASE_PATH
            . DIRECTORY_SEPARATOR . 'storage'
            . DIRECTORY_SEPARATOR . 'logs'
            . DIRECTORY_SEPARATOR . 'errors.log';
    }

    public function error(\Throwable $exception): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("Unable to create log directory: {$directory}");
        }

        $record = sprintf(
            "[%s] ERROR %s in %s:%d\n%s\n\n",
            date(DATE_ATOM),
            $exception::class . ': ' . $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );
        if (file_put_contents($this->path, $record, FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write error log: {$this->path}");
        }
    }
}
