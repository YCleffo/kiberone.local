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
import CalendarGrid from '@/shared/ui/date-picker/CalendarGrid.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'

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

const isToday = (dateObj) => {
    const today = new Date()
    return today.toDateString() === dateObj.date.toDateString()
}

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
    <form @submit.prevent="submitStudent" class="f fdc g24 form__container form">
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
            <AppSelect
                id="student-contract"
                v-model="formState.contract.value"
                label="Договор"
                placeholder="Отсутствует"
                :options="optionsContract"
                :searchable="false"
            />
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
                            <div class="date-picker-container w-100">
                                <div class="header f faic fjcsb">
                                    <span
                                        v-if="formState.viewMode.value === 'days'"
                                        @click="formState.toggleViewMode('months')"
                                        class="pointer"
                                    >
                                        {{ formState.currentMonthName.value }}
                                        {{ formState.currentYear.value }}
                                    </span>
                                    <span
                                        v-else-if="formState.viewMode.value === 'months'"
                                        @click="formState.toggleViewMode('years')"
                                        class="pointer"
                                    >
                                        {{ formState.currentYear.value }}
                                    </span>
                                    <span v-else> Выбор года </span>
                                    <div
                                        v-if="
                                            formState.viewMode.value === 'years' ||
                                            formState.viewMode.value === 'days'
                                        "
                                        class="f faic g24"
                                    >
                                        <span
                                            @click="formState.previous"
                                            class="prev__btn poiner"
                                            title="Назад"
                                        >
                                            <AppIcon
                                                name="arrow-down"
                                                style="transform: rotate(90deg)"
                                            />
                                        </span>
                                        <span
                                            @click="formState.next"
                                            class="next__btn poiner"
                                            title="Вперед"
                                        >
                                            <AppIcon
                                                name="arrow-down"
                                                style="transform: rotate(-90deg)"
                                            />
                                        </span>
                                    </div>
                                </div>
                                <div
                                    v-if="formState.viewMode.value === 'days'"
                                    class="date-picker-container__scroll scrollbar"
                                >
                                    <CalendarGrid
                                        :dates="formState.dates.value"
                                        :localized-days-of-week="formState.localizedDaysOfWeek"
                                        :is-selected="formState.isSelected"
                                        :is-today="isToday"
                                        @select="formState.selectDate"
                                    />
                                </div>
                                <div
                                    v-else-if="formState.viewMode.value === 'months'"
                                    class="months-grid"
                                >
                                    <div
                                        v-for="(month, index) in formState.localizedMonths"
                                        :key="index"
                                        class="month-cell"
                                        :class="{
                                            current:
                                                formState.currentDate.value.getMonth() === index
                                        }"
                                        @click="formState.selectMonth(index)"
                                    >
                                        {{ month }}
                                    </div>
                                </div>
                                <div
                                    v-else-if="formState.viewMode.value === 'years'"
                                    class="years-grid"
                                >
                                    <div
                                        v-for="year in formState.years.value"
                                        :key="year"
                                        class="year-cell"
                                        :class="{
                                            current:
                                                formState.currentDate.value.getFullYear() === year
                                        }"
                                        @click="formState.selectYear(year)"
                                    >
                                        {{ year }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </transition>
                </div>
            </div>
            <AppSelect
                id="student-status"
                v-model="formState.status.value"
                label="Статус"
                placeholder="Не выбран"
                :options="optionsStatus"
                :searchable="false"
            />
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
                placeholder="***"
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

        <div class="f g12 w-100 app-form-actions student-form-actions sticky__bottom">
            <AppButton
                v-if="isEditMode"
                variant="secondary"
                class="student-form-action-btn f faic fjcc"
                :loading="isGeneratingInvite"
                aria-label="Создать код"
                hint-u="Создать код"
                @click="handleGenerateInvite"
            >
                <AppIcon v-if="!isGeneratingInvite" name="plus" size="24" color="var(--white)" />
            </AppButton>
            <AppButton
                v-if="isEditMode"
                variant="danger"
                class="student-form-action-btn f faic fjcc"
                :disabled="isSubmitting"
                aria-label="Удалить ученика"
                hint-u="Удалить ученика"
                @click="handleDeleteStudent"
            >
                <AppIcon name="trash" size="24" color="var(--white)" />
            </AppButton>
            <AppButton
                type="submit"
                variant="primary"
                class="student-form-action-btn f faic fjcc"
                :loading="isSubmitting"
                :aria-label="isEditMode ? 'Сохранить' : 'Добавить'"
                :hint-u="isEditMode ? 'Сохранить' : 'Добавить'"
            >
                <AppIcon v-if="!isSubmitting" name="check" size="24" color="var(--white)" />
            </AppButton>
        </div>
    </form>
</template>
<style scoped>
.student-birthday-select .dropdown__menu {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    width: 100%;
    max-height: 35dvh;
    overflow: auto;
    z-index: 140;
    border-radius: var(--border-radius-24);
}

.student-birthday-trigger {
    cursor: pointer;
}

.student-form-actions {
    justify-content: flex-end;
    align-items: center;
    gap: var(--gap-12);
}

.student-form-action-btn {
    width: 48px !important;
    height: 48px !important;
    min-width: 48px !important;
    padding: 0 !important;
    border-radius: var(--border-radius-50) !important;
    flex: 0 0 48px;
}

@media (max-width: 1040px) {
    .student-birthday-select .dropdown__menu {
        max-height: 35dvh;
    }
}
</style>
