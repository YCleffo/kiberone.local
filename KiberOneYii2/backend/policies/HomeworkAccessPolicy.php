<?php

namespace backend\policies;

use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\Users;
use backend\components\auth\AuthContext;
use yii\web\ForbiddenHttpException;

final class HomeworkAccessPolicy
{
    public function assertStaffCanManage(AuthContext $context, ?Homework $homework = null): void
    {
        if (!$context->isStaff()) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if ($homework === null || in_array('admin', $context->roles, true) || in_array('superadmin', $context->roles, true)) {
            return;
        }

        if ((int) $homework->author_id !== $context->actorId) {
            throw new ForbiddenHttpException('Нет доступа к этому домашнему заданию.');
        }
    }

    public function assertStudentCanView(AuthContext $context, Users $student): void
    {
        if (!$context->isStudent() || $context->actorId !== (int) $student->id) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }
    }

    public function assertHomeworkAssignedToStudent(Homework $homework, Users $student): void
    {
        $assigned = HomeworkAssignment::find()
            ->where(['homework_id' => $homework->id, 'student_id' => $student->id])
            ->exists();
        if (!$assigned) {
            throw new ForbiddenHttpException('Домашнее задание не назначено данному ученику.');
        }
    }
}
