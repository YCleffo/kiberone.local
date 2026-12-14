export const SEARCH_RESULT_TYPES = {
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
        label: 'Задача'
    },
    note: {
        icon: 'note',
        label: 'Заметка'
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
