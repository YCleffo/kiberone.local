import { ref, computed, watch, onScopeDispose } from 'vue'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'
import { DEFAULT_STUDENT_CONTRACT, DEFAULT_STUDENT_STATUS } from './useStudentFormPayload.js'

export function useStudentFormState(initialStudent = null, isEditMode = false) {
    const first_name = ref('')
    const last_name = ref('')
    const group_id = ref(0)
    const birthdate = ref('')
    const contract = ref(DEFAULT_STUDENT_CONTRACT)
    const full_name_of_parents = ref('')
    const phone_number = ref('')
    const status = ref(DEFAULT_STUDENT_STATUS)
    const email = ref('')
    const password = ref('')

    // Calendar logic
    const selectedDate = ref(null)
    const initialDate = new Date()
    initialDate.setFullYear(initialDate.getFullYear() - 10)
    const calendar = useCalendarGrid(initialDate)
    const { currentDate, viewMode } = calendar
    viewMode.value = 'years'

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
    let closeCalendarTimer = null
    onScopeDispose(() => clearTimeout(closeCalendarTimer))

    const handleDateSelect = () => {
        if (viewMode.value === 'days' && selectedDate.value) {
            clearTimeout(closeCalendarTimer)
            closeCalendarTimer = setTimeout(() => {
                openDropdownId.value = null
                viewMode.value = 'years'
            }, getAppTransitionDuration())
        }
    }

    const calendarId = 999
    const isCalendarOpen = computed(() => openDropdownId.value === calendarId)

    const toggleCalendar = () => {
        clearTimeout(closeCalendarTimer)
        openDropdownId.value = isCalendarOpen.value ? null : calendarId
    }

    const setOpenDropdown = (id) => {
        clearTimeout(closeCalendarTimer)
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
                    newStudent?.current_membership?.group_id || newStudent?.group_id || 0
                birthdate.value = newStudent?.birthdate || ''
                const parts = birthdate.value.split('-').map(Number)
                if (parts.length === 3 && parts.every(Number.isFinite)) {
                    currentDate.value = new Date(parts[0], parts[1] - 1, parts[2])
                    calendar.years.value = Array.from({ length: 12 }, (_, i) => parts[0] - 5 + i)
                }
                contract.value = ['да', 'yes'].includes(String(newStudent?.contract || '').toLowerCase())
                    ? 'Да'
                    : DEFAULT_STUDENT_CONTRACT
                full_name_of_parents.value = newStudent?.full_name_of_parents || ''
                phone_number.value = newStudent?.phone_number || ''
                status.value = ['активный', 'active'].includes(String(newStudent?.status || '').toLowerCase())
                    ? 'Активный'
                    : DEFAULT_STUDENT_STATUS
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

    const clearDate = () => {
        selectedDate.value = null
        birthdate.value = ''
    }

    const isSelected = (dateObj) => {
        return birthdate.value || selectedDate.value
            ? getFormattedDate(dateObj.date) === (selectedDate.value ? getFormattedDate(selectedDate.value) : birthdate.value)
            : false
    }

    return {
        calendar,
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
        isDirty,
        resetDirty,
        openDropdownId,
        isCalendarOpen,
        displayDate,
        getFormattedDate,
        toggleCalendar,
        setOpenDropdown,
        selectDate,
        clearDate,
        isSelected
    }
}
