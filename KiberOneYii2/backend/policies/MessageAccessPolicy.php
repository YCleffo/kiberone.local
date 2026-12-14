<?php

namespace backend\policies;

use app\models\Message;
use backend\services\chat\ChatParticipantService;
use yii\web\ForbiddenHttpException;

final class MessageAccessPolicy
{
    public function assertCanDeleteForAll(int $actor_chat_user_id, Message $message): void
    {
        if ($message->sender_type !== null && $message->sender_principal_id !== null) {
            $actor = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
            if ((string)$message->sender_type !== $actor['type'] || (int)$message->sender_principal_id !== $actor['id']) {
                throw new ForbiddenHttpException('Удалить это сообщение может только отправитель.');
            }
            return;
        }

        if ((int)$message->sender_id !== $actor_chat_user_id) {
            throw new ForbiddenHttpException('Удалить это сообщение может только отправитель.');
        }
    }
}
