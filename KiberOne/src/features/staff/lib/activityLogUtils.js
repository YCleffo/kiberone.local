export function getActivityCategoryBadgeVariant(category) {
    const map = {
        attendance: 'success',
        student: 'primary',
        staff: 'primary',
        task: 'warning',
        group: 'info',
        module: 'info',
        auth: 'danger',
        settings: 'secondary',
        note: 'secondary'
    }
    return map[String(category || '').toLowerCase()] || 'default'
}

export function getActivityResultBadgeVariant(result) {
    if (result === 'success') return 'success'
    if (result === 'denied') return 'warning'
    return 'danger'
}

export function getActivityResultLabel(result) {
    if (result === 'success') return 'Успешно'
    if (result === 'denied') return 'Запрещено'
    return 'Ошибка'
}

const METADATA_KEY_LABELS = Object.freeze({
    account_type: 'Тип аккаунта',
    user_id: 'ID пользователя',
    student_id: 'ID ученика',
    staff_id: 'ID сотрудника',
    group_id: 'ID группы',
    module_id: 'ID модуля',
    lesson_id: 'ID занятия',
    homework_id: 'ID задания',
    ip: 'IP-адрес',
    ip_address: 'IP-адрес',
    user_agent: 'Устройство',
    source: 'Источник',
    referer: 'Откуда переход',
    session_id: 'ID сессии'
})

const METADATA_VALUE_LABELS = Object.freeze({
    staff: 'Сотрудник',
    student: 'Ученик',
    parent: 'Родитель',
    admin: 'Администратор',
    superadmin: 'Суперадмин',
    web: 'Веб-интерфейс',
    webapp: 'Веб-приложение',
    api: 'API'
})

export function formatActivityChannelLabel(channel) {
    const key = String(channel || '').toLowerCase()
    return METADATA_VALUE_LABELS[key] || (key ? key.toUpperCase() : '—')
}

function formatActivityMetadataValue(value) {
    if (value === null || value === undefined || value === '') return '—'
    if (typeof value === 'boolean') return value ? 'Да' : 'Нет'
    if (Array.isArray(value)) {
        return value.length ? value.map(formatActivityMetadataValue).join(', ') : '—'
    }
    if (typeof value === 'object') {
        try {
            return JSON.stringify(value)
        } catch {
            return String(value)
        }
    }
    const text = String(value)
    return METADATA_VALUE_LABELS[text.toLowerCase()] || text
}

export function getActivityMetadataEntries(metadata) {
    if (!metadata || typeof metadata !== 'object') return []
    const flat = {}
    const collect = (source, prefix = '') => {
        for (const [key, value] of Object.entries(source)) {
            const fullKey = prefix ? `${prefix}.${key}` : key
            if (value && typeof value === 'object' && !Array.isArray(value) && !prefix) {
                collect(value, key)
            } else {
                flat[fullKey] = value
            }
        }
    }
    collect(metadata)
    return Object.entries(flat).map(([key, value]) => ({
        key,
        label: METADATA_KEY_LABELS[key] || key.replace(/_/g, ' '),
        value: formatActivityMetadataValue(value)
    }))
}
