<?php

$root = dirname(__DIR__, 2);

require $root . '/vendor/autoload.php';
require $root . '/vendor/yiisoft/yii2/Yii.php';

Yii::setAlias('@backend', dirname(__DIR__));
Yii::setAlias('@app', dirname(__DIR__));
Yii::setAlias('@common', dirname(__DIR__, 2) . '/common');
Yii::setAlias('@console', dirname(__DIR__, 2) . '/console');

$envFile = dirname(__DIR__, 2) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '') {
            if (getenv($key) !== false && getenv($key) !== '') {
                continue;
            }
            putenv("$key=$value");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

require_once __DIR__ . '/IsolatedDatabase.php';
$databaseConfig = (require $root . '/common/config/main-local.php')['components']['db'];
$testDatabase = new \backend\tests\IsolatedDatabase($databaseConfig);
$testDatabase->activate();

