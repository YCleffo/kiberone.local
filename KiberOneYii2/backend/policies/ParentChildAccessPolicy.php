<?php

namespace backend\policies;

use app\models\ParentStudent;
use backend\components\auth\AuthContext;
use yii\web\ForbiddenHttpException;

final class ParentChildAccessPolicy
{
    public function assertCanAccessStudent(AuthContext $context, int $studentId): void
    {
        if (!$context->isParent()) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        $belongs = ParentStudent::find()
            ->where([
                'parent_id' => $context->actorId,
                'student_id' => $studentId,
            ])
            ->exists();

        if (!$belongs) {
            throw new ForbiddenHttpException('Нет доступа к этому ребёнку.');
        }
    }
}
