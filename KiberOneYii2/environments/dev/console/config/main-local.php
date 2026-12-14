<?php

$config = [];

$enableGii = filter_var(getenv('YII_ENABLE_GII') ?: 'false', FILTER_VALIDATE_BOOLEAN);

if ($enableGii && !YII_ENV_TEST) {
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = 'yii\gii\Module';
}

return $config;
