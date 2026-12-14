<?php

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
            'transport' => ['dsn' => getenv('SMTP_DSN') ?: 'smtp://localhost'],
        ],
    ],
];
