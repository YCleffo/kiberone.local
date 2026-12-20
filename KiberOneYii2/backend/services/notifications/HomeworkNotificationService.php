<?php

namespace backend\services\notifications;

use backend\components\ApiDateTime;
use app\models\AdminNotifications;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\Lesson;
use app\models\Parents;
use app\models\ParentStudent;
use app\models\Users;
use Throwable;
use Yii;
use yii\db\Query;

final class HomeworkNotificationService
{
    public function notifyHomeworkCreated(Homework $homework, ?Lesson $lesson, array $studentIds): array
    {
        $studentIds = $this->normalizeIds($studentIds);
        $summary = ['students' => 0, 'parents' => 0];

        if ($studentIds === []) {
            return $summary;
        }

        try {
            $lessonId = (int)($homework->lesson_id ?: ($lesson ? $lesson->id : 0));
            $groupModuleId = $lesson ? (int)$lesson->group_module_id : null;
            if ($groupModuleId === null && $lessonId > 0) {
                $lessonRow = Lesson::findOne($lessonId);
                $groupModuleId = $lessonRow ? (int)$lessonRow->group_module_id : null;
            }

            $students = Users::find()
                ->select(['id', 'first_name', 'last_name', 'email'])
                ->where(['id' => $studentIds])
                ->indexBy('id')
                ->all();

            foreach ($studentIds as $studentId) {
                if (!isset($students[$studentId])) {
                    continue;
                }

                $student = $students[$studentId];
                $payload = [
                    'homework_id' => (int)$homework->id,
                    'title' => (string)$homework->title,
                    'deadline_at' => ApiDateTime::iso($homework->deadline_at),
                    'lesson_id' => $lessonId,
                    'group_module_id' => $groupModuleId,
                ];

                if (AdminNotifications::pushForRecipient(
                    AdminNotifications::RECIPIENT_STUDENT,
                    $studentId,
                    AdminNotifications::TYPE_HOMEWORK_CREATED,
                    $payload
                ) !== null) {
                    $summary['students']++;
                }

                $parentPayload = $payload + [
                    'student_id' => $studentId,
                    'student_name' => $this->studentName($student),
                ];
                foreach ($this->parentIdsForStudent($studentId) as $parentId) {
                    if (AdminNotifications::pushForRecipient(
                        AdminNotifications::RECIPIENT_PARENT,
                        $parentId,
                        AdminNotifications::TYPE_HOMEWORK_CREATED,
                        $parentPayload
                    ) !== null) {
                        $summary['parents']++;
                    }
                }
            }
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'homework_created_notifications_failed', 'message' => $exception->getMessage()], __METHOD__);
        }

        return $summary;
    }

    public function notifyHomeworkChecked(HomeworkSubmission $submission, string $status, string $comment): array
    {
        $summary = ['students' => 0, 'parents' => 0, 'skipped' => 0];

        try {
            $assignment = HomeworkAssignment::findOne((int)$submission->homework_assignment_id);
            if (!$assignment) {
                return $summary;
            }

            $homework = Homework::findOne((int)$assignment->homework_id);
            if (!$homework) {
                return $summary;
            }

            $studentId = (int)$assignment->student_id;
            $student = Users::findOne($studentId);
            $payload = [
                'homework_id' => (int)$homework->id,
                'homework_assignment_id' => (int)$assignment->id,
                'submission_id' => (int)$submission->id,
                'title' => (string)$homework->title,
                'status' => $status,
                'grade' => $status,
                'tutor_comment' => $comment,
                'comment' => $comment,
                'checked_at' => $submission->checked_at,
            ];

            $studentMatch = [
                'homework_id' => (int)$homework->id,
                'homework_assignment_id' => (int)$assignment->id,
                'submission_id' => (int)$submission->id,
                'status' => $status,
                'tutor_comment' => $comment,
            ];

            if (AdminNotifications::existsForRecipient(
                AdminNotifications::TYPE_HOMEWORK_CHECKED,
                AdminNotifications::RECIPIENT_STUDENT,
                $studentId,
                $studentMatch
            )) {
                $summary['skipped']++;
            } elseif (AdminNotifications::pushForRecipient(
                AdminNotifications::RECIPIENT_STUDENT,
                $studentId,
                AdminNotifications::TYPE_HOMEWORK_CHECKED,
                $payload
            ) !== null) {
                $summary['students']++;
            }

            $parentPayload = $payload + [
                'student_id' => $studentId,
                'student_name' => $this->studentName($student),
            ];
            $parentMatch = $studentMatch + ['student_id' => $studentId];
            foreach ($this->parentIdsForStudent($studentId) as $parentId) {
                if (AdminNotifications::existsForRecipient(
                    AdminNotifications::TYPE_HOMEWORK_CHECKED,
                    AdminNotifications::RECIPIENT_PARENT,
                    $parentId,
                    $parentMatch
                )) {
                    $summary['skipped']++;
                    continue;
                }
                if (AdminNotifications::pushForRecipient(
                    AdminNotifications::RECIPIENT_PARENT,
                    $parentId,
                    AdminNotifications::TYPE_HOMEWORK_CHECKED,
                    $parentPayload
                ) !== null) {
                    $summary['parents']++;
                }
            }
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'homework_checked_notifications_failed', 'message' => $exception->getMessage()], __METHOD__);
        }

        return $summary;
    }

    public function sendDeadlineReminders(int $hours = 24, ?int $nowTimestamp = null): array
    {
        $hours = max(1, $hours);
        $nowTimestamp = $nowTimestamp ?? time();
        $windowStart = date('Y-m-d H:i:s', $nowTimestamp);
        $windowEnd = date('Y-m-d H:i:s', $nowTimestamp + ($hours * 3600));

        $summary = [
            'hours' => $hours,
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'scanned' => 0,
            'created' => 0,
            'count' => 0,
            'created_students' => 0,
            'created_parents' => 0,
            'skipped_duplicates' => 0,
            'skipped_missing' => 0,
        ];

        try {
            $rows = (new Query())
                ->select([
                    'assignment_id' => 'a.id',
                    'homework_id' => 'a.homework_id',
                    'student_id' => 'a.student_id',
                    'title' => 'h.title',
                    'deadline_at' => 'h.deadline_at',
                    'lesson_id' => 'h.lesson_id',
                    'group_module_id' => 'l.group_module_id',
                ])
                ->from(['a' => 'homework_assignments'])
                ->innerJoin(['h' => 'homeworks'], 'h.id = a.homework_id')
                ->leftJoin(['l' => 'lessons'], 'l.id = h.lesson_id')
                ->leftJoin(['s' => 'homework_submissions'], 's.homework_assignment_id = a.id')
                ->where(['>=', 'h.deadline_at', $windowStart])
                ->andWhere(['<=', 'h.deadline_at', $windowEnd])
                ->andWhere(['or', ['s.id' => null], ['<>', 's.status', HomeworkSubmission::STATUS_ACCEPTED]])
                ->orderBy(['a.id' => SORT_ASC])
                ->all();
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'homework_deadline_scan_failed', 'message' => $exception->getMessage()], __METHOD__);
            return $summary;
        }

        $summary['scanned'] = count($rows);
        $studentIds = $this->normalizeIds(array_column($rows, 'student_id'));
        $students = [];
        if ($studentIds !== []) {
            try {
                $students = Users::find()
                    ->select(['id', 'first_name', 'last_name', 'email'])
                    ->where(['id' => $studentIds])
                    ->indexBy('id')
                    ->all();
            } catch (Throwable $exception) {
                Yii::warning(['event' => 'homework_deadline_students_failed', 'message' => $exception->getMessage()], __METHOD__);
            }
        }

        foreach ($rows as $row) {
            $studentId = (int)$row['student_id'];
            $homeworkId = (int)$row['homework_id'];
            if ($studentId <= 0 || $homeworkId <= 0) {
                $summary['skipped_missing']++;
                continue;
            }

            $student = $students[$studentId] ?? null;
            $payload = [
                'homework_id' => $homeworkId,
                'title' => (string)$row['title'],
                'deadline_at' => ApiDateTime::iso($row['deadline_at']),
                'lesson_id' => (int)$row['lesson_id'],
                'group_module_id' => $row['group_module_id'] !== null ? (int)$row['group_module_id'] : null,
            ];

            try {
                if (AdminNotifications::hasRecent(
                    AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                    AdminNotifications::RECIPIENT_STUDENT,
                    $studentId,
                    ['homework_id' => $homeworkId],
                    86400
                )) {
                    $summary['skipped_duplicates']++;
                } elseif (AdminNotifications::pushForRecipient(
                    AdminNotifications::RECIPIENT_STUDENT,
                    $studentId,
                    AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                    $payload
                ) !== null) {
                    $summary['created_students']++;
                    $summary['created']++;
                }

                $parentPayload = $payload + [
                    'student_id' => $studentId,
                    'student_name' => $this->studentName($student),
                ];
                foreach ($this->parentIdsForStudent($studentId) as $parentId) {
                    if (AdminNotifications::hasRecent(
                        AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                        AdminNotifications::RECIPIENT_PARENT,
                        $parentId,
                        ['homework_id' => $homeworkId, 'student_id' => $studentId],
                        86400
                    )) {
                        $summary['skipped_duplicates']++;
                        continue;
                    }
                    if (AdminNotifications::pushForRecipient(
                        AdminNotifications::RECIPIENT_PARENT,
                        $parentId,
                        AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                        $parentPayload
                    ) !== null) {
                        $summary['created_parents']++;
                        $summary['created']++;
                    }
                }
            } catch (Throwable $exception) {
                Yii::warning(['event' => 'homework_deadline_notification_failed', 'message' => $exception->getMessage()], __METHOD__);
                $summary['skipped_missing']++;
            }
        }

        $summary['count'] = $summary['created'];

        return $summary;
    }

    /**
     * @return int[]
     */
    public function parentIdsForStudent(int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }

        try {
            $ids = ParentStudent::find()
                ->select('parent_id')
                ->where(['student_id' => $studentId])
                ->column();
            $ids = $this->normalizeIds($ids);
            if ($ids === []) {
                return [];
            }

            $existing = Parents::find()
                ->select('id')
                ->where(['id' => $ids, 'status' => 'active'])
                ->column();

            return $this->normalizeIds($existing);
        } catch (Throwable $exception) {
            return [];
        }
    }

    private function studentName(?Users $student): string
    {
        if (!$student) {
            return '';
        }

        $name = trim((string)$student->first_name . ' ' . (string)$student->last_name);
        if ($name !== '') {
            return $name;
        }

        return trim((string)$student->email);
    }

    /**
     * @return int[]
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }

        return array_values($normalized);
    }
}
