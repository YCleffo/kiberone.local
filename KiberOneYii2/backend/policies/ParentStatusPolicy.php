<?php

namespace backend\policies;

use backend\components\auth\AuthContext;
use yii\web\ForbiddenHttpException;

final class ParentStatusPolicy
{
    private const APPROVED_STATUSES = ['approved', 'active'];

    public function assertApproved(AuthContext $context): void
    {
        if (!$context->isParent()) {
            throw new ForbiddenHttpException('Требуется родительский аккаунт.');
        }

        $status = strtolower(trim((string)($context->actor->status ?? 'pending')));
        if (!in_array($status, self::APPROVED_STATUSES, true)) {
            throw new ForbiddenHttpException('Родительский аккаунт не подтверждён.');
        }
    }
}
