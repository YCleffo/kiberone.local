<?php

namespace backend\services\chat;

use app\models\Chat;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageAttachment;
use backend\services\media\MediaStorageService;
use Yii;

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
            $messageIds = $this->messageIdsForChat($chatId);
            $mediaAssetIds = $this->mediaAssetIdsForMessages($messageIds);
            $mediaPaths = $this->mediaPathsForAssetIds($mediaAssetIds);

            if ($messageIds !== []) {
                Yii::$app->db->createCommand()
                    ->delete('message_status', ['message_id' => $messageIds])
                    ->execute();

                MessageAttachment::deleteAll(['message_id' => $messageIds]);
                $deletedMessages = Message::deleteAll(['id' => $messageIds, 'chat_id' => $chatId]);
            }
            if ($mediaAssetIds !== []) {
                MediaAsset::deleteAll(['id' => $mediaAssetIds]);
            }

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
        $chat = Chat::findOne($chatId);
        if (!$chat instanceof Chat) {
            return [
                'message_ids' => [],
                'media_paths' => [],
                'participant_ids' => [],
                'deleted_messages' => 0,
                'deleted_chat' => 0,
            ];
        }

        $transaction = Yii::$app->db->beginTransaction();
        $messageIds = [];
        $mediaAssetIds = [];
        $mediaPaths = [];
        $participantIds = [];
        $deletedMessages = 0;
        $deletedChat = 0;

        try {
            $participantIds = (new ChatParticipantService())->activeChatUserIds($chatId);

            $messageIds = $this->messageIdsForChat($chatId);
            $messageMediaAssetIds = $this->mediaAssetIdsForMessages($messageIds);
            $chatIconAssetIds = $this->mediaAssetIdsForChatIcon($chat);
            $mediaAssetIds = array_values(array_unique(array_merge($messageMediaAssetIds, $chatIconAssetIds)));
            $mediaPaths = array_values(array_unique(array_merge(
                $this->mediaPathsForAssetIds($messageMediaAssetIds),
                $this->mediaPathsForAssetIds($chatIconAssetIds)
            )));

            if ($messageIds !== []) {
                Yii::$app->db->createCommand()
                    ->delete('message_status', ['message_id' => $messageIds])
                    ->execute();

                MessageAttachment::deleteAll(['message_id' => $messageIds]);
                $deletedMessages = Message::deleteAll(['id' => $messageIds, 'chat_id' => $chatId]);
            }

            if ($mediaAssetIds !== []) {
                MediaAsset::deleteAll(['id' => $mediaAssetIds]);
            }
            (new ChatParticipantService())->deleteParticipantsForChat($chatId);
            $deletedChat = Chat::deleteAll(['id' => $chatId]);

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
    private function mediaPathsForAssetIds(array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }

        return array_values(array_filter(array_map('strval', MediaAsset::find()
            ->select('storage_key')
            ->where(['id' => $assetIds])
            ->column())));
    }

    /**
     * @param string[] $paths
     */
    private function deletePhysicalMedia(array $paths): void
    {
        $storage = new MediaStorageService();
        foreach (array_values(array_unique($paths)) as $path) {
            $storage->deleteStoredPath((string)$path);
        }
    }
}
