<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;
use Zap\Core\Container\Container;
use Zap\Core\Http\Router;

class RouteList extends Command
{
    protected string $name = 'route:list';
    protected string $description = 'List registered web routes.';

    public function execute(array $args = [])
    {
        if (in_array('-h', $args, true) || in_array('--help', $args, true)) {
            $this->printUsage();
            return;
        }

        $GLOBALS['zap_container'] = new Container();
        $router = require BASE_PATH . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
        if (!$router instanceof Router) {
            throw new \RuntimeException('Application bootstrap did not return a Router instance.');
        }

        $this->line(sprintf("%-8s %-40s %-28s %s", 'METHOD', 'URI', 'NAME', 'MIDDLEWARE'), 'cyan');
        foreach ($router->routes() as $route) {
            $action = $route->action();
            $actionName = is_string($action)
                ? $action
                : (is_array($action)
                    ? (is_string($action[0]) ? $action[0] : $action[0]::class) . '@' . $action[1]
                    : 'Closure');
            $this->line(sprintf(
                "%-8s %-40s %-28s %s [%s]",
                $route->method(),
                $route->path(),
                $route->routeName() ?? '-',
                implode(',', array_map(
                    static fn (mixed $middleware): string => is_string($middleware) ? $middleware : 'callable',
                    $route->middlewareList()
                )) ?: '-',
                $actionName
            ));
        }
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Route List',
            'php console route:list',
            ['-h, --help' => 'Show this help']
        );
    }
}
