<?php

declare(strict_types=1);

function legacyDay(?string $value): ?string
{
    if ($value === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
        || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
        return null;
    }
    return $value;
}

function legacyAttendanceKey(array $row): string
{
    return $row['group_id'] . ':' . $row['date'] . ':' . $row['user_id'];
}

function legacyArchiveRow(string $table, array $row, ?int $targetId, ?string $reason = null): array
{
    return [
        'source_table' => $table,
        'source_id' => $row['id'],
        'target_id' => $targetId,
        'reason' => $reason,
        'source_row' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ];
}

function legacyAttendanceStatus(array $row): string
{
    // The legacy attendance editor used `present` first when both flags were set.
    $present = $row['present'] ?? ((int)$row['absent'] !== 1 ? 1 : 0);
    return (int)$present === 1 ? 'present' : 'absent';
}

function legacyCurrentAttendance(array $rows, array $groups, array $students): array
{
    $selected = [];
    $archive = [];
    foreach ($rows as $row) {
        $reason = match (true) {
            !isset($groups[$row['group_id']]) => 'missing_group',
            !array_key_exists((int)$row['user_id'], $students) => 'missing_student',
            legacyDay($row['date']) === null => 'missing_date',
            default => null,
        };
        if ($reason !== null) {
            $archive[] = legacyArchiveRow('attendance', $row, null, $reason);
            continue;
        }

        $key = legacyAttendanceKey($row);
        if (isset($selected[$key])) {
            $archive[] = legacyArchiveRow('attendance', $row, (int)$selected[$key]['id'], 'duplicate');
            continue;
        }

        // The input is ordered by the latest edit, then the greatest ID.
        $selected[$key] = $row;
        $archive[] = legacyArchiveRow('attendance', $row, (int)$row['id']);
    }
    return [$selected, $archive];
}

function legacyGroupsAndLessons(array $oldModules, array $selected, array $groups, string $snapshotDate): array
{
    $modules = [];
    $groupModules = [];
    $dateRanges = [];
    $positions = [];
    $active = [];
    $archive = [];
    $nextModuleId = 1;

    foreach ($oldModules as $row) {
        $id = (int)$row['id'];
        $nextModuleId = max($nextModuleId, $id + 1);
        $group = (int)$row['group_id'];
        $count = (int)$row['less_count'];
        $start = legacyDay($row['start_date']);
        $end = legacyDay($row['end_date']);
        $modules[$id] = [
            'id' => $id,
            'name' => $row['name'],
            'description' => $row['description'],
            'lessons_count' => $count > 0 ? $count : max(8, (int)$row['less_current']),
        ];
        if (!isset($groups[$group])) {
            $archive[] = legacyArchiveRow('moduls', $row, null, 'missing_group');
            continue;
        }

        $status = 'planned';
        if ((int)$row['passed'] === 1 || ($count > 0 && (int)$row['less_current'] >= $count)) {
            $status = 'completed';
        } elseif ($count > 0 && !isset($active[$group]) && ($start === null || $start <= $snapshotDate)) {
            $status = 'active';
            $active[$group] = true;
        } elseif ($count === 0 && $end !== null && $end < $snapshotDate) {
            $status = 'completed';
        }

        $positions[$group] = ($positions[$group] ?? 0) + 1;
        $groupModules[$id] = [
            'id' => $id,
            'group_id' => $group,
            'module_id' => $id,
            'position' => $positions[$group],
            'status' => $status,
            'started_at' => $start === null || $status === 'planned' ? null : $start . ' 00:00:00',
            'finished_at' => $end === null || $status !== 'completed' ? null : $end . ' 00:00:00',
        ];
        if ($start !== null && $end !== null && $start <= $end) {
            $dateRanges[$group][$id] = [$start, $end];
        }
        $archive[] = legacyArchiveRow('moduls', $row, $id);
    }

    $days = [];
    foreach ($selected as $row) {
        $days[(int)$row['group_id']][$row['date']] = true;
    }
    ksort($days);

    $archiveModuleId = $nextModuleId;
    $nextGroupModuleId = $nextModuleId;
    $archiveModuleCounts = [];
    $lessonNumbers = [];
    $lessonIds = [];
    $lessons = [];
    foreach ($days as $group => $dates) {
        ksort($dates);
        $archiveGroupModule = null;
        foreach (array_keys($dates) as $date) {
            $matching = array_filter($dateRanges[$group] ?? [], static fn (array $range): bool =>
                $range[0] <= $date && $date <= $range[1]
            );
            if (count($matching) === 1) {
                $groupModule = array_key_first($matching);
            } else {
                if ($archiveGroupModule === null) {
                    $archiveGroupModule = $nextGroupModuleId++;
                    $groupModules[$archiveGroupModule] = [
                        'id' => $archiveGroupModule,
                        'group_id' => $group,
                        'module_id' => $archiveModuleId,
                        'position' => ($positions[$group] ?? 0) + 1,
                        'status' => 'completed',
                        'started_at' => $date . ' 00:00:00',
                        'finished_at' => null,
                    ];
                }
                $groupModule = $archiveGroupModule;
                $groupModules[$groupModule]['finished_at'] = $date . ' 00:00:00';
                $archiveModuleCounts[$groupModule] = ($archiveModuleCounts[$groupModule] ?? 0) + 1;
            }

            $lessonNumbers[$groupModule] = ($lessonNumbers[$groupModule] ?? 0) + 1;
            $lessonId = count($lessons) + 1;
            $lessonIds[$group][$date] = $lessonId;
            $lessons[] = [
                'id' => $lessonId,
                'group_module_id' => $groupModule,
                'lesson_number' => $lessonNumbers[$groupModule],
                'starts_at' => $date . ' 00:00:00',
                'status' => 'completed',
            ];
        }
    }
    if ($archiveModuleCounts !== []) {
        $modules[$archiveModuleId] = [
            'id' => $archiveModuleId,
            'name' => 'История посещаемости',
            'description' => 'Занятия из журнала без однозначной привязки к модулю.',
            'lessons_count' => max($archiveModuleCounts),
        ];
    }

    return [$modules, $groupModules, $lessons, $lessonIds, $archive];
}

function convertLegacyEducation(PDO $db, string $snapshot): array
{
    $groups = array_fill_keys($db->query('SELECT id FROM `groups`')->fetchAll(PDO::FETCH_COLUMN), true);
    $staff = array_fill_keys($db->query('SELECT id FROM admins')->fetchAll(PDO::FETCH_COLUMN), true);
    $students = $db->query('SELECT id, group_id FROM users ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $rows = $db->query('SELECT * FROM attendance ORDER BY COALESCE(updated_at, created_at) DESC, id DESC')->fetchAll();
    [$selected, $archive] = legacyCurrentAttendance($rows, $groups, $students);
    $oldModules = $db->query('SELECT * FROM moduls ORDER BY id')->fetchAll();
    [$modules, $groupModules, $lessons, $lessonIds, $moduleArchive] = legacyGroupsAndLessons(
        $oldModules,
        $selected,
        $groups,
        substr($snapshot, 0, 10)
    );

    $firstAttendance = [];
    $attendance = [];
    foreach ($selected as $row) {
        $group = (int)$row['group_id'];
        $student = (int)$row['user_id'];
        $date = $row['date'];
        $firstAttendance[$student][$group] = min($firstAttendance[$student][$group] ?? $date, $date);
        $created = $row['created_at'] ?? ($date . ' 00:00:00');
        $attendance[] = [
            'id' => $row['id'],
            'lesson_id' => $lessonIds[$group][$date],
            'student_id' => $student,
            'status' => legacyAttendanceStatus($row),
            'additional_cyberon' => (int)$row['additional_cyberon'],
            'penalty' => (int)$row['penalty'],
            'penalty_count' => (int)$row['penalty_count'],
            'cyberon' => (int)$row['cyberon'],
            'restorative' => (int)$row['restorative'],
            'created_by_staff_id' => isset($staff[$row['created_by_staff_id']]) ? $row['created_by_staff_id'] : null,
            'updated_by_staff_id' => isset($staff[$row['updated_by_staff_id']]) ? $row['updated_by_staff_id'] : null,
            'created_at' => $created,
            'updated_at' => $row['updated_at'] ?? $created,
        ];
    }

    $memberships = [];
    foreach ($students as $id => $group) {
        if ($group === null || (int)$group === 0) {
            continue;
        }
        $source = ['id' => $id, 'group_id' => $group];
        if (!isset($groups[$group])) {
            $archive[] = legacyArchiveRow('users', $source, null, 'missing_group');
            continue;
        }

        $memberId = count($memberships) + 1;
        $firstDay = $firstAttendance[$id][$group] ?? null;
        $memberships[] = [
            'id' => $memberId,
            'student_id' => $id,
            'group_id' => $group,
            'joined_at' => $firstDay === null ? $snapshot : $firstDay . ' 00:00:00',
            'status' => 'active',
        ];
        $archive[] = legacyArchiveRow('users', $source, $memberId);
    }

    [$typing, $typingArchive] = convertLegacyTyping($db, $selected, $staff);
    return [
        'modules' => $modules,
        'group_modules' => $groupModules,
        'lessons' => $lessons,
        'attendance' => $attendance,
        'student_group_memberships' => $memberships,
        'typing_records' => $typing,
        'legacy_education_rows' => array_merge($archive, $moduleArchive, $typingArchive),
    ];
}

function convertLegacyTyping(PDO $db, array $attendance, array $staff): array
{
    $trainers = [];
    foreach ($db->query('SELECT id, value FROM trainers') as $row) {
        $trainers[$row['value']][] = $row['id'];
    }
    $archive = [];
    $typing = [];
    $seen = [];
    $query = $db->query('SELECT * FROM typing_records ORDER BY COALESCE(updated_at, created_at) DESC, id DESC');
    foreach ($query as $row) {
        $visit = $attendance[legacyAttendanceKey($row)] ?? null;
        $trainerIds = $trainers[$row['selected_trainer']] ?? [];
        if ($visit === null || count($trainerIds) !== 1) {
            $archive[] = legacyArchiveRow('typing_records', $row, null, $visit === null ? 'missing_attendance' : 'unresolved_trainer');
            continue;
        }
        $key = $visit['id'] . ':' . $trainerIds[0];
        if (isset($seen[$key])) {
            $archive[] = legacyArchiveRow('typing_records', $row, (int)$seen[$key], 'duplicate');
            continue;
        }

        $seen[$key] = $row['id'];
        $archive[] = legacyArchiveRow('typing_records', $row, (int)$row['id']);
        $typing[] = [
            'id' => $row['id'],
            'attendance_id' => $visit['id'],
            'trainer_id' => $trainerIds[0],
            'typing_time' => $row['typing_time'],
            'typing_speed' => $row['typing_speed'],
            'typing_accuracy' => $row['typing_accuracy'],
            'typing_typed' => $row['typing_typed'],
            'typed_word' => $row['typed_word'],
            'created_at' => $row['created_at'],
            'created_by_staff_id' => isset($staff[$row['created_by_staff_id']]) ? $row['created_by_staff_id'] : null,
            'updated_by_staff_id' => isset($staff[$row['updated_by_staff_id']]) ? $row['updated_by_staff_id'] : null,
            'updated_at' => $row['updated_at'],
        ];
    }
    return [$typing, $archive];
}
