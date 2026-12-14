<?php

namespace backend\policies;

use app\models\Admins;
use backend\services\admin\AdminPanelObjectResolver;
use backend\services\admin\AdminPanelScopeService;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;

final class AdminPanelAccessPolicy
{
    private const WRITE_ACTIONS = ['create', 'update', 'delete', 'delete-multiple', 'approve', 'reject', 'generate', 'change-password', 'issue-temporary-password'];
    private const DESTRUCTIVE_ACTIONS = ['delete', 'delete-multiple', 'approve', 'reject', 'generate'];

    private const ADMIN_ONLY_CONTROLLERS = [
        'admins',
        'admin-group',
        'parent-invites',
        'parents',
        'parent-student',
        'security-events',
        'audit-events',
        'chat',
        'message',
        'message-status',
    ];

    private const ACTION_MATRIX = [
        'tutor' => [
            'groups' => ['index', 'view', 'get-groups'],
            'users' => ['index', 'view', 'ajax-info', 'create', 'update'],
            'attendance' => ['index', 'view', 'create', 'update'],
            'homeworks' => ['index', 'view', 'create', 'update'],
            'homework-submissions' => ['index', 'view', 'update'],
            'trainer-notes' => ['index', 'view', 'create', 'update'],
            'tasks' => ['index', 'view', 'create', 'update'],
            'trainers' => ['index', 'view'],
            'modules' => ['index', 'view', 'create', 'update'],
            'group-modules' => ['index', 'view', 'create', 'update'],
            'lessons' => ['index', 'view', 'create', 'update'],
            'student-group-memberships' => ['index', 'view', 'create', 'update'],
            'admin-notifications' => ['index', 'view'],
            'pages' => ['index', 'settings', 'save-settings', 'logout'],
        ],
        'assistant' => [
            'groups' => ['index', 'view'],
            'users' => ['index', 'view', 'ajax-info'],
            'attendance' => ['index', 'view'],
            'homeworks' => ['index', 'view'],
            'homework-submissions' => ['index', 'view'],
            'trainer-notes' => ['index', 'view'],
            'tasks' => ['index', 'view'],
            'trainers' => ['index', 'view'],
            'modules' => ['index', 'view'],
            'group-modules' => ['index', 'view'],
            'lessons' => ['index', 'view'],
            'student-group-memberships' => ['index', 'view'],
            'admin-notifications' => ['index', 'view'],
            'pages' => ['index', 'settings', 'save-settings', 'logout'],
        ],
    ];

    /** @var AdminPanelScopeService */
    private $scope;

    /** @var AdminPanelObjectResolver */
    private $resolver;

    public function __construct(?AdminPanelScopeService $scope = null, ?AdminPanelObjectResolver $resolver = null)
    {
        $this->resolver = $resolver ?: new AdminPanelObjectResolver();
        $this->scope = $scope ?: new AdminPanelScopeService($this->resolver);
    }

    public function isRouteAllowed(Admins $actor, string $controllerId, string $actionId = 'index', array $routeParams = []): bool
    {
        try {
            $this->assertRouteAllowed($actor, $controllerId, $actionId, $routeParams);
            return true;
        } catch (\Throwable $exception) {
            return false;
        }
    }

    public function assertRouteAllowed(Admins $actor, string $controllerId, string $actionId, array $routeParams = []): void
    {
        if (in_array($actionId, self::DESTRUCTIVE_ACTIONS, true) && !Yii::$app->request->isPost) {
            throw new MethodNotAllowedHttpException('Метод не разрешён.');
        }

        if ($controllerId === 'pages' && $actionId === 'logout') {
            return;
        }

        $role = $this->scope->role($actor);
        if ($role === 'admin') {
            return;
        }

        if (!in_array($role, ['tutor', 'assistant'], true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if (in_array($controllerId, self::ADMIN_ONLY_CONTROLLERS, true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        $allowedActions = self::ACTION_MATRIX[$role][$controllerId] ?? null;
        if ($allowedActions === null || !in_array($actionId, $allowedActions, true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if ($role === 'assistant' && in_array($actionId, self::WRITE_ACTIONS, true)) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if (isset($routeParams['id']) || (isset($routeParams['admin_id']) && isset($routeParams['group_id']))) {
            $model = $this->resolver->resolve($controllerId, $routeParams);
            if ($model !== null) {
                $ability = in_array($actionId, self::WRITE_ACTIONS, true) ? 'write' : 'read';
                $this->scope->assertObjectAllowed($actor, $controllerId, $model, $ability);
            }
        }
    }
}
