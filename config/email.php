<?php
/**
 * Part of the Zap PHP Framework.
 */

return [
    'user' => env('MAIL_USERNAME', ''),
    'password' => env('MAIL_PASSWORD', ''),
    'host' => env('MAIL_HOST', ''),
    'secure' => env('MAIL_ENCRYPTION', 'tls'),
    'port' => (int) env('MAIL_PORT', 587),
];
