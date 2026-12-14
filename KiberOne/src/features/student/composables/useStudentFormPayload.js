import { computed } from 'vue'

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

export function buildStudentPayload(formState) {
    let formattedDate = null
    if (formState?.selectedDate?.value) {
        formattedDate = formState.getFormattedDate(formState.selectedDate.value)
    }

    return {
        first_name: formState?.first_name?.value || '',
        last_name: formState?.last_name?.value || '',
        birthdate: formattedDate || formState?.birthdate?.value || '',
        group_id: formState?.group_id?.value,
        status: formState?.status?.value || '',
        contract: formState?.contract?.value || '',
        full_name_of_parents: formState?.full_name_of_parents?.value || '',
        phone_number: formState?.phone_number?.value || '',
        email: formState?.email?.value || '',
        password: formState?.password?.value || ''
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
