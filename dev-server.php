<?php
/**
 * Part of the Zap PHP Framework.
 */

$publicRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'public');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$candidate = $publicRoot === false || !is_string($requestPath)
    ? false
    : realpath($publicRoot . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $requestPath), DIRECTORY_SEPARATOR));

if (
    $candidate !== false
    && is_file($candidate)
    && str_starts_with(strtolower($candidate), strtolower($publicRoot . DIRECTORY_SEPARATOR))
    && strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'php'
) {
    $mimeTypes = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
    ];
    $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    $mimeType = $mimeTypes[$extension] ?? (function_exists('mime_content_type') ? mime_content_type($candidate) : false);
    header('Content-Type: ' . ($mimeType !== false ? $mimeType : 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($candidate));
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($candidate);
    }
    return true;
}

require __DIR__ . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php';
