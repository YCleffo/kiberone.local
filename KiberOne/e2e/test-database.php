<?php

declare(strict_types=1);

/**
 * An isolated test database has no application records before seeding or
 * after cleanup. Migration history is the sole persistent table.
 */
function assertIsolatedTestDatabase(string $database): void
{
    if (!preg_match('/(?:^|_)test(?:_|$)/i', $database)) {
        throw new RuntimeException('E2E_ISOLATED_DB requires a dedicated test database.');
    }
}

function assertTestDatabaseEmpty(mysqli $db): void
{
    $remaining = [];
    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetch_all(MYSQLI_NUM);
    foreach ($tables as [$table]) {
        if ($table === 'migration') {
            continue;
        }
        $quoted = str_replace('`', '``', $table);
        $count = (int)$db->query("SELECT COUNT(*) FROM `{$quoted}`")->fetch_row()[0];
        if ($count !== 0) {
            $remaining[$table] = $count;
        }
    }
    if ($remaining !== []) {
        throw new RuntimeException('Test database is not empty: ' . json_encode($remaining));
    }
}
