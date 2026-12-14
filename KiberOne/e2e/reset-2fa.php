<?php
/**
 * Resets 2FA state for one fixture account (used by two-factor.spec.js finally block).
 *
 * Usage:
 *   php KiberOne/e2e/reset-2fa.php --email=e2e_admin_xxx@example.test
 */
declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
kiberone_env_bootstrap();

$options = getopt('', ['email:']);
$email = isset($options['email']) && is_string($options['email']) ? strtolower(trim($options['email'])) : '';
if ($email === '') {
    fwrite(STDERR, "Usage: php reset-2fa.php --email=<email>" . PHP_EOL);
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

$stmt = $db->prepare(
    'UPDATE admins SET totp_enabled = 0, totp_secret = NULL, totp_recovery_codes = NULL, totp_enabled_at = NULL '
    . 'WHERE LOWER(email) = ? OR LOWER(email_normalized) = ?'
);
$stmt->bind_param('ss', $email, $email);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

echo json_encode(['success' => true, 'email' => $email, 'affected' => (int)$affected], JSON_UNESCAPED_UNICODE) . PHP_EOL;
