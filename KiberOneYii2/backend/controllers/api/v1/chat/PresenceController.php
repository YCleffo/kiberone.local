<?php

namespace backend\controllers\api\v1\chat;

use backend\services\chat\PresenceService;
use Yii;

class PresenceController extends BaseChatApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'last-visit' => ['GET', 'OPTIONS'],
            'update-last-visit' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionLastVisit(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $result = (new PresenceService())->getLastVisit($actor_chat_user_id, (int)Yii::$app->request->get('user_id', 0));

        return $this->present($result);
    }

    public function actionUpdateLastVisit(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $result = (new PresenceService())->updateLastVisit($actor_chat_user_id, (bool)Yii::$app->request->post('online'));

        return $this->present($result);
    }

    private function present(array $result): array
    {
        return $this->presentChatResult($result, 'presence_failed', 'Не удалось выполнить запрос статуса присутствия.', 'presence_forbidden');
    }
}
