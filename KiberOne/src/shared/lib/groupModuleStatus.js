export const GROUP_MODULE_STATUS = Object.freeze({
    PLANNED: 'planned',
    ACTIVE: 'active',
    COMPLETED: 'completed',
    CANCELLED: 'cancelled'
})

const GROUP_MODULE_STATUS_LABELS = Object.freeze({
    [GROUP_MODULE_STATUS.PLANNED]: 'Запланирован',
    [GROUP_MODULE_STATUS.ACTIVE]: 'Активен',
    [GROUP_MODULE_STATUS.COMPLETED]: 'Проведён',
    [GROUP_MODULE_STATUS.CANCELLED]: 'Отменён'
})

export const getGroupModuleStatusLabel = (status) => {
    const key = String(status || '').toLowerCase()
    return GROUP_MODULE_STATUS_LABELS[key] || '—'
}