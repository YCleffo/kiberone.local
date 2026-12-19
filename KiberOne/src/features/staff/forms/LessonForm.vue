<script setup>
import { computed, onMounted, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import DateTimeComboPicker from '@/shared/ui/date-picker/DateTimeComboPicker.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const props = defineProps({
    mode: {
        type: String,
        default: 'create',
        validator: (value) => ['create', 'edit'].includes(value)
    },
    groupModuleId: {
        type: [Number, String],
        default: null
    },
    lesson: {
        type: Object,
        default: null
    },
    onSaved: {
        type: Function,
        default: null
    }
})

const modalStore = useModalStore()
const lessonsStore = useLessonsStore()
const attendanceStore = useAttendanceStore()
const errorModalStore = useErrorModalStore()
const toastStore = useToastStore()

const isSaving = ref(false)
const isRescheduling = ref(false)
const isCancelling = ref(false)
const tutorId = ref(props.lesson?.tutor_id ? String(props.lesson.tutor_id) : '')
const cancelReason = ref('')

const trainerOptions = computed(() =>
    (attendanceStore.trainers || [])
        .map((trainer) => ({
            value: String(trainer.id ?? trainer.user_id ?? trainer.value ?? ''),
            label:
                trainer.name ||
                [trainer.first_name, trainer.last_name].filter(Boolean).join(' ').trim() ||
                trainer.title ||
                `Преподаватель ${trainer.id}`
        }))
        .filter((option) => option.value)
)

const formatForPicker = (value) => {
    if (!value) return ''
    return String(value).replace(' ', 'T').slice(0, 16)
}

const startsAt = ref(props.mode === 'edit' ? formatForPicker(props.lesson?.starts_at) : '')
const endsAt = ref(props.mode === 'edit' ? formatForPicker(props.lesson?.ends_at) : '')
const status = ref(props.lesson?.status || 'scheduled')

const statusOptions = [
    { label: 'Запланировано', value: 'scheduled' },
    { label: 'Проведено', value: 'completed' },
    { label: 'Отменено', value: 'cancelled' }
]

const groupModuleId = computed(() => props.groupModuleId || props.lesson?.group_module_id || null)

const toBackendDate = (value) => {
    if (!value) return null
    const normalized = String(value).replace('T', ' ')
    return normalized.length === 16 ? `${normalized}:00` : normalized
}

onMounted(() => {
    if (props.mode === 'create' && !startsAt.value) {
        const now = new Date()
        now.setMinutes(0, 0, 0)
        const pad = (n) => String(n).padStart(2, '0')
        startsAt.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`
    }
    if (props.mode === 'edit') {
        attendanceStore.loadTrainers?.().catch(() => {})
    }
})

const finishSuccess = async (result, successTitle, successMessage, errorFallback) => {
    if (result && result.success !== false) {
        toastStore.addToast({
            message: ['Успех', 'Успех:', 'Готово'].includes(successTitle)
                ? successMessage
                : successTitle
        })
        if (typeof props.onSaved === 'function') {
            await props.onSaved(result)
        }
        modalStore.resetBeforeClose()
        modalStore.closeModal()
        return true
    }
    errorModalStore.openErrorModal(
        result?.message || errorFallback || 'Не удалось выполнить действие.'
    )
    return false
}

const reschedule = async () => {
    if (isRescheduling.value || isSaving.value) return
    if (!props.lesson?.id) return
    if (!startsAt.value) {
        errorModalStore.openErrorModal('Укажите новую дату и время начала занятия.')
        return
    }

    await confirmAction({
        title: 'Перенести занятие?',
        message:
            'Занятие будет перенесено на выбранные дату и время. Посещаемость и домашние задания сохранятся.',
        variant: 'primary',
        confirmText: 'Перенести',
        action: async () => {
            isRescheduling.value = true
            try {
                const payload = {
                    starts_at: toBackendDate(startsAt.value),
                    ends_at: endsAt.value ? toBackendDate(endsAt.value) : null
                }
                if (tutorId.value) payload.tutor_id = Number(tutorId.value)
                const result = await lessonsStore.rescheduleLesson(
                    props.lesson.id,
                    payload,
                    groupModuleId.value
                )
                return finishSuccess(
                    result,
                    'Занятие перенесено',
                    'Занятие успешно перенесено.',
                    'Не удалось перенести занятие.'
                )
            } catch {
                errorModalStore.openErrorModal('Ошибка сети или сервера при переносе занятия.')
                return false
            } finally {
                isRescheduling.value = false
            }
        }
    })
}

const cancelLesson = async () => {
    if (isCancelling.value || isSaving.value) return
    if (!props.lesson?.id) return

    await confirmAction({
        title: 'Отменить занятие?',
        message:
            'Занятие будет отмечено как отменённое. Посещаемость и домашние задания сохранятся в системе.',
        variant: 'danger',
        confirmText: 'Отменить занятие',
        action: async () => {
            isCancelling.value = true
            try {
                const result = await lessonsStore.cancelLessons(
                    [props.lesson.id],
                    cancelReason.value,
                    groupModuleId.value
                )
                return finishSuccess(
                    result,
                    'Занятие отменено',
                    'Занятие отменено.',
                    'Не удалось отменить занятие.'
                )
            } catch {
                errorModalStore.openErrorModal('Ошибка сети или сервера при отмене занятия.')
                return false
            } finally {
                isCancelling.value = false
            }
        }
    })
}

const submit = async () => {
    if (isSaving.value) return
    if (!groupModuleId.value) {
        errorModalStore.openErrorModal('Не указан модуль группы.')
        return
    }
    if (!startsAt.value) {
        errorModalStore.openErrorModal('Укажите дату и время начала занятия.')
        return
    }

    isSaving.value = true
    try {
        const payload = {
            starts_at: toBackendDate(startsAt.value),
            ends_at: endsAt.value ? toBackendDate(endsAt.value) : null,
            status: status.value
        }
        const result =
            props.mode === 'edit' && props.lesson?.id
                ? await lessonsStore.updateLesson(props.lesson.id, payload, groupModuleId.value)
                : await lessonsStore.createLesson(groupModuleId.value, payload)

        if (result && result.success !== false) {
            if (props.mode === 'edit' && result.success !== false) {
                toastStore.addToast({ message: 'Занятие сохранено.' })
            }
            if (typeof props.onSaved === 'function') {
                await props.onSaved(result)
            }
            modalStore.resetBeforeClose()
            modalStore.closeModal()
        } else {
            errorModalStore.openErrorModal(result?.message || 'Не удалось сохранить занятие.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка сети или сервера при сохранении занятия.')
    } finally {
        isSaving.value = false
    }
}

const close = () => {
    modalStore.closeModal()
}
</script>

<template>
    <AppForm class="f fdc g12 p-8" @submit="submit">
        <div class="f fdc g12">
            <div class="f fdc g8">
                <span>Начало занятия</span>
                <DateTimeComboPicker v-model="startsAt" />
            </div>

            <div class="f fdc g8">
                <span>Окончание занятия (необязательно)</span>
                <DateTimeComboPicker v-model="endsAt" />
            </div>

            <AppSelect
                id="lesson-status"
                v-model="status"
                label="Статус занятия"
                placeholder="Выберите статус"
                :options="statusOptions"
                :searchable="false"
            />

            <AppSelect
                v-if="mode === 'edit' && trainerOptions.length > 0"
                id="lesson-tutor"
                v-model="tutorId"
                name="tutor_id"
                label="Преподаватель (необязательно)"
                placeholder="Оставить текущего"
                :options="trainerOptions"
                :searchable="false"
                :clearable="true"
            />

            <p v-if="mode === 'edit'" class="lesson-preserve-note">
                При переносе занятия посещаемость и домашние задания сохраняются.
            </p>

            <AppInput
                v-if="mode === 'edit'"
                id="lesson-cancel-reason"
                v-model="cancelReason"
                name="cancel_reason"
                label="Причина отмены (необязательно)"
                placeholder="Например: праздничный день"
                autocomplete="off"
                :disabled="isCancelling || isRescheduling || isSaving"
            />
        </div>

        <div class="f faic g8 fw-w">
            <AppButton
                variant="primary"
                class="h-45 px-20 f-g-1"
                :disabled="isSaving || isRescheduling || isCancelling"
                @click="submit"
            >
                {{ isSaving ? 'Сохранение...' : mode === 'edit' ? 'Сохранить' : 'Создать занятие' }}
            </AppButton>
            <AppButton
                v-if="mode === 'edit'"
                variant="secondary"
                class="h-45 px-20 f-g-1"
                :loading="isRescheduling"
                :disabled="isSaving || isRescheduling || isCancelling"
                @click="reschedule"
            >
                Перенести
            </AppButton>
            <AppButton
                v-if="mode === 'edit'"
                variant="danger"
                class="h-45 px-20 f-g-1"
                :loading="isCancelling"
                :disabled="isSaving || isRescheduling || isCancelling"
                @click="cancelLesson"
            >
                Отменить занятие
            </AppButton>
            <AppButton
                variant="outline"
                class="h-45 px-20"
                :disabled="isSaving || isRescheduling"
                @click="close"
            >
                Закрыть
            </AppButton>
        </div>
    </AppForm>
</template>

<style scoped>
.p-8 {
    padding: var(--padding-8);
}

.lesson-preserve-note {
    margin: 0;
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    line-height: 1.4;
}
</style>
