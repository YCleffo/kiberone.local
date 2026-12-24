<?php

namespace backend\controllers\api\v1\chat;

use backend\services\chat\ChatDirectoryService;
use Yii;

class UserController extends BaseChatApiController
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
        if ($this->actor_chat_user_id() <= 0) return $this->chatContextRequired();
        $context = $this->authContext();
        return $context === null
            ? $this->fail('unauthorized', 'Требуется авторизация.', 401)
            : (new ChatDirectoryService())->listProfiles($context, Yii::$app->request->get());
    }

    public function actionCompanion(): array
    {
        if ($this->actor_chat_user_id() <= 0) return $this->chatContextRequired();
        $context = $this->authContext();
        if ($context === null) return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        $result = (new ChatDirectoryService())->companion($context, (int)Yii::$app->request->get('id', Yii::$app->request->get('chat_id', 0)));
        if (isset($result['error'])) return $this->fail('chat_forbidden', (string)$result['error'], 403);
        return $this->success($result);
    }

    public function actionProfile(int $id): array
    {
        if ($this->actor_chat_user_id() <= 0) return $this->chatContextRequired();
        $context = $this->authContext();
        return $context === null
            ? $this->fail('unauthorized', 'Требуется авторизация.', 401)
            : $this->serviceResult((new ChatDirectoryService())->profile($context, $id), 200, 'chat_profile_error');
    }
}
