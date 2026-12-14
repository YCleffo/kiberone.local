export const formatNotificationType = (type) => {
    const types = {
        parent_registered: 'Регистрация родителя',
        parent_linked: 'Привязка родителя',
        parent_rejected: 'Отказ привязки',
        system: 'Системное'
    }

    return types[type] || 'Уведомление'
}

export const formatNotificationPayload = (item) => {
    if (!item?.payload) return 'Без описания'

    try {
        const payload = typeof item.payload === 'string' ? JSON.parse(item.payload) : item.payload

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
    } catch {
        return item.payload
    }
}

export const formatNotificationTime = (timestamp) => {
    if (!timestamp) return ''

    const numericTimestamp = Number(timestamp)
    const date = Number.isFinite(numericTimestamp)
        ? new Date(numericTimestamp * 1000)
        : new Date(timestamp)

    if (Number.isNaN(date.getTime())) return ''

    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
}

export const isNotificationUnread = (item) => {
    return Number(item?.is_read ?? 0) === 0
}
