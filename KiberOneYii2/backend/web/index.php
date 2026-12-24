<?php

if (PHP_SAPI === 'cli-server') {
    $_SERVER['SCRIPT_FILENAME'] = __FILE__;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
}

require_once __DIR__ . '/../../common/config/env.php';
kiberone_env_bootstrap();

// PHP не должен удалять файлы сессий раньше таймаута сессии Yii (14 дней):
// иначе сессия «режется» через gc_maxlifetime по умолчанию (24 мин).
@ini_set('session.gc_maxlifetime', '1209600');

require __DIR__ . '/../config/bootstrap.php';

$debug = filter_var(getenv('YII_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$env   = getenv('YII_ENV') ?: 'prod';

defined('YII_DEBUG') or define('YII_DEBUG', $debug);
defined('YII_ENV')   or define('YII_ENV', $env);


require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../../common/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../../common/config/main.php',
    kiberone_load_config(__DIR__ . '/../../common/config/main-local.php', 'kiberone_production_common_local_config'),
    require __DIR__ . '/../config/main.php',
    kiberone_load_config(__DIR__ . '/../config/main-local.php', 'kiberone_production_backend_local_config')
);

if (isset($config['components']['request']) && is_array($config['components']['request'])) {
    $configuredBaseUrl = trim((string)($config['components']['request']['baseUrl'] ?? ''), '/');
    if ($configuredBaseUrl === '') {
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        if (preg_match('~^/(.+)/index\.php$~', $scriptName, $matches)) {
            $config['components']['request']['baseUrl'] = '/' . trim($matches[1], '/');
        }
    }
}

(new yii\web\Application($config))->run();
