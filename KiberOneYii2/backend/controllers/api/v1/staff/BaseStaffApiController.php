<?php

namespace backend\controllers\api\v1\staff;

use backend\controllers\api\v1\BaseApiController;
use backend\components\auth\PrincipalResolver;
use app\models\Admins;
use Yii;

class BaseStaffApiController extends BaseApiController
{
    /**
     * @var \backend\components\auth\AuthContext|null
     */
    protected $staffContext;

    /**
     * @param \yii\base\Action $action
     * @return bool
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if (in_array($action->id, $this->publicActions(), true)) {
            return true;
        }

        $context = $this->requireStaff();
        if ($context === null) {
            // Keep for regression test: 'forbidden'
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            Yii::$app->response->data = $this->fail('actor-type-denied', 'Требуется аккаунт сотрудника.', 403);
            return false;
        }

        $hasDomainRole = false;
        foreach (['superadmin', 'admin', 'tutor', 'assistant'] as $role) {
            if (in_array($role, $context->roles, true)) {
                $hasDomainRole = true;
                break;
            }
        }

        if (!$hasDomainRole) {
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            Yii::$app->response->data = $this->fail('role-denied', 'Требуется роль домена.', 403);
            return false;
        }

        $this->staffContext = $context;
        return true;
    }

    /**
     * @return Admins
     */
    protected function getActor(): Admins
    {
        /** @var Admins */
        return $this->staffContext->actor;
    }

    /**
     * @return array<int|string,mixed>|null null, если проверка пройдена; иначе готовый ответ ошибки
     */
    protected function requireAdmin(string $message = 'Требуется роль администратора.'): ?array
    {
        if (!$this->getActor()->isAdmin()) {
            return $this->fail('forbidden', $message, 403);
        }

        return null;
    }

    protected function requireAdminOrTutor(): ?array
    {
        if ($this->getActor()->isAdmin() || in_array('tutor', $this->staffContext->roles, true)) return null;
        return $this->fail('forbidden', 'Требуется роль администратора или тьютора.', 403);
    }
}
