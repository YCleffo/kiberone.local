<?php

namespace console\controllers;

use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

final class ProjectController extends Controller
{
    public function actionSchemaCheck(): int
    {
        $errors = [];
        $db = Yii::$app->db;
        if ($db->driverName !== 'mysql') {
            $errors[] = 'Yii2 DB driver must be mysql.';
        }

        $required = [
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
        ];

        foreach ($required as $table => $columns) {
            $schema = $db->schema->getTableSchema($table, true);
            if ($schema === null) {
                $errors[] = $table . ': missing table';
                continue;
            }
            foreach ($columns as $column) {
                if ($schema->getColumn($column) === null) {
                    $errors[] = $table . '.' . $column . ': missing column';
                }
            }
        }


        if ($errors === []) {
            $this->stdout("OK\n");
            return ExitCode::OK;
        }

        foreach ($errors as $error) {
            $this->stderr($error . PHP_EOL);
        }

        return ExitCode::UNSPECIFIED_ERROR;
    }

}
