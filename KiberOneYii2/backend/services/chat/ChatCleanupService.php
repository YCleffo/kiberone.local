<?php

namespace backend\services\chat;

use app\models\Chat;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageAttachment;
use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmissionAttachment;
use backend\components\LockedQuery;
use backend\services\media\MediaStorageService;
use Yii;
use yii\db\Connection;

final class ChatCleanupService
{
    /**
     * @return array{message_ids:int[], media_paths:string[], deleted_messages:int}
     * @throws \Throwable
     */
    public function clearHistoryForAll(int $chatId): array
    {
        $transaction = Yii::$app->db->beginTransaction();
        $messageIds = [];
        $mediaAssetIds = [];
        $mediaPaths = [];
        $deletedMessages = 0;

        try {
            if (LockedQuery::all(Chat::find()->select('id')->where(['id' => $chatId]), Yii::$app->db) === []) {
                $transaction->commit();
                return ['message_ids' => [], 'media_paths' => [], 'deleted_messages' => 0];
            }
            $messageIds = $this->messageIdsForChat($chatId);
            $mediaAssetIds = $this->mediaAssetIdsForMessages($messageIds);

            if ($messageIds !== []) {
                $this->preserveReceipts($messageIds);
                Yii::$app->db->createCommand()
                    ->delete('message_status', ['message_id' => $messageIds])
                    ->execute();

                MessageAttachment::deleteAll(['message_id' => $messageIds]);
                $deletedMessages = Message::deleteAll(['id' => $messageIds, 'chat_id' => $chatId]);
            }
            $mediaPaths = $this->deleteUnreferencedAssets($mediaAssetIds);

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        $this->deletePhysicalMedia($mediaPaths);

        return [
            'message_ids' => $messageIds,
            'media_paths' => $mediaPaths,
            'deleted_messages' => (int)$deletedMessages,
        ];
    }

    /**
     * @return array{message_ids:int[], media_paths:string[], participant_ids:int[], deleted_messages:int, deleted_chat:int}
     * @throws \Throwable
     */
    public function deleteChatForAll(int $chatId): array
    {
        $transaction = Yii::$app->db->beginTransaction();
        $messageIds = [];
        $mediaAssetIds = [];
        $mediaPaths = [];
        $participantIds = [];
        $deletedMessages = 0;
        $deletedChat = 0;

        try {
            $locked = LockedQuery::all(Chat::find()->where(['id' => $chatId]), Yii::$app->db);
            if ($locked === []) {
                $transaction->commit();
                return ['message_ids' => [], 'media_paths' => [], 'participant_ids' => [], 'deleted_messages' => 0, 'deleted_chat' => 0];
            }
            $chat = new Chat();
            Chat::populateRecord($chat, $locked[0]);
            $participantIds = (new ChatParticipantService())->activeChatUserIds($chatId);

            $messageIds = $this->messageIdsForChat($chatId);
            $messageMediaAssetIds = $this->mediaAssetIdsForMessages($messageIds);
            $chatIconAssetIds = $this->mediaAssetIdsForChatIcon($chat);
            $mediaAssetIds = array_values(array_unique(array_merge($messageMediaAssetIds, $chatIconAssetIds)));
            if ($messageIds !== []) {
                $this->preserveReceipts($messageIds);
                Yii::$app->db->createCommand()
                    ->delete('message_status', ['message_id' => $messageIds])
                    ->execute();

                MessageAttachment::deleteAll(['message_id' => $messageIds]);
                $deletedMessages = Message::deleteAll(['id' => $messageIds, 'chat_id' => $chatId]);
            }

            (new ChatParticipantService())->deleteParticipantsForChat($chatId);
            $deletedChat = Chat::deleteAll(['id' => $chatId]);
            $mediaPaths = $this->deleteUnreferencedAssets($mediaAssetIds);

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        $this->deletePhysicalMedia($mediaPaths);

        return [
            'message_ids' => $messageIds,
            'media_paths' => $mediaPaths,
            'participant_ids' => array_values(array_unique($participantIds)),
            'deleted_messages' => (int)$deletedMessages,
            'deleted_chat' => (int)$deletedChat,
        ];
    }

    private function preserveReceipts(array $messageIds): void
    {
        $service = new MessageService();
        foreach (Message::find()->where(['id' => $messageIds])->andWhere(['not', ['client_message_id' => null]])->each() as $message) {
            $service->preserveSendReceipt($message);
        }
    }

    /**
     * @return int[]
     */
    private function messageIdsForChat(int $chatId): array
    {
        if ($chatId <= 0) {
            return [];
        }

        return array_map('intval', Message::find()
            ->select('id')
            ->where(['chat_id' => $chatId])
            ->column());
    }

    /**
     * @param int[] $messageIds
     * @return int[]
     */
    private function mediaAssetIdsForMessages(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        return array_map('intval', MessageAttachment::find()
            ->select('media_asset_id')
            ->where(['message_id' => $messageIds])
            ->column());
    }

    /**
     * @return int[]
     */
    private function mediaAssetIdsForChatIcon(Chat $chat): array
    {
        $icon = trim((string)$chat->icon);
        if ($icon === '' || strpos($icon, 'chat-asset-icon:') !== 0) {
            return [];
        }

        $assetId = (int)substr($icon, strlen('chat-asset-icon:'));

        return $assetId > 0 ? [$assetId] : [];
    }

    /**
     * @param int[] $assetIds
     * @return string[]
     */
    private function deleteUnreferencedAssets(array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }
        $db = Yii::$app->db;
        $locked = LockedQuery::all(MediaAsset::find()->select(['id', 'storage_key'])
            ->where(['id' => $assetIds])->orderBy(['id' => SORT_ASC]), $db);
        $paths = [];
        foreach ($locked as $asset) {
            $id = (int)$asset['id'];
            foreach ([MessageAttachment::class, HomeworkMediaAttachment::class, HomeworkSubmissionAttachment::class] as $model) {
                if (LockedQuery::all($model::find()->select('media_asset_id')->where(['media_asset_id' => $id])->limit(1), $db) !== []) {
                    continue 2;
                }
            }
            if (Chat::find()->where(['icon' => 'chat-asset-icon:' . $id])->exists()) {
                continue;
            }
            MediaAsset::deleteAll(['id' => $id]);
            $paths[] = (string)$asset['storage_key'];
        }
        return array_values(array_filter($paths));
    }

    /**
     * @param string[] $paths
     */
    private function deletePhysicalMedia(array $paths): void
    {
        if ($paths === []) return;
        $db = Yii::$app->db;
        if ($db->getTransaction() !== null) {
            $commit = $rollback = null;
            $detach = static function () use ($db, &$commit, &$rollback): void {
                $db->off(Connection::EVENT_COMMIT_TRANSACTION, $commit);
                $db->off(Connection::EVENT_ROLLBACK_TRANSACTION, $rollback);
            };
            $commit = function () use ($detach, $paths): void {
                $detach();
                $this->deletePhysicalMedia($paths);
            };
            $rollback = static function () use ($detach): void { $detach(); };
            $db->on(Connection::EVENT_COMMIT_TRANSACTION, $commit);
            $db->on(Connection::EVENT_ROLLBACK_TRANSACTION, $rollback);
            return;
        }
        $storage = new MediaStorageService();
        foreach (array_values(array_unique($paths)) as $path) {
            try {
                if (!MediaAsset::find()->where(['storage_key' => $path])->exists()) {
                    $storage->deleteStoredPath((string)$path);
                }
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'chat.media_cleanup_failed', 'exception' => get_class($exception)], __METHOD__);
            }
        }
    }
}
