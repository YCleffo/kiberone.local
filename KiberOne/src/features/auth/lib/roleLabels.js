const roleLabels = {
    admin: 'Администратор',
    superadmin: 'Суперадмин',
    tutor: 'Тьютор',
    assistant: 'Помощник',
    student: 'Ученик',
    parent: 'Родитель',
    staff: 'Сотрудник',
    system: 'Система'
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
    ассистент: 'assistant',
    assistant: 'assistant',
    ученик: 'student',
    student: 'student',
    родитель: 'parent',
    parent: 'parent',
    сотрудник: 'staff',
    система: 'system'
}

export const roleMapToDb = (role) => {
    const key = String(role || '')
        .trim()
        .toLowerCase()
    return Object.hasOwn(roleDbMap, key) ? roleDbMap[key] : role
}

export const getRoleLabel = (role, fallback = 'Не указана') => {
    const raw = String(role || '').trim()
    if (!raw) return fallback
    const key = roleMapToDb(raw).toLowerCase()
    return Object.hasOwn(roleLabels, key) ? roleLabels[key] : raw
}

export const isAdminRole = (role) => ['admin', 'superadmin'].includes(roleMapToDb(role))

export const isStudentAccount = (account) => {
    const type = String(account?.actor_type || account?.account_type || '').trim().toLowerCase()
    return type ? type === 'student' : roleMapToDb(account?.role) === 'student'
}
