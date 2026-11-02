<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\CLI\Commands;

use Zap\CLI\Command;
use PDO;
use PDOException;
// use Zap\Core\Config\AppConfig;

class MakeDatabase extends Command
{
    protected string $name = 'make:database';

    protected string $description =
        'Create a MySQL database if it does not already exist.';


    public function execute(array $args = [])
    {
        if (in_array('--help', $args) || in_array('-h', $args)) {
            $this->printUsage();
            return;
        }

        $config = config('database');

        if (($config['driver'] ?? 'mysql') !== 'mysql') {
            throw new \RuntimeException('make:database is only available for the MySQL driver.');
        }

        $defaultDbName = config('database.database');

        $dbName = $this->resolveDatabaseName($args[0] ?? null, $defaultDbName ?? null);

        if (!$dbName) {
            $this->line("Database name cannot be empty.", 'red');
            return false;
        }

        $this->createDatabase($config, $dbName);
    }

    protected function resolveDatabaseName(?string $input, ?string $default): ?string
    {
        if ($input) {
            return preg_match('/^[A-Za-z0-9_]+$/', $input) === 1 ? $input : null;
        }

        if ($default) {
            $answer = strtolower(trim(
                readline("Use default database '{$default}'? (y/n): ")
            ));

            if (in_array($answer, ['y', 'yes'])) {
                return $default;
            }
        }

        $name = trim(readline("Enter database name: "));
        return preg_match('/^[A-Za-z0-9_]+$/', $name) === 1 ? $name : null;
    }


    protected function createDatabase(array $config, string $dbName): void
    {
        try {

            $dsn = "mysql:host={$config['host']};port=" . ($config['port'] ?? 3306);

            $pdo = new PDO(
                $dsn,
                $config['username'] ?? $config['user'] ?? '',
                $config['password'] ?? '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            $exists = $pdo->prepare("
                SELECT SCHEMA_NAME
                FROM INFORMATION_SCHEMA.SCHEMATA
                WHERE SCHEMA_NAME = :dbname
            ");

            $exists->execute(['dbname' => $dbName]);

            if ($exists->fetch()) {
                $this->line("Database '{$dbName}' already exists.", 'yellow');
                return;
            }

            $pdo->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$dbName}`");
            $pdo->exec("SET default_storage_engine = InnoDB;");

            $this->line("✔ Database '{$dbName}' created successfully.", 'green');

        } catch (PDOException $e) {
            throw new \RuntimeException('Database creation failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    protected function printUsage(): void
    {
        $this->usage(
            'Zap Make Database',
            'php console make:database [name]',
            [
                '-h, --help' => 'Show this help',
            ],
            [
                'php console make:database myapp_db',
                'php console make:database   (interactive prompt)',
            ]
        );
    }
}
