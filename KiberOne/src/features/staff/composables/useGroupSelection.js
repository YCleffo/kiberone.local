export const daysMapping = {
    1: 'Пн',
    2: 'Вт',
    3: 'Ср',
    4: 'Чт',
    5: 'Пт',
    6: 'Сб',
    0: 'Вс'
}

export const reverseDaysMapping = {
    вс: 0,
    'вс.': 0,
    воскресенье: 0,
    sun: 0,
    sunday: 0,
    пн: 1,
    'пн.': 1,
    понедельник: 1,
    mon: 1,
    monday: 1,
    вт: 2,
    'вт.': 2,
    вторник: 2,
    tue: 2,
    tuesday: 2,
    ср: 3,
    'ср.': 3,
    среда: 3,
    wed: 3,
    wednesday: 3,
    чт: 4,
    'чт.': 4,
    четверг: 4,
    thu: 4,
    thursday: 4,
    пт: 5,
    'пт.': 5,
    пятница: 5,
    fri: 5,
    friday: 5,
    сб: 6,
    'сб.': 6,
    суббота: 6,
    sat: 6,
    saturday: 6
}

export const CLASS_DURATION_MINUTES = 120
export const GROUP_WINDOW_BEFORE_MINUTES = 15
export const GROUP_WINDOW_AFTER_MINUTES = 15

const normalizeDay = (day) => (day ? day.toString().toLowerCase().trim() : '')

// Parses a time string (e.g. "18.00" or "18:00" or "18-00") into minutes from start of day
export function parseTimeToMinutes(timeStr) {
    if (!timeStr) return null
    const parts = timeStr.toString().split(/[:.-]/)
    const hours = Number.parseInt(parts[0], 10)
    const minutes = Number.parseInt(parts[1], 10)
    if (
        !Number.isInteger(hours) ||
        !Number.isInteger(minutes) ||
        hours < 0 ||
        hours > 23 ||
        minutes < 0 ||
        minutes > 59
    ) {
        return null
    }
    return hours * 60 + minutes
}

export function getActiveGroupBySchedule(groups = [], now = new Date()) {
    if (!Array.isArray(groups) || groups.length === 0) return null

    const currentDayIndex = now.getDay()
    const nowTimeInMinutes = now.getHours() * 60 + now.getMinutes()

    const activeGroups = groups
        .map((group) => {
            const groupDayNormalized = normalizeDay(group.day)
            const groupTimeInMinutes = parseTimeToMinutes(group.time)
            return {
                ...group,
                groupDayIndex: reverseDaysMapping[groupDayNormalized],
                groupTimeInMinutes
            }
        })
        .filter((group) => {
            if (group.groupDayIndex !== currentDayIndex) return false
            if (group.groupTimeInMinutes === null) return false

            const windowStart = group.groupTimeInMinutes - GROUP_WINDOW_BEFORE_MINUTES
            const windowEnd =
                group.groupTimeInMinutes + CLASS_DURATION_MINUTES + GROUP_WINDOW_AFTER_MINUTES
            return nowTimeInMinutes >= windowStart && nowTimeInMinutes <= windowEnd
        })

    return activeGroups.sort((a, b) => b.groupTimeInMinutes - a.groupTimeInMinutes)[0] || null
}

// Returns the date of the most recent day of the week matching the group's day
export function getGroupDate(groupDay) {
    const now = new Date()
    if (!groupDay) return now

    const currentDayOfWeek = now.getDay() // 0 is Sunday, 1 is Monday...
    const targetDayOfWeek = reverseDaysMapping[normalizeDay(groupDay)]

    if (targetDayOfWeek === undefined) {
        return now
    }

    let diff = currentDayOfWeek - targetDayOfWeek
    if (diff < 0) {
        diff += 7
    }

    const targetDate = new Date(now)
    targetDate.setDate(now.getDate() - diff)
    return targetDate
}

export function useGroupSelection(groups, selectedGroupId) {
    const selectGroupByTime = () => {
        if (!groups.value || groups.value.length === 0) {
            selectedGroupId.value = null
            return
        }

        const selected = getActiveGroupBySchedule(groups.value)

        if (selected) {
            selectedGroupId.value = selected.id
            return selected
        }

        selectedGroupId.value = null
        return null
    }

    return {
        selectGroupByTime,
        parseTimeToMinutes,
        getGroupDate
    }
}
