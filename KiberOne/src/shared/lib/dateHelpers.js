export const SCHOOL_TIME_ZONE = 'Asia/Yekaterinburg'

const padDatePart = (value) => String(value).padStart(2, '0')
const schoolPartsFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: SCHOOL_TIME_ZONE,
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit',
    hourCycle: 'h23', timeZoneName: 'longOffset'
})
const schoolParts = (date) => Object.fromEntries(
    schoolPartsFormatter.formatToParts(date).map(({ type, value }) => [type, value])
)
const schoolOffset = (date) => schoolParts(date).timeZoneName.replace('GMT', '') || '+00:00'
const datePattern = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.(\d{1,6}))?)?(Z|[+-]\d{2}:?\d{2})?)?$/

export const toValidDate = (value) => {
    if (value === null || value === undefined || value === '') return null
    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : new Date(value.getTime())
    }
    const raw = String(value).trim()
    if (/^\d+(?:\.\d+)?$/.test(raw)) {
        const num = Number(raw)
        const date = new Date(num >= 1e12 ? num : num * 1000)
        return Number.isNaN(date.getTime()) ? null : date
    }
    const match = raw.match(datePattern)
    if (!match) return null
    const [, year, month, day, hour, minute, second = '00', fraction, offset] = match
    const wall = new Date(`${year}-${month}-${day}T${hour || '00'}:${minute || '00'}:${second}Z`)
    if (Number.isNaN(wall.getTime()) || wall.toISOString().slice(0, 19) !==
        `${year}-${month}-${day}T${hour || '00'}:${minute || '00'}:${second}`) return null
    // Civil dates are calendar values, independent of the client time zone.
    if (!hour) return new Date(`${year}-${month}-${day}T00:00:00`)
    const timestamp = `${year}-${month}-${day}T${hour}:${minute}:${second}${fraction ? '.' + fraction.slice(0, 3) : ''}`
    const date = new Date(timestamp + (offset || schoolOffset(wall)))
    if (Number.isNaN(date.getTime())) return null
    if (!offset) {
        const parts = schoolParts(date)
        if (`${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}` !== timestamp.slice(0, 19)) return null
    }
    return date
}

export const formatSchoolDateTimeForPicker = (value) => {
    const date = toValidDate(value)
    if (!date) return ''
    const parts = schoolParts(date)
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`
}

// Calendar views render a school's civil date using the existing local Date widgets.
export const toSchoolCalendarDate = (value) => {
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) return toValidDate(value)
    const datePart = formatSchoolDateTimeForPicker(value).slice(0, 10)
    return datePart ? toValidDate(datePart) : null
}

export const formatSchoolDateTimeForRequest = (value) => {
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value.trim())) return null
    const date = toValidDate(value)
    if (!date) return null
    const parts = schoolParts(date)
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}${schoolOffset(date)}`
}

export const formatSchoolDateTime = (value, fallback = '—') => {
    const date = toValidDate(value)
    if (!date) return fallback
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value.trim())) return formatDateRu(value)
    return new Intl.DateTimeFormat('ru-RU', {
        timeZone: SCHOOL_TIME_ZONE,
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit'
    }).format(date)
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
    const raw = typeof value === 'string' ? value.trim() : ''
    // Календарная дата школы: не сдвигается часовым поясом клиента.
    if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        if (!toValidDate(raw)) return ''
        const [year, month, day] = raw.split('-')
        return `${day}.${month}.${year}`
    }
    const date = toValidDate(value)
    if (!date) return ''
    const parts = schoolParts(date)
    return `${parts.day}.${parts.month}.${parts.year}`
}

export const formatDateTime = (value) => {
    const raw = typeof value === 'string' ? value.trim() : ''
    if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        if (!toValidDate(raw)) return '—'
        return `${formatDateRu(raw)}, 00:00`
    }

    const date = toValidDate(value)
    if (!date) return '—'

    return new Intl.DateTimeFormat('ru-RU', {
        timeZone: SCHOOL_TIME_ZONE,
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
    const startOfDay = (d) => Date.parse(formatSchoolDateTimeForPicker(d).slice(0, 10))
    const msInDay = 86400000
    const daysDiff = Math.floor((startOfDay(now) - startOfDay(date)) / msInDay)
    const timePart = date.toLocaleTimeString('ru-RU', { timeZone: SCHOOL_TIME_ZONE, hour: '2-digit', minute: '2-digit' })

    if (daysDiff <= 0) return `Сегодня в ${timePart}`
    if (daysDiff === 1) return `Вчера в ${timePart}`
    if (daysDiff === 2) return `Позавчера в ${timePart}`

    const datePart = date.toLocaleDateString('ru-RU', {
        timeZone: SCHOOL_TIME_ZONE,
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    })
    return `${datePart} в ${timePart}`
}

const schoolDayKey = (value) => {
    const date = toValidDate(value)
    if (!date) return null
    const parts = schoolParts(date)
    return `${parts.year}-${parts.month}-${parts.day}`
}

// Единая разговорная форма «последний визит» для чата и профиля.
export const formatLastVisitSentence = (value, { prefix = 'был(а) ', pastWithTime = true, fallback = '' } = {}) => {
    const raw = typeof value === 'string' ? value.trim() : ''
    const isDateOnly = /^\d{4}-\d{2}-\d{2}$/.test(raw) && Boolean(toValidDate(raw))
    const dayKey = isDateOnly ? raw : schoolDayKey(value)
    if (!dayKey) return fallback
    const nowKey = schoolDayKey(new Date())
    const daysDiff = Math.round((Date.parse(nowKey) - Date.parse(dayKey)) / 86400000)
    const parts = isDateOnly
        ? { hour: '00', minute: '00', day: raw.slice(8, 10), month: raw.slice(5, 7), year: raw.slice(0, 4) }
        : schoolParts(toValidDate(value))
    const timePart = `${parts.hour}:${parts.minute}`

    if (daysDiff <= 0) return `${prefix}сегодня в ${timePart}`
    if (daysDiff === 1) return `${prefix}вчера в ${timePart}`
    if (daysDiff === 2) return `${prefix}позавчера в ${timePart}`

    const datePart = `${parts.day}.${parts.month}.${parts.year}`
    return pastWithTime ? `${prefix}${datePart} в ${timePart}` : `${prefix}${datePart}`
}
