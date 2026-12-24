export const HOMEWORK_STATUS = Object.freeze({
    NOT_SUBMITTED: 'not_submitted',
    SUBMITTED: 'submitted',
    IN_REVIEW: 'in_review',
    ACCEPTED: 'accepted',
    REVISION_REQUIRED: 'revision_required',
    OVERDUE: 'overdue'
})

export const isAwaitingReview = (status) =>
    [HOMEWORK_STATUS.SUBMITTED, HOMEWORK_STATUS.IN_REVIEW].includes(status)

export const canSubmitHomework = (status) =>
    !status || [HOMEWORK_STATUS.NOT_SUBMITTED, HOMEWORK_STATUS.REVISION_REQUIRED].includes(status)

export const hasHomeworkFeedback = (status) =>
    [HOMEWORK_STATUS.ACCEPTED, HOMEWORK_STATUS.REVISION_REQUIRED].includes(status)

export const getStatusVariant = (status) => {
    if (isAwaitingReview(status)) return 'warning'
    if (status === HOMEWORK_STATUS.ACCEPTED) return 'success'
    if (status === HOMEWORK_STATUS.REVISION_REQUIRED) return 'danger'
    if (status === HOMEWORK_STATUS.OVERDUE) return 'warning'
    return 'secondary'
}

export const getStatusText = (status) => {
    if (!status || status === HOMEWORK_STATUS.NOT_SUBMITTED) return 'Не сдано'
    if (isAwaitingReview(status)) return 'На проверке'
    if (status === HOMEWORK_STATUS.ACCEPTED) return 'Принято'
    if (status === HOMEWORK_STATUS.REVISION_REQUIRED) return 'На доработку'
    if (status === HOMEWORK_STATUS.OVERDUE) return 'Просрочено'
    return 'Неизвестно'
}
