<?php
// Bootstrap for PHPStan only. This file must not change runtime behaviour.

if (!defined('YII_DEBUG')) {
    define('YII_DEBUG', false);
}

if (!defined('YII_ENV')) {
    define('YII_ENV', 'prod');
}

if (!defined('YII_ENV_PROD')) {
    define('YII_ENV_PROD', true);
}

if (!defined('YII_ENV_DEV')) {
    define('YII_ENV_DEV', false);
}

if (!defined('YII_ENV_TEST')) {
    define('YII_ENV_TEST', false);
}
