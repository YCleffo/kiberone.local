<?php

$config = [
    'components' => [
        'request' => [
            'cookieValidationKey' => getenv('COOKIE_VALIDATION_KEY') ?: '',
        ],
    ],
];

$enableDebugModule = filter_var(getenv('YII_ENABLE_DEBUG_MODULE') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$enableGii         = filter_var(getenv('YII_ENABLE_GII') ?: 'false', FILTER_VALIDATE_BOOLEAN);

if ($enableDebugModule && !YII_ENV_TEST) {
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => \yii\debug\Module::class,
    ];
}

if ($enableGii && !YII_ENV_TEST) {
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => \yii\gii\Module::class,
    ];
}

return $config;
