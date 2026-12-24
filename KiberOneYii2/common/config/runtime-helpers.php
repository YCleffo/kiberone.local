<?php

function kiberone_load_config(string $path, ?callable $fallback = null): array
{
    if (is_file($path)) {
        $config = require $path;
        return is_array($config) ? $config : [];
    }

    if ($fallback === null) {
        return [];
    }

    $config = $fallback();
    return is_array($config) ? $config : [];
}

function kiberone_production_common_local_config(): array
{
    $dsn = getenv('DB_DSN') ?: '';
    $username = getenv('DB_USERNAME') ?: '';
    $password = getenv('DB_PASSWORD');

    if ($dsn === '') {
        $database = getenv('DB_NAME') ?: '';
        if ($database === '') {
            throw new RuntimeException('Set DB_NAME or DB_DSN in the production environment.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s',
            getenv('DB_HOST') ?: 'localhost',
            getenv('DB_PORT') ?: '3306',
            $database
        );
    }
    if ($username === '' || $password === false || $password === '') {
        throw new RuntimeException('Set DB_USERNAME and DB_PASSWORD in the production environment.');
    }

    return [
        'components' => [
            'db' => [
                'class' => \yii\db\Connection::class,
                'dsn' => $dsn,
                'username' => $username,
                'password' => $password,
                'charset' => 'utf8mb4',
                'enableLogging' => false,
                'enableProfiling' => false,
            ],
            'mailer' => [
                'class' => \yii\symfonymailer\Mailer::class,
                'viewPath' => '@common/mail',
                'transport' => ['dsn' => getenv('SMTP_DSN') ?: 'native://default'],
            ],
        ],
    ];
}

function kiberone_production_backend_local_config(): array
{
    $adminUrl = (string)(getenv('KIBERONE_ADMIN_BASE_URL') ?: '');
    $adminPath = parse_url($adminUrl, PHP_URL_PATH);
    // Поддомен админки с путём (например /backend) задаёт baseUrl; при пустом пути
    // приложение живёт в корне, а подпуть detect'ится из SCRIPT_NAME в web/index.php.
    $baseUrl = is_string($adminPath) && trim($adminPath, '/') !== ''
        ? '/' . trim($adminPath, '/')
        : '';

    return [
        'components' => [
            'request' => [
                'baseUrl' => $baseUrl,
                'cookieValidationKey' => getenv('COOKIE_VALIDATION_KEY') ?: '',
            ],
        ],
    ];
}
