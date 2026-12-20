<?php

namespace backend\services\chat;

use backend\components\ApiDateTime;
use app\models\Admins;
use app\models\Users;
use backend\services\settings\PrivacySettingsService;

final class PresenceService
{
    private const ADMIN_CHAT_ID_OFFSET = 1000000000;

    /**
     * @return array<string,mixed>
     */
    public function updateLastVisit(int $actor_chat_user_id, bool $is_online): array
    {
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован.', 401);
        }

        if (!$this->updatePresenceByChatUserId($actor_chat_user_id, $is_online)) {
            return $this->fail('Участник не найден', 404);
        }

        return [
            'success' => true,
            'user_id' => $actor_chat_user_id,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function getLastVisit(int $actor_chat_user_id, int $targetChatUserId): array
    {
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован.', 401);
        }
        if ($targetChatUserId <= 0) {
            return $this->fail('Некорректный user_id');
        }
        if (!$this->canAccessUserById($actor_chat_user_id, $targetChatUserId)) {
            return $this->fail('Доступ запрещен', 403);
        }

        $profile = $this->resolveChatProfileById($targetChatUserId);
        if ($profile === null) {
            return $this->fail('Участник не найден', 404);
        }
        if ($actor_chat_user_id !== $targetChatUserId && !(new PrivacySettingsService())->canShowPresence($targetChatUserId)) {
            return [
                'success' => true,
                'last_visit' => null,
                'is_online' => false,
                'hidden' => true,
            ];
        }

        return [
            'success' => true,
            'last_visit' => ApiDateTime::iso($profile['last_visit'] ?? null),
            'is_online' => (bool)($profile['is_online'] ?? 0),
        ];
    }

    private function updatePresenceByChatUserId(int $chat_user_id, bool $is_online): bool
    {
        if ($this->isAdminChatUserId($chat_user_id)) {
            $admin = Admins::findOne($this->toAdminIdFromChatUserId($chat_user_id));
            if (!$admin) {
                return false;
            }

            $admin->last_visit = date('Y-m-d H:i:s');
            $admin->online = $is_online ? 1 : 0;
            $admin->save(false);

            return true;
        }

        $user = Users::findOne($chat_user_id);
        if (!$user) {
            return false;
        }

        $user->last_visit = date('Y-m-d H:i:s');
        $user->save(false, ['last_visit']);
        return true;
    }

    private function canAccessUserById(int $actor_chat_user_id, int $targetChatUserId): bool
    {
        if ($this->isAdminChatUserId($actor_chat_user_id)) {
            return $this->resolveChatProfileById($targetChatUserId) !== null;
        }
        if ($actor_chat_user_id === $targetChatUserId) {
            return true;
        }

        $actor = $this->resolveChatProfileById($actor_chat_user_id);
        $target = $this->resolveChatProfileById($targetChatUserId);
        if ($actor === null || $target === null) {
            return false;
        }

        if (!empty($actor['group_id']) && !empty($target['group_id']) && (int)$actor['group_id'] === (int)$target['group_id']) {
            return true;
        }

        return $this->hasSharedChatWithUser($actor_chat_user_id, $targetChatUserId);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function resolveChatProfileById(int $chat_user_id): ?array
    {
        if ($chat_user_id <= 0) {
            return null;
        }

        if ($this->isAdminChatUserId($chat_user_id)) {
            $admin = Admins::find()
                ->select(['id', 'last_visit', 'online'])
                ->where(['id' => $this->toAdminIdFromChatUserId($chat_user_id)])
                ->asArray()
                ->one();

            return $admin ? [
                'id' => $chat_user_id,
                'group_id' => null,
                'last_visit' => ApiDateTime::iso($admin['last_visit'] ?? null),
                'is_online' => (int)($admin['online'] ?? 0),
            ] : null;
        }

        $user = Users::find()
            ->alias('u')
            ->select(['u.id', 'u.last_visit', 'sgm.group_id'])
            ->leftJoin(
                'student_group_memberships sgm',
                "sgm.student_id = u.id AND sgm.status = 'active' AND sgm.left_at IS NULL"
            )
            ->where(['u.id' => $chat_user_id])
            ->asArray()
            ->one();

        if (!$user) {
            return null;
        }

        return [
            'id' => (int)$user['id'],
            'group_id' => $user['group_id'] ?? null,
            'last_visit' => ApiDateTime::iso($user['last_visit'] ?? null),
            'is_online' => 0,
        ];
    }

    private function hasSharedChatWithUser(int $firstUserId, int $secondUserId): bool
    {
        return (new ChatParticipantService())->sharedChatExists($firstUserId, $secondUserId);
    }

    private function isAdminChatUserId(int $chat_user_id): bool
    {
        return $chat_user_id >= static::ADMIN_CHAT_ID_OFFSET;
    }

    private function toAdminIdFromChatUserId(int $chat_user_id): int
    {
        return $this->isAdminChatUserId($chat_user_id) ? $chat_user_id - static::ADMIN_CHAT_ID_OFFSET : 0;
    }

    /**
     * @return array<string,mixed>
     */
    private function fail(string $message, int $status = 400): array
    {
        return [
            'success' => false,
            'message' => $message,
            '_status' => $status,
        ];
    }
}
