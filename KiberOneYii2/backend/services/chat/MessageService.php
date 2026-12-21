<?php

namespace backend\services\chat;

use backend\components\Pagination;
use backend\components\LockedQuery;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageStatus;
use backend\policies\MessageAccessPolicy;
use backend\serializers\MessageSerializer;
use backend\services\media\MediaAssetService;
use backend\services\settings\PrivacySettingsService;
use Yii;
use yii\db\Expression;
use yii\web\ForbiddenHttpException;

final class MessageService
{
    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function sendMessage(array $data, int $actor_chat_user_id): array
    {
        $chatId = (int)($data['chat_id'] ?? 0);
        $text = (string)($data['encrypted_text'] ?? '');
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован', 401);
        }
        if ($chatId <= 0 || $text === '') {
            return $this->fail('Недостаточно данных');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        try {
            (new PrivacySettingsService())->assertCanSendMessage($chatId, $actor_chat_user_id);
        } catch (ForbiddenHttpException $exception) {
            return $this->fail($exception->getMessage(), 403);
        }

        $mediaIds = [];
        if (isset($data['media_asset_ids']) && is_array($data['media_asset_ids'])) {
            $mediaIds = $data['media_asset_ids'];
        } elseif (isset($data['media_ids']) && is_array($data['media_ids'])) {
            $mediaIds = $data['media_ids'];
        } elseif (isset($data['media_id'])) {
            $mediaIds = [$data['media_id']];
        }

        $resolvedMediaList = [];
        foreach ($mediaIds as $mId) {
            $resolved = $this->resolveAttachableMedia($mId, $actor_chat_user_id, $chatId);
            if (is_array($resolved)) {
                return $resolved;
            }
            if ($resolved !== null) {
                $resolvedMediaList[] = $resolved;
            }
        }

        $rejectedMediaUrl = trim((string)($data['media_url'] ?? 'none'));
        if (empty($resolvedMediaList) && $rejectedMediaUrl !== '' && $rejectedMediaUrl !== 'none') {
            return $this->fail('Для вложений сообщения требуется media_id');
        }

        $message = new Message();
        $message->chat_id = $chatId;
        $message->sender_id = $actor_chat_user_id;
        $sender = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
        $message->sender_type = $sender['type'];
        $message->sender_principal_id = $sender['id'];
        $message->encrypted_text = $text;
        $message->type = 'text';
        $message->media_url = 'none';
        $message->created_at = date('Y-m-d H:i:s');

        $transaction = Yii::$app->db->beginTransaction();
        $committed = false;
        try {
            if (!$message->save()) {
                $transaction->rollBack();
                return $this->fail('Не удалось сохранить сообщение', 400, ['errors' => $message->getErrors()]);
            }

            $sortOrder = 0;
            foreach ($resolvedMediaList as $resolvedMedia) {
                (new MediaAssetService())->attachToMessage($resolvedMedia, (int)$message->id, $sortOrder++);
            }

            $transaction->commit();
            $committed = true;

            $messageForPayload = Message::find()
                ->where(['id' => (int)$message->id])
                ->with(['messageAttachments.mediaAsset', 'messageStatuses'])
                ->one() ?: $message;
            $payload = $this->broadcastStoredMessage($messageForPayload);

            return [
                'success' => true,
                'message' => $payload,
                '_status' => 201,
            ];
        } catch (\Throwable $exception) {
            if (!$committed && $transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error([
                'event' => 'chat.message.save_failed',
                'chat_id' => $chatId,
                'actor_chat_user_id' => $actor_chat_user_id,
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ], __METHOD__);

            return $this->fail('Не удалось сохранить сообщение', 500);
        }
    }

    public function updateMessage(array $data, int $actor_chat_user_id): array
    {
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован', 401);
        }
        $messageId = (int)($data['message_id'] ?? $data['id'] ?? 0);
        if ($messageId <= 0) {
            return $this->fail('Недостаточно данных');
        }
        $text = $data['encrypted_text'] ?? $data['content'] ?? $data['text'] ?? '';
        $text = is_string($text) ? $text : '';
        if (trim($text) === '') {
            return $this->fail('Текст сообщения не может быть пустым');
        }
        if (mb_strlen($text, 'UTF-8') > 10000) {
            return $this->fail('Сообщение слишком длинное', 422);
        }

        $message = Message::find()
            ->where(['id' => $messageId])
            ->with(['messageAttachments.mediaAsset', 'messageStatuses'])
            ->one();
        if (!$message instanceof Message) {
            return $this->fail('Сообщение не найдено', 404);
        }
        if (!$this->hasChatAccess((int)$message->chat_id, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }
        if (!empty($message->deleted_at)) {
            return $this->fail('Сообщение не найдено', 404);
        }
        if ((string)$message->type !== 'text') {
            return $this->fail('Можно изменить только текстовое сообщение');
        }

        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
        if ($message->sender_type !== null && $message->sender_principal_id !== null) {
            if ((string)$message->sender_type !== $principal['type']
                || (int)$message->sender_principal_id !== (int)$principal['id']) {
                return $this->fail('Редактировать можно только собственное сообщение', 403);
            }
        } elseif ((int)$message->sender_id !== $actor_chat_user_id) {
            return $this->fail('Редактировать можно только собственное сообщение', 403);
        }

        $message->encrypted_text = $text;
        if (!$message->save(false, ['encrypted_text'])) {
            return $this->fail('Не удалось обновить сообщение', 500);
        }

        $message = Message::find()
            ->where(['id' => $messageId])
            ->with(['messageAttachments.mediaAsset', 'messageStatuses'])
            ->one() ?: $message;

        return [
            'success' => true,
            'message' => $this->serializeMessage($message, $actor_chat_user_id),
        ];
    }

    public function hasChatAccess(int $chatId, int $chat_user_id): bool
    {
        return (new ChatParticipantService())->hasActiveParticipant($chatId, $chat_user_id);
    }

    /**
     * @return array<string,mixed>
     */
    public function broadcastStoredMessage(Message $message): array
    {
        $messageForPayload = Message::find()
            ->where(['id' => (int)$message->id])
            ->with(['messageAttachments.mediaAsset', 'messageStatuses'])
            ->one() ?: $message;
        $payload = MessageSerializer::serialize(
            $messageForPayload,
            $this->messageMediaUrl($messageForPayload),
            false,
            $this->messageAttachments($messageForPayload)
        );
        return $payload;
    }

    /**
     * @return array<string,mixed>
     */
    public function lastMessage(int $chatId, int $actor_chat_user_id): array
    {
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ запрещён.', 403);
        }

        $message = Message::find()
            ->where(['chat_id' => $chatId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])
            ->one();

        return [
            'success' => true,
            'message' => $message instanceof Message ? $this->serializeMessage($message, $actor_chat_user_id) : null,
        ];
    }

    /**
     * @param int[] $chatIds Chat memberships already resolved by ChatService.
     * @return array<int,array<string,mixed>>
     */
    public function latestMessagesForChats(array $chatIds, int $actor_chat_user_id): array
    {
        if ($chatIds === []) {
            return [];
        }

        $latestIds = Message::find()
            ->select(new Expression('MAX([[id]])'))
            ->where(['chat_id' => $chatIds])
            ->groupBy('chat_id');
        $messages = Message::find()
            ->where(['id' => $latestIds])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->indexBy('chat_id')
            ->all();

        return $this->serializeMessages($messages, $actor_chat_user_id);
    }

    /**
     * @return array<string,mixed>
     */
    public function listMessages(int $chatId, int $actor_chat_user_id, int $offset = 0, int $limit = Pagination::CHAT_DEFAULT): array
    {
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ запрещён.', 403);
        }

        $messages = Message::find()
            ->where(['chat_id' => $chatId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->orderBy(['id' => SORT_DESC])
            ->offset(max(0, $offset))
            ->limit($this->normalizeLimit($limit))
            ->all();

        return [
            'success' => true,
            'messages' => array_reverse($this->serializeMessages($messages, $actor_chat_user_id)),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function messagesBefore(int $chatId, int $beforeId, int $actor_chat_user_id, int $limit = Pagination::CHAT_DEFAULT): array
    {
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ запрещён.', 403);
        }

        $messages = Message::find()
            ->where(['chat_id' => $chatId])
            ->andWhere(['<', 'id', $beforeId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->orderBy(['id' => SORT_DESC])
            ->limit($this->normalizeLimit($limit))
            ->all();

        return [
            'success' => true,
            'messages' => array_reverse($this->serializeMessages($messages, $actor_chat_user_id)),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function messagesAfter(int $chatId, int $afterId, int $actor_chat_user_id, int $limit = Pagination::CHAT_DEFAULT): array
    {
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ запрещён.', 403);
        }

        $messages = Message::find()
            ->where(['chat_id' => $chatId])
            ->andWhere(['>', 'id', $afterId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->orderBy(['id' => SORT_ASC])
            ->limit($this->normalizeLimit($limit))
            ->all();

        return [
            'success' => true,
            'messages' => $this->serializeMessages($messages, $actor_chat_user_id),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function messageContext(int $chatId, int $messageId, int $actor_chat_user_id, int $limit = Pagination::CHAT_CONTEXT_DEFAULT): array
    {
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ запрещён.', 403);
        }

        $limit = Pagination::clamp($limit, Pagination::CHAT_CONTEXT_MAX, Pagination::CHAT_CONTEXT_MIN);
        $target = Message::find()
            ->where(['id' => $messageId, 'chat_id' => $chatId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->one();

        if (!$target instanceof Message) {
            return $this->fail('Сообщение не найдено', 404, ['messages' => []]);
        }

        $sideLimit = (int)floor(($limit - 1) / 2);
        $before = Message::find()
            ->where(['chat_id' => $chatId])
            ->andWhere(['<', 'id', $messageId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->orderBy(['id' => SORT_DESC])
            ->limit($sideLimit)
            ->all();

        $after = Message::find()
            ->where(['chat_id' => $chatId])
            ->andWhere(['>', 'id', $messageId])
            ->with(['messageStatuses', 'messageAttachments.mediaAsset'])
            ->orderBy(['id' => SORT_ASC])
            ->limit($sideLimit)
            ->all();

        $messages = array_merge(array_reverse($before), [$target], $after);

        return [
            'success' => true,
            'messages' => $this->serializeMessages($messages, $actor_chat_user_id),
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function markAsRead(array $data, int $actor_chat_user_id): array
    {
        $chatId = (int)($data['chat_id'] ?? 0);
        $messageIds = $data['message_ids'] ?? [];
        if ($chatId <= 0 || !is_array($messageIds) || $messageIds === []) {
            return $this->fail('Требуются chat_id и message_ids');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        $messageIds = array_values(array_unique(array_filter(array_map('intval', $messageIds), static fn(int $id): bool => $id > 0)));
        if ($messageIds === []) {
            return $this->fail('Некорректный формат message_ids');
        }

        $db = Yii::$app->db;
        return $db->transaction(function () use ($db, $chatId, $messageIds, $actor_chat_user_id): array {
            // Lock messages in ID order so concurrent read batches cannot insert duplicate receipts.
            $validMessages = LockedQuery::all(Message::find()->select('id')
                ->where(['chat_id' => $chatId, 'id' => $messageIds])
                ->orderBy(['id' => SORT_ASC]), $db);
            $validMessageIds = array_map('intval', array_column($validMessages, 'id'));
            if ($validMessageIds === []) {
                return $this->fail('Сообщения не найдены', 404);
            }

            $reader = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
            $attributes = [
                'reader_type' => $reader['type'],
                'reader_principal_id' => $reader['id'],
                'is_read' => 1,
                'read_at' => date('Y-m-d H:i:s'),
            ];
            $receipts = LockedQuery::all(MessageStatus::find()
                ->select(['id', 'message_id'])
                ->where(['message_id' => $validMessageIds])
                ->andWhere(['or', [
                    'reader_type' => $reader['type'],
                    'reader_principal_id' => $reader['id'],
                ], ['user_id' => $actor_chat_user_id]])
                ->orderBy(['id' => SORT_ASC]), $db);

            if ($receipts !== []) {
                MessageStatus::updateAll($attributes, ['id' => array_column($receipts, 'id')]);
            }
            $missingIds = array_diff($validMessageIds, array_column($receipts, 'message_id'));
            if ($missingIds !== []) {
                $rows = array_map(static fn(int $id): array => array_merge([$id, $actor_chat_user_id], array_values($attributes)), $missingIds);
                $db->createCommand()->batchInsert(
                    MessageStatus::tableName(),
                    array_merge(['message_id', 'user_id'], array_keys($attributes)),
                    $rows
                )->execute();
            }

            return ['success' => true, 'message_ids' => $validMessageIds];
        });
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function deleteMessages(array $data, int $actor_chat_user_id): array
    {
        $chatId = (int)($data['chat_id'] ?? 0);
        $ids = $data['message_ids'] ?? [];
        if (!is_array($ids) || $ids === [] || $chatId <= 0) {
            return $this->fail('Данные');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return $this->fail('Требуются message_ids');
        }

        $messages = Message::find()
            ->where(['id' => $ids, 'chat_id' => $chatId])
            ->all();
        if ($messages === []) {
            return ['success' => true, 'deletedCount' => 0];
        }

        $policy = new MessageAccessPolicy();
        try {
            foreach ($messages as $message) {
                $policy->assertCanDeleteForAll($actor_chat_user_id, $message);
            }
        } catch (\yii\web\ForbiddenHttpException $exception) {
            return $this->fail($exception->getMessage(), 403);
        }

        $deleteIds = array_map(static fn(Message $message): int => (int)$message->id, $messages);
        $transaction = Yii::$app->db->beginTransaction();
        try {
            Yii::$app->db->createCommand()->delete('message_status', ['message_id' => $deleteIds])->execute();
            $deletedCount = Message::deleteAll(['id' => $deleteIds, 'chat_id' => $chatId]);
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error('Не удалось удалить сообщение.', __METHOD__);

            return $this->fail('Не удалось удалить сообщения');
        }

        return ['success' => true, 'deletedCount' => (int)$deletedCount];
    }

    /**
     * @param mixed $mediaId
     * @return MediaAsset|array<string,mixed>|null
     */
    private function resolveAttachableMedia($mediaId, int $actor_chat_user_id, int $chatId)
    {
        $mediaId = (int)$mediaId;
        if ($mediaId <= 0) {
            return null;
        }

        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
        $asset = (new MediaAssetService())->findAttachableForOwner(
            $mediaId,
            $principal['type'],
            (int)$principal['id'],
            MediaAsset::PURPOSE_CHAT_MESSAGE
        );
        if ($asset instanceof MediaAsset) {
            return $asset;
        }

        return $this->fail('Медиафайл не найден или уже прикреплён');
    }

    private function messageMediaUrl(Message $message): string
    {
        $attachments = $this->messageAttachments($message);
        if ($attachments !== []) {
            return (string)$attachments[0]['url'];
        }

        return 'none';
    }

    /**
     * @param Message[] $messages
     * @return array<int,array<string,mixed>>
     */
    private function serializeMessages(array $messages, int $actor_chat_user_id): array
    {
        return array_map(fn(Message $message): array => $this->serializeMessage($message, $actor_chat_user_id), $messages);
    }

    /**
     * @return array<string,mixed>
     */
    private function serializeMessage(Message $message, int $actor_chat_user_id): array
    {
        $attachments = $this->messageAttachments($message);

        return MessageSerializer::serialize($message, $this->messageMediaUrl($message), $this->isMessageRead($message), $attachments)
            + ['read_by_me' => $this->isReadByActor($message, $actor_chat_user_id)];
    }

    private function isReadByActor(Message $message, int $actor_chat_user_id): bool
    {
        $actor = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
        foreach ($message->messageStatuses as $status) {
            if ((int)$status->is_read === 1 && (
                ((string)$status->reader_type === $actor['type'] && (int)$status->reader_principal_id === $actor['id'])
                || (int)$status->user_id === $actor_chat_user_id
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function messageAttachments(Message $message): array
    {
        $attachments = [];

        foreach ($message->messageAttachments as $attachment) {
            if ($attachment->mediaAsset instanceof MediaAsset) {
                $attachments[] = (new MediaAssetService())->serialize($attachment->mediaAsset);
            }
        }

        return $attachments;
    }

    private function isMessageRead(Message $message): bool
    {
        foreach ($message->messageStatuses as $status) {
            if ((int)$status->is_read !== 1) {
                continue;
            }

            if ($message->sender_type !== null && $message->sender_principal_id !== null && $status->reader_type !== null && $status->reader_principal_id !== null) {
                if ((string)$status->reader_type !== (string)$message->sender_type || (int)$status->reader_principal_id !== (int)$message->sender_principal_id) {
                    return true;
                }
                continue;
            }

            if ((int)$status->user_id !== (int)$message->sender_id) {
                return true;
            }
        }

        return false;
    }

    private function normalizeLimit(int $limit): int
    {
        return Pagination::clamp($limit);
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
