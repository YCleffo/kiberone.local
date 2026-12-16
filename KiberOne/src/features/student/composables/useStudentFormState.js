import { ref, computed, watch } from 'vue'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'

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
    const {
        currentDate,
        localizedDaysOfWeek,
        localizedMonths,
        currentMonthName,
        currentYear,
        dates,
        isToday,
        viewMode,
        years,
        yearsRangeTitle,
        selectMonth,
        selectYear,
        prevBtnAction,
        nextBtnAction,
        goToToday
    } = useCalendarGrid()
    viewMode.value = 'years'

    const toggleViewMode = (mode) => {
        viewMode.value = mode
    }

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

    const selectToday = () => {
        goToToday()
        viewMode.value = 'days'
    }

    const selectDate = (dateObj) => {
        selectedDate.value = dateObj.date
        currentDate.value = new Date(dateObj.date)
        viewMode.value = 'days'
        handleDateSelect()
    }

    const isSelected = (dateObj) => {
        return selectedDate.value && dateObj.date.getTime() === selectedDate.value.getTime()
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
        selectToday,
        selectMonth,
        selectYear,
        prevBtnAction,
        nextBtnAction,
        yearsRangeTitle,
        isSelected,
        isToday
    }
}
