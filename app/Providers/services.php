<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Container\Container;
use Zap\Core\Db\Database;
use Zap\Core\Http\Router;
use Zap\Core\Utils\SessionManager;

return static function (Container $container, Router $router): void {

    if(!$container->hasInstance(SessionManager::class) && !$container->hasBinding(SessionManager::class)){
        $container->singleton(SessionManager::class);
    }
};
