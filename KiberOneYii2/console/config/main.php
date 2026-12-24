<?php

$loadLocalParams = static function (string $path): array {
    if (!is_file($path)) {
        return [];
    }
    $config = require $path;
    return is_array($config) ? $config : [];
};
$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    $loadLocalParams(__DIR__ . '/../../common/config/params-local.php'),
    $loadLocalParams(__DIR__ . '/params-local.php')
);

return [
    'id' => 'app-console',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'controllerNamespace' => 'console\controllers',
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'controllerMap' => [
        'fixture' => [
            'class' => \yii\console\controllers\FixtureController::class,
            'namespace' => 'common\fixtures',
          ],
        'migrate' => [
            'class' => \console\controllers\MigrateController::class,
        ],
    ],
    'components' => [
        'db' => [
            'enableSchemaCache' => true,
            'schemaCacheDuration' => 60,
            'schemaCache' => 'schemaCache',
        ],
        'log' => [
            'targets' => [
                [
                    'class' => \yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                    'logVars' => [],
                    'maxFileSize' => 1024 * 2,
                    'maxLogFiles' => 3,
                ],
            ],
        ],
    ],
    'params' => $params,
];
