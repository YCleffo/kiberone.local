const NOTIFICATION_TYPE_LABELS = {
    parent_registered: 'Регистрация родителя',
    parent_linked: 'Привязка родителя',
    parent_rejected: 'Отказ привязки',
    system: 'Системное',
    homework_created: 'Новое домашнее задание',
    homework_deadline: 'Дедлайн домашнего задания',
    homework_checked: 'Домашнее задание проверено',
    homework_graded: 'Домашнее задание оценено'
}

const HOMEWORK_NOTIFICATION_TYPES = new Set([
    'homework_created',
    'homework_deadline',
    'homework_checked',
    'homework_graded'
])

export const formatNotificationType = (type) => {
    return NOTIFICATION_TYPE_LABELS[type] || 'Уведомление'
}

export const parseNotificationPayload = (item) => {
    if (!item?.payload) return null
    if (typeof item.payload === 'object') return item.payload

    try {
        const parsed = JSON.parse(item.payload)
        return parsed && typeof parsed === 'object' ? parsed : null
    } catch {
        return null
    }
}

const firstNonEmpty = (...values) => {
    for (const value of values) {
        if (value !== null && value !== undefined && String(value).trim() !== '') {
            return value
        }
    }
    return ''
}

const formatDateValue = (value) => {
    if (!value) return ''
    const numericTimestamp = Number(value)
    const date = Number.isFinite(numericTimestamp)
        ? new Date(numericTimestamp > 1000000000000 ? numericTimestamp : numericTimestamp * 1000)
        : new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return String(value)

    const hasTime = !(typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value.trim()))
    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        ...(hasTime ? { hour: '2-digit', minute: '2-digit' } : {})
    })
}

export const formatNotificationDeadline = (item) => {
    const payload = parseNotificationPayload(item)
    if (!payload) return ''
    const deadline = firstNonEmpty(
        payload.deadline,
        payload.deadline_at,
        payload.due_at,
        payload.due_date,
        payload.homework?.deadline,
        payload.homework?.due_at
    )
    return deadline ? formatDateValue(deadline) : ''
}

export const formatNotificationPayload = (item) => {
    if (!item?.payload) return item?.message || 'Без описания'

    const payload = parseNotificationPayload(item)
    if (!payload) return String(item.payload)

    const homeworkTitle = firstNonEmpty(
        payload.homework_title,
        payload.homework?.title,
        payload.title,
        payload.homework_name,
        payload.name,
        'Домашнее задание'
    )
    const deadline = formatNotificationDeadline(item)
    const lessonNumber = firstNonEmpty(
        payload.lesson_number,
        payload.lesson?.lesson_number,
        payload.lesson?.number
    )
    const tutorName = firstNonEmpty(
        payload.tutor_name,
        payload.tutor?.full_name,
        payload.tutor?.name
    )
    const grade = firstNonEmpty(payload.grade, payload.score, payload.mark)
    const homeworkStatus = firstNonEmpty(payload.status, payload.grade)
    const homeworkStatusLabels = {
        accepted: 'Принято',
        revision_required: 'На доработку',
        submitted: 'Отправлено',
        in_review: 'На проверке',
        rejected: 'Отклонено',
        not_submitted: 'Не сдано'
    }
    const studentName = firstNonEmpty(payload.student_name)

    if (item.type === 'homework_created') {
        const parts = [`Новое домашнее задание: ${homeworkTitle}`]
        if (studentName) parts.push(`Ученик: ${studentName}`)
        if (lessonNumber) parts.push(`Занятие №${lessonNumber}`)
        if (deadline) parts.push(`Срок сдачи: ${deadline}`)
        return parts.join('. ')
    }

    if (item.type === 'homework_deadline') {
        const parts = [`Срок сдачи домашнего задания «${homeworkTitle}»`]
        if (studentName) parts.push(`Ученик: ${studentName}`)
        if (deadline) parts.push(deadline)
        else if (payload.message) parts.push(String(payload.message))
        return parts.join(': ')
    }

    if (item.type === 'homework_checked' || item.type === 'homework_graded') {
        const parts = [`Домашнее задание «${homeworkTitle}» проверено`]
        if (studentName) parts.push(`Ученик: ${studentName}`)
        if (homeworkStatus !== '') {
            const statusLabel =
                homeworkStatusLabels[String(homeworkStatus).toLowerCase()] || homeworkStatus
            if (String(homeworkStatus).toLowerCase() in homeworkStatusLabels) {
                parts.push(`Статус: ${statusLabel}`)
            } else if (grade !== '') {
                parts.push(`Оценка: ${grade}`)
            }
        }
        if (tutorName) parts.push(`Проверил: ${tutorName}`)
        return parts.join('. ')
    }

    if (item.type === 'parent_registered') {
        return `Зарегистрировался родитель ${payload.parent_name || ''} (${payload.parent_email || ''})`
    }

    if (item.type === 'parent_linked') {
        return `Родитель ${payload.parent_name || ''} привязал ученика ${payload.student_name || ''}`
    }

    if (item.type === 'parent_rejected') {
        return `Родитель ${payload.parent_name || ''} отклонил привязку к ${payload.student_name || ''}`
    }

    return payload.message || payload.text || JSON.stringify(payload)
}

export const formatNotificationTime = (timestamp) => {
    if (!timestamp) return ''

    const numericTimestamp = Number(timestamp)
    const date = Number.isFinite(numericTimestamp)
        ? new Date(numericTimestamp > 1000000000000 ? numericTimestamp : numericTimestamp * 1000)
        : new Date(String(timestamp).replace(' ', 'T'))

    if (Number.isNaN(date.getTime())) return ''

    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
}

export const isHomeworkNotification = (item) => {
    return HOMEWORK_NOTIFICATION_TYPES.has(item?.type)
}

export const getNotificationLink = (item, role = 'student') => {
    const payload = parseNotificationPayload(item)
    const explicitLink = firstNonEmpty(payload?.link, payload?.url, payload?.action_url)
    if (explicitLink && String(explicitLink).startsWith('/')) {
        return String(explicitLink)
    }

    if (!isHomeworkNotification(item)) return null

    if (role === 'parent') return '/homework-parent'
    if (role === 'tutor' || role === 'staff') return '/homework-tutor'
    return '/homework-student'
}

export const isNotificationUnread = (item) => {
    const raw = item?.is_read ?? item?.isRead ?? item?.read
    if (typeof raw === 'boolean') return !raw
    return Number(raw ?? 0) === 0
}
