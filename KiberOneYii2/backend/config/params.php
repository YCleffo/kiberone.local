<?php
return [
    'adminEmail' => 'admin@example.com',
    'frontendUrlDev' => 'http://kiber-one.local',
    'frontendUrlLocalVite' => 'http://localhost:5173',
    'frontendUrl' => getenv('FRONTEND_BASE_URL') ?: 'https://journal-kiber-one.ru',
    'app.publicDomain' => getenv('KIBERONE_PUBLIC_DOMAIN') ?: '',
    'app.sharedHosting' => filter_var(getenv('KIBERONE_SHARED_HOSTING'), FILTER_VALIDATE_BOOLEAN),
    'backend.apiHost' => getenv('KIBERONE_API_HOST') ?: 'api.kiberone.local',
    'backend.adminBaseUrl' => getenv('KIBERONE_ADMIN_BASE_URL') ?: 'https://admin.kiberone.local',
    'backend.sessionCookieDomain' => getenv('KIBERONE_BACKEND_SESSION_COOKIE_DOMAIN') ?: 'admin.kiberone.local',
    'backend.sessionCookieSecure' => getenv('KIBERONE_BACKEND_SESSION_COOKIE_SECURE') !== false
        ? filter_var(getenv('KIBERONE_BACKEND_SESSION_COOKIE_SECURE'), FILTER_VALIDATE_BOOLEAN)
        : null,
    'api.sessionCookieName' => getenv('KIBERONE_API_SESSION_COOKIE_NAME') ?: 'kiberone_api_session',
    'api.sessionCookieDomain' => getenv('KIBERONE_API_SESSION_COOKIE_DOMAIN') ?: '',
    'api.sessionCookieSecure' => getenv('KIBERONE_API_SESSION_COOKIE_SECURE') !== false
        ? filter_var(getenv('KIBERONE_API_SESSION_COOKIE_SECURE'), FILTER_VALIDATE_BOOLEAN)
        : null,
    'api.sessionReturnBearer' => getenv('KIBERONE_API_SESSION_RETURN_BEARER') !== false
        ? filter_var(getenv('KIBERONE_API_SESSION_RETURN_BEARER'), FILTER_VALIDATE_BOOLEAN)
        : (defined('YII_ENV_DEV') ? (bool) constant('YII_ENV_DEV') : false),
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