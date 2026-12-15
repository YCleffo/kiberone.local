import { ref, computed, watch } from 'vue'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'

export function useStudentFormState(initialStudent = null, isEditMode = false) {
    const first_name = ref('')
    const last_name = ref('')
    const group_id = ref('')
    const birthdate = ref('')
    const contract = ref('')
    const full_name_of_parents = ref('')
    const phone_number = ref('')
    const status = ref('')
    const email = ref('')
    const password = ref('')

    // Calendar logic
    const selectedDate = ref(null)
    const currentDate = ref(new Date())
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
    const viewMode = ref('years')

    const currentMonthName = computed(() =>
        currentDate.value.toLocaleString('default', { month: 'long' })
    )
    const currentYear = computed(() => currentDate.value.getFullYear())

    const toggleViewMode = (mode) => {
        viewMode.value = mode
    }

    const generateYears = (startYear) => {
        const years = []
        for (let i = startYear; i < startYear + 12; i++) {
            years.push(i)
        }
        return years
    }

    const years = ref(generateYears(currentYear.value - 5))

    const getFormattedDate = (date) => {
        if (!date) return ''
        const year = date.getFullYear()
        const month = String(date.getMonth() + 1).padStart(2, '0')
        const day = String(date.getDate()).padStart(2, '0')
        return `${year}-${month}-${day}`
    }

    const snapshotForm = () => ({
        first_name: first_name.value,
        last_name: last_name.value,
        group_id: group_id.value,
        birthdate: selectedDate.value ? getFormattedDate(selectedDate.value) : birthdate.value,
        contract: contract.value,
        full_name_of_parents: full_name_of_parents.value,
        phone_number: phone_number.value,
        status: status.value,
        email: email.value,
        password: password.value
    })

    const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm)

    const openDropdownId = ref(null)

    const handleDateSelect = () => {
        if (viewMode.value === 'days' && selectedDate.value) {
            setTimeout(() => {
                openDropdownId.value = null
                viewMode.value = 'years'
            }, 300)
        }
    }

    const calendarId = 999
    const isCalendarOpen = computed(() => openDropdownId.value === calendarId)

    const toggleCalendar = () => {
        openDropdownId.value = isCalendarOpen.value ? null : calendarId
    }

    const setOpenDropdown = (id) => {
        openDropdownId.value = id
    }

    watch(
        () => initialStudent,
        (newStudent) => {
            if (newStudent || !isEditMode) {
                selectedDate.value = null
                first_name.value = newStudent?.first_name || ''
                last_name.value = newStudent?.last_name || ''
                group_id.value =
                    newStudent?.current_membership?.group_id || newStudent?.group_id || ''
                birthdate.value = newStudent?.birthdate || ''
                contract.value = newStudent?.contract || ''
                full_name_of_parents.value = newStudent?.full_name_of_parents || ''
                phone_number.value = newStudent?.phone_number || ''
                status.value = newStudent?.status || ''
                email.value = newStudent?.email || ''
                password.value = ''

                resetDirty()
            }
        },
        { immediate: true, deep: true }
    )

    const formattedBirthdate = computed(() => {
        return birthdate.value
            ? 'День рождения ' +
                  new Date(birthdate.value).toLocaleDateString('ru-RU', {
                      year: 'numeric',
                      month: 'long',
                      day: 'numeric'
                  })
            : ''
    })

    const formattedSelectedDate = computed(() => {
        return selectedDate.value
            ? 'Новое ' +
                  selectedDate.value.toLocaleDateString('ru-RU', {
                      year: 'numeric',
                      month: 'long',
                      day: 'numeric'
                  })
            : ''
    })

    const displayDate = computed(() => {
        return formattedSelectedDate.value || formattedBirthdate.value || 'Выберите день рождения'
    })

    const selectDate = (dateObj) => {
        selectedDate.value = dateObj.date
        currentDate.value = new Date(dateObj.date)
        viewMode.value = 'days'
        handleDateSelect()
    }

    const selectMonth = (monthIndex) => {
        const year = currentDate.value.getFullYear()
        currentDate.value = new Date(year, monthIndex, 1)
        viewMode.value = 'days'
    }

    const selectYear = (year) => {
        currentDate.value.setFullYear(year)
        viewMode.value = 'months'
    }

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

    const previous = () => {
        if (viewMode.value === 'days') {
            const year = currentDate.value.getFullYear()
            const month = currentDate.value.getMonth()
            currentDate.value = new Date(year, month - 1, 1)
        } else if (viewMode.value === 'months') {
            const year = currentDate.value.getFullYear()
            currentDate.value = new Date(year - 1, 0, 1)
        } else if (viewMode.value === 'years') {
            years.value = generateYears(years.value[0] - 10)
        }
    }

    const next = () => {
        if (viewMode.value === 'days') {
            const year = currentDate.value.getFullYear()
            const month = currentDate.value.getMonth()
            currentDate.value = new Date(year, month + 1, 1)
        } else if (viewMode.value === 'months') {
            const year = currentDate.value.getFullYear()
            currentDate.value = new Date(year + 1, 0, 1)
        } else if (viewMode.value === 'years') {
            years.value = generateYears(years.value[years.value.length - 1] + 1)
        }
    }

    const isSelected = (dateObj) => {
        return selectedDate.value && dateObj.date.getTime() === selectedDate.value.getTime()
    }

    const isToday = (dateObj) => {
        const today = new Date()
        return today.toDateString() === dateObj.date.toDateString()
    }

    return {
        first_name,
        last_name,
        group_id,
        birthdate,
        contract,
        full_name_of_parents,
        phone_number,
        status,
        email,
        password,
        selectedDate,
        currentDate,
        localizedDaysOfWeek,
        localizedMonths,
        viewMode,
        currentMonthName,
        currentYear,
        years,
        isDirty,
        resetDirty,
        openDropdownId,
        isCalendarOpen,
        displayDate,
        dates,
        toggleViewMode,
        getFormattedDate,
        toggleCalendar,
        setOpenDropdown,
        selectDate,
        selectMonth,
        selectYear,
        previous,
        next,
        isSelected,
        isToday
    }
}
