<?php
/**
 * Part of the Zap PHP Framework.
 */

require dirname(__DIR__) . '/bootstrap/boot.php';

if (!defined('ZAP_DISABLE_ROUTE_CACHE')) {
    define('ZAP_DISABLE_ROUTE_CACHE', true);
}

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_SCHEME'] = 'http';

$router = require dirname(__DIR__) . '/bootstrap/app.php';
$GLOBALS['zap_router'] = $router;

$home = $router->dispatch(new \Zap\Core\Http\Request([], [], [
    'REQUEST_METHOD' => 'GET',
    'REQUEST_URI' => '/',
    'HTTP_HOST' => 'localhost',
]));

smokeCheck($home->status() === 200, 'The welcome page should render.');
$content = $home->content();
smokeCheck(str_contains($content, 'class="welcome-page"'), 'The welcome page should use its styled layout.');
smokeCheck(
    str_contains($content, '<h1 id="welcome-title">Welcome to Zap PHP Framework</h1>'),
    'The welcome message should render.'
);
smokeCheck(
    str_contains($content, 'class="welcome-link" href="https://zap.zainurrahman.my.id">Read the documentation</a>'),
    'The welcome page should link to the hosted documentation.'
);
smokeCheck(
    !str_contains($content, 'highlight.min.css') && !str_contains($content, 'highlight.min.js'),
    'The welcome page should not load Highlight assets.'
);
$cssAssets = require dirname(__DIR__) . '/config/css.php';
$jsAssets = require dirname(__DIR__) . '/config/js.php';
smokeCheck(
    !in_array('highlight', array_column($cssAssets, 'nickname'), true)
        && !in_array('highlight', array_column($jsAssets, 'nickname'), true),
    'Highlight assets should not be registered.'
);
smokeCheck($router->url('home.index') === '/', 'The welcome route should keep its named URL.');
smokeCheck(count($router->routeCacheData()) === 1, 'The blank starter should register only its home route.');
smokeCheck(!str_contains($content, 'docs-nav') && !str_contains($content, 'docs-footer'), 'The welcome page should not render documentation navigation or footer.');

foreach (['/overview', '/console', '/routing', '/litewire', '/datagrid', '/widgets/HelloWidget.js'] as $path) {
    $response = $router->dispatch(new \Zap\Core\Http\Request([], [], [
        'REQUEST_METHOD' => 'GET',
        'REQUEST_URI' => $path,
        'HTTP_HOST' => 'localhost',
    ]));
    smokeCheck($response->status() === 404, "The removed docs/demo route {$path} should return 404.");
}

echo "Smoke checks passed.\n";

function smokeCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
