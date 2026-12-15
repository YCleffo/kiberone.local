<?php

$adminPath = parse_url((string)getenv('KIBERONE_ADMIN_BASE_URL'), PHP_URL_PATH);
$adminPath = is_string($adminPath) ? trim($adminPath, '/') : '';

return [
    'components' => [
        'request' => [
            'baseUrl' => $adminPath !== '' ? '/' . $adminPath : '/backend',
            'cookieValidationKey' => getenv('COOKIE_VALIDATION_KEY') ?: '',
        ],
    ],
];
