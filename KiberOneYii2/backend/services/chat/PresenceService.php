<?php

namespace backend\services\chat;

use backend\components\ApiDateTime;
use app\models\Admins;
use app\models\Users;
use backend\services\settings\PrivacySettingsService;

final class PresenceService
{
    private const ADMIN_CHAT_ID_OFFSET = 1000000000;
    public const ONLINE_TTL_SECONDS = 120;

    public static function isOnline(mixed $lastVisit, bool $enabled = true): bool
    {
        $iso = ApiDateTime::iso($lastVisit);
        $timestamp = $iso !== null ? strtotime($iso) : false;
        return $enabled && $timestamp !== false
            && $timestamp <= time() && time() - $timestamp <= self::ONLINE_TTL_SECONDS;
    }

    /** @param int[] $ids @return array<int,array{last_visit:?string,is_online:bool}> */
    public function snapshots(array $ids): array
    {
        $students = [];
        $staff = [];
        foreach (array_unique($ids) as $id) {
            if ($id >= self::ADMIN_CHAT_ID_OFFSET) {
                $staff[] = $id - self::ADMIN_CHAT_ID_OFFSET;
            } elseif ($id > 0) {
                $students[] = $id;
            }
        }
        $result = [];
        foreach (Users::find()->select(['id', 'last_visit'])->where(['id' => $students])->asArray()->all() as $row) {
            $result[(int)$row['id']] = ['last_visit' => ApiDateTime::iso($row['last_visit']), 'is_online' => self::isOnline($row['last_visit'])];
        }
        foreach (Admins::find()->select(['id', 'last_visit', 'online'])->where(['id' => $staff])->asArray()->all() as $row) {
            $result[self::ADMIN_CHAT_ID_OFFSET + (int)$row['id']] = ['last_visit' => ApiDateTime::iso($row['last_visit']), 'is_online' => self::isOnline($row['last_visit'], (bool)$row['online'])];
        }
        return $result;
    }

    /** @param int[] $ids @return array<string,mixed> */
    public function staffDirectoryPresence(int $actorId, array $ids): array
    {
        if (!$this->isAdminChatUserId($actorId)) {
            return $this->fail('Forbidden.', 403);
        }
        $presence = $this->snapshots($ids);
        $studentIds = [];
        $staffIds = [];
        foreach (array_keys($presence) as $id) {
            if ($this->isAdminChatUserId($id)) {
                $staffIds[] = $this->toAdminIdFromChatUserId($id);
            } else {
                $studentIds[] = $id;
            }
        }
        $privacy = new PrivacySettingsService();
        $students = $privacy->loadMany('student', $studentIds);
        $staff = $privacy->loadMany('staff', $staffIds);
        foreach ($presence as $id => &$snapshot) {
            $allowed = $this->isAdminChatUserId($id)
                ? $staff[$this->toAdminIdFromChatUserId($id)]['show_online_status']
                : $students[$id]['show_online_status'];
            if ($id !== $actorId && !$allowed) {
                $snapshot = ['last_visit' => null, 'is_online' => false, 'hidden' => true];
            }
        }
        unset($snapshot);
        return ['success' => true, 'presence' => $presence];
    }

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
            return $admin->save(false, ['last_visit', 'online']);
        }

        $user = Users::findOne($chat_user_id);
        if (!$user) {
            return false;
        }

        $user->last_visit = date('Y-m-d H:i:s');
        return $user->save(false, ['last_visit']);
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
                'is_online' => self::isOnline($admin['last_visit'] ?? null, (bool)($admin['online'] ?? 0)),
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
            'is_online' => self::isOnline($user['last_visit'] ?? null),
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
