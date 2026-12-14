<?php

$adminPath = parse_url((string)getenv('KIBERONE_ADMIN_BASE_URL'), PHP_URL_PATH);

return [
    'components' => [
        'request' => [
            'baseUrl' => rtrim((string)$adminPath, '/'),
            'cookieValidationKey' => getenv('COOKIE_VALIDATION_KEY') ?: '',
        ],
    ],
];
