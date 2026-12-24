<?php

namespace backend\services\chat;

use backend\components\Pagination;
use backend\components\LockedQuery;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageStatus;
use backend\policies\MessageAccessPolicy;
use backend\serializers\MessageSerializer;
use backend\services\audit\MutationInbox;
use backend\services\audit\MutationOutbox;
use backend\services\media\MediaAssetService;
use backend\services\settings\PrivacySettingsService;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\web\ForbiddenHttpException;
use yii\web\ConflictHttpException;

final class MessageService
{
    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function sendMessage(array $data, int $actor_chat_user_id): array
    {
        return $this->sendMessageAttempt($data, $actor_chat_user_id, 0);
    }

    private function sendMessageAttempt(array $data, int $actor_chat_user_id, int $attempt): array
    {
        $chatId = filter_var($data['chat_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $text = $data['encrypted_text'] ?? '';
        if ($actor_chat_user_id <= 0) {
            return $this->fail('Не авторизован', 401);
        }
        if ($chatId <= 0 || !is_string($text) || $text === '' || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > 10000) {
            return $this->fail('Недостаточно данных');
        }
        if (!$this->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }

        $clientId = $data['client_message_id'] ?? null;
        if ($clientId !== null && (!is_string($clientId) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $clientId))) {
            return $this->fail('Некорректный идентификатор отправки.');
        }
        $mediaIds = [];
        if (isset($data['media_asset_ids']) && is_array($data['media_asset_ids'])) {
            $mediaIds = $data['media_asset_ids'];
        } elseif (isset($data['media_ids']) && is_array($data['media_ids'])) {
            $mediaIds = $data['media_ids'];
        } elseif (isset($data['media_id'])) {
            $mediaIds = [$data['media_id']];
        }

        $normalizedMedia = [];
        foreach ($mediaIds as $mediaId) {
            if ($mediaId === null || $mediaId === '' || $mediaId === 0 || $mediaId === '0') continue;
            $id = filter_var($mediaId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || in_array($id, $normalizedMedia, true)) return $this->fail('Некорректное вложение.');
            $normalizedMedia[] = $id;
        }
        $mediaIds = $normalizedMedia;
        if (count($mediaIds) > 100) return $this->fail('Слишком много вложений.', 422);

        $rejectedMediaUrl = $data['media_url'] ?? 'none';
        if ($mediaIds === [] && (!is_string($rejectedMediaUrl) || !in_array(trim($rejectedMediaUrl), ['', 'none'], true))) {
            return $this->fail('Для вложений сообщения требуется media_id');
        }
        $requestHash = $this->requestHash($text, $mediaIds);
        if ($clientId !== null) {
            $existing = $this->findClientMessage($chatId, $actor_chat_user_id, $clientId);
            if ($existing !== null) return $this->repeatMessageResult($existing, $requestHash);
        }

        $message = new Message();
        $message->chat_id = $chatId;
        $message->sender_id = $actor_chat_user_id;
        $sender = (new ChatParticipantService())->principalFromLegacyChatUserId($actor_chat_user_id);
        $message->sender_type = $sender['type'];
        $message->sender_principal_id = $sender['id'];
        $message->encrypted_text = $text;
        $message->client_message_id = $clientId;
        $message->client_request_hash = $clientId !== null ? $requestHash : null;
        $message->type = 'text';
        $message->media_url = 'none';
        $message->created_at = date('Y-m-d H:i:s');
        $senderName = $this->senderNames([$message])[$actor_chat_user_id] ?? '';

        $transaction = Yii::$app->db->beginTransaction();
        $committed = false;
        try {
            // Serialize message ID allocation and commit within each chat. A cursor must
            // never pass an earlier uncommitted message from the same chat.
            $locked = LockedQuery::all((new Query())->select('id')->from('chat')->where(['id' => $chatId]), Yii::$app->db);
            if ($locked === [] || !$this->hasChatAccess($chatId, $actor_chat_user_id)) {
                $transaction->rollBack();
                return $this->fail('Доступ к чату запрещен.', 403);
            }
            if ($clientId !== null) {
                $existing = $this->findClientMessage($chatId, $actor_chat_user_id, $clientId);
                if ($existing !== null) {
                    $transaction->commit();
                    return $this->repeatMessageResult($existing, $requestHash);
                }
                $receipt = (new MutationInbox())->replay($sender['type'], (int)$sender['id'], 'chat.message.send:' . $chatId, $clientId, $requestHash);
                if ($receipt !== null) {
                    throw new ConflictHttpException('Сообщение этой отправки уже было сохранено и удалено.');
                }
            }
            try {
                (new PrivacySettingsService())->assertCanSendMessage($chatId, $actor_chat_user_id);
            } catch (ForbiddenHttpException $exception) {
                $transaction->rollBack();
                return $this->fail($exception->getMessage(), 403);
            }
            $mediaService = new MediaAssetService();
            $resolvedMedia = [];
            $lockOrder = $mediaIds;
            sort($lockOrder, SORT_NUMERIC);
            foreach ($lockOrder as $mediaId) {
                $asset = $mediaService->findAttachableForOwner($mediaId, $sender['type'], (int)$sender['id'], MediaAsset::PURPOSE_CHAT_MESSAGE, true);
                if ($asset === null) {
                    $transaction->rollBack();
                    return $this->fail('Медиафайл не найден или уже прикреплён');
                }
                $resolvedMedia[$mediaId] = $asset;
            }
            if (!$message->save()) {
                $transaction->rollBack();
                return $this->fail('Не удалось сохранить сообщение', 400, ['errors' => $message->getErrors()]);
            }

            $sortOrder = 0;
            $attachments = [];
            foreach ($mediaIds as $mediaId) {
                $mediaService->attachToMessage($resolvedMedia[$mediaId], (int)$message->id, $sortOrder++);
                $attachments[] = $mediaService->serialize($resolvedMedia[$mediaId]);
            }

            if ($clientId !== null) {
                (new MutationInbox())->complete($sender['type'], (int)$sender['id'], 'chat.message.send:' . $chatId,
                    $clientId, $requestHash, ['id' => (int)$message->id]);
            }

            $outbox = new MutationOutbox();
            $eventId = $outbox->enqueue('chat.message.send', $sender['type'], (int)$sender['id'], 'message', (string)$message->id,
                ['chat_id' => $chatId, 'attachment_count' => count($mediaIds)]);
            $payload = MessageSerializer::serialize($message, $attachments[0]['url'] ?? 'none', false, $attachments, $senderName);
            $transaction->commit();
            $committed = true;
            $outbox->publish($eventId);

            return [
                'success' => true,
                'message' => $payload,
                '_status' => 201,
            ];
        } catch (ConflictHttpException $exception) {
            if (!$committed && $transaction->isActive) {
                $transaction->rollBack();
            }
            return $this->fail($exception->getMessage(), 409);
        } catch (\Throwable $exception) {
            if (!$committed && $transaction->isActive) {
                $transaction->rollBack();
            }
            $driverCode = $exception instanceof \yii\db\Exception ? (int)($exception->errorInfo[1] ?? 0) : 0;
            if (!$committed && $attempt < 2 && in_array($driverCode, [1205, 1213], true)) {
                usleep(random_int(10000, 50000) * ($attempt + 1));
                return $this->sendMessageAttempt($data, $actor_chat_user_id, $attempt + 1);
            }
            Yii::error([
                'event' => 'chat.message.save_failed',
                'chat_id' => $chatId,
                'actor_chat_user_id' => $actor_chat_user_id,
                'exception' => get_class($exception),
                'driver_code' => $driverCode,
            ], __METHOD__);

            return $this->fail('Не удалось сохранить сообщение', 500);
        }
    }

    private function findClientMessage(int $chatId, int $senderId, string $clientId): ?Message
    {
        return Message::findOne(['chat_id' => $chatId, 'sender_id' => $senderId, 'client_message_id' => $clientId]);
    }

    private function requestHash(string $text, array $mediaIds): string
    {
        return hash('sha256', json_encode([$text, $mediaIds], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function repeatMessageResult(Message $existing, string $requestHash): array
    {
        $storedHash = $this->storedRequestHash($existing);
        if (!hash_equals($storedHash, $requestHash)) {
            return $this->fail('Идентификатор отправки уже использован для другого сообщения.', 409);
        }
        return ['success' => true, 'message' => $this->serializeStoredMessage($existing), '_status' => 200];
    }

    private function storedRequestHash(Message $message): string
    {
        return $message->client_request_hash ?? $this->requestHash($message->encrypted_text,
            array_map('intval', $message->getMessageAttachments()->select('media_asset_id')->column()));
    }

    /** Preserve old keyed sends before deletion, under the parent chat lock. */
    public function preserveSendReceipt(Message $message): void
    {
        if ($message->client_message_id === null) return;
        $sender = (new ChatParticipantService())->principalFromLegacyChatUserId((int)$message->sender_id);
        $operation = 'chat.message.send:' . (int)$message->chat_id;
        $hash = $this->storedRequestHash($message);
        $inbox = new MutationInbox();
        if ($inbox->replay($sender['type'], (int)$sender['id'], $operation, $message->client_message_id, $hash) === null) {
            $inbox->complete($sender['type'], (int)$sender['id'], $operation, $message->client_message_id, $hash, ['id' => (int)$message->id]);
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
    private function serializeStoredMessage(Message $message): array
    {
        $messageForPayload = Message::find()
            ->where(['id' => (int)$message->id])
            ->with(['messageAttachments.mediaAsset', 'messageStatuses'])
            ->one() ?: $message;
        $payload = MessageSerializer::serialize(
            $messageForPayload,
            $this->messageMediaUrl($messageForPayload),
            false,
            $this->messageAttachments($messageForPayload),
            $this->senderNames([$messageForPayload])[(int)$messageForPayload->sender_id] ?? ''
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

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $locked = LockedQuery::all((new Query())->select('id')->from('chat')->where(['id' => $chatId]), Yii::$app->db);
            if ($locked === [] || !$this->hasChatAccess($chatId, $actor_chat_user_id)) {
                throw new ForbiddenHttpException('Доступ к чату запрещен.');
            }
            $messages = Message::find()->where(['id' => $ids, 'chat_id' => $chatId])->all();
            if ($messages === []) {
                $transaction->commit();
                return ['success' => true, 'deletedCount' => 0];
            }
            $policy = new MessageAccessPolicy();
            foreach ($messages as $message) {
                $policy->assertCanDeleteForAll($actor_chat_user_id, $message);
                $this->preserveSendReceipt($message);
            }
            $deleteIds = array_map(static fn(Message $message): int => (int)$message->id, $messages);
            Yii::$app->db->createCommand()->delete('message_status', ['message_id' => $deleteIds])->execute();
            $deletedCount = Message::deleteAll(['id' => $deleteIds, 'chat_id' => $chatId]);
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
            Yii::error('Не удалось удалить сообщение.', __METHOD__);

            return $this->fail('Не удалось удалить сообщения');
        }

        return ['success' => true, 'deletedCount' => (int)$deletedCount];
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
        $names = $this->senderNames($messages);
        return array_map(fn(Message $message): array => $this->serializeMessage(
            $message,
            $actor_chat_user_id,
            $names[(int)$message->sender_id] ?? ''
        ), $messages);
    }

    /**
     * @param Message[] $messages
     * @return array<int,string>
     */
    private function senderNames(array $messages): array
    {
        $offset = ChatParticipantService::ADMIN_CHAT_ID_OFFSET;
        $ids = array_unique(array_map(static fn(Message $message): int => (int)$message->sender_id, $messages));
        $studentIds = array_values(array_filter($ids, static fn(int $id): bool => $id > 0 && $id < $offset));
        $staffIds = array_values(array_map(
            static fn(int $id): int => $id - $offset,
            array_filter($ids, static fn(int $id): bool => $id > $offset)
        ));
        $names = [];
        foreach ([['{{%users}}', $studentIds, 0], ['{{%admins}}', $staffIds, $offset]] as [$table, $principalIds, $prefix]) {
            if ($principalIds === []) {
                continue;
            }
            $rows = (new Query())->select(['id', 'first_name', 'last_name'])
                ->from($table)->where(['id' => $principalIds])->all();
            foreach ($rows as $row) {
                $names[(int)$row['id'] + $prefix] = trim($row['first_name'] . ' ' . $row['last_name']);
            }
        }
        return $names;
    }

    /**
     * @return array<string,mixed>
     */
    private function serializeMessage(Message $message, int $actor_chat_user_id, ?string $senderName = null): array
    {
        $attachments = $this->messageAttachments($message);
        $senderName ??= $this->senderNames([$message])[(int)$message->sender_id] ?? '';

        return MessageSerializer::serialize($message, $this->messageMediaUrl($message), $this->isMessageRead($message), $attachments, $senderName)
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
