<?php

declare(strict_types=1);

// Check the configured database, or build and verify a new empty local schema.
$root = dirname(__DIR__);
$database = null;
$status = 0;

function runSchemaCommand(string $root, string $action): int
{
    $process = proc_open([PHP_BINARY, $root . '/yii', $action, '--interactive=0'], [STDIN, STDOUT, STDERR], $pipes, $root, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Unable to run schema verification.');
    return proc_close($process);
}

try {
    if (in_array('--fresh', $argv, true)) {
        require_once $root . '/common/config/env.php';
        kiberone_env_bootstrap();
        require_once $root . '/backend/tests/IsolatedDatabase.php';
        $config = (require $root . '/common/config/main-local.php')['components']['db'];
        $database = new \backend\tests\IsolatedDatabase($config, false);
        $database->activate();
        $status = runSchemaCommand($root, 'migrate');
    }
    if ($status === 0) $status = runSchemaCommand($root, 'project/schema-check');
} finally {
    $database?->close();
}
exit($status);
