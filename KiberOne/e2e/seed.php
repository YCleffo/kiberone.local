<?php
/**
 * Seeds isolated E2E fixtures into the local KiberOne database.
 *
 * Usage:
 *   php KiberOne/e2e/seed.php
 *   php KiberOne/e2e/seed.php --out=KiberOne/e2e/.fixtures.json
 *
 * Outputs JSON with ready-to-use E2E_* env values and writes the same payload
 * to KiberOne/e2e/.fixtures.json (used by cleanup.php).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
require_once __DIR__ . '/test-database.php';
kiberone_env_bootstrap();

$options = getopt('', ['out::', 'prefix::', 'skip-clean']);
$outFile = isset($options['out']) && is_string($options['out']) && $options['out'] !== ''
    ? $options['out']
    : __DIR__ . '/.fixtures.json';

if (!isset($options['skip-clean'])) {
    $cleanupCommand = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/cleanup.php') . ' --quiet 2>&1';
    $cleanupOutput = [];
    $cleanupCode = 0;
    exec($cleanupCommand, $cleanupOutput, $cleanupCode);
    if ($cleanupCode !== 0) {
        fwrite(STDERR, 'Pre-seed cleanup failed: ' . implode(PHP_EOL, $cleanupOutput) . PHP_EOL);
        exit(1);
    }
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
$isolated = getenv('E2E_ISOLATED_DB') === '1';
// Seed создаёт админ-аккаунты: против production-БД запуск запрещён,
// для dev-прогона используется локальная БД (пароль случайный, см. ниже).
$runtimeEnvironment = strtolower((string)(getenv('YII_ENV') ?: getenv('APP_ENV') ?: 'dev'));
if (in_array($runtimeEnvironment, ['prod', 'production'], true) && getenv('E2E_SEED_ALLOW_PRODUCTION_DB') !== '1') {
    throw new RuntimeException(
        'seed.php запрещён против production-БД: запустите против изолированной тестовой БД (E2E_ISOLATED_DB=1).'
    );
}
if ($isolated) {
    assertIsolatedTestDatabase($dbName);
}
$username = (string)(getenv('DB_USERNAME') ?: 'root');
$password = (string)(getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($host, $username, $password, $dbName, $port);
$db->set_charset('utf8mb4');
if ($isolated) {
    assertTestDatabaseEmpty($db);
}

$rand = isset($options['prefix']) && is_string($options['prefix']) && $options['prefix'] !== ''
    ? preg_replace('/[^a-z0-9]/i', '', $options['prefix'])
    : bin2hex(random_bytes(4));

$staffEmail = 'e2e_admin_' . $rand . '@example.test';
$studentEmail = 'e2e_student_' . $rand . '@example.test';
$parentEmail = 'e2e_parent_' . $rand . '@example.test';
$onboardEmail = 'e2e_onboard_' . $rand . '@kiberone.local';
$onboardNewEmail = 'e2e_onboard_new_' . $rand . '@example.test';
$onboardSkipEmail = 'e2e_onboard_skip_' . $rand . '@kiberone.local';
// Пароль на прогон случайный (или из env), чтобы задокументированный
// пароль никогда не становился секретом по умолчанию; спеки читают его
// из fixture env (E2E_*_PASSWORD), а не из захардкоженной строки.
$plainPassword = getenv('E2E_SEED_PASSWORD') !== false && getenv('E2E_SEED_PASSWORD') !== ''
    ? (string)getenv('E2E_SEED_PASSWORD')
    : 'E2e-' . bin2hex(random_bytes(6)) . '!';
$passwordHash = password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => 13]);

$staffFirstName = 'E2E';
$staffLastName = 'Админ ' . $rand;
$studentFirstName = 'E2E';
$studentLastName = 'Ученик ' . $rand;
$studentDisplayName = $studentFirstName . ' ' . $studentLastName;
$onboardFirstName = 'E2E';
$onboardLastName = 'Онбординг ' . $rand;
$onboardDisplayName = $onboardFirstName . ' ' . $onboardLastName;
$onboardSkipFirstName = 'E2E';
$onboardSkipLastName = 'Онбординг пропуск ' . $rand;
$onboardSkipDisplayName = $onboardSkipFirstName . ' ' . $onboardSkipLastName;
$groupName = 'E2E Группа ' . $rand;
$moduleName = 'E2E Модуль ' . $rand;
$nextModuleName = 'E2E Следующий модуль ' . $rand;
$homeworkTitle = 'E2E Домашнее задание ' . $rand;
$homeworkDescription = 'E2E описание домашнего задания ' . $rand;

$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');
$lessonStartsAt = $today . ' 10:00:00';
$lessonEndsAt = $today . ' 12:00:00';

$insert = static function (mysqli $db, string $table, array $data): int {
    $columns = array_keys($data);
    $quoted = array_map(static fn(string $column): string => '`' . $column . '`', $columns);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $types = '';
    $values = [];
    foreach ($data as $value) {
        if ($value === null) {
            $types .= 's';
            $values[] = null;
        } elseif (is_int($value)) {
            $types .= 'i';
            $values[] = $value;
        } else {
            $types .= 's';
            $values[] = (string)$value;
        }
    }
    $sql = 'INSERT INTO `' . $table . '` (' . implode(', ', $quoted) . ') VALUES (' . $placeholders . ')';
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $id = $db->insert_id;
    $stmt->close();

    return (int)$id;
};

$db->begin_transaction();
try {
    $staffId = $insert($db, 'admins', [
        'email' => $staffEmail,
        'email_normalized' => strtolower($staffEmail),
        'first_name' => $staffFirstName,
        'last_name' => $staffLastName,
        'password' => $passwordHash,
        'role' => 'admin',
        'must_change' => 0,
        'online' => 0,
        'totp_enabled' => 0,
    ]);

    $groupId = $insert($db, 'groups', [
        'name' => $groupName,
        'day' => 'ПН',
        'time' => '03:17',
    ]);

    $studentId = $insert($db, 'users', [
        'first_name' => $studentFirstName,
        'last_name' => $studentLastName,
        'birthdate' => '2010-01-01',
        'email' => $studentEmail,
        'email_normalized' => strtolower($studentEmail),
        'password' => $passwordHash,
        'status' => 'Активный',
        'must_change' => 0,
    ]);

    $parentId = $insert($db, 'parents', [
        'email' => $parentEmail,
        'email_normalized' => $parentEmail,
        'first_name' => 'E2E',
        'last_name' => 'Parent ' . $rand,
        'password' => $passwordHash,
        'status' => 'active',
    ]);
    $insert($db, 'parent_student', [
        'parent_id' => $parentId,
        'student_id' => $studentId,
    ]);

    $activeModuleId = $insert($db, 'modules', [
        'name' => $moduleName,
        'description' => 'E2E fixture module (1 lesson)',
        'lessons_count' => 1,
    ]);
    $nextModuleId = $insert($db, 'modules', [
        'name' => $nextModuleName,
        'description' => 'E2E fixture planned next module',
        'lessons_count' => 1,
    ]);

    $activeGroupModuleId = $insert($db, 'group_modules', [
        'group_id' => $groupId,
        'module_id' => $activeModuleId,
        'position' => 1,
        'status' => 'active',
        'started_at' => $now,
    ]);
    $nextGroupModuleId = $insert($db, 'group_modules', [
        'group_id' => $groupId,
        'module_id' => $nextModuleId,
        'position' => 2,
        'status' => 'planned',
    ]);

    $lessonId = $insert($db, 'lessons', [
        'group_module_id' => $activeGroupModuleId,
        'lesson_number' => 1,
        'starts_at' => $lessonStartsAt,
        'ends_at' => $lessonEndsAt,
        'tutor_id' => $staffId,
        'status' => 'scheduled',
    ]);

    $membershipId = $insert($db, 'student_group_memberships', [
        'student_id' => $studentId,
        'group_id' => $groupId,
        'joined_at' => '2020-01-01 00:00:00',
        'left_at' => null,
        'status' => 'active',
    ]);

    $homeworkId = $insert($db, 'homeworks', [
        'lesson_id' => $lessonId,
        'author_id' => $staffId,
        'title' => $homeworkTitle,
        'description' => $homeworkDescription,
        'deadline_at' => $today . ' 23:59:59',
    ]);
    $homeworkAssignmentId = $insert($db, 'homework_assignments', [
        'homework_id' => $homeworkId,
        'student_id' => $studentId,
    ]);

    $onboardStudentId = $insert($db, 'users', [
        'first_name' => $onboardFirstName,
        'last_name' => $onboardLastName,
        'birthdate' => '2011-02-03',
        'email' => $onboardEmail,
        'email_normalized' => strtolower($onboardEmail),
        'password' => $passwordHash,
        'status' => 'Активный',
        'must_change' => 1,
    ]);

    $onboardMembershipId = $insert($db, 'student_group_memberships', [
        'student_id' => $onboardStudentId,
        'group_id' => $groupId,
        'joined_at' => '2020-01-01 00:00:00',
        'left_at' => null,
        'status' => 'active',
    ]);

    $onboardSkipStudentId = $insert($db, 'users', [
        'first_name' => $onboardSkipFirstName,
        'last_name' => $onboardSkipLastName,
        'birthdate' => '2011-03-04',
        'email' => $onboardSkipEmail,
        'email_normalized' => strtolower($onboardSkipEmail),
        'password' => $passwordHash,
        'status' => 'Активный',
        'must_change' => 1,
    ]);

    $onboardSkipMembershipId = $insert($db, 'student_group_memberships', [
        'student_id' => $onboardSkipStudentId,
        'group_id' => $groupId,
        'joined_at' => '2020-01-01 00:00:00',
        'left_at' => null,
        'status' => 'active',
    ]);

    $insert($db, 'admin_group', [
        'admin_id' => $staffId,
        'group_id' => $groupId,
    ]);

    $db->commit();
} catch (Throwable $exception) {
    $db->rollback();
    fwrite(STDERR, 'Seed failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

$payload = [
    'database' => ['host' => $host, 'port' => $port, 'name' => $dbName],
    'env' => [
        'E2E_STAFF_EMAIL' => $staffEmail,
        'E2E_STAFF_PASSWORD' => $plainPassword,
        'E2E_STUDENT_EMAIL' => $studentEmail,
        'E2E_STUDENT_PASSWORD' => $plainPassword,
        'E2E_PARENT_EMAIL' => $parentEmail,
        'E2E_PARENT_PASSWORD' => $plainPassword,
        'E2E_ONBOARD_ID' => (string)$onboardStudentId,
        'E2E_ONBOARD_EMAIL' => $onboardEmail,
        'E2E_ONBOARD_PASSWORD' => $plainPassword,
        'E2E_ONBOARD_NEW_EMAIL' => $onboardNewEmail,
        'E2E_ONBOARD_NAME' => $onboardDisplayName,
        'E2E_ONBOARD_SKIP_ID' => (string)$onboardSkipStudentId,
        'E2E_ONBOARD_SKIP_EMAIL' => $onboardSkipEmail,
        'E2E_ONBOARD_SKIP_PASSWORD' => $plainPassword,
        'E2E_ONBOARD_SKIP_NAME' => $onboardSkipDisplayName,
        'E2E_GROUP_NAME' => $groupName,
        'E2E_STUDENT_NAME' => $studentDisplayName,
        'E2E_MODULE_NAME' => $moduleName,
        'E2E_NEXT_MODULE_NAME' => $nextModuleName,
        'E2E_HOMEWORK_TITLE' => $homeworkTitle,
    ],
    'fixtures' => [
        'prefix' => $rand,
        'created_at' => $now,
        'staff_id' => $staffId,
        'staff_email' => $staffEmail,
        'student_id' => $studentId,
        'student_email' => $studentEmail,
        'parent_id' => $parentId,
        'parent_email' => $parentEmail,
        'group_id' => $groupId,
        'group_name' => $groupName,
        'student_name' => $studentDisplayName,
        'module_id' => $activeModuleId,
        'module_name' => $moduleName,
        'next_module_id' => $nextModuleId,
        'next_module_name' => $nextModuleName,
        'active_group_module_id' => $activeGroupModuleId,
        'next_group_module_id' => $nextGroupModuleId,
        'lesson_id' => $lessonId,
        'membership_id' => $membershipId,
        'onboard_student_id' => $onboardStudentId,
        'onboard_student_email' => $onboardEmail,
        'onboard_new_email' => $onboardNewEmail,
        'onboard_membership_id' => $onboardMembershipId,
        'onboard_student_name' => $onboardDisplayName,
        'onboard_skip_student_id' => $onboardSkipStudentId,
        'onboard_skip_student_email' => $onboardSkipEmail,
        'onboard_skip_membership_id' => $onboardSkipMembershipId,
        'onboard_skip_student_name' => $onboardSkipDisplayName,
        'lesson_date' => $today,
        'homework_id' => $homeworkId,
        'homework_assignment_id' => $homeworkAssignmentId,
        'homework_title' => $homeworkTitle,
    ],
];

$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    fwrite(STDERR, 'Failed to encode seed payload.' . PHP_EOL);
    exit(1);
}

$outDir = dirname($outFile);
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}
if (file_put_contents($outFile, $json . PHP_EOL, LOCK_EX) === false) {
    fwrite(STDERR, 'Failed to write fixture manifest.' . PHP_EOL);
    exit(1);
}

echo $json . PHP_EOL;
