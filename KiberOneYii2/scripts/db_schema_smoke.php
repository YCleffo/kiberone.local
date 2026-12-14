<?php

declare(strict_types=1);

/**
 * Disposable database schema smoke test.
 *
 * The command is intentionally conservative: it refuses destructive reset unless
 * the configured DB name looks like a test schema, KIBERONE_DB_SCHEMA_SMOKE_RESET
 * is enabled, and production override is deliberately acknowledged.
 */

if (file_exists(__DIR__ . '/../common/config/env.php')) {
    require __DIR__ . '/../common/config/env.php';
    if (function_exists('kiberone_env_bootstrap')) {
        kiberone_env_bootstrap();
    }
}

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', getenv('YII_ENV') ?: 'dev');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

if (file_exists(__DIR__ . '/../common/config/bootstrap.php')) {
    require __DIR__ . '/../common/config/bootstrap.php';
}
if (file_exists(__DIR__ . '/../console/config/bootstrap.php')) {
    require __DIR__ . '/../console/config/bootstrap.php';
}

function envFlag(string $name): bool
{
    $value = strtolower(trim((string)getenv($name)));
    return in_array($value, ['1', 'true', 'yes', 'on'], true);
}

function databaseNameFromDsn(string $dsn): string
{
    if (preg_match('/(?:dbname|database)=([^;]+)/i', $dsn, $matches)) {
        return (string)$matches[1];
    }

    return '';
}

function assertSafeReset(string $databaseName): void
{
    if (!envFlag('KIBERONE_DB_SCHEMA_SMOKE_RESET')) {
        throw new RuntimeException('Set KIBERONE_DB_SCHEMA_SMOKE_RESET=1 before running schema smoke.');
    }

    if (stripos($databaseName, 'test') === false && !envFlag('KIBERONE_DB_SCHEMA_SMOKE_ALLOW')) {
        throw new RuntimeException('Refusing to reset non-test database. Use a disposable test schema or set KIBERONE_DB_SCHEMA_SMOKE_ALLOW=1 deliberately.');
    }
}

/**
 * @return array<int, array{0:string,1:string,2:string,3:string}>
 */
function enforcedRelations(): array
{
    return [
        ['device_commands', 'device_id', 'devices', 'id'],
        ['device_request_nonces', 'device_id', 'devices', 'id'],
        ['device_sessions', 'device_id', 'devices', 'id'],
        ['device_sessions', 'api_session_id', 'api_session', 'id'],
        ['device_pair_codes', 'api_session_id', 'api_session', 'id'],
        ['device_pair_codes', 'used_by_device_id', 'devices', 'id'],
        ['device_enrollment_codes', 'used_by_device_id', 'devices', 'id'],
        ['audit_event', 'session_id', 'api_session', 'id'],
        ['storage_change', 'space_id', 'storage_space', 'id'],
        ['storage_change', 'node_id', 'storage_node', 'id'],
        ['storage_change', 'version_id', 'storage_file_version', 'id'],
        ['storage_upload', 'space_id', 'storage_space', 'id'],
        ['storage_upload', 'node_id', 'storage_node', 'id'],
        ['storage_upload', 'parent_id', 'storage_node', 'id'],
        ['storage_lock', 'node_id', 'storage_node', 'id'],
        ['storage_node', 'current_version_id', 'storage_file_version', 'id'],
        ['storage_node', 'original_parent_id', 'storage_node', 'id'],
        ['storage_file_version', 'restored_from_id', 'storage_file_version', 'id'],
    ];
}

function tableExists(yii\db\Connection $db, string $table): bool
{
    return $db->schema->getTableSchema($table, true) !== null;
}

function columnExists(yii\db\Connection $db, string $table, string $column): bool
{
    $schema = $db->schema->getTableSchema($table, true);
    return $schema !== null && isset($schema->columns[$column]);
}

function runOrphanSmoke(yii\db\Connection $db): void
{
    foreach (enforcedRelations() as [$childTable, $childColumn, $parentTable, $parentColumn]) {
        if (!tableExists($db, $childTable) || !tableExists($db, $parentTable)) {
            echo "skip {$childTable}.{$childColumn}: table missing\n";
            continue;
        }
        if (!columnExists($db, $childTable, $childColumn) || !columnExists($db, $parentTable, $parentColumn)) {
            echo "skip {$childTable}.{$childColumn}: column missing\n";
            continue;
        }

        $child = $db->quoteTableName($childTable);
        $childCol = $db->quoteColumnName($childColumn);
        $parent = $db->quoteTableName($parentTable);
        $parentCol = $db->quoteColumnName($parentColumn);
        $count = (int)$db->createCommand(
            "SELECT COUNT(*) FROM {$child} c LEFT JOIN {$parent} p ON c.{$childCol} = p.{$parentCol} " .
            "WHERE c.{$childCol} IS NOT NULL AND p.{$parentCol} IS NULL"
        )->queryScalar();

        if ($count > 0) {
            throw new RuntimeException("Orphans found for {$childTable}.{$childColumn} -> {$parentTable}.{$parentColumn}: {$count}");
        }
    }
}

$config = yii\helpers\ArrayHelper::merge(
    file_exists(__DIR__ . '/../common/config/main.php') ? require __DIR__ . '/../common/config/main.php' : [],
    file_exists(__DIR__ . '/../common/config/main-local.php') ? require __DIR__ . '/../common/config/main-local.php' : [],
    file_exists(__DIR__ . '/../console/config/main.php') ? require __DIR__ . '/../console/config/main.php' : [],
    file_exists(__DIR__ . '/../console/config/main-local.php') ? require __DIR__ . '/../console/config/main-local.php' : []
);
$dbConfig = $config['components']['db'] ?? null;
if (!is_array($dbConfig)) {
    throw new RuntimeException('DB component is not configured.');
}

$db = Yii::createObject($dbConfig);
if (!$db instanceof yii\db\Connection) {
    throw new RuntimeException('DB component is not a yii\\db\\Connection.');
}

$dbName = databaseNameFromDsn((string)$db->dsn);
assertSafeReset($dbName);
$db->open();
runOrphanSmoke($db);
echo "DB schema smoke OK for {$dbName}\n";
