<?php

namespace backend\policies;

use app\models\AdminGroup;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmission;
use app\models\HomeworkSubmissionAttachment;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageAttachment;
use app\models\ParentStudent;
use backend\components\auth\AuthContext;
use yii\web\ForbiddenHttpException;

final class MediaAccessPolicy
{
    private ChatAccessPolicy $chatAccessPolicy;
    private ParentStatusPolicy $parentStatusPolicy;

    public function __construct(
        ?ChatAccessPolicy $chatAccessPolicy = null,
        ?ParentStatusPolicy $parentStatusPolicy = null
    ) {
        $this->chatAccessPolicy = $chatAccessPolicy ?: new ChatAccessPolicy();
        $this->parentStatusPolicy = $parentStatusPolicy ?: new ParentStatusPolicy();
    }

    public function assertCanDownloadAsset(AuthContext $context, MediaAsset $asset, ?int $actingStudentId = null): void
    {
        $messageAttachment = MessageAttachment::find()
            ->where(['media_asset_id' => (int)$asset->id])
            ->one();
        if ($messageAttachment instanceof MessageAttachment) {
            $message = Message::findOne((int)$messageAttachment->message_id);
            if (!$message instanceof Message) {
                throw new ForbiddenHttpException('Нет доступа к медиа.');
            }

            if ($context->isParent()) {
                $this->parentStatusPolicy->assertApproved($context);
            }
            $this->chatAccessPolicy->assertCanAccessChat($context, (int)$message->chat_id, $actingStudentId);
            return;
        }

        $homeworkAttachment = HomeworkMediaAttachment::find()
            ->where(['media_asset_id' => (int)$asset->id])
            ->one();
        if ($homeworkAttachment instanceof HomeworkMediaAttachment) {
            $homework = Homework::findOne((int)$homeworkAttachment->homework_id);
            if (!$homework instanceof Homework) {
                throw new ForbiddenHttpException('Нет доступа к медиа.');
            }

            $this->assertCanAccessHomework($context, $homework, null);
            return;
        }

        $submissionAttachment = HomeworkSubmissionAttachment::find()
            ->where(['media_asset_id' => (int)$asset->id])
            ->one();
        if ($submissionAttachment instanceof HomeworkSubmissionAttachment) {
            $submission = HomeworkSubmission::find()
                ->where(['id' => (int)$submissionAttachment->submission_id])
                ->with(['homework'])
                ->one();
            if (!$submission instanceof HomeworkSubmission || !$submission->homework instanceof Homework) {
                throw new ForbiddenHttpException('Нет доступа к медиа.');
            }

            $this->assertCanAccessHomework($context, $submission->homework, (int)$submission->studentId);
            return;
        }

        throw new ForbiddenHttpException('Нет доступа к медиа.');
    }

    private function assertCanAccessHomework(AuthContext $context, Homework $homework, ?int $submissionStudentId): void
    {
        $groupId = $homework->groupId;

        if ($context->isStaff()) {
            if (in_array('admin', $context->roles, true) || (int)$homework->author_id === $context->actorId) {
                return;
            }
            if ($groupId !== null) {
                $managesGroup = AdminGroup::find()
                    ->where(['admin_id' => $context->actorId, 'group_id' => $groupId])
                    ->exists();
                if ($managesGroup) {
                    return;
                }
            }
            throw new ForbiddenHttpException('Нет доступа к медиа.');
        }

        if ($context->isStudent()) {
            if ($submissionStudentId !== null && $submissionStudentId !== $context->actorId) {
                throw new ForbiddenHttpException('Нет доступа к медиа.');
            }
            $isAssigned = HomeworkAssignment::find()
                ->where(['homework_id' => $homework->id, 'student_id' => $context->actorId])
                ->exists();
            if ($isAssigned) {
                return;
            }
            throw new ForbiddenHttpException('Нет доступа к медиа.');
        }

        if ($context->isParent()) {
            $this->parentStatusPolicy->assertApproved($context);
            if ($submissionStudentId === null) {
                $hasChildAssigned = ParentStudent::find()
                    ->alias('ps')
                    ->innerJoin(['ha' => 'homework_assignments'], 'ha.student_id = ps.student_id')
                    ->where([
                        'ps.parent_id' => $context->actorId,
                        'ha.homework_id' => $homework->id,
                    ])
                    ->exists();
                if ($hasChildAssigned) {
                    return;
                }
            } else {
                $hasChild = ParentStudent::find()
                    ->where([
                        'parent_id' => $context->actorId,
                        'student_id' => $submissionStudentId,
                    ])
                    ->exists();
                if ($hasChild) {
                    return;
                }
            }
        }

        throw new ForbiddenHttpException('Нет доступа к медиа.');
    }
}
