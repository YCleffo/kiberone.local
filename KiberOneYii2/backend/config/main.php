<?php
$loadLocalParams = static function (string $path): array {
    if (!is_file($path)) {
        return [];
    }
    $config = require $path;
    return is_array($config) ? $config : [];
};
$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    $loadLocalParams(__DIR__ . '/../../common/config/params-local.php'),
    require __DIR__ . '/params.php',
    $loadLocalParams(__DIR__ . '/params-local.php')
);

$backendSessionCookieDomain = trim((string)($params['backend.sessionCookieDomain'] ?? ''));
$runtimeEnvironment = strtolower((string)(getenv('YII_ENV') ?: (defined('YII_ENV') ? YII_ENV : 'dev')));
$backendSessionCookieSecure = $params['backend.sessionCookieSecure'] ?? null;
if ($backendSessionCookieSecure === null) {
    $backendSessionCookieSecure = in_array($runtimeEnvironment, ['prod', 'production'], true);
}
$backendSessionCookieParams = [
    'httpOnly' => true,
    'path' => '/',
    'secure' => (bool)$backendSessionCookieSecure,
    'sameSite' => 'Lax',
];
if ($backendSessionCookieDomain !== '') {
    $backendSessionCookieParams['domain'] = $backendSessionCookieDomain;
}

$config = [
    'language' => 'ru-RU',
    'sourceLanguage' => 'en-US',
    'layout' => 'home',
    'defaultRoute' => 'pages/index',
    'id' => 'app-backend',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'backend\controllers',
    'bootstrap' => ['log', 'requestId', \backend\components\RuntimeConfigValidator::class],
    'modules' => [],
    'components' => [
        'assetManager' => [
            'bundles' => [
                'yii\bootstrap5\BootstrapAsset' => [
                    'css' => [],
                ],
                'yii\bootstrap4\BootstrapAsset' => [
                    'css' => [],
                ],
                'yii\bootstrap\BootstrapAsset' => [
                    'css' => [],
                ],
            ],
        ],
        'response' => [
            'class' => 'yii\web\Response',
        ],
        'request' => [
            'baseUrl' => '',
            'csrfParam' => '_csrf-backend',
            'enableCsrfValidation' => true,
            'parsers' => [
                'application/json' => 'yii\web\JsonParser',
            ],
        ],
        'requestId' => [
            'class' => \backend\components\audit\RequestIdProvider::class,
        ],
        'user' => [
            'class' => 'yii\web\User',
            'identityClass' => 'app\models\Admins',
            'enableAutoLogin' => false,
            'identityCookie' => array_merge(['name' => '_userIdentity'], $backendSessionCookieParams),
            'loginUrl' => ['pages/login'],
            'authTimeout' => 1209600, // 14 days
        ],
        'parentUser' => [
            'class' => 'yii\web\User',
            'identityClass' => 'app\models\Parents',
            'enableAutoLogin' => false,
            'identityCookie' => array_merge(['name' => '_parentIdentity'], $backendSessionCookieParams),
            'loginUrl' => null,
            'authTimeout' => 1209600, // 14 days
        ],
        'apiAuthContext' => [
            'class' => \backend\components\auth\CurrentAuthContext::class,
        ],
        'session' => [
            'name' => 'advanced-backend',
            'class' => 'yii\web\Session',
            'timeout' => 1209600, // 14 days
            'cookieParams' => $backendSessionCookieParams,
            'useCookies' => true,
        ],
        'log' => [
            'traceLevel' => 0,
            'targets' => [
                [
                    'class'       => \yii\log\FileTarget::class,
                    'levels'      => ['error', 'warning'],
                    'logVars'     => [],
                    'logFile'     => '@runtime/logs/app.log',
                    'maxFileSize' => 1024 * 2,
                    'maxLogFiles' => 3,
                    'prefix'      => function (): string {
                        return Yii::$app->has('requestId') ? '[req:' . Yii::$app->requestId->get() . ']' : '[req:-]';
                    },
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                // Web routing rules for clean architecture
                'modules' => 'modules/index',
                'modules/<action>' => 'modules/<action>',
                'group-modules' => 'group-modules/index',
                'group-modules/<action>' => 'group-modules/<action>',
                'lessons' => 'lessons/index',
                'lessons/<action>' => 'lessons/<action>',
                'student-group-memberships' => 'student-group-memberships/index',
                'student-group-memberships/<action>' => 'student-group-memberships/<action>',
                'AdminNotifications' => 'admin-notifications/index',
                'AdminNotifications/<action>' => 'admin-notifications/<action>',
                'ParentInvites' => 'parent-invites/index',
                'ParentInvites/<action>' => 'parent-invites/<action>',
                'Homeworks' => 'homeworks/index',
                'Homeworks/<action>' => 'homeworks/<action>',
                'HomeworkSubmissions' => 'homework-submissions/index',
                'HomeworkSubmissions/<action>' => 'homework-submissions/<action>',
                'AdminGroup' => 'admin-group/index',
                'AdminGroup/<action>' => 'admin-group/<action>',
                'AuditEvents' => 'audit-events/index',
                'AuditEvents/<action>' => 'audit-events/<action>',
                'MessageStatus' => 'message-status/index',
                'MessageStatus/<action>' => 'message-status/<action>',
                'ParentStudent' => 'parent-student/index',
                'ParentStudent/<action>' => 'parent-student/<action>',
                'SecurityEvents' => 'security-events/index',
                'SecurityEvents/<action>' => 'security-events/<action>',
                'TrainerNotes' => 'trainer-notes/index',
                'TrainerNotes/<action>' => 'trainer-notes/<action>',
                'POST api/v1/staff/groups/update' => 'api/v1/staff/groups/update',

                'OPTIONS api/v1/<path:.*>' => 'api/v1/auth/options',
                'GET api/v1/health' => 'api/v1/health/index',
                'GET api/v1/openapi.yaml' => 'api/v1/open-api/index',
                'GET api/v1/parents/captcha' => 'api/v1/parent/registration/captcha',
                'POST api/v1/auth/login' => 'api/v1/auth/login',
                'POST api/v1/auth/link-login' => 'api/v1/auth/link-login',
                'POST api/v1/auth/logout' => 'api/v1/auth/logout',
                'POST api/v1/auth/logout-all' => 'api/v1/auth/logout-all',
                'GET api/v1/auth/me' => 'api/v1/auth/me',
                'GET api/v1/auth/sessions' => 'api/v1/auth/sessions',
                'POST api/v1/auth/sessions/revoke-others' => 'api/v1/auth/revoke-other-sessions',
                'DELETE api/v1/auth/sessions/<id:\d+>' => 'api/v1/auth/revoke-session',
                'POST api/v1/auth/restore-password' => 'api/v1/auth/restore-password',
                'POST api/v1/auth/password-reset/confirm' => 'api/v1/auth/confirm-password-reset',
                'GET admin/audit-events' => 'audit-events/index',
                'GET admin/audit-events/create' => 'audit-events/create',
                'POST admin/audit-events/create' => 'audit-events/create',
                'GET admin/audit-events/<id:\d+>' => 'audit-events/view',
                'GET admin/audit-events/<id:\d+>/update' => 'audit-events/update',
                'POST admin/audit-events/<id:\d+>/update' => 'audit-events/update',
                'POST admin/audit-events/<id:\d+>/delete' => 'audit-events/delete',
                'POST admin/audit-events/export' => 'audit-events/export',
                'GET api/v1/staff/audit-events' => 'api/v1/staff/audit-events/index',
                'GET api/v1/staff/audit-events/<id:\d+>' => 'api/v1/staff/audit-events/view',
                'GET admin/security-events' => 'security-events/index',
                'GET admin/security-events/create' => 'security-events/create',
                'POST admin/security-events/create' => 'security-events/create',
                'GET admin/security-events/<id:\d+>' => 'security-events/view',
                'GET admin/security-events/<id:\d+>/update' => 'security-events/update',
                'POST admin/security-events/<id:\d+>/update' => 'security-events/update',
                'POST admin/security-events/<id:\d+>/delete' => 'security-events/delete',

                'POST api/v1/parents/register' => 'api/v1/parent/registration/register',
                'POST api/v1/parents/find-child' => 'api/v1/parent/registration/find-child',
                'GET api/v1/parents/me' => 'api/v1/parent/profile/index',
                'POST api/v1/parents/me/update' => 'api/v1/parent/profile/update',
                'POST api/v1/parents/me/avatar' => 'api/v1/parent/profile/avatar',
                'POST api/v1/parents/me/password' => 'api/v1/parent/profile/password',
                'POST api/v1/parents/me/email-confirmation' => 'api/v1/auth/request-email-change',
                'POST api/v1/parents/me/email' => 'api/v1/auth/confirm-email-change',
                'GET api/v1/parents/me/children' => 'api/v1/parent/children/index',
                'POST api/v1/parents/me/children/attendance' => 'api/v1/parent/children/attendance',
                'POST api/v1/parents/me/children/notes' => 'api/v1/parent/children/notes',
                'GET api/v1/parents/me/children/homeworks' => 'api/v1/parent/homework/index',
                'GET api/v1/parents/me/children/<studentId:\d+>/homeworks' => 'api/v1/parent/homework/index',
                'GET api/v1/parents/me/children/<studentId:\d+>/progress' => 'api/v1/parent/progress/index',
                'GET api/v1/parents/me/children/progress' => 'api/v1/parent/progress/index',

                'GET api/v1/notifications' => 'api/v1/notifications/index',
                'POST api/v1/notifications/read' => 'api/v1/notifications/read',
                'GET api/v1/mafia' => 'api/v1/mafia/index',
                'POST api/v1/mafia/action' => 'api/v1/mafia/action',
                'GET api/v1/cps-results' => 'api/v1/cps-results/index',
                'POST api/v1/cps-results' => 'api/v1/cps-results/save',
                'DELETE api/v1/cps-results/<id:\d+>' => 'api/v1/cps-results/delete',
                'DELETE api/v1/cps-results' => 'api/v1/cps-results/clear',

                'POST api/v1/students/me/update' => 'api/v1/student/profile/update',
                'POST api/v1/students/me/attendance' => 'api/v1/student/profile/attendance',
                'GET api/v1/students/me/typing-results' => 'api/v1/student/typing-results/index',
                'POST api/v1/students/me/typing-results' => 'api/v1/student/typing-results/save',
                'DELETE api/v1/students/me/typing-results/<id:\d+>' => 'api/v1/student/typing-results/delete',
                'DELETE api/v1/students/me/typing-results' => 'api/v1/student/typing-results/clear',
                'POST api/v1/students/me/avatar' => 'api/v1/student/profile/avatar',
                'POST api/v1/students/me/password' => 'api/v1/student/profile/password',
                'POST api/v1/students/me/email-confirmation' => 'api/v1/auth/request-email-change',
                'POST api/v1/students/me/email' => 'api/v1/auth/confirm-email-change',
                'POST api/v1/students/me/settings' => 'api/v1/settings/save',
                'GET api/v1/students/me/settings' => 'api/v1/settings/view',
                'GET api/v1/students/me/homeworks' => 'api/v1/student/homework/index',
                'POST api/v1/students/me/homeworks/submit' => 'api/v1/student/homework/submit',
                'GET api/v1/students/me/progress' => 'api/v1/student/progress/index',

                'GET api/v1/chats' => 'api/v1/chat/chat/index',
                'GET api/v1/chats/calls' => 'api/v1/chat/call/index',
                'POST api/v1/chats/calls' => 'api/v1/chat/call/create',
                'POST api/v1/chats/calls/action' => 'api/v1/chat/call/update',
                'POST api/v1/chats' => 'api/v1/chat/chat/create',
                'POST api/v1/chats/delete' => 'api/v1/chat/chat/delete',
                'POST api/v1/chats/history/clear' => 'api/v1/chat/chat/clear-history',
                'POST api/v1/chats/participants' => 'api/v1/chat/chat/participants',
                'GET api/v1/chats/messages' => 'api/v1/chat/message/index',
                'POST api/v1/chats/messages' => 'api/v1/chat/message/create',
                'GET api/v1/chats/messages/before' => 'api/v1/chat/message/before',
                'GET api/v1/chats/messages/after' => 'api/v1/chat/message/after',
                'GET api/v1/chats/messages/context' => 'api/v1/chat/message/context',
                'PATCH api/v1/chats/messages/<id:\d+>' => 'api/v1/chat/message/update',
                'POST api/v1/chats/messages/update' => 'api/v1/chat/message/update',
                'POST api/v1/chats/messages/delete' => 'api/v1/chat/message/delete',
                'POST api/v1/chats/messages/read' => 'api/v1/chat/message/read',
                'GET api/v1/chats/messages/last' => 'api/v1/chat/message/last',
                'GET api/v1/chats/media/search' => 'api/v1/chat/media/search',
                'POST api/v1/chat-files' => 'api/v1/chat/media/upload',
                'POST api/v1/chat-files/delete' => 'api/v1/chat/media/delete',
                'POST api/v1/chat-icons' => 'api/v1/chat/media/upload-icon',
                'GET api/v1/media/assets/<id:\d+>/download' => 'api/v1/media/download',
                'GET api/v1/chat-users' => 'api/v1/chat/user/index',
                'GET api/v1/chat-users/companion' => 'api/v1/chat/user/companion',
                'GET api/v1/chat-users/<id:\d+>' => 'api/v1/chat/user/profile',
                'GET api/v1/presence/last-visit' => 'api/v1/chat/presence/last-visit',
                'POST api/v1/presence/last-visit' => 'api/v1/chat/presence/update-last-visit',
                'PATCH api/v1/chats/<id:\d+>' => 'api/v1/chat/chat/update',
                'POST api/v1/chats/update' => 'api/v1/chat/chat/update',

                'GET api/v1/staff/groups' => 'api/v1/staff/groups/index',
                'POST api/v1/staff/groups' => 'api/v1/staff/groups/create',
                'PATCH api/v1/staff/groups/<id:\d+>' => 'api/v1/staff/groups/update',
                'POST api/v1/staff/groups/<id:\d+>/update' => 'api/v1/staff/groups/update',
                'DELETE api/v1/staff/groups/<id:\d+>' => 'api/v1/staff/groups/delete',
                'POST api/v1/staff/groups/assign-students' => 'api/v1/staff/groups/assign-students',
                'POST api/v1/staff/groups/transfer-student' => 'api/v1/staff/groups/transfer-student',
                'GET api/v1/staff/groups/<id:\d+>/modules' => 'api/v1/staff/groups/modules',
                'POST api/v1/staff/groups/<id:\d+>/modules' => 'api/v1/staff/groups/assign-module',
                'POST api/v1/staff/groups/<id:\d+>/assign-module' => 'api/v1/staff/groups/assign-module',
                'GET api/v1/staff/groups/<id:\d+>/lessons' => 'api/v1/staff/groups/lessons',
                'POST api/v1/staff/groups/<id:\d+>/lessons' => 'api/v1/staff/groups/create-lesson',
                'POST api/v1/staff/groups/<id:\d+>/create-lesson' => 'api/v1/staff/groups/create-lesson',

                'PATCH api/v1/staff/group-modules/<id:\d+>' => 'api/v1/staff/group-modules/update',
                'POST api/v1/staff/group-modules/<id:\d+>/update' => 'api/v1/staff/group-modules/update',
                'DELETE api/v1/staff/group-modules/<id:\d+>' => 'api/v1/staff/group-modules/delete',
                'POST api/v1/staff/group-modules/<id:\d+>/delete' => 'api/v1/staff/group-modules/delete',
                'POST api/v1/staff/group-modules/delete' => 'api/v1/staff/group-modules/delete',
                'POST api/v1/staff/group-modules/<id:\d+>/activate' => 'api/v1/staff/group-modules/activate',
                'POST api/v1/staff/group-modules/<id:\d+>/complete' => 'api/v1/staff/group-modules/complete',
                'GET api/v1/staff/group-modules/<id:\d+>/lessons' => 'api/v1/staff/group-modules/lessons',
                'POST api/v1/staff/group-modules/<id:\d+>/lessons' => 'api/v1/staff/group-modules/create-lesson',

                'GET api/v1/staff/lessons' => 'api/v1/staff/lessons/index',
                'POST api/v1/staff/lessons' => 'api/v1/staff/lessons/create',
                'GET api/v1/staff/lessons/<id:\d+>' => 'api/v1/staff/lessons/view',
                'PATCH api/v1/staff/lessons/<id:\d+>' => 'api/v1/staff/lessons/update',
                'POST api/v1/staff/lessons/<id:\d+>/update' => 'api/v1/staff/lessons/update',
                'DELETE api/v1/staff/lessons/<id:\d+>' => 'api/v1/staff/lessons/delete',
                'GET api/v1/staff/lessons/<id:\d+>/attendance' => 'api/v1/staff/lessons/attendance',
                'PUT api/v1/staff/lessons/<id:\d+>/attendance' => 'api/v1/staff/lessons/attendance',
                'POST api/v1/staff/lessons/<id:\d+>/attendance' => 'api/v1/staff/lessons/attendance',
                'POST api/v1/staff/lessons/<id:\d+>/homeworks' => 'api/v1/staff/homework/create',
                'PATCH api/v1/staff/lessons/<id:\d+>/reschedule' => 'api/v1/staff/lessons/reschedule',
                'POST api/v1/staff/lessons/<id:\d+>/reschedule' => 'api/v1/staff/lessons/reschedule',
                'POST api/v1/staff/lessons/reschedule' => 'api/v1/staff/lessons/reschedule',
                'POST api/v1/staff/lessons/cancel-batch' => 'api/v1/staff/lessons/cancel-batch',

                'POST api/v1/staff/students/transfer' => 'api/v1/staff/users/transfer',
                'POST api/v1/staff/students/<id:\d+>/transfer' => 'api/v1/staff/users/transfer',
                'GET api/v1/staff/users' => 'api/v1/staff/users/index',
                'POST api/v1/staff/students' => 'api/v1/staff/users/create',
                'POST api/v1/staff/users' => 'api/v1/staff/users/create',
                'PATCH api/v1/staff/students/<id:\d+>' => 'api/v1/staff/users/update',
                'POST api/v1/staff/students/<id:\d+>/update' => 'api/v1/staff/users/update',
                'POST api/v1/staff/students/update' => 'api/v1/staff/users/update',
                'POST api/v1/staff/users/update' => 'api/v1/staff/users/update',
                'DELETE api/v1/staff/students/<id:\d+>' => 'api/v1/staff/users/delete',
                'DELETE api/v1/staff/students/delete' => 'api/v1/staff/users/delete',
                'POST api/v1/staff/students/generate-invite' => 'api/v1/staff/users/generate-invite',
                'POST api/v1/staff/students/login-link' => 'api/v1/staff/users/student-login-link',
                'POST api/v1/staff/me/update' => 'api/v1/staff/profile/update',
                'POST api/v1/staff/me/avatar' => 'api/v1/staff/profile/avatar',
                'POST api/v1/staff/me/password' => 'api/v1/staff/profile/password',
                'POST api/v1/staff/me/email-confirmation' => 'api/v1/auth/request-email-change',
                'POST api/v1/staff/me/email' => 'api/v1/auth/confirm-email-change',
                'POST api/v1/staff/me/settings' => 'api/v1/settings/save',
                'GET api/v1/staff/me/settings' => 'api/v1/settings/view',
                'POST api/v1/me/settings' => 'api/v1/settings/save',
                'GET api/v1/me/settings' => 'api/v1/settings/view',
                'GET api/v1/staff/me/2fa/status' => 'api/v1/staff/two-factor/status',
                'POST api/v1/staff/me/2fa/setup' => 'api/v1/staff/two-factor/setup',
                'POST api/v1/staff/me/2fa/confirm' => 'api/v1/staff/two-factor/confirm',
                'POST api/v1/staff/me/2fa/disable' => 'api/v1/staff/two-factor/disable',
                'POST api/v1/staff/users/groups' => 'api/v1/staff/users/groups',
                'POST api/v1/staff/users/role' => 'api/v1/staff/users/role',
                'GET api/v1/staff/users/staff-list' => 'api/v1/staff/users/staff-list',
                'GET api/v1/staff/users/<id:\d+>/profile' => 'api/v1/staff/users/staff-profile',
                'POST api/v1/staff/users/update-staff' => 'api/v1/staff/users/update-staff',
            'DELETE api/v1/staff/users/delete-staff' => 'api/v1/staff/users/delete-staff',
            'DELETE api/v1/staff/users/<id:\d+>' => 'api/v1/staff/users/delete-staff',
                'POST api/v1/staff/users/reset-staff-password' => 'api/v1/staff/users/reset-staff-password',
                'POST api/v1/staff/users/reset-password' => 'api/v1/staff/users/reset-password',
                'POST api/v1/staff/users/create-staff' => 'api/v1/staff/users/create-staff',
                'GET api/v1/staff/parents' => 'api/v1/staff/parents/index',
                'POST api/v1/staff/parents' => 'api/v1/staff/parents/create',
                'POST api/v1/staff/parents/delete' => 'api/v1/staff/parents/delete',
                'GET api/v1/staff/parents/<id:\d+>' => 'api/v1/staff/parents/view',
                'PATCH api/v1/staff/parents/<id:\d+>' => 'api/v1/staff/parents/update',
                'POST api/v1/staff/parents/<id:\d+>/update' => 'api/v1/staff/parents/update',
                'DELETE api/v1/staff/parents/<id:\d+>' => 'api/v1/staff/parents/delete',
                'POST api/v1/staff/parents/<id:\d+>/delete' => 'api/v1/staff/parents/delete',
                'POST api/v1/staff/parents/<id:\d+>/status' => 'api/v1/staff/parents/status',
                'POST api/v1/staff/parents/<id:\d+>/students' => 'api/v1/staff/parents/students',
                'DELETE api/v1/staff/parents/<id:\d+>/students/<studentId:\d+>' => 'api/v1/staff/parents/unlink-student',
                'POST api/v1/staff/parents/<id:\d+>/students/<studentId:\d+>/delete' => 'api/v1/staff/parents/unlink-student',
                'GET api/v1/staff/parent-invites' => 'api/v1/staff/parent-invites/index',
                'DELETE api/v1/staff/parent-invites/<id:\d+>' => 'api/v1/staff/parent-invites/delete',
                'POST api/v1/staff/parent-invites/delete' => 'api/v1/staff/parent-invites/delete',
                'GET api/v1/staff/parent-invites/<id:\d+>' => 'api/v1/staff/parent-invites/view',
                'POST api/v1/staff/parent-invites/<id:\d+>/revoke' => 'api/v1/staff/parent-invites/revoke',
                'GET api/v1/staff/notifications' => 'api/v1/staff/notifications/index',
                'POST api/v1/staff/notifications/read' => 'api/v1/staff/notifications/read',

                'GET api/v1/staff/modules' => 'api/v1/staff/modules/index',
                'POST api/v1/staff/modules' => 'api/v1/staff/modules/create',
                'PATCH api/v1/staff/modules/<id:\d+>' => 'api/v1/staff/modules/update',
                'POST api/v1/staff/modules/<id:\d+>/update' => 'api/v1/staff/modules/update',
                'DELETE api/v1/staff/modules/<id:\d+>' => 'api/v1/staff/modules/delete',
                'POST api/v1/staff/modules/update' => 'api/v1/staff/modules/update',
                'POST api/v1/staff/modules/delete' => 'api/v1/staff/modules/delete',

                'GET api/v1/staff/tasks' => 'api/v1/staff/tasks/load',
                'POST api/v1/staff/tasks/load' => 'api/v1/staff/tasks/load',
                'DELETE api/v1/staff/tasks/delete' => 'api/v1/staff/tasks/delete',
                'POST api/v1/staff/tasks/update' => 'api/v1/staff/tasks/update',
                'POST api/v1/staff/tasks' => 'api/v1/staff/tasks/create',
                'DELETE api/v1/staff/tasks/<id:\d+>' => 'api/v1/staff/tasks/delete',
                'PATCH api/v1/staff/tasks/<id:\d+>' => 'api/v1/staff/tasks/update',
                'POST api/v1/staff/tasks/<id:\d+>/update' => 'api/v1/staff/tasks/update',
                'GET api/v1/staff/tasks/birthdays' => 'api/v1/staff/tasks/birthdays',

                'GET api/v1/staff/attendance' => 'api/v1/staff/attendance/index',
                'GET api/v1/staff/attendance/by-date' => 'api/v1/staff/attendance/by-date',
                'POST api/v1/staff/attendance' => 'api/v1/staff/attendance/index',
                'DELETE api/v1/staff/attendance/<id:\d+>' => 'api/v1/staff/attendance/delete',
                'POST api/v1/staff/attendance/delete' => 'api/v1/staff/attendance/delete',
                'POST api/v1/staff/attendance/restorative' => 'api/v1/staff/attendance/restorative',
                'POST api/v1/staff/attendance/records' => 'api/v1/staff/attendance/records',
                'POST api/v1/staff/attendance/records/select' => 'api/v1/staff/attendance/records-select',
                'POST api/v1/staff/admin-groups' => 'api/v1/staff/attendance/admin-groups',
                'GET api/v1/staff/trainers' => 'api/v1/staff/attendance/trainers',
                'POST api/v1/staff/trainers' => 'api/v1/staff/trainers/create',
                'DELETE api/v1/staff/trainers/<id:\d+>' => 'api/v1/staff/trainers/delete',
                'POST api/v1/staff/trainers/delete' => 'api/v1/staff/trainers/delete',
                'GET api/v1/staff/trainers/<id:\d+>' => 'api/v1/staff/trainers/view',
                'PATCH api/v1/staff/trainers/<id:\d+>' => 'api/v1/staff/trainers/update',
                'POST api/v1/staff/trainers/<id:\d+>/update' => 'api/v1/staff/trainers/update',
                'GET api/v1/staff/trainer-notes' => 'api/v1/staff/trainer-notes/index',
                'POST api/v1/staff/trainer-notes' => 'api/v1/staff/trainer-notes/create',
                'DELETE api/v1/staff/trainer-notes/<id:\d+>' => 'api/v1/staff/trainer-notes/delete',
                'POST api/v1/staff/trainer-notes/delete' => 'api/v1/staff/trainer-notes/delete',
                'PATCH api/v1/staff/trainer-notes/<id:\d+>' => 'api/v1/staff/trainer-notes/update',
                'POST api/v1/staff/trainer-notes/<id:\d+>/update' => 'api/v1/staff/trainer-notes/update',
                'GET api/v1/staff/search' => 'api/v1/staff/search/index',
                'GET api/v1/staff/reports' => 'api/v1/staff/reports/index',
                'GET api/v1/staff/bulk/students/export' => 'api/v1/staff/bulk/export-students',
                'GET api/v1/staff/bulk/groups/export' => 'api/v1/staff/bulk/export-groups',
                'POST api/v1/staff/bulk/students/import' => 'api/v1/staff/bulk/import-students',
                'POST api/v1/staff/bulk/groups/import' => 'api/v1/staff/bulk/import-groups',
                'POST api/v1/staff/bulk/reset-passwords' => 'api/v1/staff/bulk/reset-passwords',

                'GET api/v1/staff/homeworks' => 'api/v1/staff/homework/index',
                'GET api/v1/staff/homework' => 'api/v1/staff/homework/index',
                'POST api/v1/staff/homeworks' => 'api/v1/staff/homework/create',
                'POST api/v1/staff/homework' => 'api/v1/staff/homework/create',
                'POST api/v1/staff/homeworks/create' => 'api/v1/staff/homework/create',
                'POST api/v1/staff/homework/create' => 'api/v1/staff/homework/create',
                'GET api/v1/staff/homeworks/<id:\d+>' => 'api/v1/staff/homework/view',
                'PATCH api/v1/staff/homeworks/<id:\d+>' => 'api/v1/staff/homework/update',
                'POST api/v1/staff/homeworks/<id:\d+>/update' => 'api/v1/staff/homework/update',
                'DELETE api/v1/staff/homework-submissions/<id:\d+>' => 'api/v1/staff/homework/delete-submission',
                'POST api/v1/staff/homework-submissions/<id:\d+>/delete' => 'api/v1/staff/homework/delete-submission',
                'POST api/v1/staff/homework-submissions/delete' => 'api/v1/staff/homework/delete-submission',
                'DELETE api/v1/staff/homeworks/<id:\d+>' => 'api/v1/staff/homework/delete',
                'DELETE api/v1/staff/homeworks' => 'api/v1/staff/homework/delete',
                'DELETE api/v1/staff/homework' => 'api/v1/staff/homework/delete',
                'DELETE api/v1/staff/homeworks/delete' => 'api/v1/staff/homework/delete',
                'DELETE api/v1/staff/homework/delete' => 'api/v1/staff/homework/delete',
                'POST api/v1/staff/homeworks/delete' => 'api/v1/staff/homework/delete',
                'POST api/v1/staff/homework/delete' => 'api/v1/staff/homework/delete',
                'GET api/v1/staff/homeworks/<id:\d+>/submissions' => 'api/v1/staff/homework/submissions',
                'GET api/v1/staff/homework/<id:\d+>/submissions' => 'api/v1/staff/homework/submissions',
                'GET api/v1/staff/homeworks/submissions' => 'api/v1/staff/homework/submissions',
                'GET api/v1/staff/homework/submissions' => 'api/v1/staff/homework/submissions',
                'POST api/v1/staff/homeworks/submissions/grade' => 'api/v1/staff/homework/grade',
                'POST api/v1/staff/homework/submissions/grade' => 'api/v1/staff/homework/grade',
                'POST api/v1/staff/homeworks/grade' => 'api/v1/staff/homework/grade',
                'POST api/v1/staff/homework/grade' => 'api/v1/staff/homework/grade',
                'POST api/v1/staff/homework-submissions/<id:\d+>/grade' => 'api/v1/staff/homework/grade',
                'PATCH api/v1/staff/homework-submissions/<id:\d+>' => 'api/v1/staff/homework/grade',
                'POST api/v1/staff/homework-submissions/<id:\d+>' => 'api/v1/staff/homework/grade',
                'POST api/v1/students/me/homework-assignments/<id:\d+>/submission' => 'api/v1/student/homework/submit',
            ],
        ],
        'mailer' => [
            'class' => \yii\symfonymailer\Mailer::class,
            'viewPath' => '@common/mail',
            'transport' => [
                'scheme' => 'smtp',
                'host' => getenv('SMTP_HOST') ?: 'localhost',
                'username' => getenv('SMTP_USERNAME') ?: null,
                'password' => getenv('SMTP_PASSWORD') ?: null,
                'port' => (int) (getenv('SMTP_PORT') ?: 587),
                'encryption' => getenv('SMTP_ENCRYPTION') ?: null,
            ],
            'useFileTransport' => filter_var(getenv('SMTP_USE_FILE_TRANSPORT') ?: false, FILTER_VALIDATE_BOOLEAN),
        ],
    ],
    'on beforeRequest' => static function (): void {
        $request = Yii::$app->request;
        $path = trim((string) $request->pathInfo, '/');
        $routeFromQuery = trim((string) $request->get('r', ''), '/');
        $isApiPath = (bool) preg_match('~^api(/|$)~', $path);
        $isApiQueryRoute = (bool) preg_match('~^api(/|$)~', $routeFromQuery);
        $isApiRequest = $isApiPath || $isApiQueryRoute;

        if ($isApiRequest && ($request->isPost || $request->isPut || $request->isPatch)) {
            $bodyParams = $request->getBodyParams();
            if (is_array($bodyParams) && isset($bodyParams['encrypted'], $bodyParams['iv'], $bodyParams['ciphertext'])) {
                Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
                Yii::$app->response->setStatusCode(400);
                Yii::$app->response->data = [
                    'success' => false,
                    'error' => [
                        'code' => 'legacy_encryption_disabled',
                        'message' => 'Legacy encrypted API payloads are no longer supported. Send canonical JSON over HTTPS.',
                        'fields' => [],
                    ],
                ];
                Yii::$app->response->send();
                Yii::$app->end();
            }
        }

        $host = strtolower((string) $request->hostName);
        $apiHost = strtolower(trim((string)(Yii::$app->params['backend.apiHost'] ?? '')));
        $adminBaseUrl = rtrim((string)(Yii::$app->params['backend.adminBaseUrl'] ?? ''), '/');

        if ((Yii::$app->params['app.sharedHosting'] ?? false)
            || $apiHost === '' || $adminBaseUrl === '' || $host !== $apiHost) {
            return;
        }

        if ($path === '' || ($path === 'index.php' && $routeFromQuery === '')) {
            Yii::$app->response
                ->redirect($adminBaseUrl . '/pages/login', 302)
                ->send();
            Yii::$app->end();
        }

        if ($isApiPath || $isApiQueryRoute) {
            return;
        }

        $accept = (string) $request->headers->get('Accept', '');
        if ($request->isGet && str_contains($accept, 'text/html')) {
            $target = $adminBaseUrl . '/' . ltrim($path, '/');
            $queryString = (string) $request->queryString;
            if ($queryString !== '') {
                $target .= '?' . $queryString;
            }
            Yii::$app->response->redirect($target, 302)->send();
            Yii::$app->end();
        }

        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        Yii::$app->response->statusCode = 404;
        Yii::$app->response->data = [
            'status' => 'error',
            'message' => 'На ' . $apiHost . ' доступны только /api/v1/* endpoints.',
        ];
        Yii::$app->response->send();
        Yii::$app->end();
    },

    'params' => $params,
];
return $config;

