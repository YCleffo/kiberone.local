export function parseBigCalendarDate(dateValue) {
    if (!dateValue) return new Date()
    if (dateValue instanceof Date) return dateValue
    const value = String(dateValue)
    const parts = value.includes('.') ? value.split('.') : value.split('-')
    let year
    let month
    let day
    if (value.includes('.')) {
        day = Number.parseInt(parts[0], 10)
        month = Number.parseInt(parts[1], 10) - 1
        year = Number.parseInt(parts[2], 10)
    } else {
        year = Number.parseInt(parts[0], 10)
        month = Number.parseInt(parts[1], 10) - 1
        day = Number.parseInt(parts[2], 10)
    }
    return new Date(year, month, day)
}

export function cloneBigCalendarDate(date) {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate())
}

export const taskTypeTranslations = {
    task: 'Задача',
    note: 'Заметка',
    happy: 'День рождения'
}

export const translateTaskType = (type) => {
    return taskTypeTranslations[type] || type
}
