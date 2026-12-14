<?php

namespace backend\services\staff;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Lesson;
use backend\components\auth\PrincipalResolver;
use backend\serializers\StaffDomainSerializer;
use backend\services\audit\AuditService;
use DateTimeImmutable;
use Throwable;
use Yii;

final class LessonScheduleService
{
    private const ALLOWED_STATUSES = [
        Lesson::STATUS_SCHEDULED,
        Lesson::STATUS_COMPLETED,
        Lesson::STATUS_CANCELLED,
    ];

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function reschedule(Admins $actor, int $lessonId, array $data): array
    {
        if ($lessonId <= 0) {
            return $this->fail('Требуется ID занятия.', 422, 'validation_error');
        }

        $lesson = Lesson::findOne($lessonId);
        if (!$lesson instanceof Lesson) {
            return $this->fail('Занятие не найдено.', 404, 'not_found');
        }

        $accessError = $this->accessFailure($actor, $lesson);
        if ($accessError !== null) {
            return $accessError;
        }

        if (!array_key_exists('starts_at', $data) || trim((string)($data['starts_at'] ?? '')) === '') {
            return $this->fail('Требуется корректное время начала занятия (starts_at).', 422, 'validation_error', [
                'starts_at' => ['Требуется время начала занятия.'],
            ]);
        }
        $newStartsAt = $this->normalizeDateTime($data['starts_at']);
        if ($newStartsAt === null) {
            return $this->fail('Некорректное время начала занятия (starts_at).', 422, 'validation_error', [
                'starts_at' => ['Некорректный формат даты и времени.'],
            ]);
        }

        if (array_key_exists('ends_at', $data)) {
            $endsRaw = $data['ends_at'];
            if ($endsRaw === null || trim((string)$endsRaw) === '' || trim((string)$endsRaw) === 'null') {
                $newEndsAt = null;
            } else {
                $newEndsAt = $this->normalizeDateTime($endsRaw);
                if ($newEndsAt === null) {
                    return $this->fail('Некорректное время окончания занятия (ends_at).', 422, 'validation_error', [
                        'ends_at' => ['Некорректный формат даты и времени.'],
                    ]);
                }
            }
        } else {
            $newEndsAt = null;
            if ($lesson->ends_at !== null && trim((string)$lesson->ends_at) !== '') {
                $oldEndsNormalized = $this->normalizeDateTime($lesson->ends_at);
                if ($oldEndsNormalized !== null) {
                    $oldStartsTs = $this->timestamp((string)$lesson->starts_at);
                    $oldEndsTs = $this->timestamp($oldEndsNormalized);
                    $newStartsTs = $this->timestamp($newStartsAt);
                    if ($oldStartsTs !== null && $oldEndsTs !== null && $newStartsTs !== null && $oldEndsTs > $oldStartsTs) {
                        $newEndsAt = date('Y-m-d H:i:s', $newStartsTs + ($oldEndsTs - $oldStartsTs));
                    }
                }
            }
        }

        if ($newEndsAt !== null) {
            $startsTs = $this->timestamp($newStartsAt);
            $endsTs = $this->timestamp($newEndsAt);
            if ($startsTs === null || $endsTs === null || $endsTs <= $startsTs) {
                return $this->fail('Окончание занятия должно быть позже начала.', 422, 'validation_error', [
                    'ends_at' => ['Окончание занятия должно быть позже начала.'],
                ]);
            }
        }

        $newTutorId = $lesson->tutor_id !== null ? (int)$lesson->tutor_id : null;
        if (array_key_exists('tutor_id', $data)) {
            $tutorRaw = $data['tutor_id'];
            if ($tutorRaw === null || trim((string)$tutorRaw) === '' || (int)$tutorRaw === 0) {
                $newTutorId = null;
            } else {
                $tutorId = (int)$tutorRaw;
                if ($tutorId <= 0 || !$this->adminExistsAndActive($tutorId)) {
                    return $this->fail('Тьютор не найден или неактивен.', 422, 'validation_error', [
                        'tutor_id' => ['Тьютор не найден.'],
                    ]);
                }
                $newTutorId = $tutorId;
            }
        }

        $newStatus = Lesson::STATUS_SCHEDULED;
        if (array_key_exists('status', $data) && trim((string)($data['status'] ?? '')) !== '') {
            $candidate = trim((string)$data['status']);
            if (!in_array($candidate, self::ALLOWED_STATUSES, true)) {
                return $this->fail('Некорректный статус занятия.', 422, 'validation_error', [
                    'status' => ['Недопустимый статус занятия.'],
                ]);
            }
            $newStatus = $candidate;
        }

        $groupId = $lesson->getGroupId();
        if ($groupId !== null) {
            $conflict = $this->findConflict($lessonId, (int)$groupId, $newStartsAt, $newEndsAt);
            if ($conflict !== null) {
                return $this->fail(
                    sprintf('В группе уже есть занятие в это время (занятие #%d).', (int)$conflict->id),
                    409,
                    'conflict',
                    ['starts_at' => ['Конфликт расписания с другим занятием группы.']]
                );
            }
        }

        $oldStartsAt = $lesson->starts_at;
        $oldEndsAt = $lesson->ends_at;
        $oldTutorId = $lesson->tutor_id !== null ? (int)$lesson->tutor_id : null;
        $oldStatus = (string)$lesson->status;

        $lesson->starts_at = $newStartsAt;
        $lesson->ends_at = $newEndsAt;
        $lesson->tutor_id = $newTutorId;
        $lesson->status = $newStatus;

        $columns = ['starts_at', 'ends_at', 'tutor_id', 'status'];
        if ($lesson->hasAttribute('updated_at')) {
            $lesson->updated_at = date('Y-m-d H:i:s');
            $columns[] = 'updated_at';
        }

        if (!$lesson->save(false, $columns)) {
            return $this->fail('Не удалось перенести занятие.', 422, 'save_failed');
        }

        $changes = [
            'starts_at' => ['before' => $oldStartsAt, 'after' => $lesson->starts_at],
            'ends_at' => ['before' => $oldEndsAt, 'after' => $lesson->ends_at],
            'status' => ['before' => $oldStatus, 'after' => $lesson->status],
        ];
        if ($oldTutorId !== $newTutorId) {
            $changes['tutor_id'] = ['before' => $oldTutorId, 'after' => $newTutorId];
        }

        (new AuditService())->record('lesson.reschedule', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'lesson',
            'subject_id' => (string)$lesson->id,
            'summary' => sprintf('Занятие #%d перенесено: %s → %s', (int)$lesson->id, (string)$oldStartsAt, (string)$lesson->starts_at),
            'changes' => $changes,
            'metadata' => [
                'lesson_id' => (int)$lesson->id,
                'old_starts_at' => $oldStartsAt,
                'new_starts_at' => $lesson->starts_at,
                'old_ends_at' => $oldEndsAt,
                'new_ends_at' => $lesson->ends_at,
                'old_tutor_id' => $oldTutorId,
                'new_tutor_id' => $newTutorId,
                'old_status' => $oldStatus,
                'new_status' => $lesson->status,
            ],
        ]);

        $lesson = Lesson::find()
            ->where(['id' => (int)$lesson->id])
            ->with(['groupModule.group', 'groupModule.module', 'tutor'])
            ->one() ?: $lesson;

        return [
            'success' => true,
            'data' => StaffDomainSerializer::lesson($lesson),
            'lesson' => StaffDomainSerializer::lesson($lesson),
        ];
    }

    /**
     * @param array<int|string,mixed> $lessonIds
     * @return array<string,mixed>
     */
    public function cancelLessons(Admins $actor, array $lessonIds, ?string $reason = null): array
    {
        $ids = $this->normalizeIds($lessonIds);
        if ($ids === []) {
            return $this->fail('Требуется список занятий для отмены.', 422, 'validation_error');
        }

        $lessons = Lesson::find()->where(['id' => $ids])->all();
        $lessonsById = [];
        foreach ($lessons as $lesson) {
            $lessonsById[(int)$lesson->id] = $lesson;
        }

        $missing = array_values(array_filter($ids, static fn (int $id): bool => !isset($lessonsById[$id])));
        if ($missing !== []) {
            return $this->fail('Занятия не найдены: ' . implode(', ', $missing) . '.', 404, 'not_found');
        }

        foreach ($ids as $id) {
            $accessError = $this->accessFailure($actor, $lessonsById[$id]);
            if ($accessError !== null) {
                return $accessError;
            }
        }

        $reason = $reason !== null ? trim($reason) : null;
        if ($reason === '') {
            $reason = null;
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $cancelledIds = [];
            foreach ($ids as $id) {
                $lesson = $lessonsById[$id];
                $lesson->status = Lesson::STATUS_CANCELLED;
                $columns = ['status'];

                if ($lesson->hasAttribute('updated_at')) {
                    $lesson->updated_at = date('Y-m-d H:i:s');
                    $columns[] = 'updated_at';
                }
                if ($reason !== null) {
                    foreach (['cancellation_reason', 'cancel_reason'] as $reasonColumn) {
                        if ($lesson->hasAttribute($reasonColumn)) {
                            $lesson->setAttribute($reasonColumn, $reason);
                            $columns[] = $reasonColumn;
                            break;
                        }
                    }
                }

                if (!$lesson->save(false, $columns)) {
                    $transaction->rollBack();
                    return $this->fail('Не удалось отменить занятие #' . $id . '.', 422, 'save_failed');
                }
                $cancelledIds[] = (int)$lesson->id;
            }

            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction !== null && $transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error(['event' => 'lesson_cancel_bulk_failed', 'message' => $exception->getMessage()], __METHOD__);
            return $this->fail('Не удалось отменить занятия.', 422, 'save_failed');
        }

        $count = count($cancelledIds);
        (new AuditService())->record('lesson.cancel_bulk', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'lesson',
            'subject_id' => (string)($cancelledIds[0] ?? 0),
            'summary' => sprintf('Массовая отмена занятий: %d', $count),
            'metadata' => [
                'lesson_ids' => $cancelledIds,
                'count' => $count,
                'reason' => $reason,
            ],
        ]);

        return [
            'success' => true,
            'count' => $count,
            'ids' => $cancelledIds,
            'message' => 'Занятия отменены.',
        ];
    }

    private function accessFailure(Admins $actor, Lesson $lesson): ?array
    {
        if ($actor->isAdmin()) {
            return null;
        }

        $role = mb_strtolower(trim((string)$actor->role), 'UTF-8');
        if (!in_array($role, ['tutor', 'тьютор'], true)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $groupId = $lesson->getGroupId();
        if ($groupId === null) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $allowed = array_map(
            'intval',
            AdminGroup::find()->select('group_id')->where(['admin_id' => (int)$actor->id])->column()
        );
        if (!in_array((int)$groupId, $allowed, true)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        return null;
    }

    private function findConflict(int $lessonId, int $groupId, string $startsAt, ?string $endsAt): ?Lesson
    {
        $newStartTs = $this->timestamp($startsAt);
        if ($newStartTs === null) {
            return null;
        }

        $newEndTs = $endsAt !== null ? $this->timestamp($endsAt) : null;
        if ($newEndTs === null) {
            $newEndTs = $newStartTs + 3600;
        }

        $existingLessons = Lesson::find()
            ->alias('l')
            ->innerJoin(['gm' => 'group_modules'], 'gm.id = l.group_module_id')
            ->where(['gm.group_id' => $groupId])
            ->andWhere(['<>', 'l.id', $lessonId])
            ->andWhere(['<>', 'l.status', Lesson::STATUS_CANCELLED])
            ->all();

        foreach ($existingLessons as $existing) {
            $existingStartTs = $this->timestamp((string)$existing->starts_at);
            if ($existingStartTs === null) {
                continue;
            }
            $existingEndTs = $existing->ends_at !== null ? $this->timestamp((string)$existing->ends_at) : null;
            if ($existingEndTs === null || $existingEndTs <= $existingStartTs) {
                $existingEndTs = $existingStartTs + 3600;
            }

            if ($newStartTs < $existingEndTs && $newEndTs > $existingStartTs) {
                return $existing;
            }
        }

        return null;
    }

    private function adminExistsAndActive(int $adminId): bool
    {
        $dummy = new Admins();
        $query = Admins::find()->where(['id' => $adminId]);
        foreach (['is_active', 'active'] as $column) {
            if ($dummy->hasAttribute($column)) {
                $query->andWhere([$column => 1]);
                break;
            }
        }

        return $query->exists();
    }

    private function normalizeDateTime(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }

        $raw = trim((string)$value);
        if ($raw === '') {
            return null;
        }

        $raw = str_replace('T', ' ', $raw);
        $raw = preg_replace('/\.\d+(?=$|\s|[+-]\d{2}:?\d{2}$|Z$)/', '', $raw) ?? $raw;
        $raw = preg_replace('/(Z|[+-]\d{2}:?\d{2})$/', '', $raw) ?? $raw;
        $raw = trim($raw);

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $raw);
            if ($date === false) {
                continue;
            }
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                continue;
            }
            if ($date->format($format) !== $raw) {
                continue;
            }

            return $date->format('Y-m-d H:i:s');
        }

        return null;
    }

    private function timestamp(string $value): ?int
    {
        $timestamp = strtotime($value);

        return $timestamp === false ? null : $timestamp;
    }

    /**
     * @param array<int|string,mixed> $lessonIds
     * @return int[]
     */
    private function normalizeIds(array $lessonIds): array
    {
        $ids = [];
        foreach ($lessonIds as $id) {
            if (is_string($id) && str_contains($id, ',')) {
                foreach (explode(',', $id) as $part) {
                    $partId = (int)trim($part);
                    if ($partId > 0) {
                        $ids[$partId] = $partId;
                    }
                }
                continue;
            }
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private function fail(string $message, int $status = 422, string $code = 'validation_error', array $fields = []): array
    {
        $result = [
            'success' => false,
            'code' => $code,
            'status' => $status,
            'message' => $message,
        ];
        if ($fields !== []) {
            $result['errors'] = $fields;
        }

        return $result;
    }
}
