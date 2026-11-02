<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;

class MakeController extends Command
{
    protected string $name = 'make:controller';

    protected string $description = 'Create a new controller class.';

    public function execute(array $args = [])
    {
        if (empty($args) || in_array('-h', $args) || in_array('--help', $args)) {
            $this->printUsage();
            return empty($args) ? false : null;
        }

        $name = $args[0];

        if (!$this->validClassPath($name)) {
            $this->line("Controller name is required.", 'red');
            return false;
        }

        $this->createController($name);
    }

    protected function createController(string $name): void
    {
        $parts = explode('/', str_replace('\\', '/', $name));
        $className = array_pop($parts);
        $namespace = 'Zap\\App\\Controllers' . ($parts === [] ? '' : '\\' . implode('\\', $parts));
        $relativePath = implode(DIRECTORY_SEPARATOR, [...$parts, $className]) . '.php';
        $path = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Controllers'
            . DIRECTORY_SEPARATOR . $relativePath;

        if (file_exists($path)) {
            $this->line("Controller '{$name}' already exists.", 'yellow');
            return;
        }

        $stub = $this->get_stub('controller.stub');

        if ($stub['error'] !== 0) {
            $this->line($stub['message'], 'red');
            return;
        }

        $viewDir = 'pages.' . implode('.', array_map(
            static fn (string $segment): string => strtolower(preg_replace('/Controller$/', '', $segment)),
            [...$parts, $className]
        )) . '.index';
        $content = str_replace(
            ['{{Namespace}}', '{{ClassName}}', '{{ViewDir}}'],
            [$namespace, $className, $viewDir],
            $stub['data']
        );

        $result = $this->put_content($path, $content);
        if ($result['error'] !== 0) {
            $this->line($result['message'], 'red');
            return;
        }

        $this->line("Controller created: {$path}", 'green');
    }

    private function validClassPath(string $name): bool
    {
        $name = str_replace('\\', '/', $name);
        if (str_starts_with($name, '/') || str_contains($name, '..')) {
            return false;
        }
        foreach (explode('/', $name) as $part) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $part) !== 1) {
                return false;
            }
        }
        return true;
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Make Controller',
            'php console make:controller <Name>',
            [
                '-h, --help' => 'Show this help',
            ],
            [
                'php console make:controller UserController',
            ]
        );
    }
}