<?php

namespace backend\controllers\api\v1\chat;

use backend\controllers\api\v1\BaseApiController;
use backend\services\chat\ChatDirectoryService;
use Yii;

class UserController extends BaseApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'companion' => ['GET', 'OPTIONS'],
            'profile' => ['GET', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $context = $this->authContext();
        return $context === null
            ? $this->fail('unauthorized', 'Требуется авторизация.', 401)
            : (new ChatDirectoryService())->listProfiles($context, Yii::$app->request->get());
    }

    public function actionCompanion(): array
    {
        $context = $this->authContext();
        return $context === null
            ? $this->fail('unauthorized', 'Требуется авторизация.', 401)
            : (new ChatDirectoryService())->companion($context, (int)Yii::$app->request->get('id', Yii::$app->request->get('chat_id', 0)));
    }

    public function actionProfile(int $id): array
    {
        $context = $this->authContext();
        return $context === null
            ? $this->fail('unauthorized', 'Требуется авторизация.', 401)
            : $this->serviceResult((new ChatDirectoryService())->profile($context, $id), 200, 'chat_profile_error');
    }
}
