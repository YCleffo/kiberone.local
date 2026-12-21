<?php
/**
 * Deletes all E2E test fixtures and test artifacts from the local KiberOne database.
 *
 * Works both from KiberOne/e2e/.fixtures.json and via marker sweep:
 *  - staff/users/parents with E2E emails/names (@example.test, e2e_*, E2E ...),
 *  - groups/modules/homeworks named E2E ...,
 *  - everything linked by IDs/foreign keys to those test entities,
 *  - audit/security events, sessions, challenges, notifications, tasks, rate limits,
 *  - fixture mail files from the local mail spool.
 *
 * Usage:
 *   php KiberOne/e2e/cleanup.php
 *   php KiberOne/e2e/cleanup.php --file=KiberOne/e2e/.fixtures.json
 *   php KiberOne/e2e/cleanup.php --prefix=b6169612
 *   php KiberOne/e2e/cleanup.php --staff-email=e2e_admin_xxx@example.test --student-email=e2e_student_xxx@example.test
 *   php KiberOne/e2e/cleanup.php --quiet
 */
declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
require_once __DIR__ . '/test-database.php';
kiberone_env_bootstrap();

$options = getopt('', ['file::', 'staff-email::', 'student-email::', 'prefix::', 'keep-file', 'quiet']);

$file = isset($options['file']) && is_string($options['file']) && $options['file'] !== ''
    ? $options['file']
    : __DIR__ . '/.fixtures.json';
if ($file !== '' && !preg_match('/^[A-Za-z]:[\\\\\/]|^\//', $file)) {
    $file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);
}

$staffIds = [];
$studentIds = [];
$parentIds = [];
$groupIds = [];
$moduleIds = [];
$fixtureGroupModuleIds = [];
$fixtureLessonIds = [];
$fixtureHomeworkIds = [];
$trainerIds = [];
$fixtureEmails = [];
$fixturePrefixes = [];

$fixtureFileParsed = false;
$fixtureDatabase = null;
$removeFile = false;
if (is_file($file)) {
    $rawFixture = @file_get_contents($file);
    $decoded = is_string($rawFixture) ? json_decode($rawFixture, true) : null;
    if (is_array($decoded)) {
        $fixtureFileParsed = true;
        $fixtureDatabase = $decoded['database'] ?? null;
        $f = is_array($decoded['fixtures'] ?? null) ? $decoded['fixtures'] : $decoded;
        foreach (['staff_id', 'onboard_staff_id'] as $key) {
            $staffIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['student_id', 'onboard_student_id', 'onboard_skip_student_id'] as $key) {
            $studentIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['parent_id'] as $key) {
            $parentIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['group_id'] as $key) {
            $groupIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['module_id', 'next_module_id'] as $key) {
            $moduleIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['active_group_module_id', 'next_group_module_id'] as $key) {
            $fixtureGroupModuleIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['lesson_id'] as $key) {
            $fixtureLessonIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['homework_id'] as $key) {
            $fixtureHomeworkIds[] = (int)($f[$key] ?? 0);
        }
        foreach (['trainer_id'] as $key) {
            $trainerIds[] = (int)($f[$key] ?? 0);
        }
        if (isset($f['trainer_ids']) && is_array($f['trainer_ids'])) {
            foreach ($f['trainer_ids'] as $trainerId) {
                if (is_scalar($trainerId)) {
                    $trainerIds[] = (int)$trainerId;
                }
            }
        }
        $prefix = trim((string)($f['prefix'] ?? ''));
        if ($prefix !== '') {
            $fixturePrefixes[] = $prefix;
        }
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
        foreach ((array)($decoded['env'] ?? []) as $key => $value) {
            if (is_string($value) && str_contains(strtoupper((string)$key), 'EMAIL') && str_contains($value, '@')) {
                $fixtureEmails[] = strtolower(trim($value));
            }
        }
    }
    if ($fixtureFileParsed && !isset($options['keep-file'])) {
        $removeFile = true;
    }
}

if (!empty($options['staff-email']) && is_string($options['staff-email'])) {
    $fixtureEmails[] = strtolower(trim($options['staff-email']));
}
if (!empty($options['student-email']) && is_string($options['student-email'])) {
    $fixtureEmails[] = strtolower(trim($options['student-email']));
}
if (!empty($options['prefix']) && is_string($options['prefix'])) {
    $fixturePrefixes[] = trim($options['prefix']);
}

$fixturePrefixes = array_values(array_unique(array_filter($fixturePrefixes, static function (string $prefix): bool {
    return $prefix !== '' && preg_match('/^[a-z0-9]+$/i', $prefix) === 1;
})));
foreach ($fixturePrefixes as $prefix) {
    $p = strtolower($prefix);
    $fixtureEmails[] = 'e2e_admin_' . $p . '@example.test';
    $fixtureEmails[] = 'e2e_student_' . $p . '@example.test';
    $fixtureEmails[] = 'e2e_onboard_' . $p . '@kiberone.local';
    $fixtureEmails[] = 'e2e_onboard_skip_' . $p . '@kiberone.local';
    $fixtureEmails[] = 'e2e_onboard_new_' . $p . '@example.test';
}
$fixtureEmails = array_values(array_unique(array_filter(array_map(
    static fn(string $value): string => strtolower(trim($value)),
    $fixtureEmails
), static fn(string $value): bool => $value !== '')));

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
if (is_array($fixtureDatabase) && $fixtureDatabase !== ['host' => $host, 'port' => $port, 'name' => $dbName]) {
    throw new RuntimeException('Fixture manifest belongs to a different database. Use its original DB_DSN.');
}
$isolated = getenv('E2E_ISOLATED_DB') === '1';
if ($isolated) {
    assertIsolatedTestDatabase($dbName);
}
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
    if ($result) {
        while ($row = $result->fetch_row()) {
            $ids[] = (int)$row[0];
        }
    }
    $stmt->close();

    return $ids;
};
$queryRows = static function (string $sql, array $params) use ($db): array {
    $stmt = $db->prepare($sql);
    if ($params !== []) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();

    return $rows;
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
$normalizeIds = static function (array $ids): array {
    return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
};
$deleteIn = static function (string $table, string $column, array $ids) use ($execute, $placeholders, $normalizeIds): int {
    $ids = $normalizeIds($ids);
    if ($ids === []) {
        return 0;
    }

    return $execute(
        'DELETE FROM `' . $table . '` WHERE `' . $column . '` IN (' . $placeholders($ids) . ')',
        $ids
    );
};
$deleteInWithType = static function (string $table, string $typeColumn, string $type, string $idColumn, array $ids) use ($execute, $placeholders, $normalizeIds): int {
    $ids = $normalizeIds($ids);
    if ($ids === []) {
        return 0;
    }

    return $execute(
        'DELETE FROM `' . $table . '` WHERE `' . $typeColumn . '` = ? AND `' . $idColumn . '` IN (' . $placeholders($ids) . ')',
        array_merge([$type], $ids)
    );
};
$selectIn = static function (string $sqlPrefix, string $column, array $ids) use ($queryIds, $placeholders, $normalizeIds): array {
    $ids = $normalizeIds($ids);
    if ($ids === []) {
        return [];
    }

    return $queryIds($sqlPrefix . ' WHERE `' . $column . '` IN (' . $placeholders($ids) . ')', $ids);
};

$deleted = [];
$mediaAssetsToDelete = [];
$countDelete = static function (string $label, int $count) use (&$deleted): void {
    if ($count > 0) {
        $deleted[$label] = ($deleted[$label] ?? 0) + $count;
    }
};

try {
    $db->begin_transaction();

    // Always sweep by explicit E2E markers, even without .fixtures.json.
    $staffIds = array_merge($staffIds, $queryIds(
        "SELECT id FROM admins WHERE LOWER(email) LIKE 'e2e%' OR LOWER(COALESCE(email_normalized, '')) LIKE 'e2e%' "
        . "OR LOWER(email) LIKE '%@example.test' OR first_name = 'E2E' OR last_name = 'E2E' OR last_name LIKE 'E2E %'",
        []
    ));
    $studentIds = array_merge($studentIds, $queryIds(
        "SELECT id FROM users WHERE LOWER(email) LIKE 'e2e%' OR LOWER(COALESCE(email_normalized, '')) LIKE 'e2e%' "
        . "OR LOWER(email) LIKE '%@example.test' OR first_name = 'E2E' OR last_name = 'E2E' OR last_name LIKE 'E2E %'",
        []
    ));
    $parentIds = array_merge($parentIds, $queryIds(
        "SELECT id FROM parents WHERE LOWER(email) LIKE 'e2e%' OR LOWER(COALESCE(email_normalized, '')) LIKE 'e2e%' "
        . "OR LOWER(email) LIKE '%@example.test' OR first_name = 'E2E' OR last_name = 'E2E' OR last_name LIKE 'E2E %'",
        []
    ));
    $groupIds = array_merge($groupIds, $queryIds(
        "SELECT id FROM `groups` WHERE name LIKE 'E2E %' OR name = 'E2E'",
        []
    ));
    $moduleIds = array_merge($moduleIds, $queryIds(
        "SELECT id FROM modules WHERE name LIKE 'E2E %' OR name = 'E2E'",
        []
    ));
    $trainerIds = array_merge($trainerIds, $queryIds(
        "SELECT id FROM trainers WHERE name = 'E2E' OR name LIKE 'E2E %' OR LOWER(name) LIKE 'e2e%' "
        . "OR LOWER(`value`) LIKE 'e2e%' OR LOWER(COALESCE(url, '')) LIKE '%e2e%'",
        []
    ));

    if ($fixtureEmails !== []) {
        $ph = $placeholders($fixtureEmails);
        $params = array_merge($fixtureEmails, $fixtureEmails);
        $staffIds = array_merge($staffIds, $queryIds(
            'SELECT id FROM admins WHERE LOWER(email) IN (' . $ph . ') OR LOWER(COALESCE(email_normalized, \'\')) IN (' . $ph . ')',
            $params
        ));
        $studentIds = array_merge($studentIds, $queryIds(
            'SELECT id FROM users WHERE LOWER(email) IN (' . $ph . ') OR LOWER(COALESCE(email_normalized, \'\')) IN (' . $ph . ')',
            $params
        ));
        $parentIds = array_merge($parentIds, $queryIds(
            'SELECT id FROM parents WHERE LOWER(email) IN (' . $ph . ') OR LOWER(COALESCE(email_normalized, \'\')) IN (' . $ph . ')',
            $params
        ));
    }

    $staffIds = $normalizeIds($staffIds);
    $studentIds = $normalizeIds($studentIds);
    $parentIds = $normalizeIds($parentIds);
    $groupIds = $normalizeIds($groupIds);
    $moduleIds = $normalizeIds($moduleIds);
    $fixtureGroupModuleIds = $normalizeIds($fixtureGroupModuleIds);
    $fixtureLessonIds = $normalizeIds($fixtureLessonIds);
    $fixtureHomeworkIds = $normalizeIds($fixtureHomeworkIds);
    $trainerIds = $normalizeIds($trainerIds);
    $actorGroups = [
        'staff' => $staffIds,
        'student' => $studentIds,
        'parent' => $parentIds,
    ];

    // Collect actual emails (including onboarding changed addresses) for security hashes/mail cleanup.
    foreach ([
        'admins' => $staffIds,
        'users' => $studentIds,
        'parents' => $parentIds,
    ] as $table => $ids) {
        if ($ids === []) {
            continue;
        }
        $rows = $queryRows(
            'SELECT email, email_normalized FROM `' . $table . '` WHERE id IN (' . $placeholders($ids) . ')',
            $ids
        );
        foreach ($rows as $row) {
            foreach (['email', 'email_normalized'] as $field) {
                $value = strtolower(trim((string)($row[$field] ?? '')));
                if ($value !== '' && str_contains($value, '@')) {
                    $fixtureEmails[] = $value;
                }
            }
        }
    }
    $fixtureEmails = array_values(array_unique($fixtureEmails));

    $groupModuleIds = $fixtureGroupModuleIds;
    if ($groupIds !== []) {
        $groupModuleIds = array_merge(
            $groupModuleIds,
            $selectIn('SELECT id FROM group_modules', 'group_id', $groupIds)
        );
    }
    if ($moduleIds !== []) {
        $groupModuleIds = array_merge(
            $groupModuleIds,
            $selectIn('SELECT id FROM group_modules', 'module_id', $moduleIds)
        );
    }
    $groupModuleIds = $normalizeIds($groupModuleIds);

    $lessonIds = $fixtureLessonIds;
    if ($groupModuleIds !== []) {
        $lessonIds = array_merge($lessonIds, $selectIn('SELECT id FROM lessons', 'group_module_id', $groupModuleIds));
    }
    if ($staffIds !== []) {
        $lessonIds = array_merge($lessonIds, $selectIn('SELECT id FROM lessons', 'tutor_id', $staffIds));
    }
    $lessonIds = $normalizeIds($lessonIds);

    $homeworkIds = $fixtureHomeworkIds;
    if ($lessonIds !== []) {
        $homeworkIds = array_merge($homeworkIds, $selectIn('SELECT id FROM homeworks', 'lesson_id', $lessonIds));
    }
    if ($staffIds !== []) {
        $homeworkIds = array_merge($homeworkIds, $selectIn('SELECT id FROM homeworks', 'author_id', $staffIds));
    }
    $homeworkIds = array_merge($homeworkIds, $queryIds(
        "SELECT id FROM homeworks WHERE title LIKE 'E2E %' OR title = 'E2E' OR description LIKE 'E2E %'",
        []
    ));
    $homeworkIds = $normalizeIds($homeworkIds);

    // Homework and media cleanup.
    $assignmentIds = [];
    if ($homeworkIds !== []) {
        $assignmentIds = array_merge($assignmentIds, $selectIn('SELECT id FROM homework_assignments', 'homework_id', $homeworkIds));
    }
    if ($studentIds !== []) {
        $assignmentIds = array_merge($assignmentIds, $selectIn('SELECT id FROM homework_assignments', 'student_id', $studentIds));
    }
    $assignmentIds = $normalizeIds($assignmentIds);

    $submissionIds = [];
    if ($assignmentIds !== []) {
        $submissionIds = $selectIn('SELECT id FROM homework_submissions', 'homework_assignment_id', $assignmentIds);
    }
    $submissionIds = $normalizeIds($submissionIds);

    $mediaAssetIds = [];
    if ($homeworkIds !== []) {
        $mediaAssetIds = array_merge(
            $mediaAssetIds,
            $queryIds(
                'SELECT media_asset_id FROM homework_media_attachment WHERE homework_id IN (' . $placeholders($homeworkIds) . ')',
                $homeworkIds
            )
        );
    }
    if ($submissionIds !== []) {
        $mediaAssetIds = array_merge(
            $mediaAssetIds,
            $queryIds(
                'SELECT media_asset_id FROM homework_submission_attachment WHERE submission_id IN (' . $placeholders($submissionIds) . ')',
                $submissionIds
            )
        );
    }

    if ($submissionIds !== []) {
        $countDelete('homework_submission_attachment', $deleteIn('homework_submission_attachment', 'submission_id', $submissionIds));
        $countDelete('homework_attachment_by_submission', $deleteIn('homework_attachment', 'submission_id', $submissionIds));
    }
    if ($assignmentIds !== []) {
        $countDelete('homework_submissions', $deleteIn('homework_submissions', 'homework_assignment_id', $assignmentIds));
    }
    if ($homeworkIds !== []) {
        $countDelete('homework_media_attachment', $deleteIn('homework_media_attachment', 'homework_id', $homeworkIds));
        $countDelete('homework_attachment', $deleteIn('homework_attachment', 'homework_id', $homeworkIds));
        $countDelete('homework_assignments', $deleteIn('homework_assignments', 'homework_id', $homeworkIds));
        $countDelete('homeworks', $deleteIn('homeworks', 'id', $homeworkIds));
    }
    if ($studentIds !== []) {
        $countDelete('homework_assignments_by_student', $deleteIn('homework_assignments', 'student_id', $studentIds));
    }
    foreach ($actorGroups as $uploaderType => $uploaderIds) {
        if ($uploaderIds === []) {
            continue;
        }
        $countDelete(
            'homework_attachment_by_uploader_' . $uploaderType,
            $deleteInWithType('homework_attachment', 'uploader_type', $uploaderType, 'uploader_id', $uploaderIds)
        );
    }

    // Attendance and typing cleanup.
    $attendanceIds = [];
    if ($lessonIds !== []) {
        $attendanceIds = array_merge($attendanceIds, $selectIn('SELECT id FROM attendance', 'lesson_id', $lessonIds));
    }
    if ($studentIds !== []) {
        $attendanceIds = array_merge($attendanceIds, $selectIn('SELECT id FROM attendance', 'student_id', $studentIds));
    }
    $attendanceIds = $normalizeIds($attendanceIds);

    if ($attendanceIds !== []) {
        $countDelete('typing_records', $deleteIn('typing_records', 'attendance_id', $attendanceIds));
    }
    if ($staffIds !== []) {
        $countDelete('typing_records_created_by', $deleteIn('typing_records', 'created_by_staff_id', $staffIds));
        $countDelete('typing_records_updated_by', $deleteIn('typing_records', 'updated_by_staff_id', $staffIds));
    }
    if ($attendanceIds !== []) {
        $countDelete('attendance', $deleteIn('attendance', 'id', $attendanceIds));
    }
    if ($lessonIds !== []) {
        $countDelete('attendance_by_lesson', $deleteIn('attendance', 'lesson_id', $lessonIds));
    }
    if ($studentIds !== []) {
        $countDelete('attendance_by_student', $deleteIn('attendance', 'student_id', $studentIds));
        $countDelete('student_typing_results', $deleteIn('student_typing_results', 'student_id', $studentIds));
    }
    if ($trainerIds !== []) {
        $countDelete('trainers', $execute(
            'DELETE FROM trainers WHERE id IN (' . $placeholders($trainerIds) . ') '
            . 'AND NOT EXISTS (SELECT 1 FROM typing_records WHERE typing_records.trainer_id = trainers.id)',
            $trainerIds
        ));
    }

    // Trainer notes, parent links.
    if ($groupIds !== []) {
        $countDelete('trainer_notes_by_group', $deleteIn('trainer_notes', 'group_id', $groupIds));
    }
    if ($studentIds !== []) {
        $countDelete('trainer_notes_by_student', $deleteIn('trainer_notes', 'student_id', $studentIds));
    }
    if ($staffIds !== []) {
        $countDelete('trainer_notes_by_admin', $deleteIn('trainer_notes', 'admin_id', $staffIds));
    }
    if ($studentIds !== []) {
        $countDelete('parent_invites_by_student', $deleteIn('parent_invites', 'student_id', $studentIds));
        $countDelete('parent_student_by_student', $deleteIn('parent_student', 'student_id', $studentIds));
    }
    if ($staffIds !== []) {
        $countDelete('parent_invites_by_creator', $deleteIn('parent_invites', 'created_by', $staffIds));
    }
    if ($parentIds !== []) {
        $countDelete('parent_invites_by_parent', $deleteIn('parent_invites', 'used_by', $parentIds));
        $countDelete('parent_student_by_parent', $deleteIn('parent_student', 'parent_id', $parentIds));
    }

    // Chat cleanup for fixture participants/chats using typed principal columns.
    $chatIds = [];
    foreach ($actorGroups as $actorType => $actorIds) {
        if ($actorIds === []) {
            continue;
        }
        $participants = $queryRows(
            'SELECT DISTINCT chat_id FROM chat_participant WHERE participant_type = ? AND participant_id IN (' . $placeholders($actorIds) . ')',
            array_merge([$actorType], $actorIds)
        );
        $chatIds = array_merge($chatIds, array_column($participants, 'chat_id'));
    }
    $chatCreatorConditions = [];
    $chatCreatorParams = [];
    foreach ($actorGroups as $actorType => $actorIds) {
        if ($actorIds === []) {
            continue;
        }
        $ph = $placeholders($actorIds);
        $chatCreatorConditions[] = '(created_by_type = ? AND created_by_id IN (' . $ph . '))';
        $chatCreatorParams[] = $actorType;
        foreach ($actorIds as $id) {
            $chatCreatorParams[] = $id;
        }
        $legacyIds = $actorType === 'staff'
            ? array_map(static fn(int $id): int => 1000000000 + $id, $actorIds)
            : ($actorType === 'student' ? $actorIds : []);
        if ($legacyIds !== []) {
            $lph = $placeholders($legacyIds);
            $chatCreatorConditions[] = '(created_by_type = ? AND created_by_id IS NULL AND created_by IN (' . $lph . '))';
            $chatCreatorParams[] = $actorType;
            foreach ($legacyIds as $id) {
                $chatCreatorParams[] = $id;
            }
            $chatCreatorConditions[] = '(created_by_type IS NULL AND created_by IN (' . $lph . '))';
            foreach ($legacyIds as $id) {
                $chatCreatorParams[] = $id;
            }
        }
    }
    if ($chatCreatorConditions !== []) {
        try {
            $chats = $queryRows(
                'SELECT id FROM chat WHERE ' . implode(' OR ', $chatCreatorConditions),
                $chatCreatorParams
            );
            $chatIds = array_merge($chatIds, array_column($chats, 'id'));
        } catch (Throwable $chatQueryError) {
            // Legacy chat schema variations are ignored; explicit participant cleanup still runs below.
        }
    }
    $chatIds = $normalizeIds($chatIds);
    $messageIds = [];
    if ($chatIds !== []) {
        $messageIds = $selectIn('SELECT id FROM message', 'chat_id', $chatIds);
    }
    $messageIds = $normalizeIds($messageIds);
    if ($messageIds !== []) {
        $mediaAssetIds = array_merge(
            $mediaAssetIds,
            $queryIds(
                'SELECT media_asset_id FROM message_attachment WHERE message_id IN (' . $placeholders($messageIds) . ')',
                $messageIds
            )
        );
        $countDelete('message_attachment', $deleteIn('message_attachment', 'message_id', $messageIds));
        $countDelete('message_status', $deleteIn('message_status', 'message_id', $messageIds));
        $countDelete('message', $deleteIn('message', 'id', $messageIds));
    }
    if ($chatIds !== []) {
        $countDelete('chat_participant_by_chat', $deleteIn('chat_participant', 'chat_id', $chatIds));
        $countDelete('chat', $deleteIn('chat', 'id', $chatIds));
    }
    foreach ($actorGroups as $actorType => $actorIds) {
        if ($actorIds === []) {
            continue;
        }
        $countDelete(
            'chat_participant_by_' . $actorType,
            $deleteInWithType('chat_participant', 'participant_type', $actorType, 'participant_id', $actorIds)
        );
    }
    if ($studentIds !== []) {
        $ph = $placeholders($studentIds);
        $countDelete('message_status_by_student', $execute(
            "DELETE FROM message_status WHERE reader_type = 'student' AND (reader_principal_id IN ($ph) OR user_id IN ($ph))",
            array_merge($studentIds, $studentIds)
        ));
        $countDelete('message_status_legacy_by_student', $execute(
            "DELETE FROM message_status WHERE reader_type IS NULL AND user_id IN ($ph)",
            $studentIds
        ));
    }
    if ($staffIds !== []) {
        $ph = $placeholders($staffIds);
        $staffLegacyIds = array_map(static fn(int $id): int => 1000000000 + $id, $staffIds);
        $lph = $placeholders($staffLegacyIds);
        $countDelete('message_status_by_staff', $execute(
            "DELETE FROM message_status WHERE reader_type = 'staff' AND (reader_principal_id IN ($ph) OR user_id IN ($lph))",
            array_merge($staffIds, $staffLegacyIds)
        ));
        $countDelete('message_status_legacy_by_staff', $execute(
            "DELETE FROM message_status WHERE reader_type IS NULL AND user_id IN ($lph)",
            $staffLegacyIds
        ));
    }
    if ($parentIds !== []) {
        $ph = $placeholders($parentIds);
        $countDelete('message_status_by_parent', $execute(
            "DELETE FROM message_status WHERE reader_type = 'parent' AND reader_principal_id IN ($ph)",
            $parentIds
        ));
    }

    // Media assets owned by fixture actors or attached to fixture content.
    foreach ($actorGroups as $ownerType => $ownerIds) {
        if ($ownerIds === []) {
            continue;
        }
        $mediaAssetIds = array_merge(
            $mediaAssetIds,
            $queryIds(
                'SELECT id FROM media_asset WHERE owner_type = ? AND owner_id IN (' . $placeholders($ownerIds) . ')',
                array_merge([$ownerType], $ownerIds)
            )
        );
    }
    $mediaAssetIds = $normalizeIds($mediaAssetIds);
    if ($mediaAssetIds !== []) {
        $mediaAssetsToDelete = $queryRows(
            'SELECT id, storage_disk, storage_key FROM media_asset WHERE id IN (' . $placeholders($mediaAssetIds) . ')',
            $mediaAssetIds
        );
        $countDelete('media_asset', $deleteIn('media_asset', 'id', $mediaAssetIds));
    }

    // Delete lessons before group_modules; groups/modules after links.
    $countDelete('lessons', $deleteIn('lessons', 'id', $lessonIds));
    if ($staffIds !== []) {
        $execute('UPDATE lessons SET tutor_id = NULL WHERE tutor_id IN (' . $placeholders($staffIds) . ')', $staffIds);
    }
    $countDelete('group_modules', $deleteIn('group_modules', 'id', $groupModuleIds));
    $countDelete('group_modules_by_group', $deleteIn('group_modules', 'group_id', $groupIds));
    $countDelete('group_modules_by_module', $deleteIn('group_modules', 'module_id', $moduleIds));

    if ($studentIds !== []) {
        $countDelete('student_group_memberships_by_student', $deleteIn('student_group_memberships', 'student_id', $studentIds));
    }
    if ($groupIds !== []) {
        $countDelete('student_group_memberships_by_group', $deleteIn('student_group_memberships', 'group_id', $groupIds));
        $countDelete('admin_group_by_group', $deleteIn('admin_group', 'group_id', $groupIds));
    }
    if ($staffIds !== []) {
        $countDelete('admin_group_by_admin', $deleteIn('admin_group', 'admin_id', $staffIds));
    }

    // Sessions/settings/challenges/audit/security/notifications/tasks.
    $sessionIds = [];
    foreach ($actorGroups as $actorType => $actorIds) {
        if ($actorIds === []) {
            continue;
        }
        $sessionIds = array_merge(
            $sessionIds,
            $queryIds(
                'SELECT id FROM api_session WHERE actor_type = ? AND actor_id IN (' . $placeholders($actorIds) . ')',
                array_merge([$actorType], $actorIds)
            )
        );
    }
    $sessionIds = $normalizeIds($sessionIds);

    if ($sessionIds !== []) {
        $countDelete('audit_event_by_session', $deleteIn('audit_event', 'session_id', $sessionIds));
        $sessionConditions = [];
        $sessionParams = [];
        foreach ($sessionIds as $sessionId) {
            $sessionConditions[] = 'CAST(metadata_json AS CHAR) LIKE ?';
            $sessionParams[] = '%"api_session_id":' . $sessionId . '%';
        }
        $countDelete('security_event_by_session', $execute(
            'DELETE FROM security_event WHERE ' . implode(' OR ', $sessionConditions),
            $sessionParams
        ));
    }

    if ($staffIds !== [] || $studentIds !== [] || $parentIds !== []) {
        foreach ($actorGroups as $actorType => $actorIds) {
            if ($actorIds === []) {
                continue;
            }
            $ph = $placeholders($actorIds);
            $countDelete('audit_event_by_' . $actorType, $execute(
                'DELETE FROM audit_event WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            $countDelete('security_event_by_' . $actorType, $execute(
                'DELETE FROM security_event WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            $countDelete('account_settings_by_' . $actorType, $execute(
                'DELETE FROM account_settings WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            $countDelete('api_session_by_' . $actorType, $execute(
                'DELETE FROM api_session WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            $countDelete('auth_email_challenge_by_' . $actorType, $execute(
                'DELETE FROM auth_email_challenge WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            $countDelete('email_change_challenge_by_' . $actorType, $execute(
                'DELETE FROM email_change_challenge WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            $countDelete('password_reset_token_by_' . $actorType, $execute(
                'DELETE FROM password_reset_token WHERE actor_type = ? AND actor_id IN (' . $ph . ')',
                array_merge([$actorType], $actorIds)
            ));
            if ($actorType === 'staff') {
                $countDelete('admin_notifications_by_staff', $execute(
                    "DELETE FROM admin_notifications WHERE recipient_type IN ('admin', 'staff') AND recipient_id IN ($ph)",
                    $actorIds
                ));
            } else {
                $countDelete('admin_notifications_by_' . $actorType, $execute(
                    'DELETE FROM admin_notifications WHERE recipient_type = ? AND recipient_id IN (' . $ph . ')',
                    array_merge([$actorType], $actorIds)
                ));
            }
        }
    }

    $hasFixtureMarkers = $staffIds !== [] || $studentIds !== [] || $parentIds !== [] || $groupIds !== []
        || $moduleIds !== [] || $groupModuleIds !== [] || $lessonIds !== [] || $homeworkIds !== []
        || $assignmentIds !== [] || $submissionIds !== [] || $fixtureEmails !== [] || $fixturePrefixes !== [];
    if ($hasFixtureMarkers) {
        $fixtureIdFields = [
            'parent_id' => array_flip($parentIds),
            'student_id' => array_flip($studentIds),
            'staff_id' => array_flip($staffIds),
            'admin_id' => array_flip($staffIds),
            'tutor_id' => array_flip($staffIds),
            'author_id' => array_flip($staffIds),
            'created_by' => array_flip($staffIds),
            'group_id' => array_flip($groupIds),
            'module_id' => array_flip($moduleIds),
            'group_module_id' => array_flip($groupModuleIds),
            'lesson_id' => array_flip($lessonIds),
            'homework_id' => array_flip($homeworkIds),
            'homework_assignment_id' => array_flip($assignmentIds),
            'submission_id' => array_flip($submissionIds),
        ];
        $fixturePrefixTokens = [];
        foreach ($fixturePrefixes as $prefix) {
            $lowerPrefix = strtolower($prefix);
            if (strlen($lowerPrefix) >= 6) {
                $fixturePrefixTokens[] = $lowerPrefix;
            }
        }
        $matchesFixtureNotificationPayload = null;
        $matchesFixtureNotificationPayload = static function (mixed $value, ?string $key = null) use (
            &$matchesFixtureNotificationPayload,
            $fixtureIdFields,
            $fixtureEmails,
            $fixturePrefixTokens
        ): bool {
            if (is_array($value)) {
                foreach ($value as $childKey => $childValue) {
                    $nextKey = is_string($childKey) ? strtolower($childKey) : null;
                    if ($matchesFixtureNotificationPayload($childValue, $nextKey)) {
                        return true;
                    }
                }

                return false;
            }
            if (!is_scalar($value)) {
                return false;
            }
            $string = strtolower(trim((string)$value));
            if ($string === '') {
                return false;
            }
            if ($key !== null && isset($fixtureIdFields[$key]) && is_numeric($value)
                && isset($fixtureIdFields[$key][(int)$value])) {
                return true;
            }
            foreach ($fixtureEmails as $email) {
                if ($email !== '' && str_contains($string, $email)) {
                    return true;
                }
            }
            foreach ($fixturePrefixTokens as $prefix) {
                if (str_contains($string, $prefix)) {
                    return true;
                }
            }
            if (str_contains($string, '@example.test') || str_contains($string, 'e2e_onboard_')) {
                return true;
            }

            return str_starts_with($string, 'e2e ') || $string === 'e2e' || str_starts_with($string, 'e2e_');
        };
        $notificationPayloadMayMatch = static function (string $payload) use (
            $fixtureEmails,
            $fixturePrefixTokens
        ): bool {
            $payloadLower = strtolower($payload);
            foreach ($fixtureEmails as $email) {
                if ($email !== '' && str_contains($payloadLower, $email)) {
                    return true;
                }
            }
            foreach ($fixturePrefixTokens as $prefix) {
                if (str_contains($payloadLower, $prefix)) {
                    return true;
                }
            }

            return str_contains($payloadLower, '@example.test') || str_contains($payloadLower, 'e2e_onboard_');
        };
        $candidateNotifications = $queryRows(
            "SELECT id, payload FROM admin_notifications WHERE recipient_id IS NULL OR recipient_type = 'system'",
            []
        );
        $globalNotificationIds = [];
        foreach ($candidateNotifications as $row) {
            $payload = $row['payload'] ?? '';
            $decodedPayload = null;
            if (is_string($payload) && $payload !== '') {
                $decodedPayload = json_decode($payload, true);
            } elseif (is_array($payload)) {
                $decodedPayload = $payload;
            }
            $matched = is_array($decodedPayload)
                ? $matchesFixtureNotificationPayload($decodedPayload)
                : false;
            if (!$matched && is_string($payload) && $notificationPayloadMayMatch($payload)) {
                $matched = true;
            }
            if ($matched) {
                $globalNotificationIds[] = (int)$row['id'];
            }
        }
        if ($globalNotificationIds !== []) {
            $countDelete(
                'admin_notifications_global_fixture',
                $deleteIn('admin_notifications', 'id', $globalNotificationIds)
            );
        }
    }

    if ($fixtureEmails !== []) {
        $hmacKey = (string)getenv('AUDIT_HMAC_KEY');
        if ($hmacKey === '') {
            $hmacKey = (string)getenv('COOKIE_VALIDATION_KEY');
        }
        if ($hmacKey === '') {
            $hmacKey = 'local-audit-development-key';
        }
        $hashes = [];
        foreach ($fixtureEmails as $email) {
            $hashes[] = hash_hmac('sha256', $email, $hmacKey);
            $hashes[] = hash_hmac('sha256', strtolower($email), $hmacKey);
        }
        $hashes = array_values(array_unique($hashes));
        if ($hashes !== []) {
            $countDelete('security_event_by_identifier', $execute(
                'DELETE FROM security_event WHERE identifier_hash IN (' . $placeholders($hashes) . ')',
                $hashes
            ));
        }
        $ph = $placeholders($fixtureEmails);
        $emailParams = $fixtureEmails;
        $countDelete('auth_email_challenge_by_email', $execute(
            'DELETE FROM auth_email_challenge WHERE LOWER(email_normalized) IN (' . $ph . ')',
            $emailParams
        ));
        $countDelete('email_change_challenge_by_email', $execute(
            'DELETE FROM email_change_challenge WHERE LOWER(new_email_normalized) IN (' . $ph . ')',
            $emailParams
        ));
    }

    if ($staffIds !== []) {
        $countDelete('tasks_by_admin', $deleteIn('tasks', 'admin_id', $staffIds));
    }
    $countDelete('tasks_by_marker', $execute(
        "DELETE FROM tasks WHERE title LIKE 'E2E %' OR title = 'E2E' OR description LIKE 'E2E %'",
        []
    ));

    // Delete test accounts/groups/modules last (after FK dependents).
    if ($parentsIdsClean = $parentIds) {
        $countDelete('parents', $deleteIn('parents', 'id', $parentsIdsClean));
    }
    if ($studentIds !== []) {
        $countDelete('users', $deleteIn('users', 'id', $studentIds));
    }
    if ($staffIds !== []) {
        $countDelete('admins', $deleteIn('admins', 'id', $staffIds));
    }
    if ($groupIds !== []) {
        $countDelete('groups', $deleteIn('groups', 'id', $groupIds));
    }
    if ($moduleIds !== []) {
        $countDelete('modules', $deleteIn('modules', 'id', $moduleIds));
    }

    // Orphan actor-owned rows left by previously deleted actors.
    $orphanActorTables = [
        'account_settings',
        'api_session',
        'auth_email_challenge',
        'email_change_challenge',
        'password_reset_token',
        'audit_event',
        'security_event',
    ];
    $orphanActorTypes = ['staff' => 'admins', 'student' => 'users', 'parent' => 'parents'];
    foreach ($orphanActorTables as $orphanTable) {
        foreach ($orphanActorTypes as $actorType => $actorTable) {
            $countDelete($orphanTable . '_orphan_' . $actorType, $execute(
                'DELETE FROM `' . $orphanTable . '` WHERE actor_type = ? AND actor_id IS NOT NULL '
                . 'AND NOT EXISTS (SELECT 1 FROM `' . $actorTable . '` WHERE `' . $actorTable . '`.id = `' . $orphanTable . '`.actor_id)',
                [$actorType]
            ));
        }
    }
    $countDelete('admin_notifications_orphan_staff', $execute(
        "DELETE FROM admin_notifications WHERE recipient_type IN ('admin', 'staff') AND recipient_id IS NOT NULL "
        . 'AND NOT EXISTS (SELECT 1 FROM admins WHERE admins.id = admin_notifications.recipient_id)',
        []
    ));
    $countDelete('admin_notifications_orphan_student', $execute(
        "DELETE FROM admin_notifications WHERE recipient_type = 'student' AND recipient_id IS NOT NULL "
        . 'AND NOT EXISTS (SELECT 1 FROM users WHERE users.id = admin_notifications.recipient_id)',
        []
    ));
    $countDelete('admin_notifications_orphan_parent', $execute(
        "DELETE FROM admin_notifications WHERE recipient_type = 'parent' AND recipient_id IS NOT NULL "
        . 'AND NOT EXISTS (SELECT 1 FROM parents WHERE parents.id = admin_notifications.recipient_id)',
        []
    ));
    $countDelete('parent_invites_orphan_student', $execute(
        'DELETE FROM parent_invites WHERE NOT EXISTS (SELECT 1 FROM users WHERE users.id = parent_invites.student_id)',
        []
    ));
    $countDelete('parent_invites_orphan_creator', $execute(
        'DELETE FROM parent_invites WHERE NOT EXISTS (SELECT 1 FROM admins WHERE admins.id = parent_invites.created_by)',
        []
    ));
    $countDelete('parent_invites_orphan_used_by_cleared', $execute(
        'UPDATE parent_invites SET used_by = NULL WHERE used_by IS NOT NULL '
        . 'AND NOT EXISTS (SELECT 1 FROM parents WHERE parents.id = parent_invites.used_by)',
        []
    ));
    $countDelete('parent_student_orphan', $execute(
        'DELETE FROM parent_student WHERE NOT EXISTS (SELECT 1 FROM parents WHERE parents.id = parent_student.parent_id) '
        . 'OR NOT EXISTS (SELECT 1 FROM users WHERE users.id = parent_student.student_id)',
        []
    ));
    foreach ($orphanActorTypes as $actorType => $actorTable) {
        $countDelete('chat_participant_orphan_' . $actorType, $execute(
            'DELETE FROM chat_participant WHERE participant_type = ? AND NOT EXISTS '
            . '(SELECT 1 FROM `' . $actorTable . '` WHERE `' . $actorTable . '`.id = chat_participant.participant_id)',
            [$actorType]
        ));
        $countDelete('message_status_orphan_' . $actorType, $execute(
            'DELETE FROM message_status WHERE reader_type = ? AND reader_principal_id IS NOT NULL AND NOT EXISTS '
            . '(SELECT 1 FROM `' . $actorTable . '` WHERE `' . $actorTable . '`.id = message_status.reader_principal_id)',
            [$actorType]
        ));
    }
    $countDelete('trainer_notes_orphan', $execute(
        'DELETE FROM trainer_notes WHERE NOT EXISTS (SELECT 1 FROM admins WHERE admins.id = trainer_notes.admin_id) '
        . 'OR NOT EXISTS (SELECT 1 FROM `groups` WHERE `groups`.id = trainer_notes.group_id) '
        . 'OR NOT EXISTS (SELECT 1 FROM users WHERE users.id = trainer_notes.student_id)',
        []
    ));
    $countDelete('admin_group_orphan', $execute(
        'DELETE FROM admin_group WHERE NOT EXISTS (SELECT 1 FROM admins WHERE admins.id = admin_group.admin_id) '
        . 'OR NOT EXISTS (SELECT 1 FROM `groups` WHERE `groups`.id = admin_group.group_id)',
        []
    ));

    // Unexpired buckets have no fixture identity. Every bucket in a dedicated
    // empty test schema was created by tests, so it can also be removed.
    $countDelete('rate_limit_bucket', $execute(
        $isolated ? 'DELETE FROM rate_limit_bucket' : 'DELETE FROM rate_limit_bucket WHERE expires_at <= NOW(6)',
        []
    ));

    $db->commit();
    if ($isolated) {
        assertTestDatabaseEmpty($db);
    }

    $removedMediaFiles = [];
    $skippedMediaFiles = [];
    if ($mediaAssetsToDelete !== []) {
        $backendBase = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'KiberOneYii2'
            . DIRECTORY_SEPARATOR . 'backend';
        foreach ($mediaAssetsToDelete as $assetRow) {
            $storageKey = trim((string)($assetRow['storage_key'] ?? ''));
            $storageDisk = trim((string)($assetRow['storage_disk'] ?? ''));
            if ($storageKey === '') {
                continue;
            }
            $normalizedKey = str_replace('\\', '/', $storageKey);
            $knownPrefix = str_starts_with($normalizedKey, 'private-media/')
                || str_starts_with($normalizedKey, 'uploads/chat/');
            $knownDisk = $storageDisk === '' || in_array(strtolower($storageDisk), ['private', 'public', 'legacy', 'local'], true);
            if (
                !$knownPrefix
                || !$knownDisk
                || str_contains($normalizedKey, '..')
                || str_contains($normalizedKey, "\0")
                || str_starts_with($normalizedKey, '/')
                || preg_match('/^[A-Za-z]:/', $normalizedKey) === 1
            ) {
                $skippedMediaFiles[] = $storageKey;
                continue;
            }
            $root = str_starts_with($normalizedKey, 'private-media/')
                ? $backendBase . DIRECTORY_SEPARATOR . 'runtime'
                : $backendBase . DIRECTORY_SEPARATOR . 'web';
            $realRoot = realpath($root);
            if ($realRoot === false || !is_dir($realRoot)) {
                continue;
            }
            $candidate = $realRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalizedKey);
            if (!is_file($candidate)) {
                continue;
            }
            $realCandidate = realpath($candidate);
            if ($realCandidate === false) {
                $skippedMediaFiles[] = $storageKey;
                continue;
            }
            $rootPrefix = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
            $candidateNormalized = str_replace('\\', '/', $realCandidate);
            if (stripos($candidateNormalized, $rootPrefix) !== 0) {
                $skippedMediaFiles[] = $storageKey;
                continue;
            }
            if (@unlink($realCandidate)) {
                $removedMediaFiles[] = $storageKey;
            } else {
                $skippedMediaFiles[] = $storageKey;
            }
        }
    }
    $removedMediaFiles = array_values(array_unique($removedMediaFiles));
    $skippedMediaFiles = array_values(array_unique($skippedMediaFiles));

    $removedMailFiles = [];
    $mailDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'KiberOneYii2'
        . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'runtime'
        . DIRECTORY_SEPARATOR . 'mail';
    if (is_dir($mailDir)) {
        $mailFiles = glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: [];
        $e2eMailPattern = '/\be2e_[a-z0-9_]+@(?:example\.test|kiberone\.local)\b/i';
        $testMailPattern = '/@functional\.test\b/i';
        foreach ($mailFiles as $mailFile) {
            if (!is_file($mailFile)) {
                continue;
            }
            $contents = strtolower((string)@file_get_contents($mailFile));
            if ($contents === '') {
                continue;
            }
            $shouldRemove = false;
            foreach ($fixtureEmails as $email) {
                if ($email !== '' && str_contains($contents, $email)) {
                    $shouldRemove = true;
                    break;
                }
            }
            if (
                !$shouldRemove &&
                (
                    preg_match($e2eMailPattern, $contents) === 1 ||
                    preg_match($testMailPattern, $contents) === 1
                )
            ) {
                $shouldRemove = true;
            }
            if ($shouldRemove && @unlink($mailFile)) {
                $removedMailFiles[] = basename($mailFile);
            }
        }
    }

    if (!isset($options['quiet'])) {
        echo json_encode([
            'success' => true,
            'removed' => [
                'staff_ids' => $staffIds,
                'student_ids' => $studentIds,
                'parent_ids' => $parentIds,
                'group_ids' => $groupIds,
                'module_ids' => $moduleIds,
                'group_module_ids' => $groupModuleIds,
                'lesson_ids' => $lessonIds,
                'homework_ids' => $homeworkIds,
                'trainer_ids' => $trainerIds,
                'session_ids' => $sessionIds,
                'mail_files' => $removedMailFiles,
                'media_files' => $removedMediaFiles,
                'media_files_skipped' => $skippedMediaFiles,
            ],
            'deleted' => $deleted,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }

    if ($removeFile && $fixtureFileParsed && is_file($file)) {
        @unlink($file);
    }
    exit(0);
} catch (Throwable $exception) {
    try {
        $db->rollback();
    } catch (Throwable $ignored) {
    }
    fwrite(STDERR, 'Cleanup failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
