const roleLabels = {
    admin: 'Администратор',
    administrator: 'Администратор',
    superadmin: 'Суперадмин',
    tutor: 'Тьютор',
    assistant: 'Помощник',
    student: 'Ученик',
    parent: 'Родитель',
    Администратор: 'Администратор',
    Суперадмин: 'Суперадмин',
    Тьютор: 'Тьютор',
    Помощник: 'Помощник',
    Ученик: 'Ученик',
    Родитель: 'Родитель'
}

const roleDbMap = {
    администратор: 'admin',
    administrator: 'admin',
    admin: 'admin',
    superadmin: 'superadmin',
    суперадмин: 'superadmin',
    тьютор: 'tutor',
    tutor: 'tutor',
    помощник: 'assistant',
    assistant: 'assistant',
    ученик: 'student',
    student: 'student',
    родитель: 'parent',
    parent: 'parent'
}

export const roleMapToDb = (role) => {
    const key = String(role || '')
        .trim()
        .toLowerCase()
    return roleDbMap[key] || role
}

export const getRoleLabel = (role, fallback = 'Не указана') => {
    const raw = String(role || '').trim()
    if (!raw) return fallback
    return roleLabels[raw] || roleLabels[raw.toLowerCase()] || raw
}

export const isAdminRole = (role) => ['admin', 'superadmin'].includes(roleMapToDb(role))
