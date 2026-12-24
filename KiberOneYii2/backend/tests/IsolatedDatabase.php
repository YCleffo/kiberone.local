<?php

declare(strict_types=1);

namespace backend\tests;

use PDO;
use RuntimeException;
use Throwable;

/** A disposable database containing only the local schema and test fixtures. */
final class IsolatedDatabase
{
    private PDO $source;
    public PDO $connection;
    public string $dsn;
    public string $name;
    private string $runtimePath;
    private bool $created = false;

    public function __construct(array $config, bool $cloneSchema = true)
    {
        $dsn = (string)$config['dsn'];
        if (!preg_match('/(?:^mysql:|;)host=(?:127\.\d+\.\d+\.\d+|localhost)(?:;|$)/i', $dsn)
            || !preg_match('/(?:^mysql:|;)dbname=([a-zA-Z0-9_]+)(?:;|$)/', $dsn)) {
            throw new RuntimeException('Tests require a local MySQL database with a named schema.');
        }
        $this->name = 'kiberone_test_' . bin2hex(random_bytes(6));
        $this->runtimePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $this->name;
        $this->dsn = preg_replace('/dbname=[a-zA-Z0-9_]+/', 'dbname=' . $this->name, $dsn, 1);
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        $this->source = new PDO($dsn, $config['username'], $config['password'], $options);
        $this->source->exec('CREATE DATABASE `' . $this->name . '` CHARACTER SET utf8mb4');
        $this->created = true;
        register_shutdown_function([$this, 'close']);
        try {
            if (!mkdir($this->runtimePath, 0700)) throw new RuntimeException('Unable to create test runtime directory.');
            $this->connection = new PDO($this->dsn, $config['username'], $config['password'], $options);
            if ($this->connection->query('SELECT DATABASE()')->fetchColumn() !== $this->name) {
                throw new RuntimeException('Unexpected test database.');
            }
            if (!$cloneSchema) return;
            $this->connection->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach ($this->source->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM) as [$table]) {
                if (!preg_match('/^[a-zA-Z0-9_]+$/D', $table)) {
                    throw new RuntimeException('Unexpected table name.');
                }
                $ddl = $this->source->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM)[1];
                $ddl = preg_replace('/AUTO_INCREMENT=\d+/', 'AUTO_INCREMENT=1', $ddl);
                $this->connection->exec($ddl);
            }
            $this->connection->exec('SET FOREIGN_KEY_CHECKS=1');
        } catch (Throwable $exception) {
            $this->close();
            throw $exception;
        }
    }

    public function activate(): void
    {
        putenv('KIBERONE_DB_DSN_OVERRIDE=' . $this->dsn);
        putenv('DB_DSN=' . $this->dsn);
        putenv('KIBERONE_TEST_RUNTIME_PATH=' . $this->runtimePath);
        putenv('SMTP_USE_FILE_TRANSPORT=true');
        $_ENV['DB_DSN'] = $_SERVER['DB_DSN'] = $this->dsn;
    }

    public function close(): void
    {
        if (!$this->created) return;
        unset($this->connection);
        $this->source->exec('DROP DATABASE `' . $this->name . '`');
        $this->created = false;
        if (is_dir($this->runtimePath) && !is_link($this->runtimePath)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->runtimePath, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
                else unlink($file->getPathname());
            }
            rmdir($this->runtimePath);
        }
    }
}
