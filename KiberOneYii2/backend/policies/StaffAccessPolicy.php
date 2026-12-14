<?php

namespace backend\policies;

use backend\components\auth\AuthContext;
use yii\web\ForbiddenHttpException;

final class StaffAccessPolicy
{
    public function assertStaff(AuthContext $context): void
    {
        if (!$context->isStaff()) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }
    }
}
