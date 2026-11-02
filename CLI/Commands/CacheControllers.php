<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;
use Zap\Core\Http\Router;
use Zap\Core\Utils\CacheManager;

class CacheControllers extends Command
{
    protected string $name = 'cache:controllers';
    protected string $description = 'Create the production controller cache.';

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

        $contents = "<?php\n\nreturn " . var_export(Router::buildControllerMap(), true) . ";\n";
        $cache = new CacheManager();
        if (!$cache->put('controllers.php', $contents)) {
            throw new \RuntimeException('Unable to write the controllers cache.');
        }

        $this->line('Production controllers cached successfully.', 'green');
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Controller Cache',
            'php console cache:controllers',
            ['-h, --help' => 'Show this help'],
            ['php console cache:controllers']
        );
    }
}
