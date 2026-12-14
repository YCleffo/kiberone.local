const toFiniteNumber = (value) => {
    if (value === null || value === undefined || value === '') return null
    const numeric = Number(value)
    return Number.isFinite(numeric) ? numeric : null
}

const pickNumber = (...values) => {
    for (const value of values) {
        const numeric = toFiniteNumber(value)
        if (numeric !== null) return numeric
    }
    return null
}

const clampPercent = (value) => {
    const numeric = toFiniteNumber(value)
    if (numeric === null) return 0
    return Math.min(100, Math.max(0, Math.round(numeric)))
}

const firstText = (...values) => {
    for (const value of values) {
        if (value !== null && value !== undefined && String(value).trim() !== '') {
            return String(value)
        }
    }
    return ''
}

const unwrapPercent = (value) => {
    if (value && typeof value === 'object') {
        return pickNumber(value.percent, value.percentage, value.value, value.progress)
    }
    return toFiniteNumber(value)
}

const extractRoot = (payload) => {
    if (!payload || typeof payload !== 'object') return {}
    if (payload.success === false) return {}
    let current = payload
    if (payload.data && typeof payload.data === 'object') {
        current = payload.data
    }
    if (current.data && typeof current.data === 'object' && !Array.isArray(current.data)) {
        current = current.data
    }
    return current && typeof current === 'object' ? current : {}
}

const normalizeModule = (module, index) => {
    const source = module && typeof module === 'object' ? module : {}
    const total = pickNumber(
        source.total_lessons,
        source.lessons_total,
        source.lesson_count,
        source.lessons_count,
        source.total
    )
    const completed = pickNumber(
        source.lessons_conducted,
        source.completed_lessons,
        source.lessons_completed,
        source.completed,
        source.passed_lessons,
        source.done_lessons
    )
    const explicitPercent = unwrapPercent(
        source.progress ??
            source.progress_percent ??
            source.completion_percent ??
            source.percent ??
            source.completion
    )
    const computedPercent =
        total !== null && total > 0 && completed !== null
            ? (completed / total) * 100
            : null
    const progress = clampPercent(explicitPercent ?? computedPercent ?? 0)

    return {
        id: source.id ?? source.module_id ?? `module-${index}`,
        title: firstText(
            source.module_name,
            source.name,
            source.title,
            source.module?.name,
            `Модуль ${index + 1}`
        ),
        description: firstText(source.module_description, source.description),
        groupName: firstText(source.group_name, source.group?.name),
        status: firstText(source.status) || (progress >= 100 ? 'completed' : progress > 0 ? 'active' : 'planned'),
        completedLessons: completed ?? 0,
        totalLessons: total ?? 0,
        progress,
        startedAt: source.started_at ?? source.startedAt ?? null,
        finishedAt: source.finished_at ?? source.finishedAt ?? null
    }
}

const normalizeAttendance = (raw, summary) => {
    const source = raw.attendance || summary.attendance || raw.attendance_summary || {}
    if (Array.isArray(source)) {
        const total = source.length
        const present = source.filter((item) =>
            ['present', 'attended', 'visited', '1', 'true'].includes(
                String(item?.status ?? item?.attended ?? item?.present ?? '').toLowerCase()
            )
        ).length
        const absent = source.filter((item) =>
            ['absent', 'missed', 'excused', '0', 'false'].includes(
                String(item?.status ?? item?.attended ?? item?.absent ?? '').toLowerCase()
            )
        ).length
        return {
            total,
            present,
            absent,
            rate: total > 0 ? clampPercent((present / total) * 100) : 0
        }
    }

    const total = pickNumber(
        source.total,
        source.total_lessons,
        source.lessons_total,
        source.lessons_count,
        summary.total_lessons,
        summary.lessons_total,
        summary.total
    )
    const present = pickNumber(
        source.visits,
        source.present,
        source.attended,
        source.present_count,
        source.visited,
        summary.present,
        summary.attended,
        summary.present_count
    )
    const absent = pickNumber(
        source.absent,
        source.missed,
        source.absent_count,
        summary.absent,
        summary.missed,
        summary.absent_count
    )
    const explicitRate = pickNumber(
        source.rate,
        source.percentage,
        source.attendance_rate,
        source.percent,
        summary.attendance_rate,
        summary.attendance_percentage,
        summary.attendance_percent
    )
    const resolvedTotal =
        total ?? (present !== null && absent !== null ? present + absent : null)
    const resolvedRate =
        explicitRate !== null
            ? clampPercent(explicitRate)
            : resolvedTotal && resolvedTotal > 0 && present !== null
              ? clampPercent((present / resolvedTotal) * 100)
              : 0

    return {
        total: resolvedTotal ?? 0,
        present: present ?? 0,
        absent: absent ?? 0,
        rate: resolvedRate
    }
}

const normalizeHomework = (raw, summary) => {
    const source =
        raw.homework || summary.homework || raw.homework_stats || summary.homework_stats || {}
    const total = pickNumber(
        source.assigned,
        source.total,
        source.total_count,
        source.count,
        source.total_homeworks,
        summary.homework_total
    )
    const completed = pickNumber(
        source.completed,
        source.done,
        source.submitted,
        source.submissions,
        source.submitted_count,
        source.completed_count,
        summary.homework_completed
    )
    const checked = pickNumber(
        source.checked,
        source.accepted,
        source.graded,
        source.reviewed,
        source.checked_count,
        summary.homework_checked
    )
    const pending = pickNumber(
        source.pending,
        source.in_progress,
        source.awaiting,
        source.pending_count
    )
    const overdue = pickNumber(
        source.overdue,
        source.expired,
        source.overdue_count
    )
    const explicitRate = pickNumber(
        source.rate,
        source.submission_rate,
        source.percentage,
        source.completion_rate
    )
    const progressCount = completed !== null ? completed : checked
    const resolvedRate =
        explicitRate !== null
            ? clampPercent(explicitRate)
            : total && total > 0 && progressCount !== null
              ? clampPercent((progressCount / total) * 100)
              : 0

    return {
        total: total ?? 0,
        completed: completed ?? 0,
        checked: checked ?? 0,
        pending:
            pending ??
            (total !== null && progressCount !== null
                ? Math.max(0, total - progressCount)
                : 0),
        overdue: overdue ?? 0,
        rate: resolvedRate
    }
}

const normalizeDeadlines = (raw) => {
    const list =
        raw.upcoming_deadlines ||
        raw.deadlines ||
        raw.upcoming ||
        raw.homework_deadlines ||
        []
    if (!Array.isArray(list)) return []
    return list.map((item, index) => {
        const source = item && typeof item === 'object' ? item : {}
        return {
            id: source.id ?? source.homework_id ?? source.assignment_id ?? `deadline-${index}`,
            title: firstText(
                source.homework_title,
                source.title,
                source.homework?.title,
                source.name,
                'Домашнее задание'
            ),
            deadline: firstText(
                source.deadline,
                source.deadline_at,
                source.due_at,
                source.due_date,
                source.homework?.deadline,
                source.homework?.due_at
            ),
            moduleName: firstText(source.module_name, source.module?.name),
            lessonNumber: firstText(
                source.lesson_number,
                source.lesson?.lesson_number,
                source.lesson?.number
            ),
            status: firstText(source.status, source.homework?.status)
        }
    })
}

const normalizeLessons = (raw) => {
    const list =
        raw.recent_lessons ||
        raw.recent_attendance ||
        raw.lessons ||
        raw.recent ||
        []
    if (!Array.isArray(list)) return []
    return list.map((item, index) => {
        const source = item && typeof item === 'object' ? item : {}
        const hasLessonStatus = firstText(source.lesson_status) !== ''
        const attendanceStatus = firstText(
            source.attendance_status,
            source.attendance?.status,
            source.attendance,
            hasLessonStatus ? source.status : '',
            typeof source.is_visit === 'boolean' ? (source.is_visit ? 'present' : 'absent') : ''
        )
        return {
            id: source.id ?? source.lesson_id ?? `lesson-${index}`,
            startsAt: firstText(
                source.starts_at,
                source.date,
                source.datetime,
                source.lesson?.starts_at
            ),
            status:
                firstText(source.lesson_status, source.lesson?.status, source.status) ||
                'scheduled',
            lessonNumber: firstText(
                source.lesson_number,
                source.lesson?.lesson_number,
                source.lesson?.number
            ),
            moduleName: firstText(source.module_name, source.module?.name),
            attendanceStatus,
            grade: firstText(source.grade, source.mark, source.score)
        }
    })
}

export const normalizeProgressPayload = (payload) => {
    const root = extractRoot(payload)
    const summarySource =
        root.summary && typeof root.summary === 'object' ? root.summary : root
    const modulesSource = root.modules || root.group_modules || root.courses || []
    const modules = Array.isArray(modulesSource)
        ? modulesSource.map(normalizeModule)
        : []
    const attendance = normalizeAttendance(root, summarySource)
    const homework = normalizeHomework(root, summarySource)
    const upcomingDeadlines = normalizeDeadlines(root)
    const recentLessons = normalizeLessons(root)

    const totalModules = modules.length
    const completedModules = modules.filter(
        (module) => module.progress >= 100 || module.status === 'completed'
    ).length
    const averageProgress =
        totalModules > 0
            ? clampPercent(
                  modules.reduce((sum, module) => sum + module.progress, 0) / totalModules
              )
            : clampPercent(
                  pickNumber(
                      root.overall_progress,
                      root.progress,
                      summarySource.overall_progress,
                      summarySource.progress,
                      summarySource.average_progress,
                      summarySource.avg_module_progress
                  ) ?? 0
              )

    const summary = {
        studentName: firstText(
            summarySource.student_name,
            summarySource.full_name,
            root.student_name,
            root.student?.full_name,
            root.student?.name
        ),
        groupName: firstText(
            summarySource.group_name,
            root.group_name,
            root.group?.name,
            root.student?.group?.name,
            modules[0]?.groupName
        ),
        averageGrade: pickNumber(
            summarySource.average_grade,
            summarySource.grade,
            root.average_grade
        ),
        modulesCount:
            totalModules > 0
                ? totalModules
                : pickNumber(summarySource.modules_count) ?? 0,
        modulesCompleted: completedModules,
        averageProgress,
        attendance,
        homework
    }

    const hasContent = Boolean(
        totalModules > 0 ||
            upcomingDeadlines.length > 0 ||
            recentLessons.length > 0 ||
            summary.attendance.total > 0 ||
            summary.homework.total > 0 ||
            Object.keys(root).length > 0
    )

    return {
        summary,
        modules,
        attendance,
        homework,
        upcomingDeadlines,
        recentLessons,
        hasContent
    }
}

export const formatProgressDate = (value) => {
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
