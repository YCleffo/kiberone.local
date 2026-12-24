<?php

namespace backend\services\media;

use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmissionAttachment;
use app\models\MediaAsset;
use app\models\MessageAttachment;
use backend\serializers\MediaAssetSerializer;
use DomainException;
use RuntimeException;
use Yii;
use yii\web\UploadedFile;

final class MediaAssetService
{
    public function createChatMessageAsset(UploadedFile $file, string $ownerType, int $ownerId): MediaAsset
    {
        $stored = (new MediaStorageService())->storeChatFile($file);

        return $this->createAsset($stored, $ownerType, $ownerId, MediaAsset::PURPOSE_CHAT_MESSAGE);
    }

    public function createChatIconAsset(UploadedFile $file, string $ownerType, int $ownerId): MediaAsset
    {
        $stored = (new MediaStorageService())->storeChatIcon($file);

        return $this->createAsset($stored, $ownerType, $ownerId, MediaAsset::PURPOSE_CHAT_ICON);
    }

    public function createHomeworkAsset(UploadedFile $file, string $ownerType, int $ownerId): MediaAsset
    {
        $stored = (new MediaStorageService())->storeHomeworkFile($file);

        return $this->createAsset($stored, $ownerType, $ownerId, MediaAsset::PURPOSE_HOMEWORK);
    }

    public function createHomeworkSubmissionAsset(UploadedFile $file, string $ownerType, int $ownerId): MediaAsset
    {
        $stored = (new MediaStorageService())->storeHomeworkSubmissionFile($file);

        return $this->createAsset($stored, $ownerType, $ownerId, MediaAsset::PURPOSE_HOMEWORK_SUBMISSION);
    }

    public function findAttachableForOwner(int $assetId, string $ownerType, int $ownerId, string $purpose, bool $lock = false): ?MediaAsset
    {
        /** @var MediaAsset|null $asset */
        $query = MediaAsset::find()
            ->where([
                'id' => $assetId,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'purpose' => $purpose,
                'deleted_at' => null,
            ])
            ->andWhere(['in', 'status', [MediaAsset::STATUS_UPLOADED, MediaAsset::STATUS_PENDING]]);

        if ($lock) {
            $rows = \backend\components\LockedQuery::all($query, Yii::$app->db);
            if ($rows === []) return null;
            $asset = MediaAsset::instantiate($rows[0]);
            MediaAsset::populateRecord($asset, $rows[0]);
            $asset->afterFind();
            return $asset;
        }
        $asset = $query->one();

        return $asset;
    }

    public function attachToMessage(MediaAsset $asset, int $messageId, int $sortOrder = 0): void
    {
        $join = new MessageAttachment();
        $join->message_id = $messageId;
        $join->media_asset_id = (int)$asset->id;
        $join->sort_order = $sortOrder;
        $join->created_at = $this->now();
        if (!$join->save()) {
            throw new RuntimeException('Не удалось прикрепить медиафайл к сообщению.');
        }

        $this->markAttached($asset);
    }

    public function attachToHomework(MediaAsset $asset, int $homeworkId, int $sortOrder = 0): void
    {
        $join = new HomeworkMediaAttachment();
        $join->homework_id = $homeworkId;
        $join->media_asset_id = (int)$asset->id;
        $join->sort_order = $sortOrder;
        $join->created_at = $this->now();
        if (!$join->save()) {
            throw new RuntimeException('Не удалось прикрепить медиафайл к домашнему заданию.');
        }

        $this->markAttached($asset);
    }

    public function attachToSubmission(MediaAsset $asset, int $submissionId, int $sortOrder = 0): void
    {
        $join = new HomeworkSubmissionAttachment();
        $join->submission_id = $submissionId;
        $join->media_asset_id = (int)$asset->id;
        $join->sort_order = $sortOrder;
        $join->created_at = $this->now();
        if (!$join->save()) {
            throw new RuntimeException('Не удалось прикрепить медиафайл к ответу на домашнее задание.');
        }

        $this->markAttached($asset);
    }

    /**
     * @return array<string,mixed>
     */
    public function serialize(MediaAsset $asset): array
    {
        return MediaAssetSerializer::serialize($asset, $this->buildDownloadUrl($asset));
    }

    /**
     * @param MediaAsset[] $assets
     * @return array<int,array<string,mixed>>
     */
    public function serializeList(array $assets): array
    {
        return array_map(fn(MediaAsset $asset): array => $this->serialize($asset), $assets);
    }

    public function buildDownloadUrl(MediaAsset $asset): string
    {
        $ticket = (new MediaDownloadTicketService())->issueAsset($asset);

        return '/api/v1/media/assets/' . (int)$asset->id . '/download?' . http_build_query([
            'name' => (string)$asset->original_name,
            'expires' => $ticket['expires'],
            'ticket' => $ticket['ticket'],
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string,mixed> $stored
     */
    private function createAsset(array $stored, string $ownerType, int $ownerId, string $purpose): MediaAsset
    {
        if ($ownerId <= 0) {
            (new MediaStorageService())->deleteStoredPath((string)$stored['storage_path']);
            throw new DomainException('Некорректный владелец медиа.');
        }

        $asset = new MediaAsset();
        $asset->owner_type = $ownerType;
        $asset->owner_id = $ownerId;
        $asset->purpose = $purpose;
        $asset->storage_disk = 'private';
        $asset->storage_key = $stored['storage_path'];
        $asset->original_name = $stored['original_name'];
        $asset->mime_type = $stored['mime'];
        $asset->size_bytes = (int)$stored['size'];
        $asset->checksum_sha256 = $stored['checksum_sha256'];
        $asset->status = MediaAsset::STATUS_UPLOADED;
        $asset->created_at = $this->now();

        if (!$asset->save()) {
            (new MediaStorageService())->deleteStoredPath((string)$stored['storage_path']);
            throw new RuntimeException('Не удалось создать медиафайл.');
        }

        return $asset;
    }

    public function markAttached(MediaAsset $asset): void
    {
        $asset->status = MediaAsset::STATUS_ATTACHED;
        $asset->attached_at = $this->now();
        if (!$asset->save(false, ['status', 'attached_at'])) {
            throw new RuntimeException('Не удалось отметить медиафайл как прикреплённый.');
        }
    }

    public function deleteAsset(MediaAsset $asset): void
    {
        $path = $asset->storage_key;
        if (!empty($path)) {
            (new MediaStorageService())->deleteStoredPath((string)$path);
        }
        $asset->delete();
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
