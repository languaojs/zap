<?php
/**
 * Part of the Zap PHP Framework.
 */

return [
    'env' => env('APP_ENV', 'production'),
    'key' => env('APP_KEY', ''),
    'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
    'allowed_roots' => [
        BASE_PATH . DIRECTORY_SEPARATOR . 'storage',
        BASE_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'media',
    ],
    'downloadable_roots' => [
        BASE_PATH . DIRECTORY_SEPARATOR . 'storage',
    ],
    'session' => env('SESSION_NAME', 'zap_session'),
    'setup' => env('APP_SETUP', 'false')
];
