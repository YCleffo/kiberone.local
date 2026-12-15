const toNumber = (value) => {
    if (value === null || value === undefined || value === '') return null
    const numeric = Number(value)
    return Number.isFinite(numeric) ? numeric : null
}

const pickNumber = (...values) => {
    for (const value of values) {
        const numeric = toNumber(value)
        if (numeric !== null) return numeric
    }
    return null
}

const firstText = (...values) => {
    for (const value of values) {
        if (value !== null && value !== undefined && String(value).trim() !== '') {
            return String(value)
        }
    }
    return ''
}

const unwrapNested = (input) => {
    let current = input
    if (current?.response?.data) current = current.response.data
    else if (current?.data && typeof current.data === 'object' && !Array.isArray(current.data)) {
        current = current.data
    }
    if (!current || typeof current !== 'object' || Array.isArray(current)) return {}

    if (current.success === false) return {}
    if (current.data && typeof current.data === 'object' && !Array.isArray(current.data)) {
        current = current.data
    }
    if (current.data && typeof current.data === 'object' && !Array.isArray(current.data)) {
        current = current.data
    }
    return current
}

const toRows = (value) => {
    if (Array.isArray(value)) return value
    if (value && typeof value === 'object') {
        for (const key of ['rows', 'items', 'list', 'data', 'records']) {
            if (Array.isArray(value[key])) return value[key]
        }
        const values = Object.values(value)
        if (values.length > 0 && values.every((item) => item && typeof item === 'object')) {
            return values
        }
    }
    return []
}

const pickCollection = (root, keys) => {
    for (const key of keys) {
        if (root[key] !== undefined && root[key] !== null) return root[key]
    }
    return null
}

const percentage = (explicit, numerator, denominator) => {
    if (explicit !== null) return Math.min(100, Math.max(0, Math.round(explicit)))
    if (numerator !== null && denominator !== null && denominator > 0) {
        return Math.min(100, Math.max(0, Math.round((numerator / denominator) * 100)))
    }
    return null
}

const normalizeAttendanceRow = (row, index) => {
    const source = row && typeof row === 'object' ? row : {}
    const personName = [source.first_name, source.last_name].filter(Boolean).join(' ').trim()
    const total = pickNumber(
        source.total_lessons,
        source.lessons_total,
        source.lessons_count,
        source.total,
        source.lessons,
        source.count
    )
    const present = pickNumber(
        source.visits,
        source.present,
        source.attended,
        source.present_count,
        source.visited,
        source.attended_count
    )
    const absent = pickNumber(
        source.absent,
        source.missed,
        source.absent_count,
        source.missed_count
    )
    const rate = percentage(
        pickNumber(
            source.attendance_rate,
            source.attendance_percent,
            source.percentage,
            source.rate,
            source.percent
        ),
        present,
        total
    )
    return {
        key: source.id ?? source.group_id ?? source.module_id ?? source.tutor_id ?? `row-${index}`,
        label: firstText(
            source.group_name,
            source.group,
            source.module_name,
            source.module,
            source.tutor_name,
            source.name,
            source.title,
            personName,
            source.full_name,
            `Строка ${index + 1}`
        ),
        total: total ?? 0,
        present: present ?? 0,
        absent: absent ?? 0,
        rate: rate ?? 0
    }
}

const normalizeCompletionRow = (row, index) => {
    const source = row && typeof row === 'object' ? row : {}
    const total = pickNumber(
        source.total_lessons,
        source.lessons_total,
        source.lessons_count,
        source.total,
        source.planned_lessons
    )
    const completed = pickNumber(
        source.lessons_conducted,
        source.completed_lessons,
        source.lessons_completed,
        source.completed,
        source.passed,
        source.done,
        source.finished_lessons
    )
    const rate = percentage(
        pickNumber(
            source.completion_rate,
            source.progress,
            source.progress_percent,
            source.percentage,
            source.percent,
            source.rate,
            source.completion
        ),
        completed,
        total
    )
    return {
        key: source.id ?? source.module_id ?? source.group_module_id ?? `completion-${index}`,
        label: firstText(
            source.module_name,
            source.module,
            source.name,
            source.title,
            `Модуль ${index + 1}`
        ),
        groupName: firstText(source.group_name, source.group),
        total: total ?? 0,
        completed: completed ?? 0,
        rate: rate ?? 0
    }
}

const normalizeHomeworkRow = (row, index) => {
    const source = row && typeof row === 'object' ? row : {}
    const total = pickNumber(
        source.total,
        source.total_count,
        source.count,
        source.assigned,
        source.homeworks_total,
        source.homeworks_count
    )
    const checked = pickNumber(
        source.checked,
        source.accepted,
        source.graded,
        source.reviewed,
        source.checked_count,
        source.submitted,
        source.completed
    )
    const pending = pickNumber(
        source.pending,
        source.awaiting,
        source.in_progress,
        source.not_checked,
        source.pending_count
    )
    const overdue = pickNumber(
        source.overdue,
        source.expired,
        source.overdue_count,
        source.stuck,
        source.stuck_count
    )
    const rate = percentage(
        pickNumber(
            source.completion_rate,
            source.acceptance_rate,
            source.submission_rate,
            source.check_rate,
            source.rate,
            source.percentage,
            source.percent
        ),
        checked,
        total
    )
    return {
        key: source.id ?? source.module_id ?? source.group_id ?? `homework-${index}`,
        label: firstText(
            source.homework_title,
            source.module_name,
            source.module,
            source.group_name,
            source.student_name,
            source.title,
            source.name,
            'Домашние задания'
        ),
        total: total ?? 0,
        checked: checked ?? 0,
        pending: pending ?? 0,
        overdue: overdue ?? 0,
        rate: rate ?? 0
    }
}

const normalizeStuckRow = (row, index) => {
    const source = row && typeof row === 'object' ? row : {}
    const studentName = [source.student_first_name, source.student_last_name]
        .filter(Boolean)
        .join(' ')
        .trim()
    return {
        key:
            source.id ??
            source.submission_id ??
            source.homework_id ??
            source.assignment_id ??
            `stuck-${index}`,
        homeworkTitle: firstText(
            source.homework_title,
            source.title,
            source.homework?.title,
            source.name,
            'Домашнее задание'
        ),
        studentName: firstText(
            source.student_name,
            source.student?.full_name,
            source.student?.name,
            source.full_name,
            studentName
        ),
        groupName: firstText(source.group_name, source.group?.name, source.group),
        tutorName: firstText(source.tutor_name, source.tutor?.full_name, source.tutor?.name),
        deadline: firstText(
            source.deadline,
            source.deadline_at,
            source.due_at,
            source.due_date,
            source.created_at
        ),
        stuckHours: pickNumber(
            source.stuck_hours,
            source.hours_overdue,
            source.overdue_hours,
            source.hours_waiting,
            source.elapsed_hours,
            source.hours
        ),
        status: firstText(source.status, source.state)
    }
}

const normalizeHomeworkSource = (value) => {
    if (Array.isArray(value)) return value.map(normalizeHomeworkRow)
    if (!value || typeof value !== 'object') return []
    const rows = toRows(value)
    if (rows.length > 0) return rows.map(normalizeHomeworkRow)
    const normalized = normalizeHomeworkRow(value, 0)
    const hasMetrics =
        normalized.total > 0 ||
        normalized.checked > 0 ||
        normalized.pending > 0 ||
        normalized.overdue > 0
    return hasMetrics ? [normalized] : []
}

export const normalizeReportPayload = (input) => {
    const root = unwrapNested(input)
    if (!root || typeof root !== 'object' || Object.keys(root).length === 0) {
        return {
            summary: {},
            attendanceByGroups: [],
            attendanceByModules: [],
            attendanceByTutors: [],
            moduleCompletion: [],
            homework: [],
            stuckReviews: [],
            hasContent: false
        }
    }

    const attendanceSource =
        root.attendance && typeof root.attendance === 'object' ? root.attendance : {}
    const attendanceByGroups = toRows(
        pickCollection(root, [
            'attendance_by_groups',
            'attendanceByGroups',
            'attendance_by_group'
        ]) ??
            attendanceSource.by_groups ??
            attendanceSource.groups
    ).map(normalizeAttendanceRow)
    const attendanceByModules = toRows(
        pickCollection(root, [
            'attendance_by_modules',
            'attendanceByModules',
            'attendance_by_module'
        ]) ??
            attendanceSource.by_modules ??
            attendanceSource.modules
    ).map(normalizeAttendanceRow)
    const attendanceByTutors = toRows(
        pickCollection(root, [
            'attendance_by_tutors',
            'attendanceByTutors',
            'attendance_by_tutor'
        ]) ??
            attendanceSource.by_tutors ??
            attendanceSource.tutors
    ).map(normalizeAttendanceRow)

    const moduleCompletion = toRows(
        pickCollection(root, [
            'module_completion',
            'moduleCompletion',
            'modules_completion',
            'module_completions',
            'modules_completed'
        ]) ??
            root.modules_report ??
            root.modules_progress ??
            (Array.isArray(root.modules) ? root.modules : null)
    ).map(normalizeCompletionRow)

    const homeworkSource =
        pickCollection(root, [
            'homework',
            'homework_stats',
            'homeworkStats',
            'homework_summary',
            'homeworks'
        ]) ?? (root.summary && typeof root.summary === 'object' ? root.summary.homework : null)
    const homework = normalizeHomeworkSource(homeworkSource)

    const stuckReviews = toRows(
        pickCollection(root, [
            'stuck_reviews',
            'stuckReviews',
            'stuck_homeworks',
            'stuck',
            'stuck_review',
            'reviews_stuck'
        ])
    ).map(normalizeStuckRow)

    const summarySource = root.summary && typeof root.summary === 'object' ? root.summary : {}
    const firstAttendance = attendanceByGroups[0] || attendanceByModules[0] || attendanceByTutors[0]
    const attendanceTotalSum = attendanceByGroups.reduce((sum, row) => sum + row.total, 0)
    const attendancePresentSum = attendanceByGroups.reduce((sum, row) => sum + row.present, 0)
    const attendanceAbsentSum = attendanceByGroups.reduce((sum, row) => sum + row.absent, 0)
    const attendanceRate =
        percentage(
            pickNumber(
                summarySource.attendance_rate,
                summarySource.attendance_percentage,
                root.attendance_rate,
                root.attendance_percentage
            ),
            attendancePresentSum > 0 ? attendancePresentSum : null,
            attendanceTotalSum > 0 ? attendanceTotalSum : null
        ) ?? (firstAttendance ? firstAttendance.rate : 0)

    const completionAvg =
        moduleCompletion.length > 0
            ? Math.round(
                  moduleCompletion.reduce((sum, row) => sum + row.rate, 0) / moduleCompletion.length
              )
            : 0
    const moduleCompletionRate =
        percentage(
            pickNumber(
                summarySource.module_completion_rate,
                summarySource.modules_avg_progress,
                summarySource.completion_rate,
                root.module_completion_rate
            ),
            null,
            null
        ) ?? completionAvg

    const homeworkFromRows = homework.reduce(
        (acc, row) => ({
            total: acc.total + row.total,
            checked: acc.checked + row.checked,
            pending: acc.pending + row.pending,
            overdue: acc.overdue + row.overdue
        }),
        { total: 0, checked: 0, pending: 0, overdue: 0 }
    )
    const homeworkSourceObject =
        homeworkSource && typeof homeworkSource === 'object' && !Array.isArray(homeworkSource)
            ? homeworkSource
            : {}
    const summaryHomeworkObject =
        summarySource.homework && typeof summarySource.homework === 'object'
            ? summarySource.homework
            : {}
    const homeworkTotal =
        pickNumber(
            summarySource.homework_total,
            root.homework_total,
            homeworkSourceObject.total,
            homeworkSourceObject.total_count,
            homeworkSourceObject.assigned,
            summaryHomeworkObject.total,
            summaryHomeworkObject.assigned,
            homeworkFromRows.total
        ) ?? 0
    const homeworkChecked =
        pickNumber(
            summarySource.homework_checked,
            root.homework_checked,
            homeworkSourceObject.checked,
            homeworkSourceObject.accepted,
            homeworkSourceObject.graded,
            homeworkSourceObject.reviewed,
            summaryHomeworkObject.checked,
            summaryHomeworkObject.accepted,
            homeworkFromRows.checked
        ) ?? 0
    const homeworkPending =
        pickNumber(
            summarySource.homework_pending,
            homeworkSourceObject.pending,
            summaryHomeworkObject.pending,
            homeworkFromRows.pending
        ) ?? 0
    const homeworkOverdue =
        pickNumber(
            summarySource.homework_overdue,
            homeworkSourceObject.overdue,
            summaryHomeworkObject.overdue,
            homeworkFromRows.overdue,
            stuckReviews.length
        ) ?? 0
    const homeworkRate =
        percentage(
            pickNumber(
                summarySource.homework_completion_rate,
                summarySource.homework_rate,
                homeworkSourceObject.completion_rate,
                homeworkSourceObject.acceptance_rate,
                homeworkSourceObject.submission_rate,
                summaryHomeworkObject.completion_rate,
                summaryHomeworkObject.acceptance_rate,
                homeworkSourceObject.rate
            ),
            homeworkChecked,
            homeworkTotal
        ) ?? 0

    const summary = {
        attendanceRate: attendanceRate ?? 0,
        attendanceTotal:
            pickNumber(
                summarySource.attendance_total,
                summarySource.total_lessons,
                summarySource.lessons_total,
                root.attendance_total,
                root.total_lessons,
                attendanceTotalSum > 0 ? attendanceTotalSum : null
            ) ?? 0,
        attendancePresent:
            pickNumber(
                summarySource.present,
                summarySource.attended,
                attendancePresentSum > 0 ? attendancePresentSum : null
            ) ?? 0,
        attendanceAbsent:
            pickNumber(
                summarySource.absent,
                summarySource.missed,
                attendanceAbsentSum > 0 ? attendanceAbsentSum : null
            ) ?? 0,
        moduleCompletionRate,
        modulesCount:
            pickNumber(
                summarySource.modules_count,
                summarySource.modules_total,
                root.modules_count,
                moduleCompletion.length > 0 ? moduleCompletion.length : null
            ) ?? 0,
        homeworkTotal,
        homeworkChecked,
        homeworkPending,
        homeworkOverdue,
        homeworkRate,
        stuckReviewsCount:
            pickNumber(
                summarySource.stuck_reviews_count,
                summarySource.stuck_count,
                root.stuck_reviews_count,
                stuckReviews.length
            ) ?? 0,
        groupsCount: pickNumber(summarySource.groups_count, attendanceByGroups.length) ?? 0
    }

    const hasContent = Boolean(
        attendanceByGroups.length > 0 ||
        attendanceByModules.length > 0 ||
        attendanceByTutors.length > 0 ||
        moduleCompletion.length > 0 ||
        homework.length > 0 ||
        stuckReviews.length > 0 ||
        summary.attendanceTotal > 0 ||
        summary.homeworkTotal > 0
    )

    return {
        summary,
        attendanceByGroups,
        attendanceByModules,
        attendanceByTutors,
        moduleCompletion,
        homework,
        stuckReviews,
        hasContent
    }
}

export const formatReportDate = (value) => {
    if (!value) return '—'
    const numeric = Number(value)
    const date = Number.isFinite(numeric)
        ? new Date(numeric > 1000000000000 ? numeric : numeric * 1000)
        : new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return String(value)
    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
}

export const formatDateInputValue = (date) => {
    if (!(date instanceof Date) || Number.isNaN(date.getTime())) return ''
    const year = date.getFullYear()
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')
    return `${year}-${month}-${day}`
}
