<?php
$config = [
    'language' => 'ru-RU',
    'sourceLanguage' => 'ru-RU',
    'timeZone' => 'Asia/Yekaterinburg',
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'vendorPath' => dirname(dirname(__DIR__)) . '/vendor',
    'components' => [
        'schemaCache' => [
            'class' => \yii\caching\FileCache::class,
            'cachePath' => dirname(__DIR__) . '/runtime/schema-cache',
        ],
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
    ],
];

if ($testRuntime = getenv('KIBERONE_TEST_RUNTIME_PATH')) {
    $config['runtimePath'] = $testRuntime;
    $config['components']['schemaCache']['cachePath'] = $testRuntime . '/schema-cache';
}

return $config;
