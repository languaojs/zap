<?php
/**
 * Part of the Zap PHP Framework.
 */

return [
    [
        'nickname' => 'app',
        'file' => 'js/app.js',
        'cdn' => null,
        'default' => true,
        'type' => 'module',
        'attributes' => [
            'defer' => true,
        ],
    ],
    [
        'nickname' => 'flasher',
        'file' => 'js/flasher.js',
        'cdn' => null,
        'default' => true,
        'type' => 'text/javascript',
        'attributes' => [
            'defer' => true,
        ],
    ],
    [
        'nickname' => 'litewire',
        'file' => 'js/litewire.js',
        'cdn' => null,
        'default' => true,
        'type' => 'module',
        'attributes' => [
            'defer' => true,
        ],
    ],
    [
        'nickname' => 'litewire-plugin',
        'file' => 'js/litewire-auto-csrf-plugin.js',
        'cdn' => null,
        'default' => false,
        'type' => 'text/javascript',
        'attributes' => [
            'defer' => true,
        ],
    ],
    [
        'nickname' => 'datagrid',
        'file' => 'js/datagrid.js',
        'cdn' => null,
        'default' => false,
        'type' => 'text/javascript',
        'attributes' => [],
    ],
];
