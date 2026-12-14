<?php

namespace backend\controllers\api\v1;

use backend\services\notifications\NotificationCenterService;
use Yii;

class NotificationsController extends BaseApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'read' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $limit = (int)Yii::$app->request->get('limit', 50);
        if ($limit <= 0) {
            $limit = 50;
        }

        return $this->success((new NotificationCenterService())->index($context, $limit));
    }

    public function actionRead(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        $allFlag = $body['all'] ?? $body['mark_all'] ?? Yii::$app->request->get('all', false);
        $all = filter_var($allFlag, FILTER_VALIDATE_BOOLEAN) || $id <= 0;

        $result = (new NotificationCenterService())->markRead($context, $id, $all);
        if (empty($result['success'])) {
            return $this->fail(
                (string)($result['code'] ?? 'error'),
                (string)($result['message'] ?? 'Не удалось отметить уведомления прочитанными.'),
                (int)($result['status'] ?? 422)
            );
        }

        unset($result['success']);
        return $this->success($result);
    }
}
