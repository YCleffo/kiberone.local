import { computed } from 'vue'

export const DEFAULT_STUDENT_CONTRACT = 'Нет'
export const DEFAULT_STUDENT_STATUS = 'Неактивный'

export const STUDENT_CONTRACT_OPTIONS = Object.freeze([
    { label: 'Да', value: 'Да' },
    { label: 'Нет', value: 'Нет' }
])

export const STUDENT_STATUS_OPTIONS = Object.freeze([
    { label: 'Активный', value: 'Активный' },
    { label: 'Неактивный', value: 'Неактивный' }
])

export const EMPTY_STUDENT_GROUP = Object.freeze({
    id: 0,
    name: 'Без группы',
    day: null,
    time: null
})

export function createStudentGroupOptions(groups = []) {
    const list = (groups || []).map((group) => ({
        label: group.name,
        value: group.id
    }))
    return [{ label: EMPTY_STUDENT_GROUP.name, value: EMPTY_STUDENT_GROUP.id }, ...list]
}

export function buildStudentPayload(formState, student = null) {
    let formattedDate = null
    if (formState?.selectedDate?.value) {
        formattedDate = formState.getFormattedDate(formState.selectedDate.value)
    }

    const recalibration = String(formState?.cyberon_recalibration?.value ?? '').trim()

    return {
        first_name: (formState?.first_name?.value || '').trim(),
        last_name: (formState?.last_name?.value || '').trim(),
        birthdate: formattedDate || formState?.birthdate?.value || null,
        group_id: formState?.group_id?.value,
        status: formState?.status?.value || DEFAULT_STUDENT_STATUS,
        contract: formState?.contract?.value || DEFAULT_STUDENT_CONTRACT,
        full_name_of_parents: formState?.full_name_of_parents?.value || '',
        phone_number: formState?.phone_number?.value || '',
        email: formState?.email?.value || '',
        password: formState?.password?.value || '',
        // Перепись киберонов уходит на сервер только когда поле заполнено.
        ...(recalibration !== '' ? { cyberon_recalibration: Number(recalibration) } : {}),
        ...(recalibration !== '' && student?.cyberons != null ? {
            expected_cyberons: student.cyberons,
            expected_recalibration_id: student.cyberon_recalibration_id ?? 0
        } : {})
    }
}

export function useStudentFormOptions(groupsStore) {
    const optionsGroup = computed(() => createStudentGroupOptions(groupsStore?.groups || []))
    return {
        optionsGroup,
        optionsContract: STUDENT_CONTRACT_OPTIONS,
        optionsStatus: STUDENT_STATUS_OPTIONS
    }
}
