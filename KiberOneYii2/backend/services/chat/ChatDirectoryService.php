<?php

namespace backend\services\chat;

use backend\components\ApiDateTime;
use backend\components\auth\AuthContext;
use backend\components\auth\PrincipalResolver;
use Yii;

final class ChatDirectoryService
{
    private const ADMIN_CHAT_ID_OFFSET = 1000000000;

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function listProfiles(AuthContext $context, array $query): array
    {
        $currentUserId = $this->chat_user_idForContext($context);
        if ($currentUserId <= 0) {
            return ['success' => false, 'message' => 'Не авторизован.'];
        }

        $currentStorageUserId = $this->resolveStorageUserId($currentUserId);
        $search = trim((string)($query['q'] ?? ''));
        $roleFilter = $this->resolveRoleFilter($query['role'] ?? 'all');
        $limit = min(500, max(1, (int)($query['limit'] ?? 100)));

        // LIMIT в SQL: teachers сортируются первыми, поэтому для верхних $limit
        // достаточно первых $limit строк каждого подзапроса.
        $users = $this->userProfiles($search, $roleFilter, (int)($currentStorageUserId ?: $currentUserId), $limit);
        $admins = $roleFilter === 'student'
            ? []
            : $this->staffProfiles($search, (int)($currentStorageUserId ?: $currentUserId), $limit);

        $profiles = array_merge($admins, $users);
        usort($profiles, static function (array $a, array $b): int {
            $aWeight = ($a['chat_role'] ?? 'student') === 'teacher' ? 0 : 1;
            $bWeight = ($b['chat_role'] ?? 'student') === 'teacher' ? 0 : 1;
            if ($aWeight !== $bWeight) {
                return $aWeight <=> $bWeight;
            }

            $first = strcasecmp((string)($a['first_name'] ?? ''), (string)($b['first_name'] ?? ''));
            return $first !== 0 ? $first : strcasecmp((string)($a['last_name'] ?? ''), (string)($b['last_name'] ?? ''));
        });

        if (count($profiles) > $limit) {
            $profiles = array_slice($profiles, 0, $limit);
        }

        $profiles = $this->applyPrivacy($profiles, $currentUserId);
        return [
            'success' => true,
            'data' => $profiles,
            'me_id' => (int)$currentUserId,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function companion(AuthContext $context, int $chatId): array
    {
        $currentUserId = $this->chat_user_idForContext($context);
        if ($currentUserId <= 0 || $chatId <= 0 || !(new ChatParticipantService())->hasActiveParticipant($chatId, $currentUserId)) {
            return ['error' => 'Нет доступа к чату'];
        }

        foreach ((new ChatParticipantService())->activeChatUserIds($chatId) as $chat_user_id) {
            if ((int)$chat_user_id !== $currentUserId) {
                return ['id' => (int)$chat_user_id];
            }
        }

        return ['error' => 'Собеседник не найден'];
    }

    /**
     * @return array<string,mixed>
     */
    public function profile(AuthContext $context, int $targetUserId): array
    {
        $currentUserId = $this->chat_user_idForContext($context);
        if ($currentUserId <= 0) {
            return $this->fail('Не авторизован.', 401);
        }

        $targetUserId = $this->resolveStorageUserId($targetUserId);
        if ($targetUserId <= 0) {
            return $this->fail('Профиль не найден.', 404);
        }

        if (!$this->canAccessProfile($currentUserId, $targetUserId)) {
            return $this->fail('Доступ к профилю запрещён.', 403);
        }

        $profile = $this->profileByChatUserId($targetUserId);
        if ($profile === null) {
            return $this->fail('Профиль не найден.', 404);
        }

        return [
            'success' => true,
            'profile' => $this->applyPrivacy([$profile], $currentUserId)[0],
            'me_id' => $currentUserId,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function userProfiles(string $search, string $roleFilter, int $currentStorageUserId, int $limit): array
    {
        if ($roleFilter === 'teacher') {
            return [];
        }

        $conditions = ['u.id <> :current_id'];
        $params = [':current_id' => $currentStorageUserId];
        if ($currentStorageUserId < self::ADMIN_CHAT_ID_OFFSET) {
            $conditions[] = "(
                EXISTS (
                    SELECT 1 FROM student_group_memberships viewer_group
                    WHERE viewer_group.student_id = :viewer_group_id
                      AND viewer_group.group_id = sgm.group_id
                      AND viewer_group.status = 'active' AND viewer_group.left_at IS NULL
                )
                OR EXISTS (
                    SELECT 1 FROM chat_participant viewer_chat
                    JOIN chat_participant target_chat ON target_chat.chat_id = viewer_chat.chat_id
                    WHERE viewer_chat.participant_type = 'student'
                      AND viewer_chat.participant_id = :viewer_chat_id AND viewer_chat.left_at IS NULL
                      AND target_chat.participant_type = 'student'
                      AND target_chat.participant_id = u.id AND target_chat.left_at IS NULL
                )
            )";
            $params[':viewer_group_id'] = $currentStorageUserId;
            $params[':viewer_chat_id'] = $currentStorageUserId;
        }

        if ($search !== '') {
            $conditions[] = "(
                u.first_name LIKE :search
                OR u.last_name LIKE :search
                OR CONCAT_WS(' ', u.first_name, u.last_name) LIKE :search
                OR u.email LIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "
            SELECT
                u.id,
                u.first_name,
                u.last_name,
                u.avatar,
                sgm.group_id,
                u.email,
                u.last_visit,
                'student' AS chat_role
            FROM users u
            LEFT JOIN student_group_memberships sgm ON sgm.student_id = u.id AND sgm.status = 'active' AND sgm.left_at IS NULL
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY
                u.first_name ASC,
                u.last_name ASC
            LIMIT :limit
        ";
        $params[':limit'] = $limit;

        $rows = self::db()->createCommand($sql, $params)->queryAll();

        return array_map(static function (array $row): array {
            $row['id'] = (int)($row['id'] ?? 0);
            $row['group_id'] = $row['group_id'] ?? null;
            $row['avatar'] = \backend\services\avatar\AvatarService::getThumbnailPath($row['avatar'] ?? null, 150);
            $row['last_visit'] = $row['last_visit'] ?? null;
            $row['is_online'] = PresenceService::isOnline($row['last_visit']);

            return $row;
        }, $rows);
    }

    /** @param array<int,array<string,mixed>> $profiles @return array<int,array<string,mixed>> */
    private function applyPrivacy(array $profiles, int $viewerId): array
    {
        $privacy = new \backend\services\settings\PrivacySettingsService();
        $idsByType = [];
        foreach ($profiles as $profile) {
            $id = (int)$profile['id'];
            $type = $id >= self::ADMIN_CHAT_ID_OFFSET ? 'staff' : 'student';
            $idsByType[$type][] = $type === 'staff' ? $id - self::ADMIN_CHAT_ID_OFFSET : $id;
        }
        $settings = [];
        foreach ($idsByType as $type => $ids) {
            $settings[$type] = $privacy->loadMany($type, $ids);
        }
        foreach ($profiles as &$profile) {
            $id = (int)$profile['id'];
            $type = $id >= self::ADMIN_CHAT_ID_OFFSET ? 'staff' : 'student';
            $principalId = $type === 'staff' ? $id - self::ADMIN_CHAT_ID_OFFSET : $id;
            $profile['permissions'] = $settings[$type][$principalId];
            if ($id !== $viewerId && !$profile['permissions']['show_online_status']) {
                $profile['last_visit'] = null;
                $profile['is_online'] = false;
            }
        }
        unset($profile);
        return $profiles;
    }

    /** @return array<string,mixed>|null */
    private function profileByChatUserId(int $chat_user_id): ?array
    {
        if ($chat_user_id <= 0) {
            return null;
        }

        if ($chat_user_id >= self::ADMIN_CHAT_ID_OFFSET) {
            return $this->staffProfileByChatUserId($chat_user_id);
        }

        $user = self::db()->createCommand(
            '
                SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    u.avatar,
                    sgm.group_id,
                    u.email,
                    u.birthdate,
                    u.last_visit
                FROM users u
                LEFT JOIN student_group_memberships sgm ON sgm.student_id = u.id AND sgm.status = "active" AND sgm.left_at IS NULL
                WHERE u.id = :id
                LIMIT 1
            ',
            [':id' => $chat_user_id]
        )->queryOne();

        if (!is_array($user) || $user === []) {
            return null;
        }

        $group_id = (int)($user['group_id'] ?? 0);
        $group = $group_id > 0 ? $this->groupById($group_id) : null;

        return [
            'id' => (int)$user['id'],
            'first_name' => $user['first_name'] ?? '',
            'last_name' => $user['last_name'] ?? '',
            'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($user['avatar'] ?? null, 150),
            'email' => $user['email'] ?? null,
            'birthdate' => $user['birthdate'] ?? null,
            'group_id' => $group_id ?: null,
            'group_name' => $group['name'] ?? null,
            'group_day' => $group['day'] ?? null,
            'group_time' => $group['time'] ?? null,
            'last_visit' => ApiDateTime::iso($user['last_visit'] ?? null),
            'is_online' => PresenceService::isOnline($user['last_visit'] ?? null),
            'chat_role' => 'student',
            'role_label' => 'Ученик',
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function staffProfileByChatUserId(int $chat_user_id): ?array
    {
        $adminId = $chat_user_id - self::ADMIN_CHAT_ID_OFFSET;
        if ($adminId <= 0) {
            return null;
        }

        $admin = self::db()->createCommand(
            '
                SELECT
                    id,
                    first_name,
                    last_name,
                    avatar,
                    email,
                    role,
                    birthdate,
                    last_visit,
                    online
                FROM admins
                WHERE id = :id
                LIMIT 1
            ',
            [':id' => $adminId]
        )->queryOne();

        if (!is_array($admin) || $admin === []) {
            return null;
        }

        return [
            'id' => $this->toAdminChatUserId((int)$admin['id']),
            'first_name' => $admin['first_name'] ?? '',
            'last_name' => $admin['last_name'] ?? '',
            'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($admin['avatar'] ?? null, 150),
            'email' => $admin['email'] ?? null,
            'birthdate' => $admin['birthdate'] ?? null,
            'group_id' => null,
            'group_name' => null,
            'last_visit' => ApiDateTime::iso($admin['last_visit'] ?? null),
            'is_online' => PresenceService::isOnline($admin['last_visit'] ?? null, (bool)($admin['online'] ?? 0)),
            'chat_role' => 'teacher',
            'role_label' => $this->staffRoleLabel((string)($admin['role'] ?? '')),
        ];
    }

    private function canAccessProfile(int $currentUserId, int $targetUserId): bool
    {
        if ($currentUserId <= 0 || $targetUserId <= 0) {
            return false;
        }

        if ($currentUserId === $targetUserId) {
            return true;
        }

        if ($currentUserId >= self::ADMIN_CHAT_ID_OFFSET) {
            return true;
        }

        if ($this->hasSharedChat($currentUserId, $targetUserId)) {
            return true;
        }

        $currentProfile = $this->profileByChatUserId($currentUserId);
        $targetProfile = $this->profileByChatUserId($targetUserId);

        return !empty($currentProfile['group_id'])
            && !empty($targetProfile['group_id'])
            && (int)$currentProfile['group_id'] === (int)$targetProfile['group_id'];
    }

    private function hasSharedChat(int $firstUserId, int $secondUserId): bool
    {
        $participants = new ChatParticipantService();
        $firstChatIds = $participants->activeChatIdsForChatUserId($firstUserId);
        if ($firstChatIds === []) {
            return false;
        }

        $secondChatIds = $participants->activeChatIdsForChatUserId($secondUserId);
        if ($secondChatIds === []) {
            return false;
        }

        return array_intersect($firstChatIds, $secondChatIds) !== [];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function groupById(int $group_id): ?array
    {
        $group = self::db()->createCommand(
            '
                SELECT id, name, day, time
                FROM `groups`
                WHERE id = :id
                LIMIT 1
            ',
            [':id' => $group_id]
        )->queryOne();

        return is_array($group) && $group !== [] ? $group : null;
    }

    private function staffRoleLabel(string $role): string
    {
        $normalized = mb_strtolower(trim($role), 'UTF-8');
        return match ($normalized) {
            'admin', 'администратор' => 'Администратор',
            'assistant', 'помощник', 'ассистент' => 'Помощник',
            'tutor', 'тьютор' => 'Тьютор',
            default => 'Сотрудник',
        };
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function staffProfiles(string $search, int $currentStorageUserId, int $limit): array
    {
        $conditions = [];
        $params = [];

        if ($search !== '') {
            $conditions[] = "(
                a.first_name LIKE :search
                OR a.last_name LIKE :search
                OR CONCAT_WS(' ', a.first_name, a.last_name) LIKE :search
                OR a.email LIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = '
            SELECT
                a.id,
                a.first_name,
                a.last_name,
                a.avatar,
                a.email,
                a.last_visit,
                a.online
            FROM admins a
        ';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY a.first_name ASC, a.last_name ASC LIMIT :limit';
        $params[':limit'] = $limit;

        $profiles = [];
        foreach (self::db()->createCommand($sql, $params)->queryAll() as $admin) {
            if (!is_array($admin)) {
                continue;
            }

            $id = $this->resolveStorageUserId($this->toAdminChatUserId((int)($admin['id'] ?? 0)));
            if ($id <= 0 || $id === $currentStorageUserId) {
                continue;
            }

            $profiles[] = [
                'id' => $id,
                'first_name' => $admin['first_name'] ?? '',
                'last_name' => $admin['last_name'] ?? '',
                'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($admin['avatar'] ?? null, 150),
                'group_id' => null,
                'email' => $admin['email'] ?? null,
                'last_visit' => ApiDateTime::iso($admin['last_visit'] ?? null),
                'is_online' => PresenceService::isOnline($admin['last_visit'] ?? null, (bool)($admin['online'] ?? 0)),
                'chat_role' => 'teacher',
            ];
        }

        return $profiles;
    }


    /**
     * @return \yii\db\Connection
     */
    private static function db()
    {
        $app = Yii::$app;
        return call_user_func([$app, 'get'], 'db');
    }

    /**
     * @return array<string,mixed>
     */
    private function fail(string $message, int $status = 400): array
    {
        return [
            'success' => false,
            'message' => $message,
            'status' => $status,
        ];
    }

    private function resolveRoleFilter(mixed $raw): string
    {
        $role = strtolower(trim((string)$raw));
        return in_array($role, ['all', 'teacher', 'student'], true) ? $role : 'all';
    }

    private function resolveStorageUserId(int $chat_user_id): int
    {
        if ($chat_user_id <= 0) {
            return 0;
        }

        if ($chat_user_id >= self::ADMIN_CHAT_ID_OFFSET) {
            $adminId = $chat_user_id - self::ADMIN_CHAT_ID_OFFSET;
            return $adminId > 0 && $this->adminExists($adminId) ? $chat_user_id : 0;
        }

        return $this->userExists($chat_user_id) ? $chat_user_id : 0;
    }

    private function userExists(int $userId): bool
    {
        return (bool)self::db()->createCommand(
            'SELECT 1 FROM users WHERE id = :id LIMIT 1',
            [':id' => $userId]
        )->queryScalar();
    }

    private function adminExists(int $adminId): bool
    {
        return (bool)self::db()->createCommand(
            'SELECT 1 FROM admins WHERE id = :id LIMIT 1',
            [':id' => $adminId]
        )->queryScalar();
    }

    private function chat_user_idForContext(AuthContext $context): int
    {
        if ($context->actorType === PrincipalResolver::ACTOR_STAFF) {
            return $this->toAdminChatUserId((int)$context->actorId);
        }

        if ($context->actorType === PrincipalResolver::ACTOR_STUDENT) {
            return (int)$context->actorId;
        }

        if ($context->actorType === PrincipalResolver::ACTOR_PARENT && (int)$context->subjectStudentId > 0) {
            return (int)$context->subjectStudentId;
        }

        return 0;
    }

    private function toAdminChatUserId(int $adminId): int
    {
        return $adminId > 0 ? self::ADMIN_CHAT_ID_OFFSET + $adminId : 0;
    }
}

