<?php

namespace backend\services\media;

use app\models\ChatParticipant;
use app\models\HomeworkAttachment;
use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmissionAttachment;
use app\models\MediaAsset;
use app\models\MessageAttachment;
use Yii;

final class MediaAssetBackfillService
{
    private MediaStorageService $storage;

    public function __construct(?MediaStorageService $storage = null)
    {
        $this->storage = $storage ?: new MediaStorageService();
    }

    public function backfill(int $limit = 100, bool $dryRun = true): array
    {
        $limit = max(1, $limit);

        return [
            'dry_run' => $dryRun,
            'homework_attachment' => $this->backfillHomeworkAttachment($limit, $dryRun),
        ];
    }

    public function reconcile(): array
    {
        return [
            'homework_attachment' => [
                'missing_assets' => $this->countHomeworkAttachmentMissingAssets(),
                'missing_homework_joins' => $this->countHomeworkAttachmentMissingHomeworkJoins(),
                'missing_submission_joins' => $this->countHomeworkAttachmentMissingSubmissionJoins(),
            ],
        ];
    }


    private function backfillHomeworkAttachment(int $limit, bool $dryRun): array
    {
        $summary = ['scanned' => 0, 'assets_created' => 0, 'homework_joins_created' => 0, 'submission_joins_created' => 0, 'skipped' => 0];
        $items = HomeworkAttachment::find()
            ->where(['not', ['storage_path' => null]])
            ->orderBy(['id' => SORT_ASC])
            ->limit($limit)
            ->all();

        foreach ($items as $attachment) {
            $summary['scanned']++;
            $storageKey = trim((string)$attachment->storage_path);
            if ($storageKey === '') {
                $summary['skipped']++;
                continue;
            }

            $asset = $this->findMediaAsset($storageKey);
            if ($asset === null) {
                $summary['assets_created']++;
                if (!$dryRun) {
                    $asset = $this->createAssetFromHomeworkAttachment($attachment);
                }
            }

            if ((int)$attachment->homework_id > 0 && (string)$attachment->purpose === HomeworkAttachment::PURPOSE_HOMEWORK && ($asset !== null || $dryRun)) {
                $summary['homework_joins_created'] += $this->ensureHomeworkJoin((int)$attachment->homework_id, $asset ? (int)$asset->id : 0, $dryRun);
            }

            if ((int)$attachment->submission_id > 0 && (string)$attachment->purpose === HomeworkAttachment::PURPOSE_SUBMISSION && ($asset !== null || $dryRun)) {
                $summary['submission_joins_created'] += $this->ensureSubmissionJoin((int)$attachment->submission_id, $asset ? (int)$asset->id : 0, $dryRun);
            }
        }

        return $summary;
    }


    private function createAssetFromHomeworkAttachment(HomeworkAttachment $attachment): MediaAsset
    {
        $asset = new MediaAsset(['scenario' => MediaAsset::SCENARIO_UPLOAD]);
        [$ownerType, $ownerId] = $this->resolveOwner((string)$attachment->uploader_type, $attachment->uploader_id);
        $asset->owner_type = $ownerType;
        $asset->owner_id = $ownerId;
        $asset->purpose = (string)$attachment->purpose === HomeworkAttachment::PURPOSE_SUBMISSION
            ? MediaAsset::PURPOSE_HOMEWORK_SUBMISSION
            : MediaAsset::PURPOSE_HOMEWORK;
        $asset->storage_disk = $this->storageDiskForPath((string)$attachment->storage_path);
        $asset->storage_key = (string)$attachment->storage_path;
        $asset->original_name = (string)$attachment->original_name;
        $asset->mime_type = (string)($attachment->mime ?: 'application/octet-stream');
        $asset->size_bytes = max(0, (int)$attachment->size_bytes);
        $asset->checksum_sha256 = $this->checksumForPath((string)$attachment->storage_path, 'homework_attachment:' . (int)$attachment->id);
        $asset->status = $this->mapStatus((string)$attachment->status);
        $asset->expires_at = $attachment->expires_at ?: null;
        $asset->created_at = $attachment->created_at ?: date('Y-m-d H:i:s');
        $asset->attached_at = $attachment->attached_at ?: null;
        $asset->deleted_at = $attachment->deleted_at ?: null;
        $asset->save(false);

        return $asset;
    }

    private function ensureHomeworkJoin(int $homeworkId, int $assetId, bool $dryRun): int
    {
        if ($assetId <= 0) {
            return $dryRun ? 1 : 0;
        }

        if (HomeworkMediaAttachment::find()->where(['homework_id' => $homeworkId, 'media_asset_id' => $assetId])->exists()) {
            return 0;
        }

        if ($dryRun) {
            return 1;
        }

        $join = new HomeworkMediaAttachment(['scenario' => HomeworkMediaAttachment::SCENARIO_ATTACH]);
        $join->homework_id = $homeworkId;
        $join->media_asset_id = $assetId;
        $join->created_at = date('Y-m-d H:i:s');
        $join->save(false);

        return 1;
    }

    private function ensureSubmissionJoin(int $submissionId, int $assetId, bool $dryRun): int
    {
        if ($assetId <= 0) {
            return $dryRun ? 1 : 0;
        }

        if (HomeworkSubmissionAttachment::find()->where(['submission_id' => $submissionId, 'media_asset_id' => $assetId])->exists()) {
            return 0;
        }

        if ($dryRun) {
            return 1;
        }

        $join = new HomeworkSubmissionAttachment(['scenario' => HomeworkSubmissionAttachment::SCENARIO_ATTACH]);
        $join->submission_id = $submissionId;
        $join->media_asset_id = $assetId;
        $join->created_at = date('Y-m-d H:i:s');
        $join->save(false);

        return 1;
    }

    private function findMediaAsset(string $storageKey): ?MediaAsset
    {
        return MediaAsset::find()
            ->where(['storage_key' => $storageKey])
            ->one();
    }


    private function countHomeworkAttachmentMissingAssets(): int
    {
        return $this->countMissingAssets(HomeworkAttachment::tableName(), 'storage_path');
    }


    private function countHomeworkAttachmentMissingHomeworkJoins(): int
    {
        return (int)Yii::$app->db->createCommand("
            SELECT COUNT(*)
            FROM {{%homework_attachment}} ha
            JOIN {{%media_asset}} ma ON {$this->storageKeyEquals('ma.storage_key', 'ha.storage_path')}
            LEFT JOIN {{%homework_media_attachment}} link
                ON link.homework_id = ha.homework_id AND link.media_asset_id = ma.id
            WHERE ha.purpose = :purpose
                AND link.media_asset_id IS NULL
        ", [':purpose' => HomeworkAttachment::PURPOSE_HOMEWORK])->queryScalar();
    }

    private function countHomeworkAttachmentMissingSubmissionJoins(): int
    {
        return (int)Yii::$app->db->createCommand("
            SELECT COUNT(*)
            FROM {{%homework_attachment}} ha
            JOIN {{%media_asset}} ma ON {$this->storageKeyEquals('ma.storage_key', 'ha.storage_path')}
            LEFT JOIN {{%homework_submission_attachment}} link
                ON link.submission_id = ha.submission_id AND link.media_asset_id = ma.id
            WHERE ha.purpose = :purpose
                AND ha.submission_id IS NOT NULL
                AND link.media_asset_id IS NULL
        ", [':purpose' => HomeworkAttachment::PURPOSE_SUBMISSION])->queryScalar();
    }

    private function countMissingAssets(string $legacyTable, string $storageColumn): int
    {
        return (int)Yii::$app->db->createCommand("
            SELECT COUNT(*)
            FROM {$legacyTable} legacy_table
            LEFT JOIN {{%media_asset}} ma ON {$this->storageKeyEquals('ma.storage_key', 'legacy_table.' . $storageColumn)}
            WHERE legacy_table.{$storageColumn} IS NOT NULL
                AND legacy_table.{$storageColumn} <> ''
                AND ma.id IS NULL
        ")->queryScalar();
    }

    private function storageKeyEquals(string $left, string $right): string
    {
        return "CONVERT({$left} USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT({$right} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
    }

    /**
     * @param int|string|null $rawId
     * @return array{0:string,1:int}
     */
    private function resolveOwner(string $type, $rawId): array
    {
        $id = (int)$rawId;
        if (in_array($type, [MediaAsset::OWNER_STAFF, MediaAsset::OWNER_STUDENT, MediaAsset::OWNER_PARENT], true)) {
            return [$type, max(0, $id)];
        }

        if ($id > 0) {
            return [ChatParticipant::typeForChatUserId($id), ChatParticipant::principalIdForChatUserId($id)];
        }

        return [MediaAsset::OWNER_SYSTEM, 0];
    }

    private function storageDiskForPath(string $path): string
    {
        if (strpos($path, 'private-media/') === 0) {
            return 'private';
        }

        if (strpos($path, 'uploads/') === 0) {
            return 'public';
        }

        return 'legacy';
    }

    private function checksumForPath(string $path, string $fallbackSeed): string
    {
        $absolutePath = $this->storage->absolutePath($path);
        if ($absolutePath !== null && is_file($absolutePath)) {
            $hash = hash_file('sha256', $absolutePath);
            if (is_string($hash)) {
                return $hash;
            }
        }

        return hash('sha256', 'legacy-media-missing-file:' . $fallbackSeed . ':' . $path);
    }

    private function mapStatus(string $status): string
    {
        return in_array($status, [
            MediaAsset::STATUS_PENDING,
            MediaAsset::STATUS_UPLOADED,
            MediaAsset::STATUS_ATTACHED,
            MediaAsset::STATUS_QUARANTINED,
            MediaAsset::STATUS_EXPIRED,
            MediaAsset::STATUS_DELETED,
        ], true) ? $status : MediaAsset::STATUS_UPLOADED;
    }
}
