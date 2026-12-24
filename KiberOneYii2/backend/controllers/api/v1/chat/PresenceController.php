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
            'batch' => ['GET', 'OPTIONS'],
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

    public function actionBatch(): array
    {
        $raw = explode(',', (string)Yii::$app->request->get('ids', ''));
        if (count($raw) > 200) {
            return $this->fail('validation_error', 'Maximum 200 IDs.', 422);
        }
        $ids = array_values(array_filter(array_map('intval', $raw)));
        return $this->present((new PresenceService())->staffDirectoryPresence($this->actor_chat_user_id(), $ids));
    }

    public function actionUpdateLastVisit(): array
    {
        $context = $this->authContext();
        if ($context !== null && $context->isParent() && $context->sessionId !== null) {
            \app\models\ApiSession::updateAll(['last_used_at' => date('Y-m-d H:i:s')], [
                'id' => $context->sessionId, 'revoked_at' => null,
            ]);
            return $this->success(['user_id' => $context->actorId]);
        }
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
