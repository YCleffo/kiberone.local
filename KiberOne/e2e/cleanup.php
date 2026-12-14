<?php
/**
 * Deletes E2E fixtures created by seed.php (FK-aware) and resets 2FA on fixture staff.
 *
 * Usage:
 *   php KiberOne/e2e/cleanup.php
 *   php KiberOne/e2e/cleanup.php --file=KiberOne/e2e/.fixtures.json
 *   php KiberOne/e2e/cleanup.php --staff-email=e2e_admin_xxx@example.test --student-email=e2e_student_xxx@example.test
 */
declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
kiberone_env_bootstrap();

$options = getopt('', ['file::', 'staff-email::', 'student-email::', 'keep-file']);

$file = isset($options['file']) && is_string($options['file']) && $options['file'] !== ''
    ? $options['file']
    : __DIR__ . '/.fixtures.json';
if ($file !== '' && !preg_match('/^[A-Za-z]:[\\\\\/]|^\//', $file)) {
    $file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);
}

$staffIds = [];
$studentIds = [];
$groupIds = [];
$moduleIds = [];
$fixtureEmails = [];
$fixturePrefix = '';

$removeFile = false;
if (is_file($file)) {
    $decoded = json_decode((string)file_get_contents($file), true);
    if (is_array($decoded)) {
        $f = is_array($decoded['fixtures'] ?? null) ? $decoded['fixtures'] : $decoded;
        $staffIds[] = (int)($f['staff_id'] ?? 0);
        $studentIds[] = (int)($f['student_id'] ?? 0);
        $studentIds[] = (int)($f['onboard_student_id'] ?? 0);
        $studentIds[] = (int)($f['onboard_skip_student_id'] ?? 0);
        $groupIds[] = (int)($f['group_id'] ?? 0);
        $moduleIds[] = (int)($f['module_id'] ?? 0);
        $moduleIds[] = (int)($f['next_module_id'] ?? 0);
        $fixturePrefix = trim((string)($f['prefix'] ?? ''));
        foreach (
            [
                'staff_email',
                'student_email',
                'onboard_student_email',
                'onboard_new_email',
                'onboard_skip_student_email',
            ] as $key
        ) {
            if (!empty($f[$key])) {
                $fixtureEmails[] = strtolower((string)$f[$key]);
            }
        }
    }
    if (!isset($options['keep-file'])) {
        $removeFile = true;
    }
}
if (!empty($options['staff-email']) && is_string($options['staff-email'])) {
    $fixtureEmails[] = strtolower(trim($options['staff-email']));
}
if (!empty($options['student-email']) && is_string($options['student-email'])) {
    $fixtureEmails[] = strtolower(trim($options['student-email']));
}

$dsn = (string)(getenv('DB_DSN') ?: 'mysql:host=127.0.1.31;port=3306;dbname=KiberOne');
$parts = [];
foreach (explode(';', $dsn) as $chunk) {
    $pair = explode('=', $chunk, 2);
    if (count($pair) === 2) {
        $parts[strtolower(trim($pair[0]))] = trim($pair[1]);
    }
}
$host = $parts['host'] ?? '127.0.1.31';
$port = isset($parts['port']) ? (int)$parts['port'] : 3306;
$dbName = $parts['dbname'] ?? 'KiberOne';
$username = (string)(getenv('DB_USERNAME') ?: 'root');
$password = (string)(getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($host, $username, $password, $dbName, $port);
$db->set_charset('utf8mb4');

$placeholders = static function (array $values): string {
    return implode(', ', array_fill(0, count($values), '?'));
};
$queryIds = static function (string $sql, array $params) use ($db): array {
    $stmt = $db->prepare($sql);
    if ($params !== []) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $ids = [];
    while ($row = $result->fetch_row()) {
        $ids[] = (int)$row[0];
    }
    $stmt->close();

    return $ids;
};
$execute = static function (string $sql, array $params) use ($db): int {
    $stmt = $db->prepare($sql);
    if ($params !== []) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    return (int)$affected;
};
$deleteIn = static function (string $table, string $column, array $ids) use ($queryIds, $execute, $placeholders): int {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
    if ($ids === []) {
        return 0;
    }
    $sql = 'DELETE FROM `' . $table . '` WHERE `' . $column . '` IN (' . $placeholders($ids) . ')';

    return $execute($sql, $ids);
};
$findIn = static function (string $table, string $column, array $ids) use ($queryIds, $placeholders): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
    if ($ids === []) {
        return [];
    }
    $sql = 'SELECT `' . $column . '` FROM `' . $table . '` WHERE `' . $column . '` IN (' . $placeholders($ids) . ')';

    return $queryIds($sql, $ids);
};

try {
    $fixtureEmails = array_values(array_unique(array_filter($fixtureEmails, static fn(string $v): bool => $v !== '')));

    if ($fixtureEmails !== []) {
        foreach ($fixtureEmails as $email) {
            $rows = $queryIds('SELECT id FROM admins WHERE LOWER(email) = ? OR LOWER(email_normalized) = ?', [$email, $email]);
            $staffIds = array_merge($staffIds, $rows);
            $rows = $queryIds('SELECT id FROM users WHERE LOWER(email) = ? OR LOWER(email_normalized) = ?', [$email, $email]);
            $studentIds = array_merge($studentIds, $rows);
        }
    }

    if ($fixturePrefix !== '' && preg_match('/^[a-z0-9]+$/i', $fixturePrefix)) {
        $onboardPatterns = [
            'e2e_onboard_' . strtolower($fixturePrefix) . '@kiberone.local',
            'e2e_onboard_skip_' . strtolower($fixturePrefix) . '@kiberone.local',
            'e2e_onboard_new_' . strtolower($fixturePrefix) . '@example.test',
        ];
        foreach ($onboardPatterns as $pattern) {
            $rows = $queryIds(
                'SELECT id FROM users WHERE LOWER(email) = ? OR LOWER(email_normalized) = ?',
                [$pattern, $pattern]
            );
            $studentIds = array_merge($studentIds, $rows);
        }
    }

    $staffIds = array_values(array_unique(array_filter($staffIds, static fn(int $id): bool => $id > 0)));
    $studentIds = array_values(array_unique(array_filter($studentIds, static fn(int $id): bool => $id > 0)));
    $groupIds = array_values(array_unique(array_filter($groupIds, static fn(int $id): bool => $id > 0)));
    $moduleIds = array_values(array_unique(array_filter($moduleIds, static fn(int $id): bool => $id > 0)));

    if ($staffIds === [] && $studentIds === [] && $groupIds === [] && $moduleIds === []) {
        echo "No E2E fixtures found for cleanup." . PHP_EOL;
        if ($removeFile && is_file($file)) {
            @unlink($file);
        }
        exit(0);
    }

    $db->begin_transaction();

    if ($staffIds !== []) {
        $execute(
            'UPDATE admins SET totp_enabled = 0, totp_secret = NULL, totp_recovery_codes = NULL, totp_enabled_at = NULL WHERE id IN (' . $placeholders($staffIds) . ')',
            $staffIds
        );
    }

    $groupModuleIds = [];
    if ($groupIds !== []) {
        $groupModuleIds = array_merge(
            $groupModuleIds,
            $queryIds('SELECT id FROM group_modules WHERE group_id IN (' . $placeholders($groupIds) . ')', $groupIds)
        );
    }
    if ($moduleIds !== []) {
        $groupModuleIds = array_merge(
            $groupModuleIds,
            $queryIds('SELECT id FROM group_modules WHERE module_id IN (' . $placeholders($moduleIds) . ')', $moduleIds)
        );
    }
    $groupModuleIds = array_values(array_unique($groupModuleIds));

    $lessonIds = [];
    if ($groupModuleIds !== []) {
        $lessonIds = $queryIds('SELECT id FROM lessons WHERE group_module_id IN (' . $placeholders($groupModuleIds) . ')', $groupModuleIds);
    }

    $attendanceIds = [];
    if ($lessonIds !== []) {
        $attendanceIds = array_merge(
            $attendanceIds,
            $queryIds('SELECT id FROM attendance WHERE lesson_id IN (' . $placeholders($lessonIds) . ')', $lessonIds)
        );
    }
    if ($studentIds !== []) {
        $attendanceIds = array_merge(
            $attendanceIds,
            $queryIds('SELECT id FROM attendance WHERE student_id IN (' . $placeholders($studentIds) . ')', $studentIds)
        );
    }
    $attendanceIds = array_values(array_unique($attendanceIds));
    $deleteIn('typing_records', 'attendance_id', $attendanceIds);
    $deleteIn('attendance', 'id', $attendanceIds);
    $deleteIn('attendance', 'lesson_id', $lessonIds);
    $deleteIn('attendance', 'student_id', $studentIds);

    $homeworkIds = [];
    if ($lessonIds !== []) {
        $homeworkIds = array_merge(
            $homeworkIds,
            $queryIds('SELECT id FROM homeworks WHERE lesson_id IN (' . $placeholders($lessonIds) . ')', $lessonIds)
        );
    }
    if ($staffIds !== []) {
        $homeworkIds = array_merge(
            $homeworkIds,
            $queryIds('SELECT id FROM homeworks WHERE author_id IN (' . $placeholders($staffIds) . ')', $staffIds)
        );
    }
    $homeworkIds = array_values(array_unique($homeworkIds));
    if ($homeworkIds !== []) {
        $assignmentIds = $queryIds('SELECT id FROM homework_assignments WHERE homework_id IN (' . $placeholders($homeworkIds) . ')', $homeworkIds);
        if ($studentIds !== []) {
            $assignmentIds = array_merge(
                $assignmentIds,
                $queryIds('SELECT id FROM homework_assignments WHERE student_id IN (' . $placeholders($studentIds) . ')', $studentIds)
            );
        }
        $assignmentIds = array_values(array_unique($assignmentIds));
        if ($assignmentIds !== []) {
            $submissionIds = $queryIds('SELECT id FROM homework_submissions WHERE homework_assignment_id IN (' . $placeholders($assignmentIds) . ')', $assignmentIds);
            $deleteIn('homework_submission_attachment', 'submission_id', $submissionIds);
            $deleteIn('homework_attachment', 'submission_id', $submissionIds);
            $deleteIn('homework_submissions', 'homework_assignment_id', $assignmentIds);
        }
        $deleteIn('homework_attachment', 'homework_id', $homeworkIds);
        $deleteIn('homework_media_attachment', 'homework_id', $homeworkIds);
        $deleteIn('homework_assignments', 'homework_id', $homeworkIds);
        $deleteIn('homeworks', 'id', $homeworkIds);
    }
    $deleteIn('homework_assignments', 'student_id', $studentIds);

    $deleteIn('lessons', 'group_module_id', $groupModuleIds);
    if ($staffIds !== []) {
        $execute('UPDATE lessons SET tutor_id = NULL WHERE tutor_id IN (' . $placeholders($staffIds) . ')', $staffIds);
    }

    $deleteIn('student_group_memberships', 'student_id', $studentIds);
    $deleteIn('student_group_memberships', 'group_id', $groupIds);
    $deleteIn('admin_group', 'group_id', $groupIds);
    $deleteIn('admin_group', 'admin_id', $staffIds);

    $deleteIn('trainer_notes', 'group_id', $groupIds);
    $deleteIn('trainer_notes', 'student_id', $studentIds);
    $deleteIn('trainer_notes', 'admin_id', $staffIds);
    $deleteIn('parent_student', 'student_id', $studentIds);
    $deleteIn('parent_invites', 'student_id', $studentIds);
    $deleteIn('parent_invites', 'created_by', $staffIds);
    $deleteIn('group_modules', 'id', $groupModuleIds);
    $deleteIn('group_modules', 'group_id', $groupIds);
    $deleteIn('group_modules', 'module_id', $moduleIds);
    $deleteIn('groups', 'id', $groupIds);
    $deleteIn('modules', 'id', $moduleIds);

    if ($studentIds !== []) {
        $ids = $studentIds;
        $ph = $placeholders($ids);
        $execute("DELETE FROM email_change_challenge WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM auth_email_challenge WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM password_reset_token WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM audit_event WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM security_event WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM account_settings WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM api_session WHERE actor_type = 'student' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM admin_notifications WHERE recipient_type = 'student' AND recipient_id IN ($ph)", $ids);
        $execute("DELETE FROM users WHERE id IN ($ph)", $ids);
    }
    if ($staffIds !== []) {
        $ids = $staffIds;
        $ph = $placeholders($ids);
        $execute("DELETE FROM account_settings WHERE actor_type = 'staff' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM api_session WHERE actor_type = 'staff' AND actor_id IN ($ph)", $ids);
        $execute("DELETE FROM admin_notifications WHERE recipient_type = 'staff' AND recipient_id IN ($ph)", $ids);
        $execute("DELETE FROM tasks WHERE admin_id IN ($ph)", $ids);
        $execute("DELETE FROM admins WHERE id IN ($ph)", $ids);
    }

    $db->commit();

    $removedMailFiles = [];
    if ($fixtureEmails !== []) {
        $mailDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'KiberOneYii2'
            . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'runtime'
            . DIRECTORY_SEPARATOR . 'mail';
        if (is_dir($mailDir)) {
            $mailFiles = glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: [];
            foreach ($mailFiles as $mailFile) {
                if (!is_file($mailFile)) {
                    continue;
                }
                $contents = strtolower((string)@file_get_contents($mailFile));
                if ($contents === '') {
                    continue;
                }
                foreach ($fixtureEmails as $email) {
                    if ($email !== '' && str_contains($contents, $email)) {
                        if (@unlink($mailFile)) {
                            $removedMailFiles[] = basename($mailFile);
                        }
                        break;
                    }
                }
            }
        }
    }

    echo json_encode([
        'success' => true,
        'removed' => [
            'staff_ids' => $staffIds,
            'student_ids' => $studentIds,
            'group_ids' => $groupIds,
            'module_ids' => $moduleIds,
            'group_module_ids' => $groupModuleIds,
            'lesson_ids' => $lessonIds,
            'homework_ids' => $homeworkIds,
            'mail_files' => $removedMailFiles,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    if ($removeFile && is_file($file)) {
        @unlink($file);
    }
} catch (Throwable $exception) {
    try {
        $db->rollback();
    } catch (Throwable $ignored) {
    }
    fwrite(STDERR, 'Cleanup failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
