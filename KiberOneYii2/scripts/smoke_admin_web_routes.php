<?php

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../backend/web/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'admin.kiberone.local';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../common/config/bootstrap.php';
require __DIR__ . '/../backend/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../common/config/main.php',
    require __DIR__ . '/../common/config/main-local.php',
    require __DIR__ . '/../backend/config/main.php',
    require __DIR__ . '/../backend/config/main-local.php'
);

$app = new yii\web\Application($config);
$admin = app\models\Admins::findOne(1);
if (!$admin) {
    fwrite(STDERR, "Admin #1 not found\n");
    exit(1);
}
Yii::$app->user->setIdentity($admin);

$routes = [
    'pages/index',
    'pages/settings',
    'migrations/index',
    'database/index',
    'admins/index',
    'admins/create',
    'users/index',
    'users/create',
    'groups/index',
    'groups/create',
    'student-group-memberships/index',
    'lessons/index',
    'modules/index',
    'modules/create',
    'attendance/index',
    'attendance/create',
    'homeworks/index',
    'homeworks/create',
    'homework-submissions/index',
    'homework-submissions/create',
    'parent-invites/index',
    'parent-invites/create',
    'parents/index',
    'parents/create',
    'parent-student/index',
    'parent-student/create',
    'admin-notifications/index',
    'admin-notifications/create',
    'admin-group/index',
    'admin-group/create',
    'message/index',
    'message/create',
    'message-status/index',
    'message-status/create',
    'chat/index',
    'chat/create',
    'audit-events/index',
    'security-events/index',
    'typing-records/index',
    'typing-records/create',
    'trainers/index',
    'trainers/create',
    'trainer-notes/index',
    'trainer-notes/create',
    'tasks/index',
    'tasks/create',
];

$failed = false;
foreach ($routes as $route) {
    $_SERVER['REQUEST_URI'] = '/' . $route;
    Yii::$app->requestedRoute = null;
    Yii::$app->requestedAction = null;
    Yii::$app->controller = null;
    Yii::$app->response->clear();
    Yii::$app->request->setQueryParams([]);

    try {
        $result = Yii::$app->runAction($route);
        echo "OK   {$route} " . strlen((string)$result) . " bytes\n";
    } catch (Throwable $e) {
        $failed = true;
        echo "FAIL {$route} " . get_class($e) . ': ' . $e->getMessage() . "\n";
    }
}

exit($failed ? 1 : 0);
