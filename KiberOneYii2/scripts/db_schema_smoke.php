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
    require_once __DIR__ . '/../common/config/env.php';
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
        ['admin_group', 'admin_id', 'admins', 'id'],
        ['admin_group', 'group_id', 'groups', 'id'],
        ['attendance', 'created_by_staff_id', 'admins', 'id'],
        ['attendance', 'lesson_id', 'lessons', 'id'],
        ['attendance', 'student_id', 'users', 'id'],
        ['attendance', 'updated_by_staff_id', 'admins', 'id'],
        ['audit_event', 'session_id', 'api_session', 'id'],
        ['group_modules', 'group_id', 'groups', 'id'],
        ['group_modules', 'module_id', 'modules', 'id'],
        ['homework_assignments', 'homework_id', 'homeworks', 'id'],
        ['homework_assignments', 'student_id', 'users', 'id'],
        ['homework_attachment', 'homework_id', 'homeworks', 'id'],
        ['homework_attachment', 'submission_id', 'homework_submissions', 'id'],
        ['homework_media_attachment', 'homework_id', 'homeworks', 'id'],
        ['homework_media_attachment', 'media_asset_id', 'media_asset', 'id'],
        ['homework_submission_attachment', 'media_asset_id', 'media_asset', 'id'],
        ['homework_submission_attachment', 'submission_id', 'homework_submissions', 'id'],
        ['homework_submissions', 'homework_assignment_id', 'homework_assignments', 'id'],
        ['homeworks', 'author_id', 'admins', 'id'],
        ['homeworks', 'lesson_id', 'lessons', 'id'],
        ['lessons', 'group_module_id', 'group_modules', 'id'],
        ['lessons', 'tutor_id', 'admins', 'id'],
        ['message', 'chat_id', 'chat', 'id'],
        ['message_attachment', 'media_asset_id', 'media_asset', 'id'],
        ['message_attachment', 'message_id', 'message', 'id'],
        ['message_status', 'message_id', 'message', 'id'],
        ['parent_invites', 'created_by', 'admins', 'id'],
        ['parent_invites', 'student_id', 'users', 'id'],
        ['parent_invites', 'used_by', 'parents', 'id'],
        ['parent_student', 'parent_id', 'parents', 'id'],
        ['parent_student', 'student_id', 'users', 'id'],
        ['student_group_memberships', 'group_id', 'groups', 'id'],
        ['student_group_memberships', 'student_id', 'users', 'id'],
        ['trainer_notes', 'admin_id', 'admins', 'id'],
        ['trainer_notes', 'group_id', 'groups', 'id'],
        ['trainer_notes', 'student_id', 'users', 'id'],
        ['typing_records', 'attendance_id', 'attendance', 'id'],
        ['typing_records', 'created_by_staff_id', 'admins', 'id'],
        ['typing_records', 'trainer_id', 'trainers', 'id'],
        ['typing_records', 'updated_by_staff_id', 'admins', 'id'],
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
