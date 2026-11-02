<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;

class MakeModel extends Command
{
    protected string $name = 'make:model';

    protected string $description =
        'Create a new model class.';

    public function execute(array $args = [])
    {
        if (empty($args) || in_array('--help', $args) || in_array('-h', $args)) {
            $this->printUsage();
            return empty($args) ? false : null;
        }

        $name = $args[0];

        if (!$this->validClassPath($name)) {
            $this->line("Model name is required.", 'red');
            $this->printUsage();
            return false;
        }

        $this->createModel($name);
    }

    protected function createModel(string $name): void
    {
        $parts = explode('/', str_replace('\\', '/', $name));
        $className = array_pop($parts);
        $namespace = 'Zap\\App\\Models' . ($parts === [] ? '' : '\\' . implode('\\', $parts));
        $path = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Models'
            . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, [...$parts, $className]) . '.php';

        if (file_exists($path)) {
            $this->line("Model already exists: {$path}", 'yellow');
            return;
        }

        $stub = $this->get_stub('model.stub');

        if ($stub['error'] !== 0) {
            $this->line("{$stub['message']} : model.stub", 'red');
            return;
        }

        $content = $this->buildTemplate($stub['data'], $className);
        $content = str_replace('{{Namespace}}', $namespace, $content);

        $result = $this->put_content($path, $content);

        if ($result['error'] !== 0) {
            $this->line($result['message'], 'red');
            return;
        }

        $this->line("Model created: {$path}", 'green');
    }


    protected function buildTemplate(string $stub, string $name): string
    {
        $table = strtolower($name) . 's';

        return str_replace(
            ['{{ClassName}}', '{{table}}'],
            [$name, $table],
            $stub
        );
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
            'Zap Make Model',
            'php console make:model <ModelName>',
            [
                '-h, --help' => 'Show this help',
            ],
            [
                'php console make:model User',
                'php console make:model Post',
            ]
        );
    }
}
