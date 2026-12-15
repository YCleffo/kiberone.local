<?php

$runtimeEnvironment = strtolower((string)(getenv('YII_ENV') ?: (defined('YII_ENV') ? YII_ENV : 'dev')));
$isProduction = in_array($runtimeEnvironment, ['prod', 'production'], true);

$frontendUrl = rtrim(trim((string)(getenv('FRONTEND_BASE_URL') ?: 'https://journal-kiber-one.ru')), '/');
$frontendHost = strtolower((string)(parse_url($frontendUrl, PHP_URL_HOST) ?: 'journal-kiber-one.ru'));
$publicDomain = ltrim(strtolower(trim((string)(getenv('KIBERONE_PUBLIC_DOMAIN') ?: $frontendHost))), '.');

$sharedHostingEnv = getenv('KIBERONE_SHARED_HOSTING');
$sharedHosting = $sharedHostingEnv !== false
    ? filter_var($sharedHostingEnv, FILTER_VALIDATE_BOOLEAN)
    : $isProduction;

$apiHost = strtolower(trim((string)(getenv('KIBERONE_API_HOST') ?: $publicDomain)));
$adminBaseUrl = rtrim(trim((string)(getenv('KIBERONE_ADMIN_BASE_URL') ?: ($frontendUrl . '/backend'))), '/');

$boolEnv = static function (string $name, bool $default): bool {
    $value = getenv($name);
    if ($value === false || trim((string)$value) === '') {
        return $default;
    }

    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
};

$cookieDomainEnv = static function (string $name, string $publicDomain): string {
    $value = strtolower(ltrim(trim((string)getenv($name)), '.'));
    if ($value === '') {
        return '';
    }
    if ($value === 'localhost' || str_ends_with($value, '.local') || str_starts_with($value, '127.')) {
        return '';
    }
    if ($publicDomain !== '' && $value !== $publicDomain && !str_ends_with($value, '.' . $publicDomain)) {
        return '';
    }

    return $value;
};

return [
    'adminEmail' => 'admin@example.com',
    'frontendUrlDev' => 'http://kiber-one.local',
    'frontendUrlLocalVite' => 'http://localhost:5173',
    'frontendUrl' => $frontendUrl,
    'app.publicDomain' => $publicDomain,
    'app.sharedHosting' => $sharedHosting,
    'backend.apiHost' => $apiHost !== '' ? $apiHost : $publicDomain,
    'backend.adminBaseUrl' => $adminBaseUrl,
    'backend.sessionCookieDomain' => $cookieDomainEnv('KIBERONE_BACKEND_SESSION_COOKIE_DOMAIN', $publicDomain),
    'backend.sessionCookieSecure' => $boolEnv('KIBERONE_BACKEND_SESSION_COOKIE_SECURE', $isProduction),
    'api.sessionCookieName' => getenv('KIBERONE_API_SESSION_COOKIE_NAME') ?: 'kiberone_api_session',
    'api.sessionCookieDomain' => $cookieDomainEnv('KIBERONE_API_SESSION_COOKIE_DOMAIN', $publicDomain),
    'api.sessionCookieSecure' => $boolEnv('KIBERONE_API_SESSION_COOKIE_SECURE', $isProduction),
    'api.sessionReturnBearer' => $boolEnv(
        'KIBERONE_API_SESSION_RETURN_BEARER',
        !$isProduction && defined('YII_ENV_DEV') && (bool)constant('YII_ENV_DEV')
    ),
    'api.devAllowedOrigins' => getenv('API_DEV_ALLOWED_ORIGINS')
        ? explode(',', (string)getenv('API_DEV_ALLOWED_ORIGINS'))
        : [
            'http://localhost:5173',
            'http://localhost:5180',
            'https://localhost:5180',
            'http://127.0.0.1:5173',
            'http://127.0.0.1:5180',
            'https://127.0.0.1:5180',
            'http://kiberone.local',
            'https://kiberone.local:5180',
            'http://kiberone.local:5180',
            'http://api.kiberone.local',
            'http://admin.kiberone.local',
        ],
];
