<?php

namespace backend\policies;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\Lesson;
use app\models\Users;
use backend\components\auth\AuthContext;
use Throwable;
use Yii;
use yii\web\ForbiddenHttpException;

/**
 * Единая политика доступа к домашним заданиям для контроллеров и HomeworkService:
 * управление доступно администратору, автору задания и куратору его группы.
 */
final class HomeworkAccessPolicy
{
    public function assertStaffCanManage(AuthContext $context, ?Homework $homework = null): void
    {
        if (!$context->isStaff()) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        $isAdmin = in_array('admin', $context->roles, true) || in_array('superadmin', $context->roles, true);
        if (!$this->evaluate((int)$context->actorId, $isAdmin, $homework)) {
            throw new ForbiddenHttpException(
                $homework === null ? 'Доступ запрещён.' : 'Нет доступа к этому домашнему заданию.'
            );
        }
    }

    /**
     * Единое правило для сервиса: админ, автор задания или куратор группы задания.
     *
     * @param Admins|int|string $actor
     */
    public function canStaffManage(Admins|int|string $actor, ?Homework $homework = null): bool
    {
        $actorId = $actor instanceof Admins ? (int)$actor->id : (int)$actor;
        $isAdmin = $actor instanceof Admins ? $actor->isAdmin() : false;

        return $this->evaluate($actorId, $isAdmin, $homework);
    }

    /**
     * Условие выборки ДЗ по тому же правилу: свои задания или задания групп куратора.
     *
     * @return array<int|string,mixed> пустой массив — ограничений нет (администратор)
     */
    public function staffListCondition(int $actorId, bool $isAdmin): array
    {
        if ($isAdmin) {
            return [];
        }

        $groupIds = array_map('intval', AdminGroup::find()->select('group_id')->where(['admin_id' => $actorId])->column());
        $condition = ['or', ['author_id' => $actorId]];
        if ($groupIds !== []) {
            $condition[] = [
                'in',
                'lesson_id',
                Lesson::find()
                    ->select('lessons.id')
                    ->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                    ->where(['group_modules.group_id' => $groupIds]),
            ];
        }

        return $condition;
    }

    public function assertStudentCanView(AuthContext $context, Users $student): void
    {
        if (!$context->isStudent() || $context->actorId !== (int)$student->id) {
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

    /**
     * Единая точка правила: админ или автор — всегда; иначе куратор группы задания.
     */
    private function evaluate(int $actorId, bool $isAdmin, ?Homework $homework): bool
    {
        if ($homework === null) {
            return true;
        }

        if ($isAdmin || (int)$homework->author_id === $actorId) {
            return true;
        }

        return $this->isGroupCurator($actorId, $homework);
    }

    private function isGroupCurator(int $actorId, Homework $homework): bool
    {
        try {
            $groupId = $homework->groupId;
            if ($groupId === null || $groupId <= 0) {
                return false;
            }
            $allowed = array_map('intval', AdminGroup::find()->select('group_id')->where(['admin_id' => $actorId])->column());

            return in_array($groupId, $allowed, true);
        } catch (Throwable $exception) {
            // Отказ в доступе, если роль куратора подтвердить не удалось (fail-closed).
            Yii::warning(['event' => 'homework.policy.curator_check_failed', 'exception' => $exception->getMessage()], __METHOD__);

            return false;
        }
    }
}