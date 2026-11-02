<?php
/**
 * Part of the Zap PHP Framework.
 */

$enabled = filter_var(env('VITE_ENABLED', false), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($enabled === null) {
    throw new InvalidArgumentException('VITE_ENABLED must be a boolean value.');
}

return [
    'enabled' => $enabled,
    'inputs' => [
        'resources/js/app.js',
    ],
    'hot_file' => 'public/hot',
    'build_directory' => 'public/build',
    'manifest' => 'public/build/manifest.json',
];
