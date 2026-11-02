<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;
use Zap\Core\Db\Database;
use Zap\CLI\ProgressBar;
// use Zap\Core\Config\AppConfig;

class MigrationFresh extends Command
{
    protected string $name = 'migrate:fresh';

    protected string $description =
        'Drop all tables and rerun all migrations.';

    protected string $table = 'migrations';

    public function execute(array $args = [])
    {
        if (in_array('--help', $args) || in_array('-h', $args)) {
            $this->printUsage();
            return;
        }

        if (!$this->confirmDanger()) {
            $this->line("Cancelled.", 'yellow');
            return;
        }

        $this->fresh();
    }

    protected function fresh(): void
    {
        $config = config('database');

        $db = Database::instance($config);

        $this->line("Dropping all tables...", 'blue');

        $rows = $db->schema()->hasTable($this->table)
            ? $db->select("SELECT migration FROM {$this->table} ORDER BY id DESC")
            : [];

        if (empty($rows)) {
            $this->line("No migrations found. Nothing to rollback.", 'yellow');
        } else {
            $bar = new ProgressBar(count($rows));

            foreach ($rows as $row) {
                $name = $row['migration'];
                if (basename($name) !== $name || preg_match('/^[A-Za-z0-9_.-]+\.php$/', $name) !== 1) {
                    throw new \RuntimeException("Invalid migration name stored in database: {$name}");
                }
                $file = BASE_PATH . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . $name;

                if (!file_exists($file)) {
                    throw new \RuntimeException("Migration file not found: {$name}");
                }

                $migration = require $file;
                if (!is_object($migration) || !method_exists($migration, 'down')) {
                    throw new \RuntimeException("Migration {$name} must return an object with a down() method.");
                }
                $migration->down($db);

                $bar->advance($name);
            }
        }

        $db->schema()->dropAllTables();

        $this->line("\nRe-running migrations...\n", 'blue');

        (new MigrationStart())->execute([]);

        $this->line("\n✔ Database refreshed successfully.", 'green');
    }

    protected function confirmDanger(): bool
    {
        $this->line(
            "⚠  This will DROP ALL TABLES and re-run migrations.",
            'red'
        );

        $answer = strtolower(trim(readline("Continue? (yes/no): ")));

        return in_array($answer, ['y', 'yes'], true);
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Fresh Migration',
            'php console migrate:fresh',
            [
                '-h, --help' => 'Show this help',
            ],
            [
                'php console migrate:fresh',
            ]
        );
    }
}