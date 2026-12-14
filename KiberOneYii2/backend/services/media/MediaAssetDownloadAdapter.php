<?php

namespace backend\services\media;

use app\models\MediaAsset;
use backend\components\auth\AuthContext;
use backend\policies\MediaAccessPolicy;
use yii\db\ActiveRecord;

final class MediaAssetDownloadAdapter implements MediaDownloadAdapterInterface
{
    public function validateTicket(ActiveRecord $model, int $expires, string $ticket): bool
    {
        return $model instanceof MediaAsset
            && (new MediaDownloadTicketService())->validateAsset($model, $expires, $ticket);
    }

    public function assertCanDownload(ActiveRecord $model, AuthContext $context, ?int $studentId): void
    {
        if ($model instanceof MediaAsset) {
            (new MediaAccessPolicy())->assertCanDownloadAsset($context, $model, $studentId);
        }
    }

    public function unavailableMessage(ActiveRecord $model): ?string
    {
        if (!$model instanceof MediaAsset) {
            return 'Медиафайл недоступен.';
        }

        return in_array($model->status, [
            MediaAsset::STATUS_QUARANTINED,
            MediaAsset::STATUS_DELETED,
            MediaAsset::STATUS_EXPIRED,
        ], true) ? 'Медиафайл недоступен.' : null;
    }

    public function deletedMessage(ActiveRecord $model): ?string
    {
        return $model instanceof MediaAsset && $model->deleted_at !== null ? 'Медиафайл удалён.' : null;
    }

    public function expiredMessage(ActiveRecord $model): ?string
    {
        return $model instanceof MediaAsset
            && $model->expires_at !== null
            && strtotime((string)$model->expires_at) < time()
                ? 'Срок действия медиафайла истёк.'
                : null;
    }

    public function storagePath(ActiveRecord $model): string
    {
        return $model instanceof MediaAsset ? (string)$model->storage_key : '';
    }

    public function mimeType(ActiveRecord $model): string
    {
        return $model instanceof MediaAsset ? ((string)$model->mime_type ?: 'application/octet-stream') : 'application/octet-stream';
    }

    public function originalName(ActiveRecord $model): string
    {
        return $model instanceof MediaAsset ? (string)$model->original_name : 'media';
    }
}
