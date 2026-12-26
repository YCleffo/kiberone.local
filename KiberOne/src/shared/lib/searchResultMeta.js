export const searchFilters = [
    { value: '', label: 'Все' },
    { value: 'student', label: 'Ученики' },
    { value: 'parent', label: 'Родители' },
    { value: 'admin', label: 'Сотрудники' },
    { value: 'group', label: 'Группы' },
    { value: 'module', label: 'Модули' },
    { value: 'homework', label: 'ДЗ' },
    { value: 'task', label: 'Календарь' }
]

export const searchCategoryLabel = type => searchFilters.find(item => item.value === type)?.label

export const searchType = (value) => searchFilters.find(item => item.value === value)?.value ?? ''

const SEARCH_RESULT_TYPES = {
    student: {
        icon: 'students',
        label: 'Ученик'
    },
    parent: {
        icon: 'lk',
        label: 'Родитель'
    },
    group: {
        icon: 'group',
        label: 'Группа'
    },
    homework: {
        icon: 'homework',
        label: 'ДЗ',
        fullLabel: 'Домашнее задание'
    },
    admin: {
        icon: 'admin-panel',
        label: 'Сотрудник'
    },
    task: {
        icon: 'task',
        label: 'Календарь'
    },
    module: {
        icon: 'module',
        label: 'Модуль'
    }
}

export const getSearchResultIcon = (type) => SEARCH_RESULT_TYPES[type]?.icon || 'search'

export const getSearchResultLabel = (type, { full = false } = {}) => {
    const meta = SEARCH_RESULT_TYPES[type]
    if (!meta) return 'Результат'
    return full && meta.fullLabel ? meta.fullLabel : meta.label
}
