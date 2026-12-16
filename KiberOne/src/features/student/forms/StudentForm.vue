<script setup>
import { computed, onMounted } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useStudentFormState } from '@/features/student/composables/useStudentFormState.js'
import {
    useStudentFormOptions,
    buildStudentPayload
} from '@/features/student/composables/useStudentFormPayload.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'

const props = defineProps({
    mode: {
        type: String,
        default: '',
        validator: (val) => ['', 'create', 'edit'].includes(val)
    },
    student: {
        type: Object,
        default: null
    }
})

const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()

const currentStudent = computed(() => props.student || studentDirectoryStore.currentStudent)

const isEditMode = computed(() => {
    if (props.mode === 'edit') return true
    if (props.mode === 'create') return false
    return Boolean(currentStudent.value?.id)
})

const formState = useStudentFormState(
    isEditMode.value ? currentStudent.value : null,
    isEditMode.value
)
useFormSafety(formState.isDirty)

const { optionsGroup, optionsContract, optionsStatus } = useStudentFormOptions(groupsStore)
const isEmailPlaceholder = computed(() => isPlaceholderEmail(formState.email.value))

const { isLoading: isSubmitting, execute: executeSubmitStudent } = useAsyncAction(
    async () => {
        const users = buildStudentPayload(formState)
        if (isEditMode.value) {
            const result = await studentDirectoryStore.updateStudent(users, currentStudent.value.id)
            if (result && result.success) {
                formState.resetDirty()
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                successModalStore.opensuccessModal(
                    'Успех',
                    `${currentStudent.value.first_name} ${currentStudent.value.last_name} – информация успешно обновлена`
                )
                formState.selectedDate.value = null
            } else {
                const errorMessage = result?.errors
                    ? Object.values(result.errors).flat().join(', ')
                    : 'Ошибка при сохранении ученика на сервере.'
                errorModalStore.openErrorModal(errorMessage)
            }
        } else {
            const result = await studentDirectoryStore.addStudent(users)
            if (result && result.success) {
                formState.resetDirty()
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                successModalStore.opensuccessModal(
                    'Успех:',
                    `${formState.first_name.value} ${formState.last_name.value} был успешно добавлен`
                )
            } else {
                const errorMessage = result?.errors
                    ? Object.values(result.errors).flat().join(', ')
                    : 'Ошибка при сохранении ученика на сервере.'
                errorModalStore.openErrorModal(errorMessage)
            }
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка сети или сервера.')
        }
    }
)

const submitStudent = async () => {
    if (!formState.isDirty.value) {
        modalStore.resetBeforeClose()
        modalStore.closeModal()
        return
    }

    if (isEditMode.value) {
        if (formState.group_id.value === null || formState.group_id.value === undefined) return
        if (!currentStudent.value?.id) return
    }

    if (isSubmitting.value) return
    await executeSubmitStudent()
}

const { confirmAndDelete } = useEntityDelete({
    deleteAction: async (id) => {
        return await studentDirectoryStore.removeStudent(id)
    },
    title: 'Удалить ученика?',
    message: 'Вы уверены, что хотите удалить ученика? Это действие нельзя будет отменить.',
    successTitle: 'Удален ученик!',
    successMessage: (entity) => `${entity?.first_name || ''} ${entity?.last_name || ''}`.trim(),
    errorMessage: 'Ошибка при удалении ученика.'
})

const handleDeleteStudent = async () => {
    if (!currentStudent.value?.id) {
        errorModalStore.openErrorModal('Невозможно удалить ученика. Ученик не найден.')
        return
    }
    await confirmAndDelete(currentStudent.value)
}

const { isLoading: isGeneratingInvite, execute: executeGenerateInvite } = useAsyncAction(
    async () => {
        const response = await api.post(apiConfig.generateInvite, {
            student_id: currentStudent.value.id
        })
        if (response.data.success) {
            successModalStore.opensuccessModal(
                'Код сгенерирован!',
                `Отправьте этот код родителю: ${response.data.code}`
            )
        } else {
            errorModalStore.openErrorModal(response.data.message || 'Ошибка генерации кода')
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка при создании кода')
        }
    }
)

const handleGenerateInvite = async () => {
    if (!currentStudent.value?.id || isGeneratingInvite.value) return
    await executeGenerateInvite()
}

onMounted(async () => {
    try {
        await groupsStore.loadGroups()
    } catch (error) {
        errorModalStore.openErrorModal(
            getApiErrorMessage(error, 'Не удалось загрузить список групп.')
        )
    }
})
</script>

<template>
    <AppForm @submit="submitStudent" class="f fdc g24 form__container form">
        <div class="f g12 falis w-100 mobile__vertical__gap">
            <AppInput
                id="first_name"
                v-model="formState.first_name.value"
                name="student_first_name"
                label="Имя"
                placeholder="Имя"
                autocomplete="given-name"
                aria-label="Имя ученика"
                class="g12"
            />
            <AppInput
                id="last_name"
                v-model="formState.last_name.value"
                name="student_last_name"
                label="Фамилия"
                placeholder="Фамилия"
                autocomplete="family-name"
                aria-label="Фамилия ученика"
                class="g12"
            />
        </div>
        <div class="f g12 falis w-100 mobile__vertical__gap">
            <AppSelect
                id="student-group"
                v-model="formState.group_id.value"
                label="Группа"
                placeholder="Не выбрана"
                :options="optionsGroup"
                :searchable="false"
            />
            <div class="f fdc g6 falis w-100 app-select-wrapper">
                <label class="app-select-label">Договор</label>
                <AppRadioGroup
                    v-model="formState.contract.value"
                    :options="optionsContract"
                    name="student_contract"
                    gap-class="g6"
                    input-class="hidden-radio"
                    class="w-100 student-radio-tabs"
                >
                    <template #option="{ option, selected }">
                        <span class="f faic fjcc g6">
                            {{ option.label }}
                            <AppIcon v-if="selected" name="check" size="14" />
                        </span>
                    </template>
                </AppRadioGroup>
            </div>
        </div>
        <div class="f g12 falis w-100 mobile__vertical__gap">
            <div class="f fdc g6 falis w-100 app-select-wrapper">
                <label class="app-select-label">День рождения</label>
                <div
                    :class="[
                        'app-select student-birthday-select relative w-100',
                        formState.isCalendarOpen.value ? 'is-open' : ''
                    ]"
                    @click.stop
                >
                    <span
                        @click.stop="formState.toggleCalendar"
                        class="app-select-trigger student-birthday-trigger w-100 f faic fjcsb pointer"
                    >
                        <span class="app-select-single">
                            <span>{{ formState.displayDate.value }}</span>
                        </span>
                        <span class="app-select-actions">
                            <span
                                class="app-select-arrow"
                                :class="{ 'is-open': formState.isCalendarOpen.value }"
                                aria-hidden="true"
                            >
                                <AppIcon
                                    name="arrow-down"
                                    size="16"
                                    color="var(--interactive-color)"
                                />
                            </span>
                        </span>
                    </span>
                    <transition name="move-scale">
                        <div
                            v-if="formState.isCalendarOpen.value"
                            class="dropdown__menu f fdc g12 scrollbar"
                        >
                            <CalendarPickerPanel
                                :current-date="formState.currentDate.value"
                                :view-mode="formState.viewMode.value"
                                :current-month-name="formState.currentMonthName.value"
                                :current-year="formState.currentYear.value"
                                :years-range-title="formState.yearsRangeTitle.value"
                                :localized-months="formState.localizedMonths"
                                :localized-days-of-week="formState.localizedDaysOfWeek"
                                :dates="formState.dates.value"
                                :years="formState.years.value"
                                :is-selected="formState.isSelected"
                                :is-today="formState.isToday"
                                @update:view-mode="formState.toggleViewMode"
                                @select-date="formState.selectDate"
                                @select-today="formState.selectToday"
                                @select-month="formState.selectMonth"
                                @select-year="formState.selectYear"
                                @previous="formState.prevBtnAction"
                                @next="formState.nextBtnAction"
                            />
                        </div>
                    </transition>
                </div>
            </div>
            <div class="f fdc g6 falis w-100 app-select-wrapper">
                <label class="app-select-label">Статус</label>
                <AppRadioGroup
                    v-model="formState.status.value"
                    :options="optionsStatus"
                    name="student_status"
                    gap-class="g6"
                    input-class="hidden-radio"
                    class="w-100 student-radio-tabs"
                >
                    <template #option="{ option, selected }">
                        <span class="f faic fjcc g6">
                            {{ option.label }}
                            <AppIcon v-if="selected" name="check" size="14" />
                        </span>
                    </template>
                </AppRadioGroup>
            </div>
        </div>
        <div class="f g12 mobile__vertical__gap__768">
            <AppInput
                id="email"
                v-model="formState.email.value"
                type="email"
                name="student_email"
                label="Эл. почта"
                placeholder="Эл. почта"
                autocomplete="email"
                aria-label="Эл. почта ученика"
                :hint="
                    isEmailPlaceholder
                        ? 'Email-заглушка: письма не отправляются. Временный пароль можно выдать вручную в списке учеников.'
                        : ''
                "
                class="g12"
            />
            <AppInput
                id="password"
                v-model="formState.password.value"
                type="password"
                name="student_password"
                label="Пароль"
                placeholder="********"
                autocomplete="new-password"
                aria-label="Пароль ученика"
                class="g12"
            />
        </div>
        <div class="f g12 mobile__vertical__gap__768">
            <AppInput
                id="full_name_of_parents"
                v-model="formState.full_name_of_parents.value"
                name="parent_full_name"
                label="ФИО Родителя"
                placeholder="ФИО Родителя"
                autocomplete="name"
                aria-label="ФИО родителя"
                class="g12"
            />
            <AppInput
                id="phone_number"
                v-model="formState.phone_number.value"
                name="parent_phone_number"
                label="Номер телефона"
                placeholder="Номер телефона"
                autocomplete="tel"
                aria-label="Номер телефона родителя"
                class="g12"
            />
        </div>

        <div class="f faic fjce g12 w-100 app-form-actions student-form-actions sticky__bottom">
            <AppButton
                v-if="isEditMode"
                variant="secondary"
                icon-only
                icon="plus"
                class="student-form-action-btn"
                :loading="isGeneratingInvite"
                aria-label="Создать код"
                hint-u="Создать код"
                @click="handleGenerateInvite"
            />
            <AppButton
                v-if="isEditMode"
                variant="danger"
                icon-only
                icon="trash"
                class="student-form-action-btn"
                :disabled="isSubmitting"
                aria-label="Удалить ученика"
                hint-u="Удалить ученика"
                @click="handleDeleteStudent"
            />
            <AppButton
                type="submit"
                variant="primary"
                icon-only
                icon="check"
                class="student-form-action-btn"
                :loading="isSubmitting"
                :aria-label="isEditMode ? 'Сохранить' : 'Добавить'"
                :hint-u="isEditMode ? 'Сохранить' : 'Добавить'"
            />
        </div>
    </AppForm>
</template>
<style scoped>
.student-radio-tabs {
    flex-wrap: nowrap;
}

.student-radio-tabs :deep(.btn-radio) {
    width: auto;
    min-width: 0;
    flex: 1 1 0;
}

.student-radio-tabs :deep(.option-content) {
    width: 100%;
    justify-content: center;
}

.student-birthday-select .dropdown__menu {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    width: 100%;
    max-height: calc(35dvh / var(--ui-scale, 1));
    overflow: auto;
    z-index: 140;
    border-radius: var(--ui-radius);
}

</style>
