<?php

declare(strict_types=1);

require_once __DIR__ . '/../../KiberOneYii2/common/config/env.php';
require_once __DIR__ . '/test-database.php';
kiberone_env_bootstrap();

$dsn = (string)getenv('DB_DSN');
if (getenv('E2E_ISOLATED_DB') !== '1' || !preg_match('/(?:^|;)dbname=([^;]+)/i', $dsn, $database)) {
    throw new RuntimeException('Virtual chat fixtures require an isolated E2E database.');
}
assertIsolatedTestDatabase($database[1]);
preg_match('/host=([^;]+)/i', $dsn, $host);
preg_match('/port=(\d+)/i', $dsn, $port);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(
    $host[1] ?? '127.0.1.31',
    getenv('DB_USERNAME') ?: 'root',
    (string)getenv('DB_PASSWORD'),
    $database[1],
    (int)($port[1] ?? 3306)
);
$db->set_charset('utf8mb4');
$chatId = (int)($argv[1] ?? 0);
$seedId = (int)($argv[2] ?? 0);
$count = (int)($argv[3] ?? 180);
if ($count < 180 || $count > 800) {
    throw new RuntimeException('Unexpected history fixture size.');
}
$guard = $db->prepare("SELECT m.id FROM message m JOIN chat c ON c.id = m.chat_id
    WHERE m.id = ? AND m.chat_id = ? AND c.title = 'E2E virtual chat'");
$guard->bind_param('ii', $seedId, $chatId);
$guard->execute();
if (!$guard->get_result()->fetch_row()) {
    throw new RuntimeException('Expected virtual chat fixture.');
}
$insert = $db->prepare("INSERT INTO message (chat_id, sender_id, sender_type, sender_principal_id, encrypted_text, type, created_at)
    SELECT chat_id, sender_id, sender_type, sender_principal_id, ?, 'text', ? FROM message WHERE id = ?");
$db->begin_transaction();
try {
    $quoteId = null;
    $firstDay = new DateTimeImmutable('2026-12-16');
    if ($count > 180) $firstDay = $firstDay->modify('-' . intdiv($count, 60) . ' days');
    $firstDate = $firstDay->setTime(10, 1)->format('Y-m-d H:i:s');
    $update = $db->prepare('UPDATE message SET created_at = ? WHERE id = ?');
    $update->bind_param('si', $firstDate, $seedId);
    $update->execute();
    for ($index = 2; $index <= $count; $index++) {
        $text = sprintf('E2E virtual message %03d', $index);
        if ($index % 5 === 0) $text .= str_repeat(' variable height content', 15);
        if ($count > 180 && $index === $count) {
            $text = json_encode([
                'kind' => 'kiberone.chat.message.v1',
                'text' => $text,
                'reply_to' => ['id' => $quoteId, 'chat_id' => $chatId, 'author' => 'E2E', 'text' => 'К первой странице'],
                'forwarded_from' => null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $date = $firstDay->modify('+' . intdiv($index, 60) . ' days')->setTime(10, $index % 60)->format('Y-m-d H:i:s');
        $insert->bind_param('ssi', $text, $date, $seedId);
        $insert->execute();
        if ($index === 5) $quoteId = $db->insert_id;
    }
    $db->commit();
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
