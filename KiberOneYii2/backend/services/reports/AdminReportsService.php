<?php

namespace backend\services\reports;

use backend\components\ApiDateTime;
use app\models\AdminGroup;
use app\models\Admins;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\Lesson;
use app\models\Module;
use app\models\StudentGroupMembership;
use app\models\Users;
use yii\db\Expression;
use yii\db\Query;

final class AdminReportsService
{
    private const DEFAULT_STUCK_HOURS = 48;
    private const MAX_STUCK_HOURS = 8760;
    private const DEFAULT_STUCK_LIMIT = 100;
    private const MAX_STUCK_LIMIT = 500;
    private const MAX_LIST_SIZE = 500;

    public function build(Admins $actor, array $filters = []): array
    {
        $parsed = $this->parseFilters($actor, $filters);
        if (empty($parsed['success'])) {
            return $parsed;
        }
        $params = $parsed['params'];
        $scopeGroupIds = $parsed['scope_group_ids'];
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);

        $groupModules = $this->filteredGroupModules($params, $scopeGroupIds);
        $gmIds = array_map(static fn(array $row): int => (int)$row['id'], $groupModules);
        $groupIds = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['group_id'], $groupModules)));
        $moduleIds = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['module_id'], $groupModules)));

        $lessonSummary = $this->lessonSummary($gmIds, $params);
        $attendanceOverallRaw = $this->attendanceOverall($gmIds, $params);
        $attendanceOverall = $this->formatAttendance($attendanceOverallRaw);
        $attendanceByGroups = $this->attendanceByGroups($gmIds, $params);
        $attendanceByModules = $this->attendanceByModules($gmIds, $params);
        $attendanceByTutors = $this->attendanceByTutors($gmIds, $params);
        $moduleCompletion = $this->moduleCompletion($groupModules, $gmIds);
        $homework = $this->homeworkSummary($gmIds, $params, $now);
        $stuckReviews = $this->stuckReviews($gmIds, $params, $nowTs);
        $studentsCount = $this->studentsCount($groupIds);

        return [
            'success' => true,
            'generated_at' => $now,
            'filters' => [
                'date_from' => $params['date_from'],
                'date_to' => $params['date_to'],
                'group_id' => $params['group_id'],
                'module_id' => $params['module_id'],
                'tutor_id' => $params['tutor_id'],
                'hours' => $params['hours'],
                'limit' => $params['limit'],
            ],
            'summary' => [
                'students_count' => $studentsCount,
                'groups_count' => count($groupIds),
                'modules_count' => count($moduleIds),
                'group_modules_count' => count($groupModules),
                'lessons_total' => $lessonSummary['total'],
                'lessons_scheduled' => $lessonSummary['scheduled'],
                'lessons_conducted' => $lessonSummary['conducted'],
                'lessons_completed' => $lessonSummary['completed'],
                'lessons_cancelled' => $lessonSummary['cancelled'],
                'attendance_rate' => $attendanceOverall['rate'],
                'attendance_total' => $attendanceOverall['total'],
                'modules_avg_progress' => $moduleCompletion['avg_progress'],
                'homework' => $homework,
                'stuck_reviews_count' => $stuckReviews['count'],
            ],
            'attendance' => [
                'overall' => $attendanceOverall,
                'by_groups' => $attendanceByGroups,
                'by_modules' => $attendanceByModules,
                'by_tutors' => $attendanceByTutors,
            ],
            'module_completion' => $moduleCompletion,
            'homework' => $homework,
            'stuck_reviews' => $stuckReviews,
        ];
    }

    private function parseFilters(Admins $actor, array $filters): array
    {
        $errors = [];

        $rawDateFrom = trim((string)($filters['date_from'] ?? $filters['dateFrom'] ?? ''));
        $rawDateTo = trim((string)($filters['date_to'] ?? $filters['dateTo'] ?? ''));

        $dateFrom = null;
        if ($rawDateFrom !== '') {
            $dateFrom = $this->validateDate($rawDateFrom);
            if ($dateFrom === null) {
                $errors['date_from'][] = 'Неверный формат даты (ожидается YYYY-MM-DD).';
            }
        }
        $dateTo = null;
        if ($rawDateTo !== '') {
            $dateTo = $this->validateDate($rawDateTo);
            if ($dateTo === null) {
                $errors['date_to'][] = 'Неверный формат даты (ожидается YYYY-MM-DD).';
            }
        }
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            $errors['date_to'][] = 'Дата окончания не может быть раньше даты начала.';
        }

        $groupId = $this->parsePositiveInt($filters['group_id'] ?? $filters['groupId'] ?? null, 'group_id', $errors);
        $moduleId = $this->parsePositiveInt($filters['module_id'] ?? $filters['moduleId'] ?? null, 'module_id', $errors);
        $tutorId = $this->parsePositiveInt($filters['tutor_id'] ?? $filters['tutorId'] ?? null, 'tutor_id', $errors);

        $hoursRaw = $filters['hours'] ?? $filters['stuck_hours'] ?? null;
        $hours = self::DEFAULT_STUCK_HOURS;
        if ($hoursRaw !== null && trim((string)$hoursRaw) !== '') {
            if (!preg_match('/^\d+$/', trim((string)$hoursRaw))) {
                $errors['hours'][] = 'Часы должны быть целым положительным числом.';
            } else {
                $hours = (int)trim((string)$hoursRaw);
                if ($hours < 1 || $hours > self::MAX_STUCK_HOURS) {
                    $errors['hours'][] = 'Часы должны быть в диапазоне от 1 до ' . self::MAX_STUCK_HOURS . '.';
                }
            }
        }

        $limitRaw = $filters['limit'] ?? $filters['stuck_limit'] ?? null;
        $limit = self::DEFAULT_STUCK_LIMIT;
        if ($limitRaw !== null && trim((string)$limitRaw) !== '') {
            if (!preg_match('/^\d+$/', trim((string)$limitRaw))) {
                $errors['limit'][] = 'Лимит должен быть целым положительным числом.';
            } else {
                $limit = (int)trim((string)$limitRaw);
                if ($limit < 1 || $limit > self::MAX_STUCK_LIMIT) {
                    $limit = min(self::MAX_STUCK_LIMIT, max(1, $limit));
                }
            }
        }

        if ($errors !== []) {
            return [
                'success' => false,
                'status' => 422,
                'code' => 'validation_error',
                'message' => 'Проверьте параметры отчёта.',
                'errors' => $errors,
            ];
        }

        $scopeGroupIds = null;
        if (!$actor->isAdmin()) {
            $scopeGroupIds = array_values(array_unique(array_map(
                'intval',
                AdminGroup::find()->select('group_id')->where(['admin_id' => (int)$actor->id])->column()
            )));
            if ($groupId !== null && !in_array($groupId, $scopeGroupIds, true)) {
                return [
                    'success' => false,
                    'status' => 403,
                    'code' => 'forbidden',
                    'message' => 'Доступ запрещён.',
                ];
            }
        }

        return [
            'success' => true,
            'params' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'group_id' => $groupId,
                'module_id' => $moduleId,
                'tutor_id' => $tutorId,
                'hours' => $hours,
                'limit' => $limit,
            ],
            'scope_group_ids' => $scopeGroupIds,
        ];
    }

    private function validateDate(string $value): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/', $value, $matches)) {
            return null;
        }
        if (!checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1])) {
            return null;
        }

        return $matches[1] . '-' . $matches[2] . '-' . $matches[3];
    }

    private function parsePositiveInt(mixed $value, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }
        if (is_int($value) && $value > 0) {
            return $value;
        }
        $trimmed = is_scalar($value) ? trim((string)$value) : '';
        if ($trimmed !== '' && ctype_digit($trimmed) && (int)$trimmed > 0) {
            return (int)$trimmed;
        }
        $errors[$field][] = 'Ожидается положительный целочисленный идентификатор.';

        return null;
    }

    private function filteredGroupModules(array $params, ?array $scopeGroupIds): array
    {
        $query = (new Query())
            ->select([
                'id' => 'gm.id',
                'group_id' => 'gm.group_id',
                'module_id' => 'gm.module_id',
                'module_lessons_count' => 'm.lessons_count',
                'status' => 'gm.status',
                'position' => 'gm.position',
                'started_at' => 'gm.started_at',
                'finished_at' => 'gm.finished_at',
                'group_name' => 'g.name',
                'module_name' => 'm.name',
            ])
            ->from(['gm' => GroupModule::tableName()])
            ->innerJoin(['g' => Groups::tableName()], 'g.id = gm.group_id')
            ->innerJoin(['m' => Module::tableName()], 'm.id = gm.module_id')
            ->orderBy(['g.name' => SORT_ASC, 'gm.position' => SORT_ASC, 'gm.id' => SORT_ASC]);

        $this->applyGroupScope($query, 'gm.group_id', $scopeGroupIds);
        if ($params['group_id'] !== null) {
            $query->andWhere(['gm.group_id' => $params['group_id']]);
        }
        if ($params['module_id'] !== null) {
            $query->andWhere(['gm.module_id' => $params['module_id']]);
        }
        if ($params['tutor_id'] !== null) {
            $this->applyTutorGroupModuleFilter($query, (int)$params['tutor_id']);
        }

        return $query->all();
    }

    private function applyGroupScope(Query $query, string $column, ?array $scopeGroupIds): void
    {
        if ($scopeGroupIds === null) {
            return;
        }
        if ($scopeGroupIds === []) {
            $query->andWhere('1 = 0');
            return;
        }
        $query->andWhere([$column => $scopeGroupIds]);
    }

    private function applyTutorGroupModuleFilter(Query $query, int $tutorId): void
    {
        $assignedGroupIds = array_values(array_unique(array_filter(array_map(
            'intval',
            AdminGroup::find()->select('group_id')->where(['admin_id' => $tutorId])->column()
        ))));
        $taughtCondition = [
            'exists',
            (new Query())
                ->select(new Expression('1'))
                ->from(['l2' => Lesson::tableName()])
                ->where('l2.group_module_id = gm.id')
                ->andWhere(['l2.tutor_id' => $tutorId]),
        ];
        if ($assignedGroupIds !== []) {
            $query->andWhere(['or', ['gm.group_id' => $assignedGroupIds], $taughtCondition]);
        } else {
            $query->andWhere($taughtCondition);
        }
    }

    private function applyDateRange(Query $query, string $column, ?string $dateFrom, ?string $dateTo): void
    {
        if ($dateFrom !== null) {
            $query->andWhere(['>=', $column, $dateFrom . ' 00:00:00']);
        }
        if ($dateTo !== null) {
            $query->andWhere(['<=', $column, $dateTo . ' 23:59:59']);
        }
    }

    private function lessonSummary(array $gmIds, array $params): array
    {
        $empty = [
            'total' => 0,
            'scheduled' => 0,
            'conducted' => 0,
            'completed' => 0,
            'cancelled' => 0,
        ];
        if ($gmIds === []) {
            return $empty;
        }

        $attendanceTable = Attendance::tableName();
        $query = (new Query())
            ->select([
                'total' => new Expression('COUNT(*)'),
                'scheduled' => new Expression("SUM(CASE WHEN l.status = 'scheduled' THEN 1 ELSE 0 END)"),
                'completed' => new Expression("SUM(CASE WHEN l.status = 'completed' THEN 1 ELSE 0 END)"),
                'cancelled' => new Expression("SUM(CASE WHEN l.status = 'cancelled' THEN 1 ELSE 0 END)"),
                'conducted' => new Expression(
                    "SUM(CASE WHEN l.status = 'completed' OR EXISTS (SELECT 1 FROM {$attendanceTable} a WHERE a.lesson_id = l.id) THEN 1 ELSE 0 END)"
                ),
            ])
            ->from(['l' => Lesson::tableName()])
            ->where(['l.group_module_id' => $gmIds]);

        $this->applyDateRange($query, 'l.starts_at', $params['date_from'], $params['date_to']);
        if ($params['tutor_id'] !== null) {
            $query->andWhere(['l.tutor_id' => $params['tutor_id']]);
        }

        $row = $query->one() ?: [];
        return [
            'total' => (int)($row['total'] ?? 0),
            'scheduled' => (int)($row['scheduled'] ?? 0),
            'conducted' => (int)($row['conducted'] ?? 0),
            'completed' => (int)($row['completed'] ?? 0),
            'cancelled' => (int)($row['cancelled'] ?? 0),
        ];
    }

    private function attendanceBaseQuery(array $gmIds, array $params): Query
    {
        $query = (new Query())
            ->from(['a' => Attendance::tableName()])
            ->innerJoin(['l' => Lesson::tableName()], 'l.id = a.lesson_id')
            ->innerJoin(['gm' => GroupModule::tableName()], 'gm.id = l.group_module_id')
            ->innerJoin(['g' => Groups::tableName()], 'g.id = gm.group_id')
            ->innerJoin(['m' => Module::tableName()], 'm.id = gm.module_id')
            ->leftJoin(['t' => Admins::tableName()], 't.id = l.tutor_id')
            ->where(['gm.id' => $gmIds]);

        $this->applyDateRange($query, 'l.starts_at', $params['date_from'], $params['date_to']);
        if ($params['tutor_id'] !== null) {
            $query->andWhere(['l.tutor_id' => $params['tutor_id']]);
        }

        return $query;
    }

    private function attendanceAggregateSelects(): array
    {
        return [
            'total' => new Expression('COUNT(*)'),
            'present' => new Expression("SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END)"),
            'late' => new Expression("SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END)"),
            'absent' => new Expression("SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END)"),
            'excused' => new Expression("SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END)"),
        ];
    }

    private function attendanceOverall(array $gmIds, array $params): array
    {
        if ($gmIds === []) {
            return [];
        }
        $query = $this->attendanceBaseQuery($gmIds, $params);
        $query->select($this->attendanceAggregateSelects());

        return $query->one() ?: [];
    }

    private function attendanceByGroups(array $gmIds, array $params): array
    {
        if ($gmIds === []) {
            return [];
        }
        $query = $this->attendanceBaseQuery($gmIds, $params);
        $query->select(array_merge([
            'group_id' => 'gm.group_id',
            'group_name' => 'g.name',
        ], $this->attendanceAggregateSelects()))
            ->groupBy(['gm.group_id', 'g.name'])
            ->orderBy(['g.name' => SORT_ASC])
            ->limit(self::MAX_LIST_SIZE);
        $rows = $query->all();
        return array_map(function (array $row): array {
            $attendance = $this->formatAttendance($row);
            return [
                'group_id' => (int)$row['group_id'],
                'group_name' => (string)$row['group_name'],
                'total' => $attendance['total'],
                'present' => $attendance['present'],
                'late' => $attendance['late'],
                'absent' => $attendance['absent'],
                'excused' => $attendance['excused'],
                'visits' => $attendance['visits'],
                'rate' => $attendance['rate'],
            ];
        }, $rows);
    }

    private function attendanceByModules(array $gmIds, array $params): array
    {
        if ($gmIds === []) {
            return [];
        }
        $query = $this->attendanceBaseQuery($gmIds, $params);
        $query->select(array_merge([
            'module_id' => 'gm.module_id',
            'module_name' => 'm.name',
        ], $this->attendanceAggregateSelects()))
            ->groupBy(['gm.module_id', 'm.name'])
            ->orderBy(['m.name' => SORT_ASC])
            ->limit(self::MAX_LIST_SIZE);
        $rows = $query->all();
        return array_map(function (array $row): array {
            $attendance = $this->formatAttendance($row);
            return [
                'module_id' => (int)$row['module_id'],
                'module_name' => (string)$row['module_name'],
                'total' => $attendance['total'],
                'present' => $attendance['present'],
                'late' => $attendance['late'],
                'absent' => $attendance['absent'],
                'excused' => $attendance['excused'],
                'visits' => $attendance['visits'],
                'rate' => $attendance['rate'],
            ];
        }, $rows);
    }

    private function attendanceByTutors(array $gmIds, array $params): array
    {
        if ($gmIds === []) {
            return [];
        }
        $query = $this->attendanceBaseQuery($gmIds, $params);
        $query->select(array_merge([
            'tutor_id' => 'l.tutor_id',
            'first_name' => 't.first_name',
            'last_name' => 't.last_name',
        ], $this->attendanceAggregateSelects()))
            ->groupBy(['l.tutor_id', 't.first_name', 't.last_name'])
            ->orderBy(['l.tutor_id' => SORT_ASC])
            ->limit(self::MAX_LIST_SIZE);
        $rows = $query->all();
        return array_map(function (array $row): array {
            $attendance = $this->formatAttendance($row);
            $name = trim(trim((string)($row['first_name'] ?? '')) . ' ' . trim((string)($row['last_name'] ?? '')));
            return [
                'tutor_id' => $row['tutor_id'] !== null ? (int)$row['tutor_id'] : null,
                'tutor_name' => $name !== '' ? $name : null,
                'total' => $attendance['total'],
                'present' => $attendance['present'],
                'late' => $attendance['late'],
                'absent' => $attendance['absent'],
                'excused' => $attendance['excused'],
                'visits' => $attendance['visits'],
                'rate' => $attendance['rate'],
            ];
        }, $rows);
    }

    private function formatAttendance(array $row): array
    {
        $present = (int)($row['present'] ?? 0);
        $late = (int)($row['late'] ?? 0);
        $absent = (int)($row['absent'] ?? 0);
        $excused = (int)($row['excused'] ?? 0);
        $total = (int)($row['total'] ?? 0);
        $visits = $present + $late;

        return [
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'visits' => $visits,
            'rate' => $total > 0 ? round(($visits / $total) * 100, 1) : 0.0,
        ];
    }

    private function moduleCompletion(array $groupModules, array $gmIds): array
    {
        $result = [
            'total' => 0,
            'planned' => 0,
            'active' => 0,
            'completed' => 0,
            'cancelled' => 0,
            'avg_progress' => 0.0,
            'items' => [],
        ];
        if ($groupModules === []) {
            return $result;
        }

        $lessonStats = [];
        if ($gmIds !== []) {
            $attendanceTable = Attendance::tableName();
            $rows = (new Query())
                ->select([
                    'group_module_id' => 'l.group_module_id',
                    'lessons_created' => new Expression('COUNT(*)'),
                    'lessons_completed' => new Expression("SUM(CASE WHEN l.status = 'completed' THEN 1 ELSE 0 END)"),
                    'lessons_conducted' => new Expression(
                        "SUM(CASE WHEN l.status = 'completed' OR EXISTS (SELECT 1 FROM {$attendanceTable} a WHERE a.lesson_id = l.id) THEN 1 ELSE 0 END)"
                    ),
                ])
                ->from(['l' => Lesson::tableName()])
                ->where(['l.group_module_id' => $gmIds])
                ->groupBy(['l.group_module_id'])
                ->all();
            foreach ($rows as $row) {
                $lessonStats[(int)$row['group_module_id']] = [
                    'lessons_created' => (int)$row['lessons_created'],
                    'lessons_completed' => (int)$row['lessons_completed'],
                    'lessons_conducted' => (int)$row['lessons_conducted'],
                ];
            }
        }

        $sumProgress = 0.0;
        $items = [];
        foreach ($groupModules as $groupModule) {
            $gmId = (int)$groupModule['id'];
            $status = (string)$groupModule['status'];
            $result['total']++;
            if (array_key_exists($status, $result) && $status !== 'total' && $status !== 'avg_progress' && $status !== 'items') {
                $result[$status]++;
            }
            $stats = $lessonStats[$gmId] ?? [
                'lessons_created' => 0,
                'lessons_completed' => 0,
                'lessons_conducted' => 0,
            ];
            $plannedLessons = (int)($groupModule['module_lessons_count'] ?? 0);
            if ($plannedLessons <= 0) {
                $plannedLessons = 8;
            }
            $percent = $plannedLessons > 0
                ? round(min(1, $stats['lessons_conducted'] / $plannedLessons) * 100, 1)
                : 0.0;
            $sumProgress += $percent;
            if (count($items) < self::MAX_LIST_SIZE) {
                $items[] = [
                    'id' => $gmId,
                    'group_id' => (int)$groupModule['group_id'],
                    'group_name' => (string)$groupModule['group_name'],
                    'module_id' => (int)$groupModule['module_id'],
                    'module_name' => (string)$groupModule['module_name'],
                    'status' => $status,
                    'position' => (int)$groupModule['position'],
                    'started_at' => $groupModule['started_at'],
                    'finished_at' => $groupModule['finished_at'],
                    'lessons_total' => $plannedLessons,
                    'lessons_created' => $stats['lessons_created'],
                    'lessons_conducted' => $stats['lessons_conducted'],
                    'lessons_completed' => $stats['lessons_completed'],
                    'percent' => $percent,
                ];
            }
        }
        $result['avg_progress'] = count($groupModules) > 0
            ? round($sumProgress / count($groupModules), 1)
            : 0.0;
        $result['items'] = $items;

        return $result;
    }

    private function homeworkSummary(array $gmIds, array $params, string $now): array
    {
        $empty = [
            'assigned' => 0,
            'submissions' => 0,
            'accepted' => 0,
            'pending' => 0,
            'overdue' => 0,
            'revision_required' => 0,
            'not_submitted' => 0,
            'submission_rate' => 0.0,
            'acceptance_rate' => 0.0,
        ];
        if ($gmIds === []) {
            return $empty;
        }

        $query = (new Query())
            ->select([
                'assigned' => new Expression('COUNT(*)'),
                'submissions' => new Expression("SUM(CASE WHEN hs.id IS NOT NULL AND hs.status <> 'not_submitted' THEN 1 ELSE 0 END)"),
                'accepted' => new Expression("SUM(CASE WHEN hs.status = 'accepted' THEN 1 ELSE 0 END)"),
                'pending' => new Expression("SUM(CASE WHEN hs.status IN ('submitted','in_review') THEN 1 ELSE 0 END)"),
                'revision_required' => new Expression("SUM(CASE WHEN hs.status = 'revision_required' THEN 1 ELSE 0 END)"),
                'not_submitted' => new Expression("SUM(CASE WHEN hs.id IS NULL OR hs.status = 'not_submitted' THEN 1 ELSE 0 END)"),
                'overdue' => new Expression(
                    "SUM(CASE WHEN h.deadline_at IS NOT NULL AND h.deadline_at < :nowHw AND (hs.id IS NULL OR hs.status IN ('not_submitted','revision_required')) THEN 1 ELSE 0 END)",
                    [':nowHw' => $now]
                ),
            ])
            ->from(['ha' => HomeworkAssignment::tableName()])
            ->innerJoin(['h' => Homework::tableName()], 'h.id = ha.homework_id')
            ->innerJoin(['l' => Lesson::tableName()], 'l.id = h.lesson_id')
            ->innerJoin(['gm' => GroupModule::tableName()], 'gm.id = l.group_module_id')
            ->leftJoin(['hs' => HomeworkSubmission::tableName()], 'hs.homework_assignment_id = ha.id')
            ->where(['gm.id' => $gmIds]);

        $this->applyDateRange($query, 'h.created_at', $params['date_from'], $params['date_to']);
        if ($params['tutor_id'] !== null) {
            $query->andWhere(['h.author_id' => $params['tutor_id']]);
        }

        $row = $query->one() ?: [];
        $assigned = (int)($row['assigned'] ?? 0);
        $submissions = (int)($row['submissions'] ?? 0);
        $accepted = (int)($row['accepted'] ?? 0);

        return [
            'assigned' => $assigned,
            'submissions' => $submissions,
            'accepted' => $accepted,
            'pending' => (int)($row['pending'] ?? 0),
            'overdue' => (int)($row['overdue'] ?? 0),
            'revision_required' => (int)($row['revision_required'] ?? 0),
            'not_submitted' => (int)($row['not_submitted'] ?? 0),
            'submission_rate' => $assigned > 0 ? round(($submissions / $assigned) * 100, 1) : 0.0,
            'acceptance_rate' => $assigned > 0 ? round(($accepted / $assigned) * 100, 1) : 0.0,
        ];
    }

    private function stuckReviews(array $gmIds, array $params, int $nowTs): array
    {
        $threshold = (int)$params['hours'];
        $limit = (int)$params['limit'];
        $result = [
            'threshold_hours' => $threshold,
            'count' => 0,
            'returned' => 0,
            'items' => [],
        ];
        if ($gmIds === []) {
            return $result;
        }

        $cutoff = date('Y-m-d H:i:s', $nowTs - ($threshold * 3600));
        $base = (new Query())
            ->from(['hs' => HomeworkSubmission::tableName()])
            ->innerJoin(['ha' => HomeworkAssignment::tableName()], 'ha.id = hs.homework_assignment_id')
            ->innerJoin(['h' => Homework::tableName()], 'h.id = ha.homework_id')
            ->innerJoin(['l' => Lesson::tableName()], 'l.id = h.lesson_id')
            ->innerJoin(['gm' => GroupModule::tableName()], 'gm.id = l.group_module_id')
            ->innerJoin(['g' => Groups::tableName()], 'g.id = gm.group_id')
            ->innerJoin(['m' => Module::tableName()], 'm.id = gm.module_id')
            ->innerJoin(['u' => Users::tableName()], 'u.id = ha.student_id')
            ->where(['gm.id' => $gmIds])
            ->andWhere(['hs.status' => [
                HomeworkSubmission::STATUS_SUBMITTED,
                HomeworkSubmission::STATUS_IN_REVIEW,
            ]])
            ->andWhere(['not', ['hs.submitted_at' => null]])
            ->andWhere(['<=', 'hs.submitted_at', $cutoff]);

        if ($params['date_from'] !== null) {
            $base->andWhere(['>=', 'hs.submitted_at', $params['date_from'] . ' 00:00:00']);
        }
        if ($params['date_to'] !== null) {
            $base->andWhere(['<=', 'hs.submitted_at', $params['date_to'] . ' 23:59:59']);
        }
        if ($params['tutor_id'] !== null) {
            $base->andWhere(['h.author_id' => $params['tutor_id']]);
        }

        $countRow = (clone $base)
            ->select(['cnt' => new Expression('COUNT(*)')])
            ->one();
        $total = (int)($countRow['cnt'] ?? 0);

        $rows = (clone $base)
            ->select([
                'submission_id' => 'hs.id',
                'status' => 'hs.status',
                'submitted_at' => 'hs.submitted_at',
                'checked_at' => 'hs.checked_at',
                'student_id' => 'u.id',
                'student_first_name' => 'u.first_name',
                'student_last_name' => 'u.last_name',
                'homework_id' => 'h.id',
                'homework_title' => 'h.title',
                'deadline_at' => 'h.deadline_at',
                'lesson_id' => 'l.id',
                'lesson_number' => 'l.lesson_number',
                'group_module_id' => 'gm.id',
                'group_id' => 'g.id',
                'group_name' => 'g.name',
                'module_id' => 'm.id',
                'module_name' => 'm.name',
                'tutor_id' => 'h.author_id',
            ])
            ->orderBy(['hs.submitted_at' => SORT_ASC, 'hs.id' => SORT_ASC])
            ->limit($limit)
            ->all();

        $items = [];
        foreach ($rows as $row) {
            $submittedTs = strtotime((string)$row['submitted_at']);
            $hoursWaiting = $submittedTs !== false
                ? round(max(0, ($nowTs - $submittedTs) / 3600), 1)
                : 0.0;
            $studentName = trim(trim((string)$row['student_first_name']) . ' ' . trim((string)$row['student_last_name']));
            $items[] = [
                'submission_id' => (int)$row['submission_id'],
                'status' => (string)$row['status'],
                'submitted_at' => $row['submitted_at'],
                'checked_at' => $row['checked_at'],
                'hours_waiting' => $hoursWaiting,
                'student_id' => (int)$row['student_id'],
                'student_name' => $studentName,
                'homework_id' => (int)$row['homework_id'],
                'homework_title' => (string)$row['homework_title'],
                'deadline_at' => ApiDateTime::iso($row['deadline_at']),
                'lesson_id' => (int)$row['lesson_id'],
                'lesson_number' => (int)$row['lesson_number'],
                'group_module_id' => (int)$row['group_module_id'],
                'group_id' => (int)$row['group_id'],
                'group_name' => (string)$row['group_name'],
                'module_id' => (int)$row['module_id'],
                'module_name' => (string)$row['module_name'],
                'tutor_id' => $row['tutor_id'] !== null ? (int)$row['tutor_id'] : null,
            ];
        }

        $result['count'] = $total;
        $result['returned'] = count($items);
        $result['items'] = $items;

        return $result;
    }

    private function studentsCount(array $groupIds): int
    {
        if ($groupIds === []) {
            return 0;
        }

        return (int)(new Query())
            ->select(['cnt' => new Expression('COUNT(DISTINCT sgm.student_id)')])
            ->from(['sgm' => StudentGroupMembership::tableName()])
            ->where([
                'sgm.group_id' => $groupIds,
                'sgm.status' => StudentGroupMembership::STATUS_ACTIVE,
                'sgm.left_at' => null,
            ])
            ->scalar();
    }
}
