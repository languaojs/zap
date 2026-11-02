<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;
use Zap\Core\Db\Database;
use Zap\CLI\ProgressBar;
// use Zap\Core\Config\AppConfig;

class MigrationRollback extends Command
{
    protected string $name = 'migrate:rollback';
    protected string $description = 'Rollback migrations (--last or --all).';

    protected string $table = 'migrations';

    public function execute(array $args = [])
    {
        if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
            $this->printUsage();
            return;
        }
        $flag = $args[0] ?? null;
        if (!in_array($flag, ['--last', '--all'], true)) {
            $this->line('Please provide --last or --all.', 'yellow');
            $this->printUsage();
            return false;
        }

        $db_config = config('database');
    
        $db = Database::instance($db_config);
        $schema = $db->schema();

        if (!$schema->hasTable($this->table)) {
            echo $this->text("Nothing to rollback.\n", 'yellow');
            return;
        }

        if ($flag === '--last') {
            $batchRows = $db->select("SELECT MAX(batch) AS batch FROM {$this->table}");
            $lastBatch = (int) ($batchRows[0]['batch'] ?? 0);
            $rows = $lastBatch > 0
                ? $db->select("SELECT migration FROM {$this->table} WHERE batch = :batch ORDER BY id DESC", ['batch' => $lastBatch])
                : [];
        } else {
            $rows = $db->select(
                "SELECT migration FROM {$this->table} ORDER BY id DESC"
            );
        }

        if (!$rows) {
            echo $this->text("Nothing to rollback.\n", 'yellow');
            return;
        }

        $total = count($rows);
        $bar = new ProgressBar($total);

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

            $db->delete($this->table, [
                'migration' => $name
            ]);

            $bar->advance($name);
        }

        echo $this->text("\nRollback completed.\n", 'green');
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Migration Rollback',
            'php console migrate:rollback',
            [
                '-h, --help' => 'Show this help',
            ],
            [
                'php console migrate:rollback --last',
                'php console migrate:rollback --all',
            ]
        );
    }
}
