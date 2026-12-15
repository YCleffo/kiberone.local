<?php

namespace backend\policies;

use app\models\Chat;
use app\models\ChatParticipant;
use backend\services\chat\ChatParticipantService;
use yii\web\ForbiddenHttpException;

final class ChatMutationPolicy
{
    public const MAX_GROUP_PARTICIPANTS = 50;
    public const MAX_TITLE_LENGTH = 120;

    private const ADMIN_CHAT_ID_OFFSET = 1000000000;
    private ChatParticipantService $participants;

    public function __construct(?ChatParticipantService $participants = null)
    {
        $this->participants = $participants ?: new ChatParticipantService();
    }

    /**
     * @param int[] $participantIds
     * @throws ForbiddenHttpException
     */
    public function assertCanCreateChat(int $actor_chat_user_id, bool $isGroup, array $participantIds): void
    {
        $participantIds = $this->uniquePositiveIds($participantIds);

        if ($actor_chat_user_id <= 0 || !in_array($actor_chat_user_id, $participantIds, true)) {
            throw new ForbiddenHttpException('Создатель чата должен быть участником.');
        }

        if (!$isGroup && count($participantIds) !== 2) {
            throw new ForbiddenHttpException('Диалог должен содержать ровно двух участников.');
        }

        if ($isGroup && count($participantIds) < 2) {
            throw new ForbiddenHttpException('Для группового чата нужно минимум два участника.');
        }

        if ($isGroup && count($participantIds) > self::MAX_GROUP_PARTICIPANTS) {
            throw new ForbiddenHttpException('Превышен лимит участников группового чата.');
        }
    }

    /**
     * @param int[] $newParticipantIds
     * @throws ForbiddenHttpException
     */
    public function assertCanInviteParticipants(int $actor_chat_user_id, Chat $chat, array $newParticipantIds = []): void
    {
        if ((int)$chat->is_group !== 1) {
            throw new ForbiddenHttpException('Участников диалога нельзя менять.');
        }

        if (!$this->canManageGroup($actor_chat_user_id, $chat)) {
            throw new ForbiddenHttpException('Приглашать участников может только владелец чата, модератор или сотрудник.');
        }

        $newParticipantIds = $this->uniquePositiveIds($newParticipantIds);
        if ($newParticipantIds === []) {
            return;
        }

        $currentCount = $this->participants->activeParticipantCount((int)$chat->id);

        if ($currentCount + count($newParticipantIds) > self::MAX_GROUP_PARTICIPANTS) {
            throw new ForbiddenHttpException('Превышен лимит участников группового чата.');
        }
    }

    public function assertCanUpdateChat(int $actor_chat_user_id, Chat $chat): void
    {
        if ((int)$chat->is_group !== 1) {
            throw new ForbiddenHttpException('Изменять можно только групповой чат.');
        }

        if (!$this->canManageGroup($actor_chat_user_id, $chat)) {
            throw new ForbiddenHttpException('Изменять чат может только владелец, администратор чата или сотрудник.');
        }
    }

    /**
     * @throws ForbiddenHttpException
     */
    public function assertCanClearHistoryForAll(int $actor_chat_user_id, Chat $chat): void
    {
        if ((int)$chat->is_group !== 1) {
            if (!$this->isStaffActor($actor_chat_user_id)) {
                throw new ForbiddenHttpException('Историю диалога может очистить только сотрудник.');
            }
            return;
        }

        if (!$this->canManageGroup($actor_chat_user_id, $chat)) {
            throw new ForbiddenHttpException('Очищать историю может только владелец чата, модератор или сотрудник.');
        }
    }

    /**
     * @throws ForbiddenHttpException
     */
    public function assertCanDeleteForAll(int $actor_chat_user_id, Chat $chat): void
    {
        if ((int)$chat->is_group !== 1) {
            if (!$this->isStaffActor($actor_chat_user_id)) {
                throw new ForbiddenHttpException('Диалог может удалить только сотрудник.');
            }
            return;
        }

        if (!$this->canManageGroup($actor_chat_user_id, $chat)) {
            throw new ForbiddenHttpException('Удалить чат может только владелец чата, модератор или сотрудник.');
        }
    }

    /**
     * @throws ForbiddenHttpException
     */
    public function assertCanLeaveChat(int $actor_chat_user_id, Chat $chat): void
    {
        if (!$this->participants->hasActiveParticipant((int)$chat->id, $actor_chat_user_id)) {
            throw new ForbiddenHttpException('Only chat participant can leave chat.');
        }
    }

    private function canManageGroup(int $actor_chat_user_id, Chat $chat): bool
    {
        if ($this->isStaffActor($actor_chat_user_id)) {
            return true;
        }

        if ($this->chatCreatedBy($chat) === $actor_chat_user_id) {
            return true;
        }

        $role = $this->participants->participantRole((int)$chat->id, $actor_chat_user_id);
        if ($role === null) {
            return false;
        }

        return in_array($role, [ChatParticipant::ROLE_OWNER, ChatParticipant::ROLE_ADMIN, ChatParticipant::ROLE_MODERATOR], true);
    }

    private function chatCreatedBy(Chat $chat): int
    {
        if (!$chat->hasAttribute('created_by')) {
            return 0;
        }

        return (int)$chat->created_by;
    }

    private function isStaffActor(int $actor_chat_user_id): bool
    {
        return $actor_chat_user_id >= self::ADMIN_CHAT_ID_OFFSET;
    }

    /**
     * @param int[] $ids
     * @return int[]
     */
    private function uniquePositiveIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $normalized[] = $id;
            }
        }

        return array_values(array_unique($normalized));
    }
}
