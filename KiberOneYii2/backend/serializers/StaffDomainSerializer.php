<?php

namespace backend\serializers;

use backend\components\ApiDateTime;
use backend\components\auth\Role;

use app\models\Admins;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\Lesson;
use app\models\Module;
use app\models\Tasks;
use app\models\TrainerNotes;
use app\models\Users;
use app\models\Trainers;
use app\models\TypingRecords;
use backend\services\attendance\AttendanceRecordsService;
use backend\services\avatar\AvatarService;

/**
 * Whitelist serializers for staff-domain API responses.
 *
 * Never expose: password, password hash, auth_key, token, token_hash,
 * raw invite code, IP/UA, storage_key, checksum, raw settings JSON.
 */
final class StaffDomainSerializer
{
    /**
     * @param Groups|array<string,mixed> $group
     * @return array<string,mixed>
     */
    public static function group($group): array
    {
        return [
            'id' => (int)($group['id'] ?? $group->id ?? 0),
            'name' => (string)($group['name'] ?? $group->name ?? ''),
            'day' => $group['day'] ?? $group->day ?? null,
            'time' => $group['time'] ?? $group->time ?? null,
            'description' => $group['description'] ?? $group->description ?? null,
        ];
    }

    /**
     * @param Groups[] $groups
     * @return array<int,array<string,mixed>>
     */
    public static function groups(array $groups): array
    {
        return array_map([self::class, 'group'], $groups);
    }

    /**
     * Staff user (admin) — list item.
     *
     * @param Admins|array<string,mixed> $admin
     * @return array<string,mixed>
     */
    public static function staffUser($admin): array
    {
        $isSuperAdmin = $admin instanceof Admins ? $admin->isSuperAdmin() : (bool)($admin['isSuperAdmin'] ?? false);

        return [
            'id' => (int)($admin['id'] ?? $admin->id ?? 0),
            'email' => $admin['email'] ?? $admin->email ?? null,
            'first_name' => $admin['first_name'] ?? $admin->first_name ?? null,
            'last_name' => $admin['last_name'] ?? $admin->last_name ?? null,
            'role' => $isSuperAdmin ? 'superadmin' : Role::normalize($admin['role'] ?? $admin->role ?? null),
            'isSuperAdmin' => $isSuperAdmin,
            'avatar' => $admin['avatar'] ?? $admin->avatar ?? null,
            'birthdate' => $admin['birthdate'] ?? $admin->birthdate ?? null,
            'last_visit' => $admin['last_visit'] ?? $admin->last_visit ?? null,
            'online' => (int)($admin['online'] ?? $admin->online ?? 0),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function staffUserWithGroups(Admins $admin): array
    {
        $data = self::staffUser($admin);
        $data['avatar'] = AvatarService::getThumbnailPath($admin->avatar, 150);
        $groups = [];
        try {
            foreach ($admin->getGroups()->all() as $group) {
                $groups[] = [
                    'id' => (int)$group->id,
                    'name' => $group->name,
                ];
            }
        } catch (\Throwable $exception) {
            $groups = [];
        }
        $data['groups'] = $groups;

        return $data;
    }

    public static function trainerRecord(Trainers $trainer): array
    {
        return [
            'id' => (int)$trainer->id,
            'name' => $trainer->name,
            'value' => $trainer->value,
            'url' => $trainer->url,
            'is_active' => (int)$trainer->is_active,
            'created_at' => $trainer->created_at,
            'updated_at' => $trainer->updated_at,
        ];
    }

    public static function trainerNote(TrainerNotes $note): array
    {
        $student = $note->student;
        $group = $note->group;
        $admin = $note->admin;

        return [
            'id' => (int)$note->id,
            'student_id' => (int)$note->student_id,
            'group_id' => (int)$note->group_id,
            'date' => $note->date,
            'note' => $note->note,
            'admin_id' => (int)$note->admin_id,
            'created_at' => $note->created_at,
            'updated_at' => $note->updated_at,
            'student' => $student ? [
                'id' => (int)$student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'full_name' => trim((string)$student->first_name . ' ' . (string)$student->last_name),
            ] : null,
            'group' => $group ? [
                'id' => (int)$group->id,
                'name' => $group->name,
            ] : null,
            'admin' => $admin ? [
                'id' => (int)$admin->id,
                'first_name' => $admin->first_name,
                'last_name' => $admin->last_name,
                'full_name' => trim((string)$admin->first_name . ' ' . (string)$admin->last_name),
            ] : null,
            'student_name' => $student ? trim((string)$student->first_name . ' ' . (string)$student->last_name) : null,
            'group_name' => $group ? $group->name : null,
            'admin_name' => $admin ? trim((string)$admin->first_name . ' ' . (string)$admin->last_name) : null,
        ];
    }

    /**
     * Student — list item.
     *
     * @param Users|array<string,mixed> $student
     * @return array<string,mixed>
     */
    public static function student($student): array
    {
        $activeMembership = null;
        if ($student instanceof Users) {
            $activeMembership = $student->activeMembership;
            $groupId = $activeMembership ? (int)$activeMembership->group_id : null;
            $groupName = ($activeMembership && $activeMembership->group) ? $activeMembership->group->name : null;
            $lastVisit = $student->last_visit;
        } else {
            $groupId = isset($student['group_id']) ? (int)$student['group_id'] : null;
            $groupName = $student['group_name'] ?? null;
            $lastVisit = $student['last_visit'] ?? null;
            if (!empty($student['current_membership']) && is_array($student['current_membership'])) {
                $groupId = (int)($student['current_membership']['group_id'] ?? 0) ?: null;
                $groupName = $student['current_membership']['group_name'] ?? null;
            }
        }

        $currentMembership = null;
        if ($activeMembership) {
            $currentMembership = [
                'id' => (int)$activeMembership->id,
                'group_id' => (int)$activeMembership->group_id,
                'group_name' => $groupName,
                'joined_at' => $activeMembership->joined_at,
                'status' => $activeMembership->status,
            ];
        } elseif ($groupId !== null) {
            $currentMembership = [
                'id' => 0,
                'group_id' => $groupId,
                'group_name' => $groupName,
                'joined_at' => null,
                'status' => 'active',
            ];
        }

        return [
            'id' => (int)($student['id'] ?? $student->id ?? 0),
            'email' => $student['email'] ?? $student->email ?? null,
            'first_name' => $student['first_name'] ?? $student->first_name ?? null,
            'last_name' => $student['last_name'] ?? $student->last_name ?? null,
            'avatar' => $student['avatar'] ?? $student->avatar ?? null,
            'current_membership' => $currentMembership,
            'birthdate' => $student['birthdate'] ?? $student->birthdate ?? null,
            'level' => $student['level'] ?? $student->level ?? null,
            'last_visit' => $lastVisit,
            'is_online' => 0,
            'status' => $student['status'] ?? $student->status ?? null,
            'contract' => $student['contract'] ?? $student->contract ?? null,
            'full_name_of_parents' => $student['full_name_of_parents'] ?? $student->full_name_of_parents ?? null,
            'phone_number' => $student['phone_number'] ?? $student->phone_number ?? null,
        ];
    }

    /**
     * @param Users[]|array<int,mixed> $students
     * @return array<int,array<string,mixed>>
     */
    public static function students(array $students): array
    {
        $userIds = [];
        foreach ($students as $student) {
            $id = (int)($student['id'] ?? $student->id ?? 0);
            if ($id > 0) {
                $userIds[] = $id;
            }
        }

        $userIds = array_values(array_unique($userIds));
        $metricsByUserId = AttendanceRecordsService::metricsForUsers($userIds);

        return array_map(static function (\app\models\Users|array $student) use ($metricsByUserId): array {
            $serialized = self::student($student);
            $uid = (int)($serialized['id'] ?? 0);
            $metrics = $metricsByUserId[$uid] ?? null;

            $serialized['cyberons'] = $metrics['cyberons'] ?? 0;
            $serialized['additional_cyberons'] = $metrics['additional_cyberons'] ?? 0;
            $serialized['penalties'] = $metrics['penalties'] ?? 0;
            $serialized['visits'] = $metrics['visits'] ?? 0;
            $serialized['passes'] = $metrics['passes'] ?? 0;

            return $serialized;
        }, $students);
    }

    /**
     * Module catalog handbook.
     *
     * @param Module|array<string,mixed> $module
     * @return array<string,mixed>
     */
    public static function module($module): array
    {
        return [
            'id' => (int)($module['id'] ?? $module->id ?? 0),
            'name' => $module['name'] ?? $module->name ?? null,
            'description' => $module['description'] ?? $module->description ?? null,
            'lessons_count' => (int)($module['lessons_count'] ?? $module->lessons_count ?? 8),
            'created_at' => $module['created_at'] ?? $module->created_at ?? null,
            'updated_at' => $module['updated_at'] ?? $module->updated_at ?? null,
        ];
    }

    /**
     * @param Module[] $modules
     * @return array<int,array<string,mixed>>
     */
    public static function modules(array $modules): array
    {
        return array_map([self::class, 'module'], $modules);
    }

    /**
     * Group Module progress item.
     *
     * @param GroupModule $groupModule
     * @return array<string,mixed>
     */
    public static function groupModule(GroupModule $groupModule): array
    {
        $lessonsLoaded = $groupModule->isRelationPopulated('lessons');
        $lessons = $lessonsLoaded ? $groupModule->lessons : $groupModule->getLessons()->all();
        $lessonsCreated = count($lessons);
        $completedLessons = $groupModule->getCompletedLessonsCount();
        $homeworkCount = 0;
        foreach ($lessons as $lesson) {
            if ($lesson->isRelationPopulated('homeworks')) {
                $homeworkCount += count($lesson->homeworks);
            } else {
                $homeworkCount += (int)Homework::find()->where(['lesson_id' => $lesson->id])->count();
            }
        }
        $totalLessons = $groupModule->getTotalLessonsCount();
        $module = $groupModule->module;
        $progress = $totalLessons > 0
            ? min(100, round(($completedLessons / $totalLessons) * 100, 1))
            : 0;

        return [
            'id' => (int)$groupModule->id,
            'group_id' => (int)$groupModule->group_id,
            'module_id' => (int)$groupModule->module_id,
            'name' => $module ? $module->name : 'Без названия',
            'module_name' => $module ? $module->name : 'Без названия',
            'description' => $module ? $module->description : null,
            'module_description' => $module ? $module->description : null,
            'lessons_count' => $totalLessons,
            'module_lessons_count' => $totalLessons,
            'lessons_created' => $lessonsCreated,
            'position' => (int)$groupModule->position,
            'status' => $groupModule->status,
            'started_at' => $groupModule->started_at,
            'finished_at' => $groupModule->finished_at,
            'completed_lessons' => $completedLessons,
            'total_lessons' => $totalLessons,
            'homework_count' => $homeworkCount,
            'progress' => $progress,
            'next_lesson_number' => $lessonsCreated > 0 ? max(array_map(static fn (Lesson $l): int => (int)$l->lesson_number, $lessons)) + 1 : 1,
        ];
    }

    /**
     * Lesson item.
     *
     * @param Lesson $lesson
     * @param array<string,int> $stats
     * @return array<string,mixed>
     */
    public static function lesson(Lesson $lesson, array $stats = []): array
    {
        $group = $lesson->group;
        $groupModule = $lesson->groupModule;
        $module = $groupModule ? $groupModule->module : null;
        $tutor = $lesson->tutor;

        $attendanceCount = array_key_exists('attendance_count', $stats)
            ? (int)$stats['attendance_count']
            : ($lesson->isRelationPopulated('attendance') ? count($lesson->attendance) : 0);
        $presentCount = array_key_exists('present_count', $stats)
            ? (int)$stats['present_count']
            : ($lesson->isRelationPopulated('attendance')
                ? count(array_filter($lesson->attendance, static fn (Attendance $a): bool => in_array($a->status, [Attendance::STATUS_PRESENT, Attendance::STATUS_LATE], true)))
                : 0);
        $absentCount = array_key_exists('absent_count', $stats)
            ? (int)$stats['absent_count']
            : ($lesson->isRelationPopulated('attendance')
                ? count(array_filter($lesson->attendance, static fn (Attendance $a): bool => in_array($a->status, [Attendance::STATUS_ABSENT, Attendance::STATUS_EXCUSED], true)))
                : 0);
        $homeworkCount = array_key_exists('homework_count', $stats)
            ? (int)$stats['homework_count']
            : ($lesson->isRelationPopulated('homeworks') ? count($lesson->homeworks) : 0);

        return [
            'id' => (int)$lesson->id,
            'group_module_id' => (int)$lesson->group_module_id,
            'module_id' => $groupModule ? (int)$groupModule->module_id : null,
            'group_id' => $group ? (int)$group->id : null,
            'group_name' => $group ? $group->name : null,
            'module_name' => $module ? $module->name : null,
            'lesson_number' => (int)$lesson->lesson_number,
            'starts_at' => ApiDateTime::iso($lesson->starts_at),
            'ends_at' => ApiDateTime::iso($lesson->ends_at),
            'status' => $lesson->status,
            'tutor_id' => $lesson->tutor_id ? (int)$lesson->tutor_id : null,
            'tutor_name' => $tutor ? trim($tutor->first_name . ' ' . $tutor->last_name) : null,
            'attendance_count' => $attendanceCount,
            'present_count' => $presentCount,
            'absent_count' => $absentCount,
            'homework_count' => $homeworkCount,
        ];
    }

    /**
     * Trainer — list item (staff with groups).
     *
     * @param Admins|array<string,mixed> $trainer
     * @return array<string,mixed>
     */
    public static function trainer($trainer): array
    {
        return [
            'id' => (int)($trainer['id'] ?? $trainer->id ?? 0),
            'first_name' => $trainer['first_name'] ?? $trainer->first_name ?? null,
            'last_name' => $trainer['last_name'] ?? $trainer->last_name ?? null,
            'role' => $trainer['role'] ?? $trainer->role ?? null,
            'avatar' => $trainer['avatar'] ?? $trainer->avatar ?? null,
        ];
    }

    /**
     * Typing Simulator Trainer.
     *
     * @param Trainers|array<string,mixed> $trainer
     * @return array<string,mixed>
     */
    public static function typingTrainer($trainer): array
    {
        return [
            'id' => (int)($trainer['id'] ?? $trainer->id ?? 0),
            'name' => $trainer['name'] ?? $trainer->name ?? null,
            'value' => $trainer['value'] ?? $trainer->value ?? null,
            'url' => $trainer['url'] ?? $trainer->url ?? null,
        ];
    }

    /**
     * Attendance record.
     *
     * @param Attendance|array<string,mixed> $record
     * @return array<string,mixed>
     */
    public static function attendance($record): array
    {
        if ($record instanceof Attendance) {
            $id = (int)$record->id;
            $lessonId = (int)$record->lesson_id;
            $studentId = (int)$record->student_id;
            $status = (string)$record->status;
            $cyberon = (int)$record->cyberon;
            $additionalCyberon = (int)$record->additional_cyberon;
            $penalty = (int)$record->penalty;
            $penaltyCount = (int)$record->penalty_count;
            $restorative = (int)$record->restorative;
            $comment = $record->comment;
            $createdBy = $record->created_by_staff_id ? (int)$record->created_by_staff_id : null;
            $updatedBy = $record->updated_by_staff_id ? (int)$record->updated_by_staff_id : null;
        } else {
            $id = (int)($record['id'] ?? 0);
            $lessonId = (int)($record['lesson_id'] ?? 0);
            $studentId = (int)($record['student_id'] ?? 0);
            $status = (string)($record['status'] ?? Attendance::STATUS_PRESENT);
            $cyberon = (int)($record['cyberon'] ?? 0);
            $additionalCyberon = (int)($record['additional_cyberon'] ?? 0);
            $penalty = (int)($record['penalty'] ?? 0);
            $penaltyCount = (int)($record['penalty_count'] ?? 0);
            $restorative = (int)($record['restorative'] ?? 0);
            $comment = isset($record['comment']) ? (string)$record['comment'] : null;
            $createdBy = !empty($record['created_by_staff_id']) ? (int)$record['created_by_staff_id'] : null;
            $updatedBy = !empty($record['updated_by_staff_id']) ? (int)$record['updated_by_staff_id'] : null;
        }

        return [
            'id' => $id,
            'lesson_id' => $lessonId,
            'student_id' => $studentId,
            'status' => $status,
            'additional_cyberon' => $additionalCyberon,
            'penalty' => $penalty,
            'penalty_count' => $penaltyCount,
            'cyberon' => $cyberon,
            'restorative' => $restorative,
            'comment' => $comment,
            'created_by_staff_id' => $createdBy,
            'updated_by_staff_id' => $updatedBy,
        ];
    }

    /**
     * @param Attendance[]|array<int,mixed> $records
     * @return array<int,array<string,mixed>>
     */
    public static function attendanceList(array $records): array
    {
        return array_map([self::class, 'attendance'], $records);
    }

    public static function attendanceWithLesson(Attendance $record, Lesson $lesson): array
    {
        $present = in_array($record->status, [Attendance::STATUS_PRESENT, Attendance::STATUS_LATE], true);
        return self::attendance($record) + [
            'date' => ApiDateTime::iso($lesson->starts_at),
            'group_id' => $lesson->groupId,
            'present' => (int)$present,
            'absent' => (int)!$present,
            'typingRecords' => array_map(static fn (TypingRecords $entry): array => [
                'id' => (int)$entry->id,
                'trainer_id' => (int)$entry->trainer_id,
                'selected_trainer' => $entry->trainer?->value ?: (int)$entry->trainer_id,
                'typing_time' => $entry->typing_time,
                'typing_typed' => $entry->typing_typed,
                'typed_word' => $entry->typed_word,
                'typing_speed' => $entry->typing_speed,
                'typing_accuracy' => $entry->typing_accuracy,
            ], $record->typingRecords),
        ];
    }

    /**
     * @param Tasks|array<string,mixed> $task
     * @return array<string,mixed>
     */
    public static function task($task): array
    {
        if ($task instanceof Tasks) {
            $id = (int)$task->id;
            $title = (string)$task->title;
            $description = $task->description !== null ? (string)$task->description : null;
            $direction = (string)$task->direction;
            $date = (string)$task->date;
            $time = (string)$task->time;
            $adminId = (int)$task->admin_id;
            $deadline = $task->deadline !== null ? (string)$task->deadline : null;
        } else {
            $id = (int)($task['id'] ?? 0);
            $title = (string)($task['title'] ?? '');
            $description = isset($task['description']) ? (string)$task['description'] : null;
            $direction = (string)($task['direction'] ?? '');
            $date = (string)($task['date'] ?? '');
            $time = (string)($task['time'] ?? '');
            $adminId = (int)($task['admin_id'] ?? 0);
            $deadline = isset($task['deadline']) ? (string)$task['deadline'] : null;
        }

        if ($deadline === null && $date !== '') {
            $deadline = trim($date . ' ' . $time);
        }

        return [
            'id' => $id,
            'title' => $title,
            'description' => $description,
            'direction' => $direction,
            'date' => $date,
            'time' => $time,
            'admin_id' => $adminId,
            'deadline' => $deadline,
        ];
    }
}
