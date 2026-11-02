<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI;

abstract class Command
{
    protected string $name;
    protected string $description;

    abstract public function execute(array $args = []);

    public function get_name(): string
    {
        return $this->name;
    }

    public function get_description(): string
    {
        return $this->description;
    }

    public function get_stub(string $stub_name): array
    {
        if (basename($stub_name) !== $stub_name) {
            return ['error' => 1, 'message' => 'Invalid stub name.', 'data' => ''];
        }

        $stub_path = BASE_PATH
            . DIRECTORY_SEPARATOR . 'CLI'
            . DIRECTORY_SEPARATOR . 'Stubs'
            . DIRECTORY_SEPARATOR . $stub_name;

        $content = is_file($stub_path) ? file_get_contents($stub_path) : false;
        return $content === false
            ? ['error' => 1, 'message' => 'Unable to read stub file.', 'data' => '']
            : ['error' => 0, 'message' => 'Stub read successfully.', 'data' => $content];
    }

    public function put_content(string $path, string $content): array
    {
        $basePath = realpath(BASE_PATH);
        if ($basePath === false || str_contains($path, "\0")) {
            return ['error' => 1, 'message' => 'Invalid project path.', 'data' => null];
        }

        $target = $this->isAbsolutePath($path)
            ? $path
            : BASE_PATH . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
        $directory = dirname($target);

        $existingDirectory = $directory;
        while (!is_dir($existingDirectory)) {
            $parent = dirname($existingDirectory);
            if ($parent === $existingDirectory) {
                return ['error' => 1, 'message' => 'Unable to resolve target directory.', 'data' => null];
            }
            $existingDirectory = $parent;
        }
        $realExistingDirectory = realpath($existingDirectory);
        if ($realExistingDirectory === false || !$this->pathWithin($realExistingDirectory, $basePath)) {
            return ['error' => 1, 'message' => 'Target path must remain inside the project.', 'data' => null];
        }

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return ['error' => 1, 'message' => 'Unable to create target directory.', 'data' => null];
        }

        $realDirectory = realpath($directory);
        if ($realDirectory === false || !$this->pathWithin($realDirectory, $basePath)) {
            return ['error' => 1, 'message' => 'Target path must remain inside the project.', 'data' => null];
        }

        if (is_link($target)) {
            return ['error' => 1, 'message' => 'Refusing to write through a symbolic link.', 'data' => null];
        }

        $written = file_put_contents($realDirectory . DIRECTORY_SEPARATOR . basename($target), $content, LOCK_EX);
        return $written === false
            ? ['error' => 1, 'message' => 'Unable to write target file.', 'data' => null]
            : ['error' => 0, 'message' => 'File written successfully.', 'data' => $realDirectory . DIRECTORY_SEPARATOR . basename($target)];
    }

    public function line(string $text = '', string $color = 'white'): void
    {
        echo $this->text($text, $color) . PHP_EOL;
    }

    public function text(string $text, string $color = 'white'): string
    {
        $map = [
            'red'    => 31,
            'green'  => 32,
            'yellow' => 33,
            'blue'   => 34,
            'cyan'   => 36,
            'white'  => 37,
            'gray'   => 90,
        ];

        $code = $map[$color] ?? 37;

        return "\033[{$code}m{$text}\033[0m";
    }


    protected function usage(
        string $title,
        string $usage,
        array $options = [],
        array $examples = []
    ): void {

        echo PHP_EOL;

        $this->line($title, 'cyan');
        $this->line(str_repeat('─', strlen($title)), 'cyan');

        $this->line("\nUsage:", 'yellow');
        echo "  {$usage}\n\n";

        if (!empty($options)) {
            $this->line("Options:", 'yellow');

            foreach ($options as $flag => $desc) {
                $this->optionRow($flag, $desc);
            }

            echo PHP_EOL;
        }

        if (!empty($examples)) {
            $this->line("Examples:", 'yellow');

            foreach ($examples as $ex) {
                echo "  {$ex}\n";
            }

            echo PHP_EOL;
        }
    }

    protected function optionRow(string $flag, string $desc): void
    {
        printf("  %-16s %s\n", $flag, $desc);
    }

    protected function isAbsolutePath(string $path): bool
    {
        return preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/]{2}|[\\\\\/])/', $path) === 1;
    }

    protected function pathWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
