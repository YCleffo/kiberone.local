<?php

namespace backend\services\chat;

use backend\components\ApiDateTime;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageAttachment;
use backend\services\media\MediaAssetService;
use backend\services\security\RateLimitService;
use DomainException;
use Yii;
use yii\web\UploadedFile;

final class ChatAssetService
{
    /**
     * @return array<string,mixed>
     */
    public function searchByOriginalName(int $chatId, int $actor_chat_user_id, string $query, int $limit = 80): array
    {
        if ($chatId <= 0 || $actor_chat_user_id <= 0 || !(new MessageService())->hasChatAccess($chatId, $actor_chat_user_id)) {
            return $this->fail('Доступ запрещён.', 403);
        }

        $query = trim($query);
        $limit = min(200, max(1, $limit));
        if ($query === '') {
            return ['success' => true, 'results' => []];
        }

        $assetRows = MessageAttachment::find()
            ->alias('ma')
            ->innerJoin(['m' => Message::tableName()], 'm.id = ma.message_id')
            ->innerJoin(['a' => MediaAsset::tableName()], 'a.id = ma.media_asset_id')
            ->select([
                'message_id' => 'm.id',
                'chat_id' => 'm.chat_id',
                'created_at' => 'm.created_at',
                'media_id' => 'a.id',
                'original_name' => 'a.original_name',
                'mime' => 'a.mime_type',
            ])
            ->where(['m.chat_id' => $chatId])
            ->andWhere(['like', 'a.original_name', $query])
            ->orderBy(['m.id' => SORT_ASC])
            ->limit($limit)
            ->asArray()
            ->all();

        $rows = $assetRows;

        return [
            'success' => true,
            'results' => array_map(static fn(array $row): array => [
                'message_id' => (int)$row['message_id'],
                'chat_id' => (int)$row['chat_id'],
                'created_at' => ApiDateTime::iso($row['created_at']),
                'media_id' => (int)$row['media_id'],
                'original_name' => (string)$row['original_name'],
                'mime' => $row['mime'],
                'source' => 'media',
            ], $rows),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function uploadMessageFile(int $chatId, int $uploaderChatUserId, ?UploadedFile $file): array
    {
        if ($chatId <= 0) {
            return $this->fail('chat_id обязателен');
        }
        if ($uploaderChatUserId <= 0 || !(new MessageService())->hasChatAccess($chatId, $uploaderChatUserId)) {
            return $this->fail('Доступ к чату запрещен.', 403);
        }
        if (!$this->hitRateLimit('chat_upload', $uploaderChatUserId, 20, 60)) {
            return $this->fail('Слишком много попыток загрузки', 429);
        }
        if (!$file) {
            return $this->fail('Файл не был загружен');
        }

        try {
            $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($uploaderChatUserId);
            $asset = (new MediaAssetService())->createChatMessageAsset($file, $principal['type'], (int)$principal['id']);
        } catch (DomainException $exception) {
            return $this->fail($exception->getMessage());
        } catch (\RuntimeException $exception) {
            Yii::error('Не удалось сохранить медиафайл.', __METHOD__);
            return $this->fail('Ошибка сохранения файла');
        }

        return $this->successAsset($asset);
    }

    /**
     * @return array<string,mixed>
     */
    public function uploadIcon(int $uploaderChatUserId, ?UploadedFile $file): array
    {
        if ($uploaderChatUserId <= 0) {
            return $this->fail('Не удалось определить профиль участника чата.', 401);
        }
        if (!$this->hitRateLimit('chat_icon_upload', $uploaderChatUserId, 10, 60)) {
            return $this->fail('Слишком много попыток загрузки', 429);
        }
        if (!$file) {
            return $this->fail('Файл не был загружен');
        }

        try {
            $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($uploaderChatUserId);
            $asset = (new MediaAssetService())->createChatIconAsset($file, $principal['type'], (int)$principal['id']);
        } catch (DomainException $exception) {
            return $this->fail($exception->getMessage());
        } catch (\RuntimeException $exception) {
            Yii::error('Не удалось сохранить медиафайл иконки чата.', __METHOD__);
            return $this->fail('Ошибка сохранения файла');
        }

        return $this->successAsset($asset);
    }

    /**
     * @return array<string,mixed>
     */
    private function successAsset(MediaAsset $asset): array
    {
        $assetService = new MediaAssetService();

        return [
            'success' => true,
            'media_id' => (int)$asset->id,
            'asset_id' => (int)$asset->id,
            'url' => $assetService->buildDownloadUrl($asset),
            'name' => $asset->original_name,
            'extension' => pathinfo((string)$asset->original_name, PATHINFO_EXTENSION) ?: null,
            'mime' => $asset->mime_type,
            'size' => (int)$asset->size_bytes,
        ];
    }

    public function deleteMedia(int $mediaId, int $uploaderChatUserId): array
    {
        if ($mediaId <= 0 || $uploaderChatUserId <= 0) {
            return $this->fail('Недостаточно данных');
        }

        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($uploaderChatUserId);

        // Try to find in MediaAsset first
        $asset = MediaAsset::find()
            ->where([
                'id' => $mediaId,
                'owner_type' => $principal['type'],
                'owner_id' => (int)$principal['id'],
                'deleted_at' => null,
            ])
            ->one();

        if ($asset instanceof MediaAsset) {
            $asset->status = MediaAsset::STATUS_DELETED;
            $asset->deleted_at = date('Y-m-d H:i:s');
            if ($asset->save(false)) {
                return ['success' => true];
            }
            return $this->fail('Не удалось удалить файл');
        }


        return $this->fail('Файл не найден или уже удален', 404);
    }

    private function hitRateLimit(string $bucket, int $actorId, int $maxAttempts, int $windowSeconds): bool
    {
        return (new RateLimitService())->hit(
            $bucket,
            $actorId . ':' . (string)(Yii::$app->request->userIP ?? ''),
            $maxAttempts,
            $windowSeconds
        );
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
