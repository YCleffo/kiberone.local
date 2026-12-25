<?php

namespace backend\controllers\api\v1\staff;

use backend\services\audit\AuditEventsQueryService;
use Yii;

class AuditEventsController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $forbidden = $this->requireAdmin('Доступ запрещён. Требуются права администратора.');
        if ($forbidden !== null) {
            return $forbidden;
        }

        return $this->serviceResult((new AuditEventsQueryService())->listEvents((array)Yii::$app->request->get()));
    }

    public function actionView($id): array
    {
        $forbidden = $this->requireAdmin('Доступ запрещён. Требуются права администратора.');
        if ($forbidden !== null) {
            return $forbidden;
        }

        return $this->serviceResult((new AuditEventsQueryService())->view((int)$id));
    }
}