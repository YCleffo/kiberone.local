<script setup>
import AppDialogActions from '@/shared/ui/actions/AppDialogActions.vue'
import { generateParentInvite } from '@/app/services/accountApi.js'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useStudentDirectoryStore } from '@/features/staff/public/studentDirectory.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useStudentFormState } from '@/features/student/composables/useStudentFormState.js'
import {
    useStudentFormOptions,
    buildStudentPayload
} from '@/features/student/composables/useStudentFormPayload.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'
import { ProfileEditorCore } from '@/features/profile/public/profileView.js'
import { withProfileAvatar } from '@/shared/lib/http/profilePayload.js'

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

const toastStore = useToastStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()
const generatedInviteCode = ref('')
const { copy: copyInviteCode, feedback: inviteCopyFeedback } = useCopyToClipboard()

const handleCopyInviteCode = async () => {
    if (await copyInviteCode(generatedInviteCode.value, 'Код скопирован', 'Не удалось скопировать код')) {
        toastStore.addToast({ message: 'Код приглашения скопирован' })
    }
}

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
const avatarFile = ref(null)
const isDirty = computed(() => formState.isDirty.value || Boolean(avatarFile.value))
useFormSafety(isDirty)

const { optionsGroup, optionsContract, optionsStatus } = useStudentFormOptions(groupsStore)
const isEmailPlaceholder = computed(() => isPlaceholderEmail(formState.email.value))
const birthdayRoot = ref(null)
const birthdayTrigger = ref(null)

const openBirthdayOnFocus = (event) => {
    if (event.currentTarget.matches(':focus-visible') && !formState.isCalendarOpen.value) {
        formState.toggleCalendar()
    }
}

const closeBirthday = () => formState.setOpenDropdown(null)

const birthdayFocusOut = (event) => {
    if (event.relatedTarget && !birthdayRoot.value?.contains(event.relatedTarget)) closeBirthday()
}

const focusBirthdayTrigger = () => {
    birthdayTrigger.value?.focus({ preventScroll: true })
    closeBirthday()
}

const birthdayKeydown = async (event) => {
    if (event.key === 'Escape' && formState.isCalendarOpen.value) {
        event.preventDefault()
        event.stopPropagation()
        focusBirthdayTrigger()
        return
    }
    const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -1, ArrowDown: 1 }
    if (!(event.key in steps)) return
    event.preventDefault()
    if (!formState.isCalendarOpen.value) formState.toggleCalendar()
    await nextTick()
    const cells = [...(birthdayRoot.value?.querySelectorAll(
        '.year-cell, .month-cell, button.day:not(.prev):not(.next)'
    ) || [])]
    if (!cells.length) return
    const index = cells.indexOf(document.activeElement)
    const columns = formState.calendar.viewMode.value === 'days' ? 7 : 3
    const step = steps[event.key] * (['ArrowDown', 'ArrowUp'].includes(event.key) ? columns : 1)
    cells[index < 0 ? 0 : (index + step + cells.length) % cells.length]?.focus()
}

watch(formState.calendar.viewMode, async () => {
    if (!formState.isCalendarOpen.value || !birthdayRoot.value?.contains(document.activeElement)) return
    await nextTick()
    if (!formState.isCalendarOpen.value) return
    const root = birthdayRoot.value
    const cell = root?.querySelector('.month-cell.active, .year-cell.active, button.day.selected') ||
        root?.querySelector('.month-cell, .year-cell, button.day:not(.prev):not(.next)')
    cell?.focus()
})

const selectBirthday = (date) => {
    formState.selectDate(date)
    focusBirthdayTrigger()
}

const clearBirthday = () => {
    formState.clearDate()
    focusBirthdayTrigger()
}

const { isLoading: isSubmitting, execute: executeSubmitStudent } = useAsyncAction(
    async () => {
        const users = buildStudentPayload(formState)
        if (isEditMode.value) {
            const result = await studentDirectoryStore.updateStudent(withProfileAvatar(users, avatarFile.value), currentStudent.value.id)
            if (result && result.success) {
                formState.resetDirty()
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                toastStore.addToast({
                    message: `Данные ученика обновлены: ${users.first_name} ${users.last_name}`
                })
                formState.selectedDate.value = null
            } else {
                const errorMessage = result?.errors
                    ? Object.values(result.errors).flat().join(', ')
                    : result?.message || 'Ошибка при сохранении ученика на сервере.'
                errorModalStore.openErrorModal(errorMessage)
            }
        } else {
            const result = await studentDirectoryStore.addStudent(withProfileAvatar(users, avatarFile.value))
            if (result && result.success) {
                formState.resetDirty()
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                toastStore.addToast({
                    message: `Ученик добавлен: ${users.first_name} ${users.last_name}`
                })
            } else {
                const errorMessage = result?.errors
                    ? Object.values(result.errors).flat().join(', ')
                    : result?.message || 'Ошибка при сохранении ученика на сервере.'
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
    if (!formState.first_name.value.trim() || !formState.last_name.value.trim()) {
        errorModalStore.openErrorModal('Укажите имя и фамилию ученика.')
        return
    }

    if (isEditMode.value && !isDirty.value) {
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
    successTitle: 'Готово',
    successMessage: (entity) => `Ученик удалён: ${entity.first_name || ''} ${entity.last_name || ''}`.trim(),
    closeModalOnSuccess: false,
    onSuccess: () => {
        formState.resetDirty()
        modalStore.resetBeforeClose()
        modalStore.closeModal()
    },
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
        const response = await generateParentInvite({
            student_id: currentStudent.value.id
        })
        const { code } = unwrapApiData(response)
        if (response.data.success && code) {
            generatedInviteCode.value = code
            toastStore.addToast({ message: 'Код приглашения создан' })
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
        <ProfileEditorCore v-model:avatar="avatarFile" selected-field="avatar" :initial-value="isEditMode ? currentStudent?.avatar || '' : ''" embedded :guard-modal-close="false" />
        <div class="f g12 falis w-100 mobile__vertical__gap">
            <AppInput
                id="first_name"
                v-model="formState.first_name.value"
                name="student_first_name"
                required
                :maxlength="50"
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
                required
                :maxlength="50"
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
                    ref="birthdayRoot"
                    :class="[
                        'app-select student-birthday-select date-picker-dropdown relative w-100',
                        formState.isCalendarOpen.value ? 'is-open' : ''
                    ]"
                    @click.stop
                    @focusout="birthdayFocusOut"
                    @keydown="birthdayKeydown"
                >
                    <button
                        ref="birthdayTrigger"
                        type="button"
                        class="app-select-trigger student-birthday-trigger w-100 f faic fjcsb pointer u__s"
                        aria-label="День рождения"
                        :aria-expanded="formState.isCalendarOpen.value"
                        @focus="openBirthdayOnFocus"
                        @click.stop="formState.toggleCalendar"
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
                    </button>
                    <transition name="k-scale">
                        <div
                            v-if="formState.isCalendarOpen.value"
                            class="dropdown__menu f fdc g12 scrollbar"
                        >
                            <CalendarPickerPanel
                                :calendar="formState.calendar"
                                :is-selected="formState.isSelected"
                                :show-today="false"
                                @select-date="selectBirthday"
                            >
                                <template #actions>
                                    <AppButton type="button" variant="secondary" size="sm" @click="clearBirthday">
                                        Без даты
                                    </AppButton>
                                </template>
                            </CalendarPickerPanel>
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

        <div v-if="generatedInviteCode" class="f faic g12">
            <span>Код приглашения: <strong>{{ generatedInviteCode }}</strong></span>
            <AppButton variant="secondary" size="sm" @click="handleCopyInviteCode">Копировать</AppButton>
            <span v-if="inviteCopyFeedback" role="status">{{ inviteCopyFeedback }}</span>
        </div>
        <AppDialogActions v-slot="{ formId }" class="f faic fjce g12 w-100 app-form-actions student-form-actions sticky__bottom">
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
                :form="formId"
                variant="primary"
                icon-only
                icon="check"
                class="student-form-action-btn"
                :loading="isSubmitting"
                :aria-label="isEditMode ? 'Сохранить' : 'Добавить'"
                :hint-u="isEditMode ? 'Сохранить' : 'Добавить'"
            />
        </AppDialogActions>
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
    position: relative;
    margin-top: 6px;
    width: 100%;
    max-height: calc(49dvh / var(--ui-scale, 1));
    min-height: 120px;
    overflow-y: auto;
    overscroll-behavior: contain;
    border-radius: var(--ui-radius);
}

.student-birthday-select :deep(.calendar-picker-panel > .header) {
    position: sticky;
    top: calc(-1 * var(--padding-12));
    z-index: 5;
    background: var(--surface-primary);
    padding-block: var(--padding-6);
    flex-wrap: wrap;
}
</style>
