<?php
/**
 * Part of the Zap PHP Framework.
 */

require_once dirname(__DIR__) . '/bootstrap/boot.php';

use Zap\Core\Container\Container;
use Zap\Core\Http\ExceptionHandler;
use Zap\Core\Http\Request;
use Zap\Core\Utils\SessionManager;

try {
    $container = new Container();

    $sessionManager = $container->get(SessionManager::class);
    $sessionManager->start();

    $GLOBALS['zap_container'] = $container;
    $router = require BASE_PATH . '/bootstrap/app.php';
    $GLOBALS['zap_router'] = $router;

    $request = Request::capture();
    $response = $router->dispatch($request);
} catch (Throwable $exception) {
    $request ??= Request::capture();
    $response = (new ExceptionHandler())->render($exception, $request);
}

$response->send($request->method());