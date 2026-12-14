const padDatePart = (value) => String(value).padStart(2, '0')

export const toValidDate = (value) => {
    if (!value) return null
    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : new Date(value.getTime())
    }
    const num = Number(value)
    if (Number.isFinite(num) && String(value).trim() !== '' && num > 0) {
        return new Date(num > 1000000000000 ? num : num * 1000)
    }
    const normalized = String(value).replace(' ', 'T')
    const date = new Date(normalized)
    return Number.isNaN(date.getTime()) ? null : date
}

export const formatDateForRequest = (value) => {
    const date = toValidDate(value)
    if (!date) return ''

    const year = date.getFullYear()
    const month = padDatePart(date.getMonth() + 1)
    const day = padDatePart(date.getDate())
    return `${year}-${month}-${day}`
}

export const formatDateRu = (value) => {
    const date = toValidDate(value)
    if (!date) return ''

    return date.toLocaleDateString('ru-RU', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
    })
}

export const addDays = (value, days = 0) => {
    const date = toValidDate(value)
    if (!date) return null

    date.setDate(date.getDate() + Number(days || 0))
    return date
}

export const getModuleEndDate = (start_date, lessonsCount = 0) => {
    return addDays(start_date, Number(lessonsCount || 0) * 7)
}

export const buildModuleDateRange = (start_date, lessonsCount = 0) => ({
    start_date: formatDateForRequest(start_date),
    end_date: formatDateForRequest(getModuleEndDate(start_date, lessonsCount))
})

export const formatDateTime = (value) => {
    const date = toValidDate(value)
    if (!date) return '—'

    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
}

export const formatLastVisit = (value, isOnline = false, fallback = '—') => {
    if (isOnline) return 'В сети'
    const date = toValidDate(value)
    if (!date) return fallback

    const now = new Date()
    const startOfDay = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime()
    const msInDay = 86400000
    const daysDiff = Math.floor((startOfDay(now) - startOfDay(date)) / msInDay)
    const timePart = date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })

    if (daysDiff <= 0) return `Сегодня в ${timePart}`
    if (daysDiff === 1) return `Вчера в ${timePart}`
    if (daysDiff === 2) return `Позавчера в ${timePart}`

    const datePart = date.toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    })
    return `${datePart} в ${timePart}`
}
