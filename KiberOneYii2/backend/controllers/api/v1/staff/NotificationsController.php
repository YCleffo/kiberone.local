<?php

namespace backend\controllers\api\v1\staff;

use backend\services\notifications\NotificationCenterService;
use Yii;

class NotificationsController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'read' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $limit = (int)Yii::$app->request->get('limit', 50);
        if ($limit <= 0) {
            $limit = 50;
        }

        return $this->success((new NotificationCenterService())->index($this->staffContext, $limit));
    }

    public function actionRead(): array
    {
        $id = (int)Yii::$app->request->post('id', 0);

        return $this->serviceResult((new NotificationCenterService())->markRead($this->staffContext, $id));
    }
}