<?php

namespace console\controllers;

use backend\services\audit\AuditService;
use backend\services\audit\MutationOutbox;
use RuntimeException;
use Throwable;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Connection;
use ZipArchive;

final class MaintenanceController extends Controller
{
    private const EXPIRED_TABLES = [
        'api_session' => 'expires_at',
        'email_change_challenge' => 'expires_at',
        'password_reset_token' => 'expires_at',
        'rate_limit_bucket' => 'expires_at',
        'api_inbox' => 'expires_at',
    ];

    private const AUDIT_TABLES = [
        'audit_event' => 'occurred_at',
        'security_event' => 'occurred_at',
    ];

    private const OPTIMIZE_TABLES = [
        'audit_event',
        'security_event',
    ];

    public function actionBackup(int $retentionDays = 0): int
    {
        try {
            $retentionDays = $this->resolveRetentionDays($retentionDays);
            $backupDir = $this->resolveBackupDir();
            $this->ensureDirectory($backupDir);
            $timestamp = date('Ymd-His');

            $database = $this->backupDatabase($backupDir, $timestamp);
            $media = $this->backupPrivateMedia($backupDir, $timestamp);
            $removed = $this->cleanupOldBackups($backupDir, $retentionDays);

            $summary = [
                'success' => true,
                'timestamp' => $timestamp,
                'backup_dir' => $backupDir,
                'retention_days' => $retentionDays,
                'db' => $database,
                'media' => $media,
                'removed' => $removed,
            ];

            $this->stdout($this->encodeJson($summary) . "\n");
            return ExitCode::OK;
        } catch (Throwable $exception) {
            Yii::error([
                'event' => 'maintenance_backup_failed',
                'error' => get_class($exception),
                'message' => $this->redactSecrets($exception->getMessage()),
            ], __METHOD__);

            $this->stdout($this->encodeJson([
                'success' => false,
                'message' => 'Не удалось создать резервную копию. Подробности в журнале приложения.',
            ]) . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
    }

    public function actionCleanup(int $auditRetentionDays = 0): int
    {
        $days = $auditRetentionDays > 0
            ? $auditRetentionDays
            : (int)(getenv('AUDIT_RETENTION_DAYS') ?: 180);

        if ($days < 30) {
            $this->stderr("Audit retention must be at least 30 days.\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        try {
            $now = date('Y-m-d H:i:s');
            $deleted = [];
            $auditDeleted = [];
            $skipped = [];

            foreach (self::EXPIRED_TABLES as $table => $column) {
                if (Yii::$app->db->getTableSchema('{{%' . $table . '}}', true) === null) {
                    $skipped[] = $table;
                    continue;
                }

                $deleted[$table] = (int)Yii::$app->db
                    ->createCommand()
                    ->delete('{{%' . $table . '}}', ['<', $column, $now])
                    ->execute();
            }

            $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
            $outbox = (new MutationOutbox())->drain(1000);
            $auditDeleted['outbox_event'] = (int)Yii::$app->db->createCommand()->delete('{{%outbox_event}}', ['<', 'delivered_at', $cutoff])->execute();
            foreach (self::AUDIT_TABLES as $table => $column) {
                if (Yii::$app->db->getTableSchema('{{%' . $table . '}}', true) === null) {
                    $skipped[] = $table;
                    continue;
                }

                $auditDeleted[$table] = (int)Yii::$app->db
                    ->createCommand()
                    ->delete('{{%' . $table . '}}', ['<', $column, $cutoff])
                    ->execute();
            }

            (new AuditService())->record('audit.retention.purge', 'success', [
                'channel' => 'cli',
                'metadata' => [
                    'days' => $days,
                    'cutoff' => $cutoff,
                    'deleted' => $auditDeleted,
                    'expired_deleted' => $deleted,
                ],
            ]);

            $summary = [
                'success' => true,
                'timestamp' => $now,
                'expired_deleted' => $deleted,
                'audit_deleted' => $auditDeleted,
                'skipped' => $skipped,
                'audit_retention_days' => $days,
                'audit_cutoff' => $cutoff,
                'outbox' => $outbox,
            ];

            $this->stdout($this->encodeJson($summary) . "\n");
            return ExitCode::OK;
        } catch (Throwable $exception) {
            Yii::error([
                'event' => 'maintenance_cleanup_failed',
                'error' => get_class($exception),
                'message' => $this->redactSecrets($exception->getMessage()),
            ], __METHOD__);

            $this->stdout($this->encodeJson([
                'success' => false,
                'message' => 'Не удалось выполнить очистку. Подробности в журнале приложения.',
            ]) . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
    }

    public function actionOutbox(int $limit = 100): int
    {
        $result = (new MutationOutbox())->drain($limit);
        $this->stdout($this->encodeJson($result) . "\n");
        return $result['failed'] === 0 ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    public function actionOptimize(): int
    {
        try {
            $tables = [];

            foreach (self::OPTIMIZE_TABLES as $table) {
                if (Yii::$app->db->getTableSchema('{{%' . $table . '}}', true) === null) {
                    $tables[$table] = [
                        'status' => 'skipped',
                        'reason' => 'table_missing',
                    ];
                    continue;
                }

                $before = null;
                try {
                    $before = $this->fetchTableStorageStats($table);
                    Yii::$app->db
                        ->createCommand('OPTIMIZE TABLE ' . $this->quoteIdentifier($this->rawTableName($table)))
                        ->queryAll();
                    $after = $this->fetchTableStorageStats($table);

                    $tables[$table] = [
                        'status' => 'optimized',
                        'before' => $before,
                        'after' => $after,
                    ];
                } catch (Throwable $exception) {
                    Yii::error([
                        'event' => 'maintenance_optimize_table_failed',
                        'table' => $table,
                        'error' => get_class($exception),
                        'message' => $this->redactSecrets($exception->getMessage()),
                    ], __METHOD__);

                    $tables[$table] = [
                        'status' => 'error',
                        'before' => $before,
                        'message' => $this->redactSecrets($exception->getMessage()),
                    ];
                }
            }

            $success = true;
            foreach ($tables as $result) {
                if (($result['status'] ?? '') === 'error') {
                    $success = false;
                }
            }

            $summary = [
                'success' => $success,
                'timestamp' => date('Y-m-d H:i:s'),
                'tables' => $tables,
            ];

            $this->stdout($this->encodeJson($summary) . "\n");
            return $success ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
        } catch (Throwable $exception) {
            Yii::error([
                'event' => 'maintenance_optimize_failed',
                'error' => get_class($exception),
                'message' => $this->redactSecrets($exception->getMessage()),
            ], __METHOD__);

            $this->stdout($this->encodeJson([
                'success' => false,
                'message' => 'Не удалось оптимизировать таблицы. Подробности в журнале приложения.',
            ]) . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
    }

    public function actionHealthCheck(): int
    {
        $dbOk = false;
        try {
            Yii::$app->db->createCommand('SELECT 1')->queryScalar();
            $dbOk = true;
        } catch (Throwable $exception) {
            Yii::warning([
                'event' => 'maintenance_health_db_failed',
                'error' => get_class($exception),
            ], __METHOD__);
        }

        $payload = [
            'success' => $dbOk,
            'status' => $dbOk ? 'ok' : 'degraded',
            'db' => $dbOk ? 'ok' : 'error',
            'time' => gmdate('c'),
        ];

        $this->stdout($this->encodeJson($payload) . "\n");
        return $dbOk ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    private function rawTableName(string $table): string
    {
        return Yii::$app->db->getSchema()->getRawTableName('{{%' . $table . '}}');
    }

    /**
     * @return array{data_length:int,index_length:int,data_free:int,total_bytes:int}
     */
    private function fetchTableStorageStats(string $table): array
    {
        try {
            Yii::$app->db->createCommand('SET SESSION information_schema_stats_expiry = 0')->execute();
        } catch (Throwable $exception) {
        }

        $row = array_change_key_case((array)Yii::$app->db->createCommand(
            'SELECT data_length, index_length, data_free'
            . ' FROM information_schema.tables'
            . ' WHERE table_schema = DATABASE() AND table_name = :table',
            [':table' => $this->rawTableName($table)]
        )->queryOne(), CASE_LOWER);

        $dataLength = (int)($row['data_length'] ?? 0);
        $indexLength = (int)($row['index_length'] ?? 0);
        $dataFree = (int)($row['data_free'] ?? 0);

        return [
            'data_length' => $dataLength,
            'index_length' => $indexLength,
            'data_free' => $dataFree,
            'total_bytes' => $dataLength + $indexLength,
        ];
    }

    private function resolveRetentionDays(int $requested): int
    {
        $days = $requested > 0
            ? $requested
            : (int)(getenv('BACKUP_RETENTION_DAYS') ?: 14);

        return $days >= 1 ? $days : 14;
    }

    private function resolveBackupDir(): string
    {
        $configured = trim((string)getenv('BACKUP_DIR'));
        if ($configured !== '') {
            return rtrim($configured, '/\\');
        }

        return dirname(Yii::getAlias('@backend')) . DIRECTORY_SEPARATOR . 'backups';
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Не удалось создать каталог резервных копий.');
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function backupDatabase(string $backupDir, string $timestamp): array
    {
        $db = Yii::$app->db;
        if (!$db instanceof Connection) {
            throw new RuntimeException('Database connection is not configured.');
        }

        $file = $backupDir . DIRECTORY_SEPARATOR . 'kiberone-db-' . $timestamp . '.sql';
        $method = null;

        if ($db->getDriverName() === 'mysql' && $this->canRunExternalProcess()) {
            if ($this->tryMysqldump($db, $file)) {
                $method = 'mysqldump';
            } else {
                if (is_file($file)) {
                    @unlink($file);
                }
                Yii::warning(['event' => 'backup_mysqldump_fallback'], __METHOD__);
            }
        }

        if ($method === null) {
            $this->dumpDatabaseWithPhp($db, $file);
            $method = 'php';
        }

        clearstatcache(true, $file);
        if (!is_file($file) || filesize($file) === 0) {
            if (is_file($file)) {
                @unlink($file);
            }
            throw new RuntimeException('Файл резервной копии базы данных пуст.');
        }

        @chmod($file, 0600);

        return [
            'file' => basename($file),
            'bytes' => (int)filesize($file),
            'method' => $method,
        ];
    }

    private function tryMysqldump(Connection $db, string $targetFile): bool
    {
        $dsnParts = $this->parseDsn((string)$db->dsn);
        $database = $dsnParts['dbname'] ?? '';
        if ($database === '') {
            return false;
        }

        $credentials = "[client]\n";
        if (($dsnParts['host'] ?? '') !== '') {
            $credentials .= 'host=' . $this->optionFileValue($dsnParts['host']) . "\n";
        }
        if (($dsnParts['port'] ?? '') !== '') {
            $credentials .= 'port=' . (int)$dsnParts['port'] . "\n";
        }
        if (($dsnParts['unix_socket'] ?? '') !== '') {
            $credentials .= 'socket=' . $this->optionFileValue($dsnParts['unix_socket']) . "\n";
        }
        if ((string)$db->username !== '') {
            $credentials .= 'user=' . $this->optionFileValue((string)$db->username) . "\n";
        }
        $password = (string)$db->password;
        if ($password !== '') {
            $credentials .= 'password=' . $this->optionFileValue($password) . "\n";
        }

        $credentialsFile = tempnam(sys_get_temp_dir(), 'kibmysql');
        if ($credentialsFile === false) {
            return false;
        }
        @chmod($credentialsFile, 0600);

        try {
            if (file_put_contents($credentialsFile, $credentials) === false) {
                return false;
            }

            $binary = trim((string)(getenv('MYSQLDUMP_PATH') ?: 'mysqldump'));
            $parts = [
                escapeshellarg($binary),
                '--defaults-extra-file=' . escapeshellarg($credentialsFile),
                '--single-transaction',
                '--quick',
                '--skip-lock-tables',
                '--default-character-set=utf8mb4',
                escapeshellarg($database),
            ];
            $result = $this->runProcess(implode(' ', $parts), $targetFile);
            clearstatcache(true, $targetFile);

            return $result['exit_code'] === 0
                && is_file($targetFile)
                && filesize($targetFile) > 0;
        } finally {
            @unlink($credentialsFile);
        }
    }

    private function dumpDatabaseWithPhp(Connection $db, string $targetFile): void
    {
        $handle = @fopen($targetFile, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Не удалось открыть файл резервной копии для записи.');
        }

        try {
            fwrite($handle, "-- KiberOne database backup\n");
            fwrite($handle, '-- Generated: ' . gmdate('c') . "\n\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");

            $driver = $db->getDriverName();
            if ($driver === 'mysql') {
                $tables = $db->createCommand("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->queryColumn();
                foreach ($tables as $table) {
                    $quotedTable = $this->quoteIdentifier((string)$table);
                    $row = $db->createCommand('SHOW CREATE TABLE ' . $quotedTable)->queryOne();
                    $createSql = $row['Create Table'] ?? ($row ? (string)array_values($row)[1] : '');
                    if ($createSql === '') {
                        continue;
                    }

                    fwrite($handle, 'DROP TABLE IF EXISTS ' . $quotedTable . ";\n");
                    fwrite($handle, $createSql . ";\n\n");
                    $this->dumpTableRows($db, $handle, (string)$table);
                }
            } elseif ($driver === 'sqlite') {
                $tables = $db->createCommand(
                    "SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
                )->queryAll();
                foreach ($tables as $table) {
                    $name = (string)$table['name'];
                    $sql = (string)($table['sql'] ?? '');
                    if ($sql !== '') {
                        fwrite($handle, $sql . ";\n\n");
                    }
                    $this->dumpTableRows($db, $handle, $name);
                }
            } else {
                throw new RuntimeException('Unsupported database driver for PHP dump fallback.');
            }

            fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     */
    private function dumpTableRows(Connection $db, $handle, string $table): void
    {
        $quotedTable = $this->quoteIdentifier($table);
        $reader = $db->createCommand('SELECT * FROM ' . $quotedTable)->query();
        $columnList = null;
        $buffer = [];

        foreach ($reader as $row) {
            if ($columnList === null) {
                $columnList = implode(', ', array_map(
                    fn (string $column): string => $this->quoteIdentifier($column),
                    array_keys($row)
                ));
            }

            $values = [];
            foreach ($row as $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (is_int($value) || is_float($value)) {
                    $values[] = (string)$value;
                } elseif (is_bool($value)) {
                    $values[] = $value ? '1' : '0';
                } else {
                    $quoted = $db->quoteValue((string)$value);
                    $values[] = is_string($quoted)
                        ? $quoted
                        : "'" . str_replace(
                            ["\\", "'", "\0", "\n", "\r"],
                            ["\\\\", "\\'", "\\0", "\\n", "\\r"],
                            (string)$value
                        ) . "'";
                }
            }

            $buffer[] = '(' . implode(', ', $values) . ')';
            if (count($buffer) >= 50 && $columnList !== null) {
                fwrite(
                    $handle,
                    'INSERT INTO ' . $quotedTable . ' (' . $columnList . ') VALUES ' . implode(",\n", $buffer) . ";\n"
                );
                $buffer = [];
            }
        }

        if ($buffer !== [] && $columnList !== null) {
            fwrite(
                $handle,
                'INSERT INTO ' . $quotedTable . ' (' . $columnList . ') VALUES ' . implode(",\n", $buffer) . ";\n"
            );
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function backupPrivateMedia(string $backupDir, string $timestamp): array
    {
        $source = Yii::getAlias('@backend') . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'private-media';
        if (!is_dir($source)) {
            return ['skipped' => true, 'reason' => 'directory_missing'];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $fullPath = $fileInfo->getPathname();
            $relativePath = ltrim(substr($fullPath, strlen($source)), DIRECTORY_SEPARATOR);
            $files[$relativePath] = $fullPath;
        }

        if ($files === []) {
            return ['skipped' => true, 'reason' => 'empty'];
        }

        if (class_exists(ZipArchive::class)) {
            $file = $backupDir . DIRECTORY_SEPARATOR . 'kiberone-private-media-' . $timestamp . '.zip';
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Не удалось открыть архив резервной копии медиа.');
            }

            foreach ($files as $relativePath => $fullPath) {
                $zip->addFile($fullPath, str_replace(DIRECTORY_SEPARATOR, '/', $relativePath));
            }

            if (!$zip->close()) {
                @unlink($file);
                throw new RuntimeException('Не удалось записать архив резервной копии медиа.');
            }

            @chmod($file, 0600);
            clearstatcache(true, $file);

            return [
                'file' => basename($file),
                'bytes' => (int)filesize($file),
                'files' => count($files),
                'format' => 'zip',
            ];
        }

        if ($this->canRunExternalProcess()) {
            $file = $backupDir . DIRECTORY_SEPARATOR . 'kiberone-private-media-' . $timestamp . '.tar.gz';
            $command = implode(' ', [
                escapeshellarg(trim((string)(getenv('TAR_PATH') ?: 'tar'))),
                '-czf',
                escapeshellarg($file),
                '-C',
                escapeshellarg(dirname($source)),
                escapeshellarg(basename($source)),
            ]);
            $result = $this->runProcess($command, null);
            clearstatcache(true, $file);
            if ($result['exit_code'] === 0 && is_file($file)) {
                @chmod($file, 0600);

                return [
                    'file' => basename($file),
                    'bytes' => (int)filesize($file),
                    'files' => count($files),
                    'format' => 'tar.gz',
                ];
            }

            if (is_file($file)) {
                @unlink($file);
            }
        }

        throw new RuntimeException('Для резервного копирования медиа требуется расширение zip или утилита tar.');
    }

    /**
     * @return list<string>
     */
    private function cleanupOldBackups(string $backupDir, int $retentionDays): array
    {
        $cutoff = time() - $retentionDays * 86400;
        $removed = [];

        foreach (scandir($backupDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (!preg_match('/^kiberone-(?:db-|private-media-)/', $entry)) {
                continue;
            }

            $path = $backupDir . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($path)) {
                continue;
            }

            $mtime = @filemtime($path);
            if ($mtime !== false && $mtime < $cutoff && @unlink($path)) {
                $removed[] = $entry;
            }
        }

        return $removed;
    }

    private function canRunExternalProcess(): bool
    {
        return function_exists('proc_open');
    }

    /**
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    private function runProcess(string $command, ?string $stdoutFile): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => $stdoutFile !== null ? ['file', $stdoutFile, 'w'] : ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['exit_code' => -1, 'stdout' => '', 'stderr' => ''];
        }

        fclose($pipes[0]);
        $stdout = '';
        if ($stdoutFile === null && isset($pipes[1]) && is_resource($pipes[1])) {
            $stdout = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]);
        }
        $stderr = isset($pipes[2]) && is_resource($pipes[2])
            ? (string)stream_get_contents($pipes[2])
            : '';
        if (isset($pipes[2]) && is_resource($pipes[2])) {
            fclose($pipes[2]);
        }
        $exitCode = proc_close($process);

        return ['exit_code' => (int)$exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * @return array<string,string>
     */
    private function parseDsn(string $dsn): array
    {
        $separator = strpos($dsn, ':');
        if ($separator === false) {
            return [];
        }

        $parts = [];
        foreach (explode(';', substr($dsn, $separator + 1)) as $part) {
            if ($part === '' || strpos($part, '=') === false) {
                continue;
            }
            [$key, $value] = explode('=', $part, 2);
            $parts[trim($key)] = trim($value);
        }

        return $parts;
    }

    private function optionFileValue(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);
        $value = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

        return '"' . $value . '"';
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    private function redactSecrets(string $message): string
    {
        $secret = '';
        try {
            if (isset(Yii::$app->db) && Yii::$app->db instanceof Connection) {
                $secret = (string)Yii::$app->db->password;
            }
        } catch (Throwable $exception) {
            $secret = '';
        }

        if ($secret === '') {
            $envPassword = getenv('DB_PASSWORD');
            $secret = is_string($envPassword) ? $envPassword : '';
        }

        if ($secret !== '') {
            $message = str_replace($secret, '********', $message);
        }

        return $message;
    }

    private function encodeJson(array $payload): string
    {
        return (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
