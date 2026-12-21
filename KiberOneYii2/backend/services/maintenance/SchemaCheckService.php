<?php

namespace backend\services\maintenance;

use Yii;
use yii\helpers\ArrayHelper;

final class SchemaCheckService
{
    private const REQUIRED_SCHEMA = [
        'admins' => ['avatar', 'must_change', 'totp_secret', 'totp_enabled', 'totp_recovery_codes', 'totp_enabled_at'],
        'parents' => ['avatar', 'must_change'],
        'users' => ['avatar', 'must_change', 'email', 'email_normalized', 'birthdate'],
        'api_session' => ['id', 'actor_type', 'actor_id', 'token_hash', 'revoked_at', 'expires_at'],
        'student_group_memberships' => ['student_id', 'group_id', 'joined_at', 'left_at', 'status'],
        'modules' => ['id', 'name', 'lessons_count'],
        'group_modules' => ['group_id', 'module_id', 'position', 'status'],
        'lessons' => ['group_module_id', 'lesson_number', 'status'],
        'mafia_games' => ['id', 'group_id', 'host_id', 'game_key', 'revision', 'state_json', 'created_at', 'updated_at'],
        'mafia_host_games' => ['host_id', 'game_key', 'revision', 'state_json', 'updated_at'],
        'attendance' => ['lesson_id', 'student_id', 'status', 'cyberon'],
        'typing_records' => ['attendance_id', 'trainer_id'],
        'student_typing_results' => [
            'id', 'student_id', 'practice_date', 'wpm', 'raw_wpm', 'accuracy',
            'consistency', 'errors', 'corrections', 'elapsed_ms', 'mode', 'language',
            'words', 'chars', 'wpm_samples', 'created_at',
        ],
        'homeworks' => ['lesson_id', 'author_id', 'title', 'deadline_at'],
        'homework_assignments' => ['homework_id', 'student_id'],
        'homework_submissions' => ['homework_assignment_id', 'status'],
        'media_asset' => ['id', 'storage_disk', 'storage_key'],
        'admin_notifications' => ['id', 'type', 'recipient_type', 'recipient_id', 'is_read', 'created_at'],
        'parent_invites' => ['id', 'token_hash', 'expires_at', 'revoked_at'],
        'student_login_links' => [
            'id', 'student_id', 'token_hash', 'created_by', 'created_at',
            'expires_at', 'used_at', 'revoked_at', 'used_ip', 'used_user_agent',
        ],
    ];

    private const REQUIRED_INDEXES = [
        'mafia_games' => [
            'uq_mafia_games_group' => [['group_id'], true],
            'idx_mafia_games_host' => [['host_id'], false],
        ],
        'users' => [
            'uq_users_email_normalized' => [['email_normalized'], true],
        ],
        'student_typing_results' => [
            'idx_student_typing_results_student_date' => [['student_id', 'practice_date'], false],
            'idx_student_typing_results_created' => [['student_id', 'created_at'], false],
        ],
        'student_login_links' => [
            'ux_student_login_links_token_hash' => [['token_hash'], true],
            'idx_student_login_links_student_created' => [['student_id', 'created_at'], false],
        ],
    ];

    private const REQUIRED_FOREIGN_KEYS = [
        'mafia_host_games' => [
            'fk_mafia_host_games_host' => ['host_id', 'admins', 'CASCADE'],
        ],
        'mafia_games' => [
            'fk_mafia_games_group' => ['group_id', 'groups', 'CASCADE'],
            'fk_mafia_games_host' => ['host_id', 'admins', 'CASCADE'],
        ],
        'student_typing_results' => [
            'fk_student_typing_results_student' => ['student_id', 'users', 'CASCADE'],
        ],
        'student_login_links' => [
            'fk_student_login_links_student' => ['student_id', 'users', 'CASCADE'],
            'fk_student_login_links_created_by' => ['created_by', 'admins', 'SET NULL'],
        ],
    ];

    /**
     * @return array{ok:bool,errors:string[],checked_at:int}
     */
    public function check(): array
    {
        $errors = [];

        try {
            $db = Yii::$app->db;
            if ($db->driverName !== 'mysql') {
                $errors[] = 'Yii2 DB driver must be mysql.';
            }

            $tables = array_keys(self::REQUIRED_SCHEMA);
            $placeholders = [];
            $params = [];
            foreach ($tables as $index => $table) {
                $name = ':table_' . $index;
                $placeholders[] = $name;
                $params[$name] = $table;
            }
            $rows = $db->createCommand(
                'SELECT TABLE_NAME, COLUMN_NAME
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . implode(',', $placeholders) . ')',
                $params
            )->queryAll();

            $existing = [];
            foreach ($rows as $row) {
                $table = (string)($row['TABLE_NAME'] ?? '');
                $column = (string)($row['COLUMN_NAME'] ?? '');
                if ($table !== '' && $column !== '') {
                    $existing[$table][$column] = true;
                }
            }

            foreach (self::REQUIRED_SCHEMA as $table => $columns) {
                if (!isset($existing[$table])) {
                    $errors[] = $table . ': missing table';
                    continue;
                }
                foreach ($columns as $column) {
                    if (!isset($existing[$table][$column])) {
                        $errors[] = $table . '.' . $column . ': missing column';
                    }
                }
            }

            foreach (self::REQUIRED_INDEXES as $table => $indexes) {
                if (!isset($existing[$table])) {
                    continue;
                }
                $actualIndexes = ArrayHelper::index($db->schema->getTableIndexes($table, true), 'name');
                foreach ($indexes as $name => [$columns, $unique]) {
                    $actual = $actualIndexes[$name] ?? null;
                    if ($actual === null || $actual->columnNames !== $columns || $actual->isUnique !== $unique) {
                        $errors[] = $table . '.' . $name . ': missing or incompatible index';
                    }
                }
            }

            foreach (self::REQUIRED_FOREIGN_KEYS as $table => $keys) {
                if (!isset($existing[$table])) {
                    continue;
                }
                $actualKeys = ArrayHelper::index($db->schema->getTableForeignKeys($table, true), 'name');
                foreach ($keys as $name => [$column, $foreignTable, $onDelete]) {
                    $actual = $actualKeys[$name] ?? null;
                    if (
                        $actual === null || $actual->columnNames !== [$column]
                        || $actual->foreignTableName !== $foreignTable || $actual->foreignSchemaName !== null
                        || $actual->foreignColumnNames !== ['id'] || $actual->onDelete !== $onDelete
                        || $actual->onUpdate !== 'CASCADE'
                    ) {
                        $errors[] = $table . '.' . $name . ': missing or incompatible foreign key';
                    }
                }
            }

            if (isset($existing['users'])) {
                $users = $db->schema->getTableSchema('users', true);
                foreach (['email', 'email_normalized', 'birthdate'] as $column) {
                    if (isset($existing['users'][$column]) && !$users->columns[$column]->allowNull) {
                        $errors[] = 'users.' . $column . ': must allow NULL';
                    }
                }
            }
        } catch (\Throwable $exception) {
            $errors[] = 'Database schema check failed: ' . $exception->getMessage();
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'checked_at' => time(),
        ];
    }
}
