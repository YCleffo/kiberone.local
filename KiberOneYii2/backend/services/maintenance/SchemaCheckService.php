<?php

namespace backend\services\maintenance;

use Yii;

final class SchemaCheckService
{
    private const REQUIRED_SCHEMA = [
        'admins' => ['avatar', 'must_change'],
        'parents' => ['avatar', 'must_change'],
        'users' => ['avatar', 'must_change'],
        'api_session' => ['id', 'actor_type', 'actor_id', 'token_hash', 'revoked_at', 'expires_at'],
        'student_group_memberships' => ['student_id', 'group_id', 'joined_at', 'left_at', 'status'],
        'modules' => ['id', 'name', 'lessons_count'],
        'group_modules' => ['group_id', 'module_id', 'position', 'status'],
        'lessons' => ['group_module_id', 'lesson_number', 'status'],
        'attendance' => ['lesson_id', 'student_id', 'status', 'cyberon'],
        'typing_records' => ['attendance_id', 'trainer_id'],
        'homeworks' => ['lesson_id', 'author_id', 'title', 'deadline_at'],
        'homework_assignments' => ['homework_id', 'student_id'],
        'homework_submissions' => ['homework_assignment_id', 'status'],
        'media_asset' => ['id', 'storage_disk', 'storage_key'],
        'admin_notifications' => ['id', 'type', 'recipient_type', 'recipient_id', 'is_read', 'created_at'],
        'parent_invites' => ['id', 'token_hash', 'expires_at', 'revoked_at'],
        'student_login_links' => ['id', 'student_id', 'token_hash', 'created_at', 'expires_at', 'used_at', 'revoked_at'],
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
