<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;
use Zap\Core\Container\Container;
use Zap\Core\Http\Router;
use Zap\Core\Utils\CacheManager;

class CacheRoutes extends Command
{
    protected string $name = 'cache:routes';
    protected string $description = 'Create the production route cache.';

    public function execute(array $args = [])
    {
        if ($args !== [] && !in_array($args, [['-h'], ['--help']], true)) {
            $this->printUsage();
            return false;
        }
        if ($args !== []) {
            $this->printUsage();
            return;
        }

        if (!defined('ZAP_DISABLE_ROUTE_CACHE')) {
            define('ZAP_DISABLE_ROUTE_CACHE', true);
        }
        $GLOBALS['zap_container'] = new Container();
        $router = require BASE_PATH . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
        if (!$router instanceof Router) {
            throw new \RuntimeException('Application bootstrap did not return a Router instance.');
        }

        $contents = "<?php\n\nreturn " . var_export($router->routeCacheData(), true) . ";\n";
        $cache = new CacheManager();
        if (!$cache->put('routes.php', $contents)) {
            throw new \RuntimeException('Unable to write the routes cache.');
        }

        $this->line('Production routes cached successfully.', 'green');
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Route Cache',
            'php console cache:routes',
            ['-h, --help' => 'Show this help'],
            ['php console cache:routes']
        );
    }
}
