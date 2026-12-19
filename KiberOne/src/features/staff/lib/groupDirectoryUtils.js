export function normalizeGroupSearch(value) {
    return String(value || '').trim().toLocaleLowerCase('ru-RU')
}

export function compareGroupDirectoryValues(left, right, direction = 'asc') {
    const leftValue = String(left ?? '')
    const rightValue = String(right ?? '')
    if (leftValue === rightValue) return 0
    const comparison = leftValue.localeCompare(rightValue, 'ru-RU', {
        numeric: true,
        sensitivity: 'base'
    })
    return direction === 'desc' ? -comparison : comparison
}
