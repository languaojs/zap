<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Container\Container;
use Zap\Core\Http\Router;
use Zap\Core\Utils\CacheManager;

$container = $GLOBALS['zap_container'] ?? new Container();
$router = new Router($container);
$cache = new CacheManager();
$production = strtolower((string) config('app.env', 'production')) === 'production';

if ($production) {
    $router->enableRoutesCache($cache);
    $router->enableControllerCache($cache);
}

$middlewareAliases = config('middleware');

if (!is_array($middlewareAliases)) {
    throw new RuntimeException('config/middleware.php must return an alias-to-middleware array.');
}

$router->registerMiddlewareAliases($middlewareAliases);

$servicesPath = BASE_PATH . '/app/Providers/services.php';
if (is_file($servicesPath)) {
    $registerServices = require $servicesPath;
    if (!is_callable($registerServices)) {
        throw new RuntimeException('app/Providers/services.php must return a callable.');
    }
    $registerServices($container, $router);
}

$loadRouteCache = $production
    && !defined('ZAP_DISABLE_ROUTE_CACHE')
    && $cache->exists('routes.php');
if ($loadRouteCache) {
    $routeCache = $cache->require('routes.php');
    if (!is_array($routeCache)) {
        throw new RuntimeException('The routes cache must return an array.');
    }
    $router->loadRoutesCache($routeCache);
} else {
    $routes = require BASE_PATH . '/app/Routes/main.php';
    if (!is_callable($routes)) {
        throw new RuntimeException('app/Routes/main.php must return a callable.');
    }
    $routes($router);
}

return $router;
