<?php

namespace backend\services\progress;

use backend\components\ApiDateTime;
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

final class StudentProgressService
{
    private const RECENT_LESSONS_LIMIT = 10;
    private const UPCOMING_LIMIT = 25;
    private const MISSED_WINDOW_DAYS = 14;

    public function build(Users $student, array $filters = []): array
    {
        $now = date('Y-m-d H:i:s');
        $nowTs = strtotime($now) ?: time();
        $includeHistory = $this->boolValue($filters['include_history'] ?? $filters['history'] ?? false);
        $requestedGroupId = (int)($filters['group_id'] ?? $filters['groupId'] ?? 0);
        $requestedGroupModuleId = (int)($filters['group_module_id'] ?? $filters['groupModuleId'] ?? 0);

        $allGroupIds = [];
        $activeGroupIds = [];
        $memberships = StudentGroupMembership::find()
            ->where(['student_id' => (int)$student->id])
            ->all();
        foreach ($memberships as $membership) {
            $groupId = (int)$membership->group_id;
            if ($groupId <= 0) {
                continue;
            }
            $allGroupIds[$groupId] = $groupId;
            if ($membership->status === StudentGroupMembership::STATUS_ACTIVE && $membership->left_at === null) {
                $activeGroupIds[$groupId] = $groupId;
            }
        }

        $scopeGroupIds = $includeHistory ? array_values($allGroupIds) : array_values($activeGroupIds);
        if ($scopeGroupIds === [] && $allGroupIds !== []) {
            $scopeGroupIds = array_values($allGroupIds);
        }
        if ($requestedGroupId > 0) {
            $scopeGroupIds = array_values(array_intersect($scopeGroupIds, [$requestedGroupId]));
        }

        $groupModules = [];
        if ($scopeGroupIds !== []) {
            $groupModuleQuery = (new Query())
                ->select([
                    'id' => 'gm.id',
                    'group_id' => 'gm.group_id',
                    'module_id' => 'gm.module_id',
                    'position' => 'gm.position',
                    'status' => 'gm.status',
                    'started_at' => 'gm.started_at',
                    'finished_at' => 'gm.finished_at',
                    'group_name' => 'g.name',
                    'module_name' => 'm.name',
                    'module_description' => 'm.description',
                    'module_lessons_count' => 'm.lessons_count',
                ])
                ->from(['gm' => GroupModule::tableName()])
                ->innerJoin(['g' => Groups::tableName()], 'g.id = gm.group_id')
                ->innerJoin(['m' => Module::tableName()], 'm.id = gm.module_id')
                ->where(['gm.group_id' => $scopeGroupIds])
                ->orderBy(['g.name' => SORT_ASC, 'gm.position' => SORT_ASC, 'gm.id' => SORT_ASC]);
            if ($requestedGroupModuleId > 0) {
                $groupModuleQuery->andWhere(['gm.id' => $requestedGroupModuleId]);
            }
            $groupModules = $groupModuleQuery->all();
        }

        $gmIds = array_map(static fn(array $row): int => (int)$row['id'], $groupModules);
        $lessonStats = $this->lessonStatsByGroupModule($gmIds);
        $conductedStats = $this->conductedStatsByGroupModule($gmIds);
        $attendanceStats = $this->attendanceByGroupModule((int)$student->id, $gmIds);
        $assignmentRows = $this->assignmentRows((int)$student->id, $gmIds);
        $homeworkStats = [];
        $overallHomework = $this->emptyHomeworkStats();
        foreach ($assignmentRows as $row) {
            $gmId = (int)$row['group_module_id'];
            if (!isset($homeworkStats[$gmId])) {
                $homeworkStats[$gmId] = $this->emptyHomeworkStats();
            }
            $evaluated = $this->evaluateAssignment($row, $nowTs);
            $this->addHomeworkEvaluation($homeworkStats[$gmId], $evaluated);
            $this->addHomeworkEvaluation($overallHomework, $evaluated);
        }
        $this->finalizeHomeworkRates($overallHomework);
        foreach ($homeworkStats as &$stats) {
            $this->finalizeHomeworkRates($stats);
        }
        unset($stats);

        $nextLessons = $this->nextLessonByGroupModule($gmIds, $now);

        $modules = [];
        $sumProgress = 0.0;
        foreach ($groupModules as $groupModule) {
            $gmId = (int)$groupModule['id'];
            $lessons = $lessonStats[$gmId] ?? [
                'total' => 0,
                'scheduled' => 0,
                'completed' => 0,
                'cancelled' => 0,
            ];
            $conducted = (int)($conductedStats[$gmId] ?? 0);
            $plannedLessons = (int)($groupModule['module_lessons_count'] ?? 0);
            if ($plannedLessons <= 0) {
                $plannedLessons = (int)$lessons['total'] > 0 ? (int)$lessons['total'] : 8;
            }
            $percent = $plannedLessons > 0
                ? round(min(1, $conducted / $plannedLessons) * 100, 1)
                : 0.0;
            $sumProgress += $percent;
            $attendance = $this->formatAttendance($attendanceStats[$gmId] ?? []);
            $homework = $homeworkStats[$gmId] ?? $this->emptyHomeworkStats();
            $this->finalizeHomeworkRates($homework);
            $nextLessonAt = $nextLessons[$gmId] ?? null;

            $modules[] = [
                'id' => $gmId,
                'group_id' => (int)$groupModule['group_id'],
                'group_name' => (string)$groupModule['group_name'],
                'module_id' => (int)$groupModule['module_id'],
                'module_name' => (string)$groupModule['module_name'],
                'module_description' => $groupModule['module_description'],
                'position' => (int)$groupModule['position'],
                'status' => (string)$groupModule['status'],
                'started_at' => $groupModule['started_at'],
                'finished_at' => $groupModule['finished_at'],
                'lessons_total' => $plannedLessons,
                'lessons_created' => (int)$lessons['total'],
                'lessons_scheduled' => (int)$lessons['scheduled'],
                'lessons_conducted' => $conducted,
                'lessons_completed' => (int)$lessons['completed'],
                'lessons_cancelled' => (int)$lessons['cancelled'],
                'percent' => $percent,
                'attendance' => $attendance,
                'homework' => $homework,
                'next_lesson_at' => ApiDateTime::iso($nextLessonAt),
            ];
        }

        $overallAttendanceCounts = [
            'total' => 0,
            'present' => 0,
            'late' => 0,
            'absent' => 0,
            'excused' => 0,
        ];
        foreach ($attendanceStats as $row) {
            $overallAttendanceCounts['total'] += (int)($row['total'] ?? 0);
            $overallAttendanceCounts['present'] += (int)($row['present'] ?? 0);
            $overallAttendanceCounts['late'] += (int)($row['late'] ?? 0);
            $overallAttendanceCounts['absent'] += (int)($row['absent'] ?? 0);
            $overallAttendanceCounts['excused'] += (int)($row['excused'] ?? 0);
        }
        $overallAttendance = $this->formatAttendance($overallAttendanceCounts);

        $totalLessons = 0;
        $scheduledLessons = 0;
        $completedLessons = 0;
        $cancelledLessons = 0;
        $conductedLessons = 0;
        foreach ($lessonStats as $gmId => $row) {
            $totalLessons += (int)$row['total'];
            $scheduledLessons += (int)$row['scheduled'];
            $completedLessons += (int)$row['completed'];
            $cancelledLessons += (int)$row['cancelled'];
            $conductedLessons += (int)($conductedStats[$gmId] ?? 0);
        }

        $this->finalizeHomeworkRates($overallHomework);

        $moduleCount = count($modules);
        $summary = [
            'lessons_total' => $totalLessons,
            'lessons_scheduled' => $scheduledLessons,
            'lessons_conducted' => $conductedLessons,
            'lessons_completed' => $completedLessons,
            'lessons_cancelled' => $cancelledLessons,
            'attendance_rate' => $overallAttendance['rate'],
            'attendance' => $overallAttendance,
            'homework' => $overallHomework,
            'modules_count' => $moduleCount,
            'avg_module_progress' => $moduleCount > 0 ? round($sumProgress / $moduleCount, 1) : 0.0,
        ];

        $upcomingDeadlines = $this->upcomingDeadlines($assignmentRows, $nowTs);
        $recentAttendance = $this->recentAttendance((int)$student->id, $gmIds);

        return [
            'student' => [
                'id' => (int)$student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'full_name' => $student->getFullName(),
            ],
            'filters' => [
                'group_id' => $requestedGroupId > 0 ? $requestedGroupId : null,
                'group_module_id' => $requestedGroupModuleId > 0 ? $requestedGroupModuleId : null,
                'include_history' => $includeHistory,
            ],
            'generated_at' => $now,
            'summary' => $summary,
            'modules' => $modules,
            'upcoming_deadlines' => $upcomingDeadlines,
            'recent_attendance' => $recentAttendance,
        ];
    }

    private function lessonStatsByGroupModule(array $gmIds): array
    {
        if ($gmIds === []) {
            return [];
        }

        $rows = (new Query())
            ->select([
                'group_module_id' => 'l.group_module_id',
                'total' => new Expression('COUNT(*)'),
                'scheduled' => new Expression("SUM(CASE WHEN l.status = 'scheduled' THEN 1 ELSE 0 END)"),
                'completed' => new Expression("SUM(CASE WHEN l.status = 'completed' THEN 1 ELSE 0 END)"),
                'cancelled' => new Expression("SUM(CASE WHEN l.status = 'cancelled' THEN 1 ELSE 0 END)"),
            ])
            ->from(['l' => Lesson::tableName()])
            ->where(['l.group_module_id' => $gmIds])
            ->groupBy(['l.group_module_id'])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['group_module_id']] = [
                'total' => (int)$row['total'],
                'scheduled' => (int)$row['scheduled'],
                'completed' => (int)$row['completed'],
                'cancelled' => (int)$row['cancelled'],
            ];
        }

        return $result;
    }

    private function conductedStatsByGroupModule(array $gmIds): array
    {
        if ($gmIds === []) {
            return [];
        }

        $attendanceTable = Attendance::tableName();
        $rows = (new Query())
            ->select([
                'group_module_id' => 'l.group_module_id',
                'conducted' => new Expression(
                    "SUM(CASE WHEN l.status = 'completed' OR EXISTS (SELECT 1 FROM {$attendanceTable} a WHERE a.lesson_id = l.id) THEN 1 ELSE 0 END)"
                ),
            ])
            ->from(['l' => Lesson::tableName()])
            ->where(['l.group_module_id' => $gmIds])
            ->groupBy(['l.group_module_id'])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['group_module_id']] = (int)$row['conducted'];
        }

        return $result;
    }

    private function attendanceByGroupModule(int $studentId, array $gmIds): array
    {
        if ($gmIds === []) {
            return [];
        }

        $rows = (new Query())
            ->select([
                'group_module_id' => 'l.group_module_id',
                'total' => new Expression('COUNT(*)'),
                'present' => new Expression("SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END)"),
                'late' => new Expression("SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END)"),
                'absent' => new Expression("SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END)"),
                'excused' => new Expression("SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END)"),
            ])
            ->from(['a' => Attendance::tableName()])
            ->innerJoin(['l' => Lesson::tableName()], 'l.id = a.lesson_id')
            ->where(['a.student_id' => $studentId, 'l.group_module_id' => $gmIds])
            ->groupBy(['l.group_module_id'])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['group_module_id']] = $row;
        }

        return $result;
    }

    private function assignmentRows(int $studentId, array $gmIds): array
    {
        if ($gmIds === []) {
            return [];
        }

        return (new Query())
            ->select([
                'assignment_id' => 'ha.id',
                'homework_id' => 'h.id',
                'homework_title' => 'h.title',
                'deadline_at' => 'h.deadline_at',
                'assigned_at' => 'ha.assigned_at',
                'lesson_id' => 'l.id',
                'lesson_number' => 'l.lesson_number',
                'lesson_starts_at' => 'l.starts_at',
                'group_module_id' => 'gm.id',
                'group_id' => 'g.id',
                'group_name' => 'g.name',
                'module_id' => 'm.id',
                'module_name' => 'm.name',
                'submission_id' => 'hs.id',
                'submission_status' => 'hs.status',
                'submitted_at' => 'hs.submitted_at',
                'checked_at' => 'hs.checked_at',
            ])
            ->from(['ha' => HomeworkAssignment::tableName()])
            ->innerJoin(['h' => Homework::tableName()], 'h.id = ha.homework_id')
            ->innerJoin(['l' => Lesson::tableName()], 'l.id = h.lesson_id')
            ->innerJoin(['gm' => GroupModule::tableName()], 'gm.id = l.group_module_id')
            ->innerJoin(['g' => Groups::tableName()], 'g.id = gm.group_id')
            ->innerJoin(['m' => Module::tableName()], 'm.id = gm.module_id')
            ->leftJoin(['hs' => HomeworkSubmission::tableName()], 'hs.homework_assignment_id = ha.id')
            ->where(['ha.student_id' => $studentId, 'l.group_module_id' => $gmIds])
            ->orderBy(['h.deadline_at' => SORT_ASC, 'ha.id' => SORT_ASC])
            ->all();
    }

    private function nextLessonByGroupModule(array $gmIds, string $now): array
    {
        if ($gmIds === []) {
            return [];
        }

        $rows = (new Query())
            ->select([
                'group_module_id',
                'next_lesson_at' => new Expression('MIN(starts_at)'),
            ])
            ->from(Lesson::tableName())
            ->where(['group_module_id' => $gmIds])
            ->andWhere(['>=', 'starts_at', $now])
            ->andWhere(['!=', 'status', Lesson::STATUS_CANCELLED])
            ->groupBy(['group_module_id'])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['group_module_id']] = $row['next_lesson_at'];
        }

        return $result;
    }

    private function upcomingDeadlines(array $assignmentRows, int $nowTs): array
    {
        $missedWindowTs = $nowTs - (self::MISSED_WINDOW_DAYS * 86400);
        $items = [];
        foreach ($assignmentRows as $row) {
            $deadlineRaw = $row['deadline_at'];
            if ($deadlineRaw === null || $deadlineRaw === '') {
                continue;
            }
            $deadlineTs = strtotime((string)$deadlineRaw);
            if ($deadlineTs === false) {
                continue;
            }
            $evaluated = $this->evaluateAssignment($row, $nowTs);
            if ($deadlineTs < $nowTs) {
                if ($deadlineTs < $missedWindowTs || $evaluated['status'] === HomeworkSubmission::STATUS_ACCEPTED) {
                    continue;
                }
            }
            $daysLeft = (int)floor(($deadlineTs - $nowTs) / 86400);
            $isOverdue = $deadlineTs < $nowTs
                && $evaluated['status'] !== HomeworkSubmission::STATUS_ACCEPTED
                && !in_array($evaluated['status'], [
                    HomeworkSubmission::STATUS_SUBMITTED,
                    HomeworkSubmission::STATUS_IN_REVIEW,
                ], true);

            $items[] = [
                'homework_assignment_id' => (int)$row['assignment_id'],
                'homework_id' => (int)$row['homework_id'],
                'title' => (string)$row['homework_title'],
                'lesson_id' => (int)$row['lesson_id'],
                'lesson_number' => (int)$row['lesson_number'],
                'group_module_id' => (int)$row['group_module_id'],
                'module_id' => (int)$row['module_id'],
                'module_name' => (string)$row['module_name'],
                'group_id' => (int)$row['group_id'],
                'group_name' => (string)$row['group_name'],
                'deadline_at' => ApiDateTime::iso($deadlineRaw),
                'days_left' => $daysLeft,
                'is_overdue' => $isOverdue,
                'status' => $isOverdue ? HomeworkSubmission::STATUS_OVERDUE : $evaluated['status'],
                'submission_status' => $evaluated['submission_status'],
                'submitted_at' => ApiDateTime::iso($row['submitted_at']),
                'checked_at' => ApiDateTime::iso($row['checked_at']),
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = strcmp((string)$a['deadline_at'], (string)$b['deadline_at']);
            return $cmp !== 0 ? $cmp : ($a['homework_assignment_id'] <=> $b['homework_assignment_id']);
        });

        return array_slice($items, 0, self::UPCOMING_LIMIT);
    }

    private function recentAttendance(int $studentId, array $gmIds): array
    {
        if ($gmIds === []) {
            return [];
        }

        $rows = (new Query())
            ->select([
                'lesson_id' => 'l.id',
                'lesson_number' => 'l.lesson_number',
                'starts_at' => 'l.starts_at',
                'lesson_status' => 'l.status',
                'group_id' => 'g.id',
                'group_name' => 'g.name',
                'group_module_id' => 'gm.id',
                'module_id' => 'm.id',
                'module_name' => 'm.name',
                'status' => 'a.status',
            ])
            ->from(['a' => Attendance::tableName()])
            ->innerJoin(['l' => Lesson::tableName()], 'l.id = a.lesson_id')
            ->innerJoin(['gm' => GroupModule::tableName()], 'gm.id = l.group_module_id')
            ->innerJoin(['g' => Groups::tableName()], 'g.id = gm.group_id')
            ->innerJoin(['m' => Module::tableName()], 'm.id = gm.module_id')
            ->where(['a.student_id' => $studentId, 'l.group_module_id' => $gmIds])
            ->orderBy(['l.starts_at' => SORT_DESC, 'l.id' => SORT_DESC])
            ->limit(self::RECENT_LESSONS_LIMIT)
            ->all();

        return array_map(static function (array $row): array {
            $status = (string)$row['status'];
            return [
                'lesson_id' => (int)$row['lesson_id'],
                'lesson_number' => (int)$row['lesson_number'],
                'starts_at' => ApiDateTime::iso($row['starts_at']),
                'lesson_status' => (string)$row['lesson_status'],
                'group_id' => (int)$row['group_id'],
                'group_name' => (string)$row['group_name'],
                'group_module_id' => (int)$row['group_module_id'],
                'module_id' => (int)$row['module_id'],
                'module_name' => (string)$row['module_name'],
                'status' => $status,
                'is_visit' => in_array($status, [Attendance::STATUS_PRESENT, Attendance::STATUS_LATE], true),
            ];
        }, $rows);
    }

    private function evaluateAssignment(array $row, int $nowTs): array
    {
        $submissionStatus = (string)($row['submission_status'] ?? '');
        $hasSubmission = $row['submission_id'] !== null
            && $submissionStatus !== ''
            && $submissionStatus !== HomeworkSubmission::STATUS_NOT_SUBMITTED;
        $status = $hasSubmission ? $submissionStatus : HomeworkSubmission::STATUS_NOT_SUBMITTED;
        $accepted = $status === HomeworkSubmission::STATUS_ACCEPTED;
        $pending = in_array($status, [
            HomeworkSubmission::STATUS_SUBMITTED,
            HomeworkSubmission::STATUS_IN_REVIEW,
        ], true);
        $revisionRequired = $status === HomeworkSubmission::STATUS_REVISION_REQUIRED;
        $deadlineTs = ($row['deadline_at'] !== null && $row['deadline_at'] !== '')
            ? strtotime((string)$row['deadline_at'])
            : false;
        $overdue = $deadlineTs !== false
            && $deadlineTs < $nowTs
            && !$accepted
            && !$pending;

        return [
            'status' => $status,
            'submission_status' => $status,
            'has_submission' => $hasSubmission,
            'accepted' => $accepted,
            'pending' => $pending,
            'revision_required' => $revisionRequired,
            'overdue' => $overdue,
        ];
    }

    private function emptyHomeworkStats(): array
    {
        return [
            'assigned' => 0,
            'submitted' => 0,
            'accepted' => 0,
            'pending' => 0,
            'overdue' => 0,
            'revision_required' => 0,
            'not_submitted' => 0,
            'submission_rate' => 0.0,
        ];
    }

    private function addHomeworkEvaluation(array &$stats, array $evaluated): void
    {
        $stats['assigned']++;
        if (!empty($evaluated['has_submission'])) {
            $stats['submitted']++;
        } else {
            $stats['not_submitted']++;
        }
        if (!empty($evaluated['accepted'])) {
            $stats['accepted']++;
        }
        if (!empty($evaluated['pending'])) {
            $stats['pending']++;
        }
        if (!empty($evaluated['revision_required'])) {
            $stats['revision_required']++;
        }
        if (!empty($evaluated['overdue'])) {
            $stats['overdue']++;
        }
    }

    private function finalizeHomeworkRates(array &$stats): void
    {
        $assigned = (int)($stats['assigned'] ?? 0);
        $submitted = (int)($stats['submitted'] ?? 0);
        $stats['submission_rate'] = $assigned > 0
            ? round(($submitted / $assigned) * 100, 1)
            : 0.0;
    }

    private function formatAttendance(array $row): array
    {
        $present = (int)($row['present'] ?? 0);
        $late = (int)($row['late'] ?? 0);
        $absent = (int)($row['absent'] ?? 0);
        $excused = (int)($row['excused'] ?? 0);
        $total = (int)($row['total'] ?? ($present + $late + $absent + $excused));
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

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value === 1;
        }
        return in_array(mb_strtolower(trim((string)$value), 'UTF-8'), ['1', 'true', 'yes', 'on'], true);
    }
}
