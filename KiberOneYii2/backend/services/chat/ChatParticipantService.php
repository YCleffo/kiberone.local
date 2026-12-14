<?php

namespace backend\services\chat;

use app\models\Chat;
use app\models\ChatParticipant;
use Yii;
use yii\db\Connection;

final class ChatParticipantService
{
    public const ADMIN_CHAT_ID_OFFSET = 1000000000;

    /**
     * Legacy chat_user_id is kept only as API-compatible public id:
     * staff = 1000000000 + admin id, student = user id.
     *
     * @return array{type:string,id:int}
     */
    public function principalFromLegacyChatUserId(int $chat_user_id): array
    {
        if ($chat_user_id <= 0) {
            throw new \InvalidArgumentException('chat_user_id must be positive.');
        }

        return [
            'type' => ChatParticipant::typeForChatUserId($chat_user_id),
            'id' => ChatParticipant::principalIdForChatUserId($chat_user_id),
        ];
    }

    public function legacyChatUserIdForPrincipal(string $type, int $principalId): int
    {
        if ($principalId <= 0) {
            return 0;
        }

        if ($type === ChatParticipant::TYPE_STAFF) {
            return self::ADMIN_CHAT_ID_OFFSET + $principalId;
        }

        if ($type === ChatParticipant::TYPE_STUDENT) {
            return $principalId;
        }

        return 0;
    }

    public function hasActiveParticipant(int $chatId, int $chat_user_id): bool
    {
        if ($chatId <= 0 || $chat_user_id <= 0) {
            return false;
        }

        $principal = $this->principalFromLegacyChatUserId($chat_user_id);

        return $this->hasActivePrincipal($chatId, $principal['type'], $principal['id']);
    }

    public function hasActivePrincipal(int $chatId, string $type, int $principalId): bool
    {
        if ($chatId <= 0 || $principalId <= 0) {
            return false;
        }

        return ChatParticipant::find()
            ->where([
                'chat_id' => $chatId,
                'participant_type' => $type,
                'participant_id' => $principalId,
                'left_at' => null,
            ])
            ->exists();
    }

    public function upsertParticipant(
        int $chatId,
        int $chat_user_id,
        string $role = ChatParticipant::ROLE_MEMBER,
        int $addedByChatUserId = 0,
        ?string $joinedAt = null
    ): bool {
        $principal = $this->principalFromLegacyChatUserId($chat_user_id);
        $addedBy = $addedByChatUserId > 0
            ? $this->principalFromLegacyChatUserId($addedByChatUserId)
            : ['type' => null, 'id' => null];

        return $this->upsertPrincipal(
            $chatId,
            $principal['type'],
            $principal['id'],
            $role,
            $addedBy['type'],
            $addedBy['id'],
            $joinedAt
        );
    }

    public function upsertPrincipal(
        int $chatId,
        string $type,
        int $principalId,
        string $role = ChatParticipant::ROLE_MEMBER,
        ?string $addedByType = null,
        ?int $addedById = null,
        ?string $joinedAt = null
    ): bool {
        if ($chatId <= 0 || $principalId <= 0) {
            return false;
        }

        $participant = ChatParticipant::find()
            ->where([
                'chat_id' => $chatId,
                'participant_type' => $type,
                'participant_id' => $principalId,
            ])
            ->one();

        if (!$participant instanceof ChatParticipant) {
            $participant = new ChatParticipant();
            $participant->chat_id = $chatId;
            $participant->participant_type = $type;
            $participant->participant_id = $principalId;
            $participant->created_at = date('Y-m-d H:i:s');
        }

        $participant->role = $this->normalizeRole($role);
        $participant->added_by_type = $addedByType;
        $participant->added_by_id = $addedById;
        $participant->joined_at = $joinedAt ?: date('Y-m-d H:i:s');
        $participant->left_at = null;
        $participant->updated_at = date('Y-m-d H:i:s');

        return (bool)$participant->save(false);
    }

    /**
     * @return int[]
     */
    public function activeChatIdsForChatUserId(int $chat_user_id): array
    {
        if ($chat_user_id <= 0) {
            return [];
        }

        $principal = $this->principalFromLegacyChatUserId($chat_user_id);

        return array_values(array_unique(array_map('intval', ChatParticipant::find()
            ->select('chat_id')
            ->where([
                'participant_type' => $principal['type'],
                'participant_id' => $principal['id'],
                'left_at' => null,
            ])
            ->column())));
    }

    /**
     * @return int[]
     */
    public function activeChatUserIds(int $chatId): array
    {
        if ($chatId <= 0) {
            return [];
        }

        $rows = ChatParticipant::find()
            ->select(['participant_type', 'participant_id'])
            ->where(['chat_id' => $chatId, 'left_at' => null])
            ->asArray()
            ->all();

        $ids = [];
        foreach ($rows as $row) {
            $legacyId = $this->legacyChatUserIdForPrincipal((string)$row['participant_type'], (int)$row['participant_id']);
            if ($legacyId > 0) {
                $ids[] = $legacyId;
            }
        }

        return array_values(array_unique($ids));
    }

    public function activeParticipantCount(int $chatId): int
    {
        if ($chatId <= 0) {
            return 0;
        }

        return (int)ChatParticipant::find()
            ->where(['chat_id' => $chatId, 'left_at' => null])
            ->count();
    }

    public function participantRole(int $chatId, int $chat_user_id): ?string
    {
        if ($chatId <= 0 || $chat_user_id <= 0) {
            return null;
        }

        $principal = $this->principalFromLegacyChatUserId($chat_user_id);
        $role = ChatParticipant::find()
            ->select('role')
            ->where([
                'chat_id' => $chatId,
                'participant_type' => $principal['type'],
                'participant_id' => $principal['id'],
                'left_at' => null,
            ])
            ->scalar();

        return $role !== false ? $this->normalizeRole((string)$role) : null;
    }

    public function existingDialogChatId(int $firstChatUserId, int $secondChatUserId): ?int
    {
        if ($firstChatUserId <= 0 || $secondChatUserId <= 0 || $firstChatUserId === $secondChatUserId) {
            return null;
        }

        $first = $this->principalFromLegacyChatUserId($firstChatUserId);
        $second = $this->principalFromLegacyChatUserId($secondChatUserId);

        $chatId = (new \yii\db\Query())
            ->select('c.id')
            ->from(['c' => Chat::tableName()])
            ->innerJoin(['p1' => ChatParticipant::tableName()], 'p1.chat_id = c.id')
            ->innerJoin(['p2' => ChatParticipant::tableName()], 'p2.chat_id = c.id')
            ->where(['c.is_group' => 0])
            ->andWhere([
                'p1.participant_type' => $first['type'],
                'p1.participant_id' => $first['id'],
                'p1.left_at' => null,
                'p2.participant_type' => $second['type'],
                'p2.participant_id' => $second['id'],
                'p2.left_at' => null,
            ])
            ->orderBy(['c.id' => SORT_DESC])
            ->scalar();

        return $chatId !== false ? (int)$chatId : null;
    }

    public function sharedChatExists(int $firstChatUserId, int $secondChatUserId): bool
    {
        if ($firstChatUserId <= 0 || $secondChatUserId <= 0) {
            return false;
        }

        $first = $this->principalFromLegacyChatUserId($firstChatUserId);
        $second = $this->principalFromLegacyChatUserId($secondChatUserId);

        return (new \yii\db\Query())
            ->from(['p1' => ChatParticipant::tableName()])
            ->innerJoin(['p2' => ChatParticipant::tableName()], 'p1.chat_id = p2.chat_id')
            ->where([
                'p1.participant_type' => $first['type'],
                'p1.participant_id' => $first['id'],
                'p1.left_at' => null,
                'p2.participant_type' => $second['type'],
                'p2.participant_id' => $second['id'],
                'p2.left_at' => null,
            ])
            ->exists();
    }

    public function deleteParticipantsForChat(int $chatId): void
    {
        if ($chatId > 0) {
            ChatParticipant::deleteAll(['chat_id' => $chatId]);
        }
    }

    public function deleteParticipantEverywhereForChatUser(int $chat_user_id): void
    {
        if ($chat_user_id <= 0) {
            return;
        }

        $principal = $this->principalFromLegacyChatUserId($chat_user_id);
        ChatParticipant::deleteAll([
            'participant_type' => $principal['type'],
            'participant_id' => $principal['id'],
        ]);
    }

    /**
     * Legacy migration helpers are now read-only; they exist for console reports only.
     *
     * @return array<string,int>
     */
    public function reconcile(): array
    {
        return [
            'legacy_rows' => $this->tableCount('chat_user'),
            'canonical_rows' => (int)ChatParticipant::find()->count(),
            'legacy_missing_canonical' => 0,
            'canonical_missing_legacy' => 0,
            'canonical_parent_rows' => (int)ChatParticipant::find()
                ->where(['participant_type' => ChatParticipant::TYPE_PARENT])
                ->count(),
            'legacy_staff_offset_rows' => 0,
        ];
    }

    /**
     * @return array<string,int|bool>
     */
    public function backfillFromLegacy(int $limit = 500, bool $dryRun = true): array
    {
        unset($limit, $dryRun);

        return [
            'dry_run' => true,
            'scanned' => 0,
            'inserted' => 0,
            'skipped' => 0,
        ];
    }

    private function normalizeRole(string $role): string
    {
        if ($role === ChatParticipant::ROLE_OWNER) {
            return ChatParticipant::ROLE_OWNER;
        }

        if ($role === ChatParticipant::ROLE_ADMIN || $role === ChatParticipant::ROLE_MODERATOR) {
            return ChatParticipant::ROLE_MODERATOR;
        }

        return ChatParticipant::ROLE_MEMBER;
    }

    private function tableCount(string $table): int
    {
        if ($this->db()->getTableSchema($table, true) === null) {
            return 0;
        }

        return (int)(new \yii\db\Query())->from($table)->count();
    }

    private function db(): Connection
    {
        return Yii::$app->db;
    }
}
