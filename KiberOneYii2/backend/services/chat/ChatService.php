<?php

namespace backend\services\chat;

use backend\components\ApiDateTime;
use backend\components\LockedQuery;
use app\models\Admins;
use app\models\Chat;
use app\models\ChatParticipant;
use app\models\MediaAsset;
use app\models\Message;
use app\models\Users;
use backend\components\auth\AuthContext;
use backend\components\auth\PrincipalResolver;
use backend\policies\ChatMutationPolicy;
use backend\services\media\MediaAssetService;
use Exception;
use Yii;
use yii\web\ForbiddenHttpException;

final class ChatService
{

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function createChat(array $data, int $actor_chat_user_id): array
    {
        if ($data === []) {
            return $this->fail('Нет данных.');
        }

        $isGroup = isset($data['is_group']) ? (int)$data['is_group'] : 0;
        if (!in_array($isGroup, [0, 1], true)) {
            return $this->fail('Некорректный тип чата.');
        }
        $currentStorageUserId = $this->resolveStorageUserId($actor_chat_user_id);
        if ($currentStorageUserId <= 0) {
            return $this->fail('Текущий администратор не связан с профилем участника чата.', 401);
        }

        $user_ids = $this->normalizeUserIds($data['user_ids'] ?? []);
        if (!in_array($currentStorageUserId, $user_ids, true)) {
            $user_ids[] = $currentStorageUserId;
        }

        if (count($user_ids) < 2) {
            return $this->fail('Выберите хотя бы одного собеседника.');
        }

        $missingUsers = $this->findMissingChatProfileIds($user_ids);
        if ($missingUsers !== []) {
            return $this->fail('Некоторые участники не найдены.', 400, ['missing_user_ids' => $missingUsers]);
        }

        foreach ($user_ids as $userId) {
            if ((int)$userId !== $currentStorageUserId && !$this->canInviteChatProfileById($currentStorageUserId, (int)$userId)) {
                return $this->fail('Конфиденциальность: вы можете писать только преподавателям и ученикам своей группы.', 403);
            }
        }

        try {
            (new ChatMutationPolicy())->assertCanCreateChat($currentStorageUserId, $isGroup === 1, $user_ids);
        } catch (ForbiddenHttpException $exception) {
            return $this->fail($exception->getMessage(), 403);
        }

        if ($isGroup === 0) {
            $dialogResult = $this->existingDialogResult($currentStorageUserId, $user_ids);
            if ($dialogResult !== null) {
                return $dialogResult;
            }
        }

        $title = $isGroup === 1 ? $this->normalizeChatTitle($data['title'] ?? null) : null;
        if ($isGroup === 1 && $title === null) {
            return $this->fail('Название беседы обязательно.');
        }

        $icon = null;
        $iconMedia = null;
        if ($isGroup === 1) {
            $iconAssetId = isset($data['icon_asset_id']) ? (int)$data['icon_asset_id'] : 0;
            if ($iconAssetId > 0) {
                $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($currentStorageUserId);
                $iconMedia = (new MediaAssetService())->findAttachableForOwner(
                    $iconAssetId,
                    $principal['type'],
                    (int)$principal['id'],
                    MediaAsset::PURPOSE_CHAT_ICON
                );
            } elseif (!empty($data['icon'])) {
                $iconMedia = $this->resolveUploadedChatIconAsset((string)$data['icon'], $currentStorageUserId);
            }

            if (($iconAssetId > 0 || !empty($data['icon'])) && $iconMedia === null) {
                return $this->fail('Некорректная иконка чата.');
            }

            if ($iconMedia !== null) {
                $icon = $this->chatAssetIconMarker((int)$iconMedia->id);
            }
        }

        $chat = new Chat();
        $chat->is_group = $isGroup;
        if ($chat->hasAttribute('created_by')) {
            $chat->created_by = $currentStorageUserId;
        }
        $chat->title = $title;
        $chat->icon = $icon;
        $encryptionKey = $data['encryption_key'] ?? null;
        if (empty($encryptionKey)) {
            try {
                $encryptionKey = bin2hex(random_bytes(32));
            } catch (Exception $e) {
                return $this->fail('Не удалось создать защищённый ключ шифрования на сервере.', 500);
            }
        }
        if (!$chat->setPlainEncryptionKeyForStorage($encryptionKey)) {
            return $this->fail('Не удалось зашифровать ключ чата.', 400, ['errors' => $chat->getErrors()]);
        }
        $chat->created_at = date('Y-m-d H:i:s');
        $chat->updated_at = date('Y-m-d H:i:s');

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($isGroup === 0) {
                // Both directions acquire the same two principal rows in the same order.
                // The second request rechecks the dialog after the first transaction commits.
                $principals = $user_ids;
                sort($principals, SORT_NUMERIC);
                foreach ($principals as $principal) {
                    $isStaff = $this->isAdminChatUserId((int)$principal);
                    $model = $isStaff ? Admins::class : Users::class;
                    $id = $isStaff ? $this->toAdminIdFromChatUserId((int)$principal) : (int)$principal;
                    if (LockedQuery::all($model::find()->select('id')->where(['id' => $id]), Yii::$app->db) === []) {
                        $transaction->rollBack();
                        return $this->fail('Участник чата не найден.', 404);
                    }
                }
                $existingDialog = $this->existingDialogResult($currentStorageUserId, $user_ids, true);
                if ($existingDialog !== null) {
                    $transaction->commit();
                    return $existingDialog;
                }
            }
            if (!$chat->save()) {
                $transaction->rollBack();
                if ($iconMedia !== null) {
                    try {
                        (new MediaAssetService())->deleteAsset($iconMedia);
                    } catch (\Throwable $_) {
                    }
                }
                return $this->fail('Не удалось создать чат.', 400, ['errors' => $chat->getErrors()]);
            }

            foreach ($user_ids as $userId) {
                $role = (int)$userId === $currentStorageUserId ? ChatParticipant::ROLE_OWNER : ChatParticipant::ROLE_MEMBER;
                if (!(new ChatParticipantService())->upsertParticipant((int)$chat->id, (int)$userId, $role, $currentStorageUserId)) {
                    $transaction->rollBack();
                    if ($iconMedia !== null) {
                        try {
                            (new MediaAssetService())->deleteAsset($iconMedia);
                        } catch (\Throwable $_) {
                        }
                    }
                    return $this->fail('Не удалось добавить участника чата.');
                }
            }

            if ($iconMedia !== null) {
                (new MediaAssetService())->markAttached($iconMedia);
            }

            $transaction->commit();

            return [
                'success' => true,
                'chat_id' => (int)$chat->id,
                'existing' => false,
                '_status' => 201,
            ];
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            if ($iconMedia !== null) {
                try {
                    (new MediaAssetService())->deleteAsset($iconMedia);
                } catch (\Throwable $_) {
                }
            }
            Yii::error('Не удалось создать чат: ' . $exception->getMessage(), __METHOD__);

            return $this->fail('Не удалось создать чат.');
        }
    }

    public function updateChat(array $data, int $actor_chat_user_id): array
    {
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован.', 401);
        }
        $chatId = (int)($data['chat_id'] ?? $data['id'] ?? 0);
        if ($chatId <= 0) {
            return $this->fail('Некорректный chat_id.');
        }
        $membershipUserId = $this->resolveStorageUserId($actor_chat_user_id);
        if ($membershipUserId <= 0) {
            return $this->fail('Не удалось определить профиль чата.', 401);
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }
        $chat = Chat::findOne($chatId);
        if (!$chat instanceof Chat) {
            return $this->fail('Чат не найден', 404);
        }
        if ((int)$chat->is_group !== 1) {
            return $this->fail('Изменять можно только групповой чат.', 422);
        }
        try {
            (new ChatMutationPolicy())->assertCanUpdateChat($actor_chat_user_id, $chat);
        } catch (ForbiddenHttpException $exception) {
            return $this->fail($exception->getMessage(), 403);
        }

        $hasChanges = false;
        if (array_key_exists('title', $data) || array_key_exists('name', $data)) {
            $rawTitle = array_key_exists('title', $data) ? $data['title'] : $data['name'];
            $title = $this->normalizeChatTitle($rawTitle);
            if ($title === null) {
                return $this->fail('Название беседы обязательно.');
            }
            $chat->title = $title;
            $hasChanges = true;
        }

        $iconMedia = null;
        if (array_key_exists('icon_asset_id', $data)) {
            $iconAssetId = (int)$data['icon_asset_id'];
            if ($iconAssetId > 0) {
                $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
                $iconMedia = (new MediaAssetService())->findAttachableForOwner(
                    $iconAssetId,
                    $principal['type'],
                    (int)$principal['id'],
                    MediaAsset::PURPOSE_CHAT_ICON
                );
                if ($iconMedia === null) {
                    return $this->fail('Некорректная иконка чата.');
                }
                $chat->icon = $this->chatAssetIconMarker((int)$iconMedia->id);
            } else {
                $chat->icon = null;
            }
            $hasChanges = true;
        } elseif (array_key_exists('icon', $data)) {
            $rawIcon = trim((string)($data['icon'] ?? ''));
            if ($rawIcon === '') {
                $chat->icon = null;
            } elseif (str_starts_with($rawIcon, 'chat-asset-icon:')) {
                if ($rawIcon !== (string)$chat->icon) {
                    return $this->fail('Некорректная иконка чата.', 403);
                }
                $chat->icon = $rawIcon;
            } else {
                $iconMedia = $this->resolveUploadedChatIconAsset($rawIcon, $actor_chat_user_id);
                if ($iconMedia === null) {
                    return $this->fail('Некорректная иконка чата.');
                }
                $chat->icon = $this->chatAssetIconMarker((int)$iconMedia->id);
            }
            $hasChanges = true;
        }

        if ($hasChanges) {
            $chat->updated_at = date('Y-m-d H:i:s');
            $transaction = Yii::$app->db->beginTransaction();
            try {
                if (!$chat->save()) {
                    $transaction->rollBack();
                    if ($iconMedia !== null) {
                        try {
                            (new MediaAssetService())->deleteAsset($iconMedia);
                        } catch (\Throwable $_) {
                        }
                    }
                    return $this->fail('Не удалось обновить чат.', 400, ['errors' => $chat->getErrors()]);
                }
                if ($iconMedia !== null) {
                    (new MediaAssetService())->markAttached($iconMedia);
                }
                $transaction->commit();
            } catch (\Throwable $exception) {
                if ($transaction->isActive) {
                    $transaction->rollBack();
                }
                if ($iconMedia !== null) {
                    try {
                        (new MediaAssetService())->deleteAsset($iconMedia);
                    } catch (\Throwable $_) {
                    }
                }
                Yii::error('Не удалось обновить чат: ' . $exception->getMessage(), __METHOD__);
                return $this->fail('Не удалось обновить чат.');
            }
        }

        return [
            'success' => true,
            'chat' => $this->serializeChatForActor($chat, $membershipUserId, $actor_chat_user_id),
        ];
    }

    private function serializeChatForActor(Chat $chat, int $membershipUserId, int $actor_chat_user_id): array
    {
        $companionId = null;
        if ((int)$chat->is_group === 0) {
            foreach ((new ChatParticipantService())->activeChatUserIds((int)$chat->id) as $chat_user_id) {
                if ((int)$chat_user_id !== $membershipUserId) {
                    $companionId = (int)$chat_user_id;
                    break;
                }
            }
        }

        return [
            'id' => (int)$chat->id,
            'name' => $this->chatDisplayName($chat, $membershipUserId),
            'title' => $chat->title,
            'icon' => $this->chatDisplayIcon($chat, $membershipUserId),
            'date' => date('c', strtotime((string)$chat->created_at)),
            'type' => (int)$chat->is_group === 1 ? 'group' : 'dialog',
            'unread_count' => $this->unreadCount((int)$chat->id, $actor_chat_user_id),
            'companion_id' => $companionId,
            'permissions' => (new \backend\services\settings\PrivacySettingsService())->capabilitiesForChat(
                (int)$chat->id,
                $actor_chat_user_id
            ),
        ];
    }

    public function chat_user_idForContext(AuthContext $context): int
    {
        if ($context->actorType === PrincipalResolver::ACTOR_STAFF) {
            return $this->toAdminChatUserId((int)$context->actorId);
        }

        if ($context->actorType === PrincipalResolver::ACTOR_STUDENT) {
            return (int)$context->actorId;
        }

        return 0;
    }

    /**
     * @return array<string,mixed>
     */
    public function listChats(int $actor_chat_user_id, bool $withLatest = false): array
    {
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован.', 401);
        }

        $membershipUserId = $this->resolveStorageUserId($actor_chat_user_id);
        if ($membershipUserId <= 0) {
            return $this->fail('Не удалось определить профиль чата.', 401);
        }

        $chatIds = (new ChatParticipantService())->activeChatIdsForChatUserId($membershipUserId);
        $chats = $chatIds === []
            ? []
            : Chat::find()
            ->where(['id' => $chatIds])
            ->orderBy(['updated_at' => SORT_DESC, 'id' => SORT_DESC])
            ->all();

        $latestMessages = $withLatest ? (new MessageService())->latestMessagesForChats($chatIds, $actor_chat_user_id) : [];
        $result = [];
        $participantService = new ChatParticipantService();
        foreach ($chats as $chat) {
            $companionId = null;
            if ((int)$chat->is_group === 0) {
                foreach ($participantService->activeChatUserIds((int)$chat->id) as $chat_user_id) {
                    if ((int)$chat_user_id !== $membershipUserId) {
                        $companionId = (int)$chat_user_id;
                        break;
                    }
                }
            }
            $result[] = [
                'id' => (int)$chat->id,
                'name' => $this->chatDisplayName($chat, $membershipUserId),
                'icon' => $this->chatDisplayIcon($chat, $membershipUserId),
                'date' => date('c', strtotime((string)$chat->created_at)),
                'type' => (int)$chat->is_group === 1 ? 'group' : 'dialog',
                'unread_count' => $this->unreadCount((int)$chat->id, $actor_chat_user_id),
                'companion_id' => $companionId,
                'permissions' => (new \backend\services\settings\PrivacySettingsService())->capabilitiesForChat(
                    (int)$chat->id,
                    $actor_chat_user_id
                ),
            ] + ($withLatest ? ['last_message' => $latestMessages[(int)$chat->id] ?? null] : []);
        }

        $presence = (new PresenceService())->snapshots(array_filter(array_column($result, 'companion_id')));
        foreach ($result as &$entry) {
            $id = $entry['companion_id'];
            if ($id !== null) {
                $entry['companion_presence'] = !empty($entry['permissions']['show_online_status'])
                    ? ($presence[$id] ?? ['last_visit' => null, 'is_online' => false])
                    : ['last_visit' => null, 'is_online' => false];
            }
        }
        unset($entry);

        return [
            'success' => true,
            'chats' => $result,
            'me_id' => $actor_chat_user_id,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function assignParticipants(array $data, int $actor_chat_user_id): array
    {
        $chatId = (int)($data['chat_id'] ?? 0);
        $rawUserIds = $data['user_ids'] ?? [];
        if ($chatId <= 0) {
            return $this->fail('Некорректный chat_id.');
        }
        if (!is_array($rawUserIds) || $rawUserIds === []) {
            return $this->fail('Список user_ids обязателен.');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        $normalizedUserIds = $this->normalizeUserIds($rawUserIds);
        if ($normalizedUserIds === []) {
            return $this->fail('Переданы некорректные user_ids.');
        }

        $missingUsers = $this->findMissingChatProfileIds($normalizedUserIds);
        if ($missingUsers !== []) {
            return $this->fail('Некоторые участники не найдены.', 400, ['missing_user_ids' => $missingUsers]);
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            // Serialize additions to the same group, including the membership and limit checks.
            $locked = LockedQuery::all(Chat::find()->where(['id' => $chatId]), Yii::$app->db);
            if ($locked === [] || !$this->hasChatAccess($chatId, $actor_chat_user_id)) {
                $transaction->rollBack();
                return $this->fail('Доступ к чату запрещен.', 403);
            }
            $chat = new Chat();
            Chat::populateRecord($chat, $locked[0]);
            $participants = new ChatParticipantService();
            $alreadyInChat = $participants->activeChatUserIds($chatId);
            $usersToAdd = array_values(array_diff($normalizedUserIds, $alreadyInChat));
            if ($usersToAdd === []) {
                $transaction->commit();
                return [
                    'success' => true,
                    'addedCount' => 0,
                    'skippedCount' => count($normalizedUserIds),
                ];
            }

            foreach ($usersToAdd as $userId) {
                if (!$this->canInviteChatProfileById($actor_chat_user_id, (int)$userId)) {
                    $transaction->rollBack();
                    return $this->fail('Конфиденциальность: вы можете приглашать только преподавателей и учеников своей группы.', 403);
                }
            }
            (new ChatMutationPolicy())->assertCanInviteParticipants($actor_chat_user_id, $chat, $usersToAdd);

            foreach ($usersToAdd as $userId) {
                if (!$participants->upsertParticipant($chatId, (int)$userId, ChatParticipant::ROLE_MEMBER, $actor_chat_user_id)) {
                    $transaction->rollBack();
                    return $this->fail('Не удалось добавить участников в чат.');
                }
            }
            $transaction->commit();
        } catch (ForbiddenHttpException $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            return $this->fail($exception->getMessage(), 403);
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            return $this->fail('Не удалось добавить участников в чат.');
        }

        return [
            'success' => true,
            'addedCount' => count($usersToAdd),
            'skippedCount' => count($normalizedUserIds) - count($usersToAdd),
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function clearHistory(array $data, int $actor_chat_user_id): array
    {
        $chatId = (int)($data['chat_id'] ?? 0);
        if ($chatId <= 0) {
            return $this->fail('chat_id не указан');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        $chat = Chat::findOne($chatId);
        if (!$chat) {
            return $this->fail('Чат не найден');
        }

        try {
            (new ChatMutationPolicy())->assertCanClearHistoryForAll($actor_chat_user_id, $chat);
            $result = (new ChatCleanupService())->clearHistoryForAll($chatId);

            return [
                'success' => true,
                'message' => 'История очищена',
                'deletedCount' => $result['deleted_messages'],
            ];
        } catch (ForbiddenHttpException $exception) {
            return $this->fail($exception->getMessage(), 403);
        } catch (\Throwable $exception) {
            Yii::error('Не удалось очистить историю чата.', __METHOD__);

            return $this->fail('Не удалось очистить историю чата.');
        }
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function deleteChat(array $data, int $actor_chat_user_id): array
    {
        $chatId = (int)($data['chat_id'] ?? 0);
        if ($chatId <= 0) {
            return $this->fail('chat_id не указан');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        $chat = Chat::findOne($chatId);
        if (!$chat) {
            return $this->fail('Чат не найден');
        }

        try {
            (new ChatMutationPolicy())->assertCanDeleteForAll($actor_chat_user_id, $chat);
            $result = (new ChatCleanupService())->deleteChatForAll($chatId);

            return [
                'success' => true,
                'message' => 'Чат удалён',
                'deletedCount' => $result['deleted_chat'],
            ];
        } catch (ForbiddenHttpException $exception) {
            return $this->fail($exception->getMessage(), 403);
        } catch (\Throwable $exception) {
            Yii::error('Не удалось удалить чат.', __METHOD__);

            return $this->fail('Не удалось удалить чат.');
        }
    }

    /**
     * @param mixed $rawUserIds
     * @return int[]
     */
    private function normalizeUserIds($rawUserIds): array
    {
        if (!is_array($rawUserIds)) {
            return [];
        }

        $normalized = [];
        foreach ($rawUserIds as $userId) {
            $id = $this->resolveStorageUserId((int)$userId);
            if ($id > 0) {
                $normalized[] = $id;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function resolveStorageUserId(int $chat_user_id): int
    {
        if ($chat_user_id <= 0) {
            return 0;
        }

        if ($this->isAdminChatUserId($chat_user_id)) {
            $adminId = $this->toAdminIdFromChatUserId($chat_user_id);

            return $adminId > 0 && Admins::find()->where(['id' => $adminId])->exists() ? $chat_user_id : 0;
        }

        return Users::find()->where(['id' => $chat_user_id])->exists() ? $chat_user_id : 0;
    }

    private function hasChatAccess(int $chatId, int $chat_user_id): bool
    {
        return (new ChatParticipantService())->hasActiveParticipant($chatId, $chat_user_id);
    }

    /**
     * @param int[] $user_ids
     * @return array<string,mixed>|null
     */
    private function existingDialogResult(int $currentStorageUserId, array $user_ids, bool $lockForWrite = false): ?array
    {
        if (count($user_ids) !== 2) {
            return $this->fail('Личный чат должен содержать ровно двух участников.');
        }

        $companionIds = array_values(array_diff($user_ids, [$currentStorageUserId]));
        $companionId = (int)($companionIds[0] ?? 0);
        if ($companionId <= 0) {
            return $this->fail('Некорректный собеседник для личного чата.');
        }

        $existingChatId = (new ChatParticipantService())->existingDialogChatId($currentStorageUserId, $companionId, $lockForWrite);
        if ($existingChatId !== null) {
            return [
                'success' => true,
                'chat_id' => $existingChatId,
                'existing' => true,
                '_status' => 200,
            ];
        }

        return null;
    }

    /**
     * @param int[] $chat_user_ids
     * @return int[]
     */
    private function findMissingChatProfileIds(array $chat_user_ids): array
    {
        $missing = [];
        foreach ($chat_user_ids as $chat_user_id) {
            if ($this->resolveChatProfileById((int)$chat_user_id) === null) {
                $missing[] = (int)$chat_user_id;
            }
        }

        return array_values(array_unique($missing));
    }

    private function resolveChatProfileById(int $chat_user_id): ?array
    {
        if ($chat_user_id <= 0) {
            return null;
        }

        if ($this->isAdminChatUserId($chat_user_id)) {
            return $this->resolveAdminChatProfileById($chat_user_id);
        }

        return $this->resolveUserChatProfileById($chat_user_id);
    }

    private function resolveUserChatProfileById(int $chat_user_id): ?array
    {
        $user = Users::find()
            ->select(['users.id', 'users.first_name', 'users.last_name', 'users.avatar', 'users.email', 'users.last_visit', 'student_group_memberships.group_id'])
            ->joinWith('activeMembership', false)
            ->where(['users.id' => $chat_user_id])
            ->asArray()
            ->one();

        if (!$user) {
            return null;
        }

        $group_id = $user['group_id'] ?? null;

        return [
            'id' => (int)($user['id'] ?? 0),
            'first_name' => $user['first_name'] ?? '',
            'last_name' => $user['last_name'] ?? '',
            'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($user['avatar'] ?? null, 150),
            'group_id' => $group_id !== null ? (int)$group_id : null,
            'email' => $user['email'] ?? null,
            'last_visit' => ApiDateTime::iso($user['last_visit'] ?? null),
            'is_online' => PresenceService::isOnline($user['last_visit'] ?? null),
            'chat_role' => 'student',
        ];
    }

    private function resolveAdminChatProfileById(int $chat_user_id): ?array
    {
        $adminId = $this->toAdminIdFromChatUserId($chat_user_id);
        if ($adminId <= 0) {
            return null;
        }

        $admin = Admins::find()
            ->select(['id', 'first_name', 'last_name', 'avatar', 'email', 'last_visit', 'online'])
            ->where(['id' => $adminId])
            ->asArray()
            ->one();

        if (!$admin) {
            return null;
        }

        return [
            'id' => $chat_user_id,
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

    private function canInviteChatProfileById(int $actor_chat_user_id, int $targetUserId): bool
    {
        if ($actor_chat_user_id <= 0 || $targetUserId <= 0) {
            return false;
        }

        if ($actor_chat_user_id === $targetUserId) {
            return true;
        }

        // 1. Преподаватели и администраторы могут начинать диалог с любым пользователем школы
        if ($this->isAdminChatUserId($actor_chat_user_id)) {
            return $this->resolveChatProfileById($targetUserId) !== null;
        }

        $target = $this->resolveChatProfileById($targetUserId);
        $actor = $this->resolveChatProfileById($actor_chat_user_id);
        if ($target === null || $actor === null) {
            return false;
        }

        // 2. Ученики и родители всегда могут писать преподавателям и администрации школы
        if ($this->isAdminChatUserId($targetUserId)) {
            return true;
        }

        // 3. Ученики из одной учебной группы могут переписываться между собой
        if (!empty($target['group_id']) && !empty($actor['group_id']) && (int)$target['group_id'] === (int)$actor['group_id']) {
            return true;
        }

        // 4. Если между пользователями уже есть общий чат — доступ открыт
        return $this->hasSharedChatWithUser($actor_chat_user_id, $targetUserId);
    }

    private function hasSharedChatWithUser(int $firstUserId, int $secondUserId): bool
    {
        $firstMembershipUserId = $this->resolveStorageUserId($firstUserId);
        $secondMembershipUserId = $this->resolveStorageUserId($secondUserId);
        if ($firstMembershipUserId <= 0 || $secondMembershipUserId <= 0) {
            return false;
        }

        return (new ChatParticipantService())->sharedChatExists($firstMembershipUserId, $secondMembershipUserId);
    }

    private function normalizeChatTitle(mixed $rawTitle): ?string
    {
        $title = preg_replace('/\s+/u', ' ', trim((string)$rawTitle));
        $title = $title === null ? '' : trim($title);
        if ($title === '') {
            return null;
        }

        $maxLength = ChatMutationPolicy::MAX_TITLE_LENGTH;
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($title, 'UTF-8') > $maxLength
                ? mb_substr($title, 0, $maxLength, 'UTF-8')
                : $title;
        }

        return strlen($title) > $maxLength ? substr($title, 0, $maxLength) : $title;
    }

    private function resolveUploadedChatIconAsset(string $url, int $uploaderId): ?MediaAsset
    {
        $mediaId = $this->extractMediaIdFromDownloadUrl($url);
        if ($mediaId === null) {
            return null;
        }

        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($uploaderId);

        return (new MediaAssetService())->findAttachableForOwner(
            $mediaId,
            $principal['type'],
            (int)$principal['id'],
            MediaAsset::PURPOSE_CHAT_ICON
        );
    }

    private function extractMediaIdFromDownloadUrl(string $url): ?int
    {
        $url = trim($url);
        if ($url === '' || !$this->isAllowedInternalUrl($url, ['/api/v1/media/assets/'])) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $path = isset($parts['path']) ? (string)$parts['path'] : $url;
        $path = '/' . ltrim(str_replace('\\', '/', $path), '/');
        if (!preg_match('#^/api/v1/media/assets/(\d+)/download$#', $path, $matches)) {
            return null;
        }

        $mediaId = (int)$matches[1];

        return $mediaId > 0 ? $mediaId : null;
    }

    private function isAllowedInternalUrl(string $url, array $allowedPathPrefixes): bool
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }

        $path = isset($parts['path']) ? (string)$parts['path'] : $url;
        $path = '/' . ltrim(str_replace('\\', '/', $path), '/');
        foreach ($allowedPathPrefixes as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }



    private function chatDisplayName(Chat $chat, int $membershipUserId): string
    {
        $name = (string)$chat->title;
        if ((int)$chat->is_group === 1) {
            return $name;
        }

        foreach ((new ChatParticipantService())->activeChatUserIds((int)$chat->id) as $chat_user_id) {
            if ((int)$chat_user_id === $membershipUserId) {
                continue;
            }

            $otherProfile = $this->resolveChatProfileById((int)$chat_user_id);
            if ($otherProfile !== null) {
                $profileName = trim((string)($otherProfile['first_name'] ?? '') . ' ' . (string)($otherProfile['last_name'] ?? ''));
                if ($profileName !== '') {
                    return $profileName;
                }
            }
            break;
        }

        return $name;
    }

    private function chatDisplayIcon(Chat $chat, int $membershipUserId): ?string
    {
        if ((int)$chat->is_group === 1) {
            return $this->serializeChatIconUrl($chat->icon);
        }

        foreach ((new ChatParticipantService())->activeChatUserIds((int)$chat->id) as $chat_user_id) {
            if ((int)$chat_user_id === $membershipUserId) {
                continue;
            }

            $otherProfile = $this->resolveChatProfileById((int)$chat_user_id);
            if ($otherProfile !== null && !empty($otherProfile['avatar'])) {
                return (string)$otherProfile['avatar'];
            }
            break;
        }

        return null;
    }

    private function unreadCount(int $chatId, int $actor_chat_user_id): int
    {
        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);

        return (int)Message::find()
            ->alias('m')
            ->where(['m.chat_id' => $chatId])
            ->andWhere(
                'NOT ((m.sender_type = :actor_type AND m.sender_principal_id = :actor_id) OR (m.sender_type IS NULL AND m.sender_id = :legacy_actor_id))',
                [
                    ':actor_type' => $principal['type'],
                    ':actor_id' => $principal['id'],
                    ':legacy_actor_id' => $actor_chat_user_id,
                ]
            )
            ->andWhere(
                'NOT EXISTS (
                    SELECT 1
                    FROM message_status ms
                    WHERE ms.message_id = m.id
                      AND (
                        (ms.reader_type = :reader_type AND ms.reader_principal_id = :reader_id)
                        OR ms.user_id = :read_user_id
                      )
                      AND ms.is_read = 1
                )',
                [
                    ':reader_type' => $principal['type'],
                    ':reader_id' => $principal['id'],
                    ':read_user_id' => $actor_chat_user_id,
                ]
            )
            ->count();
    }

    private function serializeChatIconUrl(mixed $icon): ?string
    {
        $icon = trim((string)$icon);
        if ($icon === '') {
            return null;
        }

        if (strpos($icon, 'chat-asset-icon:') === 0) {
            $mediaId = (int)substr($icon, strlen('chat-asset-icon:'));
            if ($mediaId <= 0) {
                return null;
            }

            $asset = MediaAsset::findOne($mediaId);

            return $asset !== null && (string)$asset->purpose === MediaAsset::PURPOSE_CHAT_ICON
                ? (new MediaAssetService())->buildDownloadUrl($asset)
                : null;
        }

        return $icon;
    }

    private function chatAssetIconMarker(int $mediaId): string
    {
        return 'chat-asset-icon:' . $mediaId;
    }

    /**
     * @param int $adminId
     * @return int
     */
    private function toAdminChatUserId(int $adminId): int
    {
        return $adminId > 0 ? ChatParticipantService::ADMIN_CHAT_ID_OFFSET + $adminId : 0;
    }

    /**
     * @param int $chat_user_id
     * @return bool
     */
    private function isAdminChatUserId(int $chat_user_id): bool
    {
        return $chat_user_id >= ChatParticipantService::ADMIN_CHAT_ID_OFFSET;
    }

    /**
     * @param int $chat_user_id
     * @return int
     */
    private function toAdminIdFromChatUserId(int $chat_user_id): int
    {
        return $this->isAdminChatUserId($chat_user_id) ? $chat_user_id - ChatParticipantService::ADMIN_CHAT_ID_OFFSET : 0;
    }

    /**
     * @return array<string,mixed>
     */
    private function fail(string $message, int $status = 400, array $details = []): array
    {
        return [
            'success' => false,
            'message' => $message,
            'details' => $details,
            '_status' => $status,
        ];
    }
}

