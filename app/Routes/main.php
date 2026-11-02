<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Http\Route;
use Zap\Core\Http\Router;

return static function (Router $router): void {
    
    $routeFiles = ['web.php', 'api.php'];
    
    foreach($routeFiles as $routeFile) {
        $registerRoutes = require BASE_PATH . '/app/Routes/' . $routeFile;
        $registerRoutes($router);
    }
};