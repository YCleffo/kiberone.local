<?php

namespace backend\services\media;

use backend\components\auth\AuthContext;
use yii\db\ActiveRecord;

interface MediaDownloadAdapterInterface
{
    public function validateTicket(ActiveRecord $model, int $expires, string $ticket): bool;

    public function assertCanDownload(ActiveRecord $model, AuthContext $context, ?int $studentId): void;

    public function unavailableMessage(ActiveRecord $model): ?string;

    public function deletedMessage(ActiveRecord $model): ?string;

    public function expiredMessage(ActiveRecord $model): ?string;

    public function storagePath(ActiveRecord $model): string;

    public function mimeType(ActiveRecord $model): string;

    public function originalName(ActiveRecord $model): string;
}
