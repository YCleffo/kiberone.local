<?php

declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
require_once __DIR__ . '/test-database.php';
kiberone_env_bootstrap();

$dsn = (string)getenv('DB_DSN');
if (!preg_match('/(?:^|;)dbname=([^;]+)/i', $dsn, $database)) {
    throw new RuntimeException('Set DB_DSN to the migrated test database.');
}
assertIsolatedTestDatabase($database[1]);
preg_match('/host=([^;]+)/i', $dsn, $host);
preg_match('/port=(\d+)/i', $dsn, $port);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(
    $host[1] ?? '127.0.0.1',
    getenv('DB_USERNAME') ?: 'root',
    (string)getenv('DB_PASSWORD'),
    $database[1],
    (int)($port[1] ?? 3306)
);
assertTestDatabaseEmpty($db);
echo 'All application tables are empty in ' . $database[1] . PHP_EOL;
