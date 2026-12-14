<?php
/**
 * Reads a student's onboarding-related database state for E2E assertions.
 *
 * Usage:
 *   php KiberOne/e2e/check-student.php --id=123
 *   php KiberOne/e2e/check-student.php --email=e2e_onboard_xxx@example.test
 */
declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
kiberone_env_bootstrap();

$options = getopt('', ['id::', 'email::']);
$id = isset($options['id']) && is_string($options['id']) ? (int)$options['id'] : 0;
$email = isset($options['email']) && is_string($options['email']) ? strtolower(trim($options['email'])) : '';
if ($id <= 0 && $email === '') {
    fwrite(STDERR, 'Usage: php check-student.php --id=<student_id> | --email=<email>' . PHP_EOL);
    exit(2);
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

if ($id > 0) {
    $stmt = $db->prepare('SELECT id, email, email_normalized, must_change, status FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
} else {
    $stmt = $db->prepare(
        'SELECT id, email, email_normalized, must_change, status FROM users '
        . 'WHERE LOWER(email) = ? OR LOWER(email_normalized) = ? LIMIT 1'
    );
    $stmt->bind_param('ss', $email, $email);
}
$stmt->execute();
$result = $stmt->get_result();
$row = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!is_array($row)) {
    echo json_encode(['success' => true, 'found' => false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

$studentId = (int)$row['id'];
$membershipStmt = $db->prepare(
    "SELECT group_id FROM student_group_memberships "
    . "WHERE student_id = ? AND left_at IS NULL AND status = 'active' ORDER BY id DESC LIMIT 1"
);
$membershipStmt->bind_param('i', $studentId);
$membershipStmt->execute();
$membershipResult = $membershipStmt->get_result();
$membershipRow = $membershipResult ? $membershipResult->fetch_assoc() : null;
$membershipStmt->close();

$challengeStmt = $db->prepare(
    "SELECT COUNT(*) AS cnt FROM email_change_challenge WHERE actor_type = 'student' AND actor_id = ?"
);
$challengeStmt->bind_param('i', $studentId);
$challengeStmt->execute();
$challengeResult = $challengeStmt->get_result();
$challengeRow = $challengeResult ? $challengeResult->fetch_assoc() : null;
$challengeStmt->close();

$emailValue = (string)($row['email'] ?? '');
$normalizedEmail = mb_strtolower(trim($emailValue), 'UTF-8');

echo json_encode([
    'success' => true,
    'found' => true,
    'id' => $studentId,
    'email' => $row['email'],
    'email_normalized' => $row['email_normalized'],
    'must_change' => (int)$row['must_change'],
    'status' => $row['status'],
    'email_is_placeholder' => str_ends_with($normalizedEmail, '.local'),
    'active_group_id' => $membershipRow ? (int)$membershipRow['group_id'] : null,
    'email_change_challenges' => $challengeRow ? (int)$challengeRow['cnt'] : 0,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
