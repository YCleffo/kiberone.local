<?php

namespace backend\policies;

use app\models\Admins;
use backend\services\admin\AdminPanelScopeService;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;

final class AdminPanelAccessPolicy
{
    private const DESTRUCTIVE_ACTIONS = ['delete', 'delete-multiple', 'approve', 'reject', 'generate', 'apply', 'rollback'];

    /** @var AdminPanelScopeService */
    private $scope;

    public function __construct(?AdminPanelScopeService $scope = null)
    {
        $this->scope = $scope ?: new AdminPanelScopeService();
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

        if (in_array($controllerId, ['database', 'migrations'], true) && !$actor->isSuperAdmin()) {
            throw new ForbiddenHttpException('Управление базой данных доступно только системному суперадминистратору.');
        }

        $role = $this->scope->role($actor);
        if ($role === 'admin') {
            return;
        }

        throw new ForbiddenHttpException('Доступ в панель управления разрешён только администраторам и суперадминам.');
    }
}
