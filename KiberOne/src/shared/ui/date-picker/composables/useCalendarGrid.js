import { ref, computed } from 'vue'

export function useCalendarGrid(initialDate = new Date()) {
    const currentDate = ref(new Date(initialDate))
    const localizedDaysOfWeek = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']
    const localizedMonths = [
        'Январь',
        'Февраль',
        'Март',
        'Апрель',
        'Май',
        'Июнь',
        'Июль',
        'Август',
        'Сентябрь',
        'Октябрь',
        'Ноябрь',
        'Декабрь'
    ]

    const currentMonthName = computed(() =>
        currentDate.value.toLocaleString('ru-RU', { month: 'long' })
    )

    const currentYear = computed(() => currentDate.value.getFullYear())

    const dates = computed(() => {
        const datesArray = []
        const year = currentDate.value.getFullYear()
        const month = currentDate.value.getMonth()
        const startOfMonth = new Date(year, month, 1)
        const endOfMonth = new Date(year, month + 1, 0)
        const firstDayOfMonth = (startOfMonth.getDay() + 6) % 7
        const lastDayOfMonth = (endOfMonth.getDay() + 6) % 7
        const prevMonth = new Date(year, month, 0)
        const prevMonthDaysCount = prevMonth.getDate()

        for (let i = 0; i < firstDayOfMonth; i++) {
            const day = prevMonthDaysCount - firstDayOfMonth + i + 1
            datesArray.push({
                date: new Date(year, month - 1, day),
                isPrevMonth: true,
                isNextMonth: false
            })
        }

        for (let day = 1; day <= endOfMonth.getDate(); day++) {
            datesArray.push({
                date: new Date(year, month, day),
                isPrevMonth: false,
                isNextMonth: false
            })
        }

        const nextMonthDaysToAdd = 6 - lastDayOfMonth
        for (let day = 1; day <= nextMonthDaysToAdd; day++) {
            datesArray.push({
                date: new Date(year, month + 1, day),
                isPrevMonth: false,
                isNextMonth: true
            })
        }

        return datesArray
    })

    const previousMonth = () => {
        currentDate.value.setDate(1)
        currentDate.value.setMonth(currentDate.value.getMonth() - 1)
        currentDate.value = new Date(currentDate.value)
    }

    const nextMonth = () => {
        currentDate.value.setDate(1)
        currentDate.value.setMonth(currentDate.value.getMonth() + 1)
        currentDate.value = new Date(currentDate.value)
    }

    const isToday = (dateObj) => {
        const today = new Date()
        return (
            dateObj &&
            dateObj.date instanceof Date &&
            today.toDateString() === dateObj.date.toDateString()
        )
    }

    const viewMode = ref('days') // 'days' | 'months' | 'years'

    const generateYears = (startYear) => {
        const yearsList = []
        for (let i = startYear; i < startYear + 12; i++) {
            yearsList.push(i)
        }
        return yearsList
    }

    const years = ref(generateYears(currentDate.value.getFullYear() - 5))

    const yearsRangeTitle = computed(() => {
        if (years.value.length > 0) {
            return `${years.value[0]} - ${years.value[years.value.length - 1]}`
        }
        return ''
    })

    const selectMonth = (monthIndex) => {
        currentDate.value = new Date(currentDate.value.getFullYear(), monthIndex, 1)
        viewMode.value = 'days'
    }

    const selectYear = (year) => {
        currentDate.value = new Date(year, currentDate.value.getMonth(), 1)
        viewMode.value = 'months'
    }

    const prevBtnAction = () => {
        if (viewMode.value === 'days') {
            previousMonth()
        } else if (viewMode.value === 'months') {
            currentDate.value = new Date(
                currentDate.value.getFullYear() - 1,
                currentDate.value.getMonth(),
                1
            )
        } else if (viewMode.value === 'years') {
            years.value = generateYears(years.value[0] - 12)
        }
    }

    const nextBtnAction = () => {
        if (viewMode.value === 'days') {
            nextMonth()
        } else if (viewMode.value === 'months') {
            currentDate.value = new Date(
                currentDate.value.getFullYear() + 1,
                currentDate.value.getMonth(),
                1
            )
        } else if (viewMode.value === 'years') {
            years.value = generateYears(years.value[0] + 12)
        }
    }

    const goToToday = () => {
        currentDate.value = new Date()
        viewMode.value = 'days'
    }

    return {
        currentDate,
        localizedDaysOfWeek,
        localizedMonths,
        currentMonthName,
        currentYear,
        dates,
        previousMonth,
        nextMonth,
        goToToday,
        isToday,
        viewMode,
        years,
        yearsRangeTitle,
        selectMonth,
        selectYear,
        prevBtnAction,
        nextBtnAction
    }
}
