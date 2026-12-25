import { ref, computed, watch } from 'vue'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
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
    // Перепись киберонов: пустая строка = без переписи; значение меняет вес истории.
    const cyberon_recalibration = ref('')

    // Выбранная через пикер дата; null = используется birthdate из карточки ученика.
    const selectedDate = ref(null)

    const getFormattedDate = (date) => {
        if (!date) return ''
        const year = date.getFullYear()
        const month = String(date.getMonth() + 1).padStart(2, '0')
        const day = String(date.getDate()).padStart(2, '0')
        return `${year}-${month}-${day}`
    }

    // Значение «Дня рождения» для DateTimeComboPicker (строка YYYY-MM-DD):
    // выбранный пикером приоритетнее исходного birthdate карточки.
    const birthdayValue = computed({
        get: () => (selectedDate.value ? getFormattedDate(selectedDate.value) : birthdate.value),
        set: (value) => {
            if (!value) {
                selectedDate.value = null
                return
            }
            const parts = String(value).slice(0, 10).split('-').map(Number)
            if (parts.length === 3 && parts.every(Number.isFinite)) {
                selectedDate.value = new Date(parts[0], parts[1] - 1, parts[2])
            }
        }
    })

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
        password: password.value,
        cyberon_recalibration: cyberon_recalibration.value
    })

    const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm)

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
                cyberon_recalibration.value = ''

                resetDirty()
            }
        },
        { immediate: true, deep: true }
    )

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
        cyberon_recalibration,
        selectedDate,
        isDirty,
        resetDirty,
        birthdayValue,
        getFormattedDate
    }
}
