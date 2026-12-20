<?php

namespace backend\services\maintenance;

use Yii;
use yii\db\Connection;
use yii\db\Query;

final class DatabaseMigrationService
{
    private const BASE_MIGRATION = 'm000000_000000_base';
    private const MIGRATION_TABLE = '{{%migration}}';

    /** @var Connection */
    private $db;

    /** @var string|null */
    private $migrationPath;

    /** @var bool|null */
    private $migrationTableExistsCache;

    public function __construct(?Connection $db = null, ?string $migrationPath = null)
    {
        $this->db = $db ?? Yii::$app->db;
        $this->migrationPath = $migrationPath;
    }

    public function migrationPath(): string
    {
        $path = $this->migrationPath ?? Yii::getAlias('@console/migrations');

        return rtrim((string)$path, '/\\');
    }

    public function migrationTableExists(): bool
    {
        if ($this->migrationTableExistsCache !== null) {
            return $this->migrationTableExistsCache;
        }

        return $this->migrationTableExistsCache =
            $this->db->schema->getTableSchema(self::MIGRATION_TABLE, true) !== null;
    }

    /**
     * @return array<int, array{version:string,name:string,description:string,file:string,timestamp:string,risky:bool}>
     */
    public function discoverMigrations(): array
    {
        $directory = $this->migrationPath();
        if (!is_dir($directory)) {
            throw new \RuntimeException('Каталог миграций не найден.');
        }

        $entries = @scandir($directory);
        if (!is_array($entries)) {
            throw new \RuntimeException('Не удалось прочитать каталог миграций.');
        }

        $migrations = [];
        foreach ($entries as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $fullPath = $directory . DIRECTORY_SEPARATOR . $file;
            if (!is_file($fullPath)) {
                continue;
            }

            if (!preg_match('/^(m(\d{6}_?\d{6})\D.*?)\.php$/is', $file, $matches)) {
                continue;
            }

            $version = $matches[1];
            $sortTime = str_replace('_', '', $matches[2]);
            $contents = @file_get_contents($fullPath);
            if (!is_string($contents)) {
                throw new \RuntimeException('Не удалось прочитать файл миграции ' . $version . '.');
            }
            $name = preg_replace('/^m\d{6}_?\d{6}_?/', '', $version);

            $migrations[$sortTime . '\\' . $version] = [
                'version' => $version,
                'name' => is_string($name) && $name !== '' ? $name : $version,
                'description' => $this->extractDescription($contents),
                'file' => $fullPath,
                'timestamp' => $sortTime,
                'risky' => (bool)preg_match('/\b(?:dropTable|dropColumn|truncateTable|delete\s*\()/i', $contents),
            ];
        }

        ksort($migrations);

        if ($migrations === []) {
            throw new \RuntimeException('В каталоге отсутствуют файлы миграций.');
        }

        return array_values($migrations);
    }

    /**
     * @return array<string, int>
     */
    public function appliedHistory(): array
    {
        if (!$this->migrationTableExists()) {
            return [];
        }

        $table = $this->db->schema->getTableSchema(self::MIGRATION_TABLE, true);
        if ($table === null || $table->getColumn('version') === null || $table->getColumn('apply_time') === null) {
            throw new \RuntimeException('Таблица migration не содержит обязательные колонки version и apply_time.');
        }

        $rows = (new Query())
            ->select(['version', 'apply_time'])
            ->from(self::MIGRATION_TABLE)
            ->all($this->db);

        $history = [];
        foreach ($rows as $row) {
            $version = trim((string)($row['version'] ?? ''), '\\');
            if ($version === '' || $version === self::BASE_MIGRATION) {
                continue;
            }
            $history[$version] = (int)($row['apply_time'] ?? 0);
        }

        return $history;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        try {
            $history = $this->appliedHistory();
            $migrations = $this->discoverMigrations();
        } catch (\Throwable $exception) {
            return [
                'items' => [],
                'orphaned' => [],
                'history' => [],
                'table_exists' => $this->migrationTableExistsCache === true,
                'error' => $exception->getMessage(),
            ];
        }
        $known = [];
        $items = [];

        foreach ($migrations as $migration) {
            $version = $migration['version'];
            $known[$version] = true;
            $applied = array_key_exists($version, $history);
            $items[] = array_merge($migration, [
                'applied' => $applied,
                'apply_time' => $applied ? $history[$version] : null,
            ]);
        }

        $orphaned = [];
        foreach ($history as $version => $applyTime) {
            if (!isset($known[$version])) {
                $orphaned[] = [
                    'version' => $version,
                    'apply_time' => $applyTime,
                ];
            }
        }

        usort($orphaned, static function (array $a, array $b): int {
            $timeCompare = ((int)$b['apply_time']) <=> ((int)$a['apply_time']);

            return $timeCompare !== 0 ? $timeCompare : strcmp((string)$b['version'], (string)$a['version']);
        });

        return [
            'items' => $items,
            'orphaned' => $orphaned,
            'history' => $history,
            'table_exists' => $this->migrationTableExists(),
            'error' => null,
        ];
    }

    /**
     * @param array<string, mixed>|null $status
     * @return array<string, mixed>
     */
    public function summary(?array $status = null): array
    {
        $status = $status ?? $this->status();
        $items = $status['items'];
        $appliedItems = [];
        $pendingItems = [];

        foreach ($items as $item) {
            if (!empty($item['applied'])) {
                $appliedItems[] = $item;
            } else {
                $pendingItems[] = $item;
            }
        }

        usort($appliedItems, static function (array $a, array $b): int {
            $timeCompare = ((int)$a['apply_time']) <=> ((int)$b['apply_time']);
            if ($timeCompare !== 0) {
                return -$timeCompare;
            }

            return strcmp((string)$b['version'], (string)$a['version']);
        });

        $lastApplied = $appliedItems[0] ?? null;
        $recent = [];
        foreach (array_slice($appliedItems, 0, 3) as $item) {
            $recent[] = [
                'version' => $item['version'],
                'name' => $item['name'],
                'apply_time' => (int)$item['apply_time'],
            ];
        }

        return [
            'total' => count($items),
            'applied_count' => count($appliedItems),
            'pending_count' => count($pendingItems),
            'pending' => $pendingItems,
            'applied' => $appliedItems,
            'last_applied' => $lastApplied === null ? null : [
                'version' => $lastApplied['version'],
                'name' => $lastApplied['name'],
                'apply_time' => (int)$lastApplied['apply_time'],
            ],
            'recent_applied' => $recent,
            'orphaned' => $status['orphaned'],
            'orphaned_count' => count($status['orphaned']),
            'is_up_to_date' => $pendingItems === [] && empty($status['error']) && $status['orphaned'] === [],
            'table_exists' => (bool)$status['table_exists'],
            'error' => $status['error'] ?? null,
        ];
    }

    /**
     * Applies pending migrations strictly in their timestamp order.
     *
     * @return array<string, mixed>
     */
    public function applyPending(?int $limit = null): array
    {
        $lock = $this->acquireLock();
        if ($lock === null) {
            return [
                'action' => 'apply',
                'success' => false,
                'applied' => [],
                'failed' => null,
                'error' => 'Другие миграции уже выполняются. Попробуйте позже.',
                'message' => 'Другие миграции уже выполняются. Попробуйте позже.',
                'pending_after' => null,
            ];
        }

        $applied = [];
        try {
            $status = $this->status();
            if (!empty($status['error'])) {
                throw new \RuntimeException($status['error']);
            }
            $this->ensureMigrationTable();
            $pending = array_values(array_filter(
                $status['items'],
                static fn(array $item): bool => empty($item['applied'])
            ));

            if ($limit !== null && $limit > 0) {
                $pending = array_slice($pending, 0, $limit);
            }

            if ($pending === []) {
                return [
                    'action' => 'apply',
                    'success' => true,
                    'applied' => [],
                    'failed' => null,
                    'error' => null,
                    'message' => 'Все миграции уже применены — база данных актуальна.',
                    'pending_after' => 0,
                ];
            }

            foreach ($pending as $migration) {
                $result = $this->runMigration($migration, 'up');
                if (!$result['success']) {
                    return [
                        'action' => 'apply',
                        'success' => false,
                        'applied' => $applied,
                        'failed' => $result,
                        'error' => $result['error'],
                        'message' => 'Миграция ' . $migration['version']
                            . ' завершилась с ошибкой. Следующие миграции не применялись.',
                        'pending_after' => $this->countPending(),
                    ];
                }
                $applied[] = $result;
            }

            return [
                'action' => 'apply',
                'success' => true,
                'applied' => $applied,
                'failed' => null,
                'error' => null,
                'message' => 'Успешно применено миграций: ' . count($applied) . '.',
                'pending_after' => $this->countPending(),
            ];
        } catch (\Throwable $exception) {
            return [
                'action' => 'apply',
                'success' => false,
                'applied' => $applied,
                'failed' => null,
                'error' => $exception->getMessage(),
                'message' => 'Не удалось выполнить миграции.',
                'pending_after' => null,
            ];
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Reverts the most recently applied migration. Used only by explicit admin action.
     *
     * @return array<string, mixed>
     */
    public function rollbackLast(): array
    {
        $lock = $this->acquireLock();
        if ($lock === null) {
            return [
                'action' => 'rollback',
                'success' => false,
                'applied' => [],
                'failed' => null,
                'error' => 'Другие миграции уже выполняются. Попробуйте позже.',
                'message' => 'Другие миграции уже выполняются. Попробуйте позже.',
                'pending_after' => null,
            ];
        }

        try {
            $status = $this->status();
            if (!empty($status['error'])) {
                throw new \RuntimeException($status['error']);
            }
            $history = $status['history'];
            if ($history === []) {
                return [
                    'action' => 'rollback',
                    'success' => false,
                    'applied' => [],
                    'failed' => null,
                    'error' => 'Нет применённых миграций для отката.',
                    'message' => 'Нет применённых миграций для отката.',
                    'pending_after' => $this->countPending($status),
                ];
            }

            $versions = array_keys($history);
            usort($versions, static function (string $a, string $b) use ($history): int {
                $timeCompare = ((int)$history[$b]) <=> ((int)$history[$a]);

                return $timeCompare !== 0 ? $timeCompare : strcmp($b, $a);
            });

            $lastVersion = (string)$versions[0];
            $target = null;
            foreach ($status['items'] as $item) {
                if ($item['version'] === $lastVersion) {
                    $target = $item;
                    break;
                }
            }

            if ($target === null) {
                return [
                    'action' => 'rollback',
                    'success' => false,
                    'applied' => [],
                    'failed' => null,
                    'error' => 'Файл последней применённой миграции ' . $lastVersion . ' не найден.',
                    'message' => 'Файл последней применённой миграции ' . $lastVersion . ' не найден.',
                    'pending_after' => $this->countPending($status),
                ];
            }

            $result = $this->runMigration($target, 'down');
            if (!$result['success']) {
                return [
                    'action' => 'rollback',
                    'success' => false,
                    'applied' => [],
                    'failed' => $result,
                    'error' => $result['error'],
                    'message' => 'Не удалось откатить миграцию ' . $lastVersion . '.',
                    'pending_after' => $this->countPending(),
                ];
            }

            return [
                'action' => 'rollback',
                'success' => true,
                'applied' => [$result],
                'failed' => null,
                'error' => null,
                'message' => 'Миграция ' . $lastVersion . ' откатена.',
                'pending_after' => $this->countPending(),
            ];
        } catch (\Throwable $exception) {
            return [
                'action' => 'rollback',
                'success' => false,
                'applied' => [],
                'failed' => null,
                'error' => $exception->getMessage(),
                'message' => 'Не удалось выполнить откат миграции.',
                'pending_after' => null,
            ];
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * @param array<string, mixed> $migration
     * @return array<string, mixed>
     */
    private function runMigration(array $migration, string $direction): array
    {
        $version = (string)$migration['version'];
        $file = (string)$migration['file'];
        $startedAt = microtime(true);
        $error = null;
        $result = null;
        $output = '';
        $level = ob_get_level();
        ob_start();

        try {
            require_once $file;
            if (!class_exists($version, false)) {
                throw new \RuntimeException('Не найден класс миграции ' . $version . '.');
            }

            $instance = Yii::createObject([
                'class' => $version,
                'db' => $this->db,
                'compact' => true,
            ]);

            $result = $direction === 'up' ? $instance->up() : $instance->down();
        } catch (\Throwable $exception) {
            $error = $exception;
        } finally {
            while (ob_get_level() > $level) {
                $output = (string)ob_get_clean() . $output;
            }
        }

        $base = [
            'version' => $version,
            'name' => (string)$migration['name'],
            'duration' => round(microtime(true) - $startedAt, 3),
            'output' => trim($output),
        ];

        if ($error !== null) {
            return array_merge($base, [
                'success' => false,
                'error' => $error->getMessage(),
            ]);
        }

        if ($result === false) {
            return array_merge($base, [
                'success' => false,
                'error' => $direction === 'down'
                    ? 'Миграция не поддерживает автоматический откат или откат завершился ошибкой.'
                    : 'Миграция вернула false. Запись об успешном выполнении не добавлена.',
            ]);
        }

        try {
            if ($direction === 'up') {
                $this->addHistory($version);
            } else {
                $this->removeHistory($version);
            }
        } catch (\Throwable $exception) {
            return array_merge($base, [
                'success' => false,
                'error' => 'Не удалось обновить таблицу migration: ' . $exception->getMessage(),
            ]);
        }

        return array_merge($base, [
            'success' => true,
            'error' => null,
        ]);
    }

    private function countPending(?array $status = null): ?int
    {
        $status = $status ?? $this->status();
        if (!empty($status['error'])) {
            return null;
        }
        $count = 0;
        foreach ($status['items'] as $item) {
            if (empty($item['applied'])) {
                $count++;
            }
        }

        return $count;
    }

    private function ensureMigrationTable(): void
    {
        if ($this->migrationTableExists()) {
            return;
        }

        $this->db->createCommand()->createTable(self::MIGRATION_TABLE, [
            'version' => 'varchar(180) NOT NULL PRIMARY KEY',
            'apply_time' => 'integer',
        ])->execute();

        $this->db->createCommand()->insert(self::MIGRATION_TABLE, [
            'version' => self::BASE_MIGRATION,
            'apply_time' => time(),
        ])->execute();

        $this->migrationTableExistsCache = true;
        $this->db->schema->getTableSchema(self::MIGRATION_TABLE, true);
    }

    private function addHistory(string $version): void
    {
        $this->db->createCommand()->insert(self::MIGRATION_TABLE, [
            'version' => $version,
            'apply_time' => time(),
        ])->execute();
    }

    private function removeHistory(string $version): void
    {
        $this->db->createCommand()->delete(self::MIGRATION_TABLE, [
            'version' => $version,
        ])->execute();
    }

    /**
     * @return array{type:string,name:string}|resource|null
     */
    public function acquireLock()
    {
        if ($this->db->driverName === 'mysql') {
            try {
                $lockName = $this->lockName();
                $acquired = $this->db->createCommand(
                    'SELECT GET_LOCK(:name, 0)',
                    [':name' => $lockName]
                )->queryScalar();
                if ((int)$acquired === 1) {
                    return ['type' => 'db', 'name' => $lockName];
                }
                return null;
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'db_migration_lock_failed', 'error' => $exception->getMessage()], __METHOD__);
                return null;
            }
        }

        return $this->acquireFileLock();
    }

    /**
     * @param array{type:string,name:string}|resource|null $lock
     */
    public function releaseLock($lock): void
    {
        if (is_array($lock) && ($lock['type'] ?? '') === 'db') {
            try {
                $this->db->createCommand(
                    'SELECT RELEASE_LOCK(:name)',
                    [':name' => (string)($lock['name'] ?? '')]
                )->queryScalar();
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'db_migration_unlock_failed', 'error' => $exception->getMessage()], __METHOD__);
            }

            return;
        }

        if (is_resource($lock)) {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    private function lockName(): string
    {
        $dbName = '';
        try {
            $dbName = (string)$this->db->createCommand('SELECT DATABASE()')->queryScalar();
        } catch (\Throwable $exception) {
            $dbName = '';
        }

        return substr('kiberone_db_migrations:' . ($dbName !== '' ? $dbName : 'default'), 0, 64);
    }

    /**
     * @return resource|null
     */
    private function acquireFileLock()
    {
        $commonPath = Yii::getAlias('@common', false);
        $runtimePath = $commonPath !== false
            ? dirname($commonPath) . DIRECTORY_SEPARATOR . 'runtime'
            : Yii::getAlias('@runtime');
        if (!is_dir($runtimePath)) {
            @mkdir($runtimePath, 0775, true);
        }

        $lockPath = $runtimePath . DIRECTORY_SEPARATOR . 'db-migrations.lock';
        $handle = @fopen($lockPath, 'c');
        if (!is_resource($handle)) {
            return null;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);

            return null;
        }

        return $handle;
    }

    private function extractDescription(string $contents): string
    {
        if (!preg_match('/\/\*\*(.*?)\*\//s', $contents, $matches)) {
            return '';
        }

        $lines = preg_split('/\R/', $matches[1]);
        if (!is_array($lines)) {
            return '';
        }

        $parts = [];
        foreach ($lines as $line) {
            $line = trim($line, " \t\n\r*");
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            $parts[] = $line;
        }

        return mb_strimwidth(implode(' ', $parts), 0, 220, '…');
    }
}
