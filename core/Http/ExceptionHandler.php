<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Http;

use Zap\Core\Utils\Logger;

final class ExceptionHandler
{
    public function __construct(private ?Logger $logger = null)
    {
        $this->logger ??= new Logger();
    }

    public function render(\Throwable $exception, Request $request): Response
    {
        try {
            $this->logger->error($exception);
        } catch (\Throwable $loggingFailure) {
            error_log('Unable to write application error log: ' . $loggingFailure->getMessage());
            error_log((string) $exception);
        }

        if (strtolower((string) env('APP_ENV', 'production')) !== 'development') {
            return $request->wantsJson()
                ? Response::json(['error' => 'Internal Server Error'], 500)
                : Response::html('<h1>500 Internal Server Error</h1>', 500);
        }

        if ($request->wantsJson()) {
            return Response::json([
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => explode("\n", $exception->getTraceAsString()),
            ], 500);
        }

        $message = htmlspecialchars($exception->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $type = htmlspecialchars($exception::class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $file = htmlspecialchars($exception->getFile(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $trace = htmlspecialchars((string) $exception, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return Response::html(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Application error</title>'
            . '<style>body{font:16px/1.5 system-ui,sans-serif;margin:2rem;color:#222}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f4f4f4;padding:1rem}</style>'
            . '</head><body><h1>Application error</h1><p><strong>' . $type . ':</strong> ' . $message
            . '</p><p>' . $file . ':' . $exception->getLine() . '</p><pre>' . $trace . '</pre></body></html>',
            500
        );
    }
}
