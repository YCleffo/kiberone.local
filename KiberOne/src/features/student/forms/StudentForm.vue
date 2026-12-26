<script setup>
import AppDialogActions from '@/shared/ui/actions/AppDialogActions.vue'
import { generateParentInvite } from '@/app/services/accountApi.js'
import { computed, onMounted, ref } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useStudentDirectoryStore } from '@/features/staff/public/studentDirectory.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useStudentFormState } from '@/features/student/composables/useStudentFormState.js'
import {
    useStudentFormOptions,
    buildStudentPayload
} from '@/features/student/composables/useStudentFormPayload.js'
import DateTimeComboPicker from '@/shared/ui/date-picker/DateTimeComboPicker.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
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

const cyberonHint = computed(() => {
    const balance = currentStudent.value?.cyberons
    const current = balance == null ? '' : 'Сейчас на руках ' + balance + '. '
    return current + 'Введите новый остаток. История сохранится, следующие начисления прибавятся к этой сумме.'
})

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

const { isLoading: isSubmitting, execute: executeSubmitStudent } = useAsyncAction(
    async () => {
        const users = buildStudentPayload(formState, currentStudent.value)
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

    const recalibrationRaw = String(formState.cyberon_recalibration.value ?? '').trim()
    if (isEditMode.value && recalibrationRaw !== '' && !/^\d+$/.test(recalibrationRaw)) {
        errorModalStore.openErrorModal('Перепись киберонов: укажите целое число больше или равное нулю.')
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
            <div class="f fdc g6 falis w-100">
                <label class="app-select-label">День рождения</label>
                <DateTimeComboPicker
                    v-model="formState.birthdayValue.value"
                    date-only
                    placeholder="Выберите день рождения"
                />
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
        <div v-if="isEditMode" class="f g12 mobile__vertical__gap__768">
            <AppNumberInput
                id="student-cyberon-recalibration"
                v-model="formState.cyberon_recalibration.value"
                name="student_cyberon_recalibration"
                :min="0"
                :max="999999"
                :maxlength="6"
                label="Кибероны (перепись)"
                placeholder="Сколько киберонов у ученика сейчас"
                autocomplete="off"
                aria-label="Перепись киберонов"
                :hint="cyberonHint"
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
</style>
