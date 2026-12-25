<?php

namespace backend\services\maintenance;

use Yii;
use yii\db\Connection;

final class SchemaCheckService
{
    private const REQUIRED_SCHEMA = [
        'account_settings' => [
            'id', 'actor_type', 'actor_id', 'scope', 'schema_version',
            'version', 'payload_json', 'created_at', 'updated_at', 'updated_by_type',
            'updated_by_id',
        ],
        'admin_group' => ['admin_id', 'group_id'],
        'admin_notifications' => [
            'id', 'type', 'payload', 'recipient_type', 'recipient_id',
            'is_read', 'read_at', 'created_at',
        ],
        'admins' => [
            'id', 'email', 'first_name', 'last_name', 'password',
            'birthdate', 'role', 'groups', 'last_visit', 'online',
            'avatar', 'email_normalized', 'must_change', 'totp_secret', 'totp_enabled',
            'totp_recovery_codes', 'totp_enabled_at',
        ],
        'api_inbox' => [
            'id', 'actor_type', 'actor_id', 'operation', 'request_key',
            'request_hash', 'result_json', 'completed_at', 'expires_at',
        ],
        'api_session' => [
            'id', 'actor_type', 'actor_id', 'token_hash', 'created_at',
            'last_used_at', 'expires_at', 'revoked_at', 'user_agent', 'user_agent_hash',
            'device_snapshot_json', 'ip_address', 'ip_hash',
        ],
        'attendance' => [
            'id', 'lesson_id', 'student_id', 'status', 'additional_cyberon',
            'penalty', 'penalty_count', 'cyberon', 'counts_in_balance', 'restorative', 'comment',
            'created_by_staff_id', 'updated_by_staff_id', 'created_at', 'updated_at',
        ],
        'cyberon_recalibration' => [
            'id', 'student_id', 'cyberon', 'created_by_staff_id', 'created_at',
        ],
        'audit_event' => [
            'id', 'request_id', 'occurred_at', 'channel', 'actor_type',
            'actor_id', 'subject_type', 'subject_id', 'action', 'summary',
            'result', 'http_method', 'route', 'session_id', 'ip_hash',
            'user_agent_hash', 'changes_json', 'metadata_json', 'created_at',
        ],
        'chat' => [
            'id', 'created_by', 'created_by_type', 'created_by_id', 'is_group',
            'title', 'icon', 'encryption_key', 'encryption_key_ciphertext', 'encryption_key_kid',
            'crypto_version', 'created_at', 'updated_at', 'deleted_at',
        ],
        'chat_call' => [
            'id', 'chat_id', 'caller_id', 'callee_id', 'caller_client',
            'callee_client', 'kind', 'state', 'created_at', 'caller_seen',
            'callee_seen', 'ended_at',
        ],
        'chat_call_signal' => ['id', 'call_id', 'sender_id', 'signal_key', 'kind', 'payload'],
        'chat_call_slot' => ['user_id', 'call_id'],
        'chat_participant' => [
            'id', 'chat_id', 'participant_type', 'participant_id', 'role',
            'added_by_type', 'added_by_id', 'joined_at', 'left_at', 'created_at',
            'updated_at',
        ],
        'cps_results' => [
            'id', 'student_id', 'admin_id', 'attempt_id', 'mode',
            'target', 'clicks', 'elapsed_ms', 'created_at',
        ],
        'email_change_challenge' => [
            'id', 'actor_type', 'actor_id', 'new_email_normalized', 'code_hash',
            'expires_at', 'consumed_at', 'revoked_at', 'attempts_left', 'resend_after',
            'created_at', 'updated_at', 'requested_ip_hash', 'active_actor_key',
        ],
        'gartic_games' => [
            'id', 'mode', 'status', 'is_open', 'host_actor_type', 'host_actor_id',
            'current_step', 'created_at', 'started_at', 'finished_at', 'updated_at',
        ],
        'gartic_players' => [
            'id', 'game_id', 'actor_type', 'actor_id', 'seat', 'score', 'joined_at', 'left_at',
        ],
        'gartic_tasks' => [
            'id', 'game_id', 'round_no', 'step_no', 'type', 'actor_type', 'actor_id',
            'input_text', 'input_drawing', 'output_text', 'output_drawing', 'status',
            'step_started_at', 'deadline_at', 'completed_at', 'created_at',
        ],
        'group_modules' => [
            'id', 'group_id', 'module_id', 'position', 'status',
            'last_progress_day',
            'active_group_id', 'started_at', 'finished_at', 'created_at', 'updated_at',
        ],
        'groups' => ['id', 'name', 'day', 'time'],
        'homework_assignments' => ['id', 'homework_id', 'student_id', 'assigned_at', 'created_at'],
        'homework_attachment' => [
            'id', 'purpose', 'homework_id', 'submission_id', 'uploader_type',
            'uploader_id', 'storage_disk', 'storage_path', 'original_name', 'mime',
            'size_bytes', 'checksum_sha256', 'status', 'attached_at', 'expires_at',
            'deleted_at', 'created_at', 'updated_at',
        ],
        'homework_media_attachment' => ['homework_id', 'media_asset_id', 'sort_order', 'created_at'],
        'homework_submission_attachment' => ['submission_id', 'media_asset_id', 'sort_order', 'created_at'],
        'homework_submissions' => [
            'id', 'homework_assignment_id', 'content', 'status', 'tutor_comment',
            'submitted_at', 'checked_at', 'created_at', 'updated_at',
        ],
        'homeworks' => [
            'id', 'lesson_id', 'author_id', 'title', 'description',
            'deadline_at', 'created_at', 'updated_at',
        ],
        'lessons' => [
            'id', 'group_module_id', 'lesson_number', 'starts_at', 'ends_at',
            'tutor_id', 'status', 'created_at', 'updated_at',
        ],
        'mafia_games' => [
            'id', 'group_id', 'host_id', 'game_key', 'revision',
            'state_json', 'created_at', 'updated_at',
        ],
        'mafia_host_games' => ['host_id', 'game_key', 'revision', 'state_json', 'updated_at'],
        'media_asset' => [
            'id', 'owner_type', 'owner_id', 'purpose', 'storage_disk',
            'storage_key', 'original_name', 'mime_type', 'size_bytes', 'checksum_sha256',
            'status', 'expires_at', 'created_at', 'attached_at', 'deleted_at',
        ],
        'message' => [
            'id', 'chat_id', 'sender_id', 'sender_type', 'sender_principal_id',
            'encrypted_text', 'type', 'media_url', 'created_at', 'deleted_at',
            'deleted_by_type', 'deleted_by_id', 'client_message_id', 'client_request_hash',
        ],
        'message_attachment' => ['message_id', 'media_asset_id', 'sort_order', 'created_at'],
        'message_status' => ['id', 'message_id', 'user_id', 'reader_type', 'reader_principal_id', 'is_read', 'read_at'],
        'migration' => ['version', 'apply_time'],
        'modules' => ['id', 'name', 'description', 'lessons_count', 'created_at', 'updated_at'],
        'outbox_event' => [
            'id', 'event_type', 'actor_type', 'actor_id', 'subject_type',
            'subject_id', 'event_json', 'created_at', 'available_at', 'delivered_at',
            'attempts',
        ],
        'parent_invites' => [
            'id', 'code', 'token_hash', 'student_id', 'created_by',
            'used_by', 'used_at', 'consumed_at', 'revoked_at', 'attempts_left',
            'created_at', 'expires_at',
        ],
        'parent_student' => ['id', 'parent_id', 'student_id', 'relation'],
        'parents' => [
            'id', 'first_name', 'last_name', 'email', 'email_normalized',
            'password', 'phone', 'avatar', 'token', 'token_hash',
            'token_revoked_at', 'created_at', 'updated_at', 'status', 'child_name_hint',
            'must_change',
        ],
        'password_reset_token' => [
            'id', 'actor_type', 'actor_id', 'token_hash', 'expires_at',
            'consumed_at', 'created_at', 'requested_ip_hash', 'revoked_at', 'requested_user_agent_hash',
            'active_actor_key',
        ],
        'rate_limit_bucket' => [
            'bucket_key', 'bucket_name', 'window_started_at', 'expires_at', 'hits',
            'version', 'created_at', 'updated_at',
        ],
        'security_event' => [
            'id', 'request_id', 'occurred_at', 'event_type', 'result',
            'actor_type', 'actor_id', 'identifier_hash', 'ip_hash', 'user_agent_hash',
            'route', 'metadata_json', 'created_at',
        ],
        'student_group_memberships' => [
            'id', 'student_id', 'group_id', 'joined_at', 'left_at',
            'status', 'active_student_id', 'created_at', 'updated_at',
        ],
        'student_login_links' => [
            'id', 'student_id', 'token_hash', 'created_by', 'created_at',
            'expires_at', 'used_at', 'revoked_at', 'used_ip', 'used_user_agent',
        ],
        'student_typing_results' => [
            'id', 'student_id', 'practice_date', 'wpm', 'raw_wpm',
            'accuracy', 'consistency', 'errors', 'corrections', 'elapsed_ms',
            'mode', 'language', 'words', 'chars', 'wpm_samples',
            'created_at', 'attempt_id', 'attempt_hash',
        ],
        'tasks' => ['id', 'date', 'time', 'title', 'description', 'direction', 'admin_id'],
        'users' => [
            'id', 'first_name', 'last_name', 'birthdate', 'email',
            'password', 'contract', 'status', 'full_name_of_parents', 'phone_number',
            'last_visit', 'email_normalized', 'avatar', 'must_change',
        ],
    ];

    private const REQUIRED_INDEXES = [
        'account_settings' => [
            'PRIMARY' => [['id'], true],
            'uq_account_settings_actor_scope' => [['actor_type', 'actor_id', 'scope'], true],
        ],
        'admin_group' => [
            'PRIMARY' => [['admin_id', 'group_id'], true],
        ],
        'admin_notifications' => [
            'PRIMARY' => [['id'], true],
        ],
        'admins' => [
            'email' => [['email'], true],
            'PRIMARY' => [['id'], true],
        ],
        'api_inbox' => [
            'idx_api_inbox_expires' => [['expires_at'], false],
            'PRIMARY' => [['id'], true],
            'uq_api_inbox_request' => [['actor_type', 'actor_id', 'operation', 'request_key'], true],
        ],
        'api_session' => [
            'PRIMARY' => [['id'], true],
            'token_hash' => [['token_hash'], true],
        ],
        'attendance' => [
            'PRIMARY' => [['id'], true],
            'uq_attendance_lesson_student' => [['lesson_id', 'student_id'], true],
        ],
        'audit_event' => [
            'PRIMARY' => [['id'], true],
        ],
        'chat' => [
            'PRIMARY' => [['id'], true],
        ],
        'chat_call' => [
            'idx_chat_call_ended' => [['ended_at'], false],
            'PRIMARY' => [['id'], true],
        ],
        'chat_call_signal' => [
            'idx_call_signal_delivery' => [['call_id', 'id'], false],
            'PRIMARY' => [['id'], true],
            'uq_call_signal_key' => [['call_id', 'sender_id', 'signal_key'], true],
        ],
        'chat_call_slot' => [
            'idx_call_slot_call' => [['call_id'], false],
            'PRIMARY' => [['user_id'], true],
        ],
        'chat_participant' => [
            'idx_chat_participant_chat_active' => [['chat_id', 'left_at', 'role'], false],
            'idx_chat_participant_principal_chat' => [['participant_type', 'participant_id', 'chat_id'], false],
            'PRIMARY' => [['id'], true],
            'uq_chat_participant_principal' => [['chat_id', 'participant_type', 'participant_id'], true],
        ],
        'cps_results' => [
            'idx_cps_results_admin' => [['admin_id', 'mode', 'target'], false],
            'idx_cps_results_student' => [['student_id', 'mode', 'target'], false],
            'PRIMARY' => [['id'], true],
            'uq_cps_results_attempt' => [['attempt_id'], true],
        ],
        'cyberon_recalibration' => [
            'idx_cyberon_recalibration_student' => [['student_id'], false],
            'PRIMARY' => [['id'], true],
        ],
        'email_change_challenge' => [
            'PRIMARY' => [['id'], true],
            'uq_email_change_code_hash' => [['code_hash'], true],
        ],
        'gartic_games' => [
            'idx_gartic_games_status' => [['status'], false],
            'PRIMARY' => [['id'], true],
        ],
        'gartic_players' => [
            'idx_gartic_players_game' => [['game_id', 'seat'], false],
            'PRIMARY' => [['id'], true],
            'uq_gartic_players_game_actor' => [['game_id', 'actor_type', 'actor_id'], true],
        ],
        'gartic_tasks' => [
            'idx_gartic_tasks_actor' => [['actor_type', 'actor_id', 'status'], false],
            'idx_gartic_tasks_game_step' => [['game_id', 'step_no', 'status'], false],
            'PRIMARY' => [['id'], true],
        ],
        'group_modules' => [
            'PRIMARY' => [['id'], true],
            'uq_gm_active_group' => [['active_group_id'], true],
            'uq_gm_group_position' => [['group_id', 'position'], true],
        ],
        'groups' => [
            'PRIMARY' => [['id'], true],
        ],
        'homework_assignments' => [
            'PRIMARY' => [['id'], true],
            'uq_hwa_homework_student' => [['homework_id', 'student_id'], true],
        ],
        'homework_attachment' => [
            'PRIMARY' => [['id'], true],
        ],
        'homework_media_attachment' => [
            'PRIMARY' => [['homework_id', 'media_asset_id'], true],
        ],
        'homework_submission_attachment' => [
            'PRIMARY' => [['submission_id', 'media_asset_id'], true],
        ],
        'homework_submissions' => [
            'PRIMARY' => [['id'], true],
            'uq_homework_submission_assignment' => [['homework_assignment_id'], true],
        ],
        'homeworks' => [
            'PRIMARY' => [['id'], true],
        ],
        'lessons' => [
            'PRIMARY' => [['id'], true],
            'uq_lessons_module_number' => [['group_module_id', 'lesson_number'], true],
        ],
        'mafia_games' => [
            'idx_mafia_games_host' => [['host_id'], false],
            'PRIMARY' => [['id'], true],
            'uq_mafia_games_group' => [['group_id'], true],
        ],
        'mafia_host_games' => [
            'PRIMARY' => [['host_id'], true],
        ],
        'media_asset' => [
            'PRIMARY' => [['id'], true],
            'uq_media_storage_key' => [['storage_disk', 'storage_key'], true],
        ],
        'message' => [
            'PRIMARY' => [['id'], true],
            'uq_message_client_id' => [['chat_id', 'sender_id', 'client_message_id'], true],
        ],
        'message_attachment' => [
            'PRIMARY' => [['message_id', 'media_asset_id'], true],
        ],
        'message_status' => [
            'PRIMARY' => [['id'], true],
            'uq_message_status_message_user' => [['message_id', 'user_id'], true],
        ],
        'migration' => [
            'PRIMARY' => [['version'], true],
        ],
        'modules' => [
            'PRIMARY' => [['id'], true],
        ],
        'outbox_event' => [
            'idx_outbox_pending' => [['delivered_at', 'available_at', 'id'], false],
            'PRIMARY' => [['id'], true],
        ],
        'parent_invites' => [
            'code' => [['code'], true],
            'PRIMARY' => [['id'], true],
            'uq_parent_invites_token_hash' => [['token_hash'], true],
        ],
        'parent_student' => [
            'PRIMARY' => [['id'], true],
            'unique_pair' => [['parent_id', 'student_id'], true],
        ],
        'parents' => [
            'email' => [['email'], true],
            'PRIMARY' => [['id'], true],
            'uq_parents_email_normalized' => [['email_normalized'], true],
            'uq_parents_token_hash' => [['token_hash'], true],
        ],
        'password_reset_token' => [
            'PRIMARY' => [['id'], true],
            'uq_password_reset_token_hash' => [['token_hash'], true],
        ],
        'rate_limit_bucket' => [
            'PRIMARY' => [['bucket_key'], true],
        ],
        'security_event' => [
            'PRIMARY' => [['id'], true],
        ],
        'student_group_memberships' => [
            'PRIMARY' => [['id'], true],
            'uq_sgm_active_student' => [['active_student_id'], true],
        ],
        'student_login_links' => [
            'idx_student_login_links_student_created' => [['student_id', 'created_at'], false],
            'PRIMARY' => [['id'], true],
            'ux_student_login_links_token_hash' => [['token_hash'], true],
        ],
        'student_typing_results' => [
            'idx_student_typing_results_created' => [['student_id', 'created_at'], false],
            'idx_student_typing_results_student_date' => [['student_id', 'practice_date'], false],
            'PRIMARY' => [['id'], true],
            'uq_student_typing_attempt' => [['student_id', 'attempt_id'], true],
        ],
        'tasks' => [
            'PRIMARY' => [['id'], true],
        ],
        'users' => [
            'PRIMARY' => [['id'], true],
            'uq_users_email_normalized' => [['email_normalized'], true],
        ],
    ];

    private const REQUIRED_FOREIGN_KEYS = [
        'admin_group' => [
            'admin_group_ibfk_1' => ['admin_id', 'admins', 'NO ACTION', 'NO ACTION'],
            'fk_admin_group_group_id' => ['group_id', 'groups', 'CASCADE', 'CASCADE'],
        ],
        'attendance' => [
            'fk_attendance_created_by_staff' => ['created_by_staff_id', 'admins', 'SET NULL', 'NO ACTION'],
            'fk_attendance_lesson' => ['lesson_id', 'lessons', 'CASCADE', 'CASCADE'],
            'fk_attendance_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
            'fk_attendance_updated_by_staff' => ['updated_by_staff_id', 'admins', 'SET NULL', 'NO ACTION'],
        ],
        'audit_event' => [
            'fk_audit_event_session' => ['session_id', 'api_session', 'SET NULL', 'CASCADE'],
        ],
        'chat_call' => [
            'fk_chat_call_chat' => ['chat_id', 'chat', 'CASCADE', 'CASCADE'],
        ],
        'chat_call_signal' => [
            'fk_call_signal_call' => ['call_id', 'chat_call', 'CASCADE', 'CASCADE'],
        ],
        'chat_call_slot' => [
            'fk_call_slot_call' => ['call_id', 'chat_call', 'CASCADE', 'CASCADE'],
        ],
        'cps_results' => [
            'fk_cps_results_admin' => ['admin_id', 'admins', 'CASCADE', 'CASCADE'],
            'fk_cps_results_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
        ],
        'cyberon_recalibration' => [
            'fk_cyberon_recalibration_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
            'fk_cyberon_recalibration_staff' => ['created_by_staff_id', 'admins', 'SET NULL', 'NO ACTION'],
        ],
        'gartic_players' => [
            'fk_gartic_players_game' => ['game_id', 'gartic_games', 'CASCADE', 'CASCADE'],
        ],
        'gartic_tasks' => [
            'fk_gartic_tasks_game' => ['game_id', 'gartic_games', 'CASCADE', 'CASCADE'],
        ],
        'group_modules' => [
            'fk_gm_group' => ['group_id', 'groups', 'CASCADE', 'CASCADE'],
            'fk_gm_module' => ['module_id', 'modules', 'RESTRICT', 'CASCADE'],
        ],
        'homework_assignments' => [
            'fk_hwa_homework' => ['homework_id', 'homeworks', 'CASCADE', 'CASCADE'],
            'fk_hwa_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
        ],
        'homework_attachment' => [
            'fk_homework_attachment_homework' => ['homework_id', 'homeworks', 'CASCADE', 'CASCADE'],
            'fk_homework_attachment_submission' => ['submission_id', 'homework_submissions', 'CASCADE', 'CASCADE'],
        ],
        'homework_media_attachment' => [
            'fk_hma_homework' => ['homework_id', 'homeworks', 'CASCADE', 'CASCADE'],
            'fk_hma_media_asset' => ['media_asset_id', 'media_asset', 'CASCADE', 'CASCADE'],
        ],
        'homework_submission_attachment' => [
            'fk_hsa_media_asset' => ['media_asset_id', 'media_asset', 'CASCADE', 'CASCADE'],
            'fk_hsa_submission' => ['submission_id', 'homework_submissions', 'CASCADE', 'CASCADE'],
        ],
        'homework_submissions' => [
            'fk_hw_submissions_assignment' => ['homework_assignment_id', 'homework_assignments', 'CASCADE', 'CASCADE'],
        ],
        'homeworks' => [
            'fk_homeworks_author' => ['author_id', 'admins', 'RESTRICT', 'CASCADE'],
            'fk_homeworks_lesson' => ['lesson_id', 'lessons', 'CASCADE', 'CASCADE'],
        ],
        'lessons' => [
            'fk_lessons_group_module' => ['group_module_id', 'group_modules', 'CASCADE', 'CASCADE'],
            'fk_lessons_tutor' => ['tutor_id', 'admins', 'SET NULL', 'CASCADE'],
        ],
        'mafia_games' => [
            'fk_mafia_games_group' => ['group_id', 'groups', 'CASCADE', 'CASCADE'],
            'fk_mafia_games_host' => ['host_id', 'admins', 'CASCADE', 'CASCADE'],
        ],
        'mafia_host_games' => [
            'fk_mafia_host_games_host' => ['host_id', 'admins', 'CASCADE', 'CASCADE'],
        ],
        'message' => [
            'fk_message_chat' => ['chat_id', 'chat', 'CASCADE', 'CASCADE'],
        ],
        'message_attachment' => [
            'fk_msg_attach_media_asset' => ['media_asset_id', 'media_asset', 'CASCADE', 'CASCADE'],
            'fk_msg_attach_message' => ['message_id', 'message', 'CASCADE', 'CASCADE'],
        ],
        'message_status' => [
            'fk_message_status_message' => ['message_id', 'message', 'CASCADE', 'CASCADE'],
        ],
        'parent_invites' => [
            'fk_parent_invites_created_by' => ['created_by', 'admins', 'RESTRICT', 'CASCADE'],
            'fk_parent_invites_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
            'fk_parent_invites_used_by' => ['used_by', 'parents', 'SET NULL', 'CASCADE'],
        ],
        'parent_student' => [
            'fk_parent_student_parent_id' => ['parent_id', 'parents', 'CASCADE', 'CASCADE'],
            'fk_parent_student_student_id' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
        ],
        'student_group_memberships' => [
            'fk_sgm_group' => ['group_id', 'groups', 'CASCADE', 'CASCADE'],
            'fk_sgm_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
        ],
        'student_login_links' => [
            'fk_student_login_links_created_by' => ['created_by', 'admins', 'SET NULL', 'CASCADE'],
            'fk_student_login_links_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
        ],
        'student_typing_results' => [
            'fk_student_typing_results_student' => ['student_id', 'users', 'CASCADE', 'CASCADE'],
        ],
    ];

    /**
     * @return array{ok:bool,errors:string[],checked_at:int}
     */
    public function check(bool $verifyData = true): array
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
                'SELECT TABLE_NAME, COLUMN_NAME, IS_NULLABLE
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . implode(',', $placeholders) . ')',
                $params
            )->queryAll();

            $existing = [];
            foreach ($rows as $row) {
                $table = (string)($row['TABLE_NAME'] ?? '');
                $column = (string)($row['COLUMN_NAME'] ?? '');
                if ($table !== '' && $column !== '') {
                    $existing[$table][$column] = $row['IS_NULLABLE'];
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

            $indexRows = $db->createCommand('SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX')->queryAll();
            $actualIndexes = [];
            foreach ($indexRows as $row) {
                $actualIndexes[$row['TABLE_NAME']][$row['INDEX_NAME']]['columns'][] = $row['COLUMN_NAME'];
                $actualIndexes[$row['TABLE_NAME']][$row['INDEX_NAME']]['unique'] = !(bool)$row['NON_UNIQUE'];
            }
            foreach (self::REQUIRED_INDEXES as $table => $indexes) {
                if (!isset($existing[$table])) {
                    continue;
                }
                foreach ($indexes as $name => [$columns, $unique]) {
                    $actual = $actualIndexes[$table][$name] ?? null;
                    if ($actual === null || $actual['columns'] !== $columns || $actual['unique'] !== $unique) {
                        $errors[] = $table . '.' . $name . ': missing or incompatible index';
                    }
                }
            }

            $foreignRows = $db->createCommand(
                'SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME,
                        k.REFERENCED_COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA, r.DELETE_RULE, r.UPDATE_RULE
                 FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                 ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.TABLE_NAME = k.TABLE_NAME AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                 WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_SCHEMA = DATABASE()
                 ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION'
            )->queryAll();
            $actualKeys = [];
            foreach ($foreignRows as $row) {
                $actualKeys[$row['TABLE_NAME']][$row['CONSTRAINT_NAME']][] = $row;
            }
            foreach (self::REQUIRED_FOREIGN_KEYS as $table => $keys) {
                if (!isset($existing[$table])) {
                    continue;
                }
                foreach ($keys as $name => [$column, $foreignTable, $onDelete, $onUpdate]) {
                    $actual = $actualKeys[$table][$name] ?? [];
                    if (
                        count($actual) !== 1 || $actual[0]['COLUMN_NAME'] !== $column
                        || $actual[0]['REFERENCED_TABLE_NAME'] !== $foreignTable
                        || $actual[0]['REFERENCED_COLUMN_NAME'] !== 'id'
                        || $this->normalizeRule($actual[0]['DELETE_RULE']) !== $this->normalizeRule($onDelete)
                        || $this->normalizeRule($actual[0]['UPDATE_RULE']) !== $this->normalizeRule($onUpdate)
                    ) {
                        $errors[] = $table . '.' . $name . ': missing or incompatible foreign key';
                    }
                }
            }

            if (isset($existing['users'])) {
                foreach (['email', 'email_normalized', 'birthdate'] as $column) {
                    if (isset($existing['users'][$column]) && $existing['users'][$column] !== 'YES') {
                        $errors[] = 'users.' . $column . ': must allow NULL';
                    }
                }
            }
            if ($verifyData && $errors === []) {
                $errors = $this->checkDataReferences($db);
            }
        } catch (\Throwable $exception) {
            Yii::error($exception, __METHOD__);
            $errors[] = 'Database schema check failed.';
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'checked_at' => time(),
        ];
    }

    private function normalizeRule(string $rule): string
    {
        return $rule === 'NO ACTION' ? 'RESTRICT' : $rule;
    }

    /** @return string[] */
    private function checkDataReferences(Connection $db): array
    {
        $checks = [];
        foreach (self::REQUIRED_FOREIGN_KEYS as $table => $keys) {
            foreach ($keys as $name => [$child, $parent]) {
                $checks[$table . '.' . $name] = "FROM `$table` AS c WHERE c.`$child` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `$parent` AS p WHERE p.id = c.`$child`)";
            }
        }

        // References to the current account must remain valid; historical audit, creator and outbox references may outlive that account.
        $typed = [
            ['account_settings', 'actor_type', 'actor_id', '1=1'],
            ['api_session', 'actor_type', 'actor_id', 'c.revoked_at IS NULL AND c.expires_at > CURRENT_TIMESTAMP'],
            ['email_change_challenge', 'actor_type', 'actor_id', 'c.consumed_at IS NULL AND c.revoked_at IS NULL AND c.expires_at > CURRENT_TIMESTAMP'],
            ['password_reset_token', 'actor_type', 'actor_id', 'c.consumed_at IS NULL AND c.revoked_at IS NULL AND c.expires_at > CURRENT_TIMESTAMP'],
            ['chat_participant', 'participant_type', 'participant_id', 'c.left_at IS NULL'],
            ['message', 'sender_type', 'sender_principal_id', 'c.deleted_at IS NULL'],
            ['message_status', 'reader_type', 'reader_principal_id', '1=1'],
        ];
        foreach ($typed as [$table, $type, $id, $condition]) {
            $checks[$table . '.' . $id] = "FROM `$table` AS c WHERE ($condition) AND NOT (
                (COALESCE(c.`$type`, '') = 'staff' AND EXISTS (SELECT 1 FROM admins a WHERE a.id = c.`$id`)) OR
                (COALESCE(c.`$type`, '') = 'student' AND EXISTS (SELECT 1 FROM users u WHERE u.id = c.`$id`)) OR
                (COALESCE(c.`$type`, '') = 'parent' AND EXISTS (SELECT 1 FROM parents p WHERE p.id = c.`$id`)))";
        }
        $checks['chat_participant.chat_id'] = 'FROM chat_participant c WHERE NOT EXISTS (SELECT 1 FROM chat p WHERE p.id = c.chat_id)';
        $checks['tasks.admin_id'] = 'FROM tasks c WHERE c.admin_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM admins a WHERE a.id = c.admin_id)';
        $checks['message.sender_id'] = "FROM message c WHERE c.deleted_at IS NULL AND NOT ((c.sender_type = 'staff' AND c.sender_id = 1000000000 + c.sender_principal_id) OR (c.sender_type = 'student' AND c.sender_id = c.sender_principal_id))";
        $checks['message_status.user_id'] = "FROM message_status c WHERE NOT ((c.reader_type = 'staff' AND c.user_id = 1000000000 + c.reader_principal_id) OR (c.reader_type = 'student' AND c.user_id = c.reader_principal_id))";
        $checks['cps_results.owner'] = 'FROM cps_results c WHERE (c.student_id IS NULL) = (c.admin_id IS NULL)';

        $statements = [];
        foreach ($checks as $name => $sql) {
            $statements[] = 'SELECT ' . $db->quoteValue($name) . " AS reference_name, EXISTS (SELECT 1 $sql) AS broken";
        }
        $errors = [];
        foreach ($db->createCommand(implode(' UNION ALL ', $statements))->queryAll() as $row) {
            if ((bool)$row['broken']) {
                $errors[] = $row['reference_name'] . ': invalid or orphaned reference';
            }
        }
        return $errors;
    }
}
