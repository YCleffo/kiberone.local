<script setup>
import { ref, computed, watch } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useTaskStore } from '@/features/staff/stores/taskStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useUserStore } from '@/features/student/public/user.js'
import DateTimeComboPicker from '@/shared/ui/date-picker/DateTimeComboPicker.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { formatDateRu } from '@/shared/lib/dateHelpers.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'

const props = defineProps({
    mode: {
        type: String,
        default: '',
        validator: (val) => ['', 'create', 'edit'].includes(val)
    },
    task: {
        type: Object,
        default: null
    },
    hour: {
        type: [String, Number],
        default: null
    }
})

const toastStore = useToastStore()
const userStore = useUserStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const taskStore = useTaskStore()

const currentTask = computed(() => props.task || taskStore.currentTask)

const isEditMode = computed(() => {
    if (props.mode === 'edit') return true
    if (props.mode === 'create') return false
    return Boolean(currentTask.value?.id)
})

const selectedDate = computed(() => taskStore.selectedDate)
const taskDescription = ref('')
const taskTime = ref('')
const taskType = ref('note')

const taskTypes = ['task', 'note']
const taskTypeTranslations = {
    task: 'Задача',
    note: 'Заметка'
}
const taskTypeItems = taskTypes.map((type) => ({
    value: type,
    label: taskTypeTranslations[type]
}))

const getInitialTime = () => {
    const now = new Date()
    const mm = now.getMinutes().toString().padStart(2, '0')
    const hourProp = props.hour || modalStore.params?.hour
    if (hourProp) {
        const hour = String(hourProp).split(':')[0].padStart(2, '0')
        return `${hour}:${mm}`
    }
    const hh = now.getHours().toString().padStart(2, '0')
    return `${hh}:${mm}`
}

const parseTaskDate = (value) => {
    if (!value) return null
    if (value instanceof Date) return value

    const parts = String(value).split('.')
    if (parts.length === 3) {
        return new Date(parts[2], parts[1] - 1, parts[0])
    }

    const parsed = new Date(value)
    return Number.isNaN(parsed.getTime()) ? null : parsed
}

const snapshotForm = () => ({
    description: taskDescription.value || '',
    time: taskTime.value || '',
    date: selectedDate.value ? new Date(selectedDate.value).toDateString() : '',
    direction: taskType.value || ''
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm)
useFormSafety(isDirty)

const hydrateCreateForm = () => {
    const defaultTime = getInitialTime()
    taskDescription.value = ''
    taskTime.value = defaultTime
    taskType.value = 'note'
    resetDirty({
        description: '',
        time: defaultTime,
        date: selectedDate.value ? new Date(selectedDate.value).toDateString() : '',
        direction: 'note'
    })
}

const hydrateEditForm = (task) => {
    const parsedDate = parseTaskDate(task?.date)
    taskDescription.value = task?.description || ''
    taskTime.value = task?.time || ''
    taskType.value = task?.direction || ''
    taskStore.setSelectedDate(parsedDate)
    resetDirty()
}

watch(
    () => [isEditMode.value, currentTask.value],
    () => {
        if (isEditMode.value) {
            hydrateEditForm(currentTask.value)
        } else {
            hydrateCreateForm()
        }
    },
    { immediate: true }
)

const dateTimeValue = computed({
    get: () => {
        if (!selectedDate.value) return ''
        const date = new Date(selectedDate.value)
        const year = date.getFullYear()
        const month = String(date.getMonth() + 1).padStart(2, '0')
        const day = String(date.getDate()).padStart(2, '0')
        return `${year}-${month}-${day}T${taskTime.value || '12:00'}`
    },
    set: (newVal) => {
        if (!newVal) {
            taskStore.setSelectedDate(null)
            taskTime.value = '12:00'
            return
        }

        const parts = newVal.split('T')
        const dateParts = parts[0]?.split('-') || []
        if (dateParts.length === 3) {
            taskStore.setSelectedDate(new Date(dateParts[0], dateParts[1] - 1, dateParts[2]))
        }
        if (parts.length > 1) {
            taskTime.value = parts[1].substring(0, 5)
        }
    }
})

const validateForm = () => {
    if (!taskType.value || !taskDescription.value || !taskTime.value || !selectedDate.value) {
        errorModalStore.openErrorModal('Пожалуйста, заполните все поля.')
        return false
    }
    return true
}

const resetForm = () => {
    taskDescription.value = ''
    taskTime.value = getInitialTime()
    taskType.value = isEditMode.value ? '' : 'note'
    taskStore.setSelectedDate(null)
    resetDirty()
}

const { isLoading: isSubmitting, execute: executeSubmitTask } = useAsyncAction(
    async () => {
        const taskPayload = {
            direction: taskType.value.toLowerCase(),
            title: taskType.value.toLowerCase(),
            description: taskDescription.value,
            time: taskTime.value,
            date: formatDateRu(selectedDate.value)
        }

        if (isEditMode.value) {
            const taskId = currentTask.value?.id
            if (!taskId) {
                errorModalStore.openErrorModal('Невозможно сохранить задачу. Задача не найдена.')
                return
            }
            const result = await taskStore.updateTask(taskPayload, taskId)
            if (result && result.success) {
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                toastStore.addToast({ message: 'Мероприятие отредактировано!' })
                return
            }
            const errorMessage = result?.errors
                ? Object.values(result.errors).flat().join(', ')
                : 'Ошибка при сохранении задачи на сервере.'
            errorModalStore.openErrorModal(errorMessage)
        } else {
            const result = await taskStore.addTask({
                ...taskPayload,
                admin_id: userStore.user?.id
            })
            if (result && result.success) {
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                const label = taskTypeTranslations[taskType.value] || 'Задача'
                toastStore.addToast({ message: `${label} добавлена!` })
                taskStore.loadTasks(true)
                resetForm()
                return
            }
            const errorMessage = result?.errors
                ? Object.values(result.errors).flat().join(', ')
                : 'Ошибка при сохранении задачи на сервере.'
            errorModalStore.openErrorModal(errorMessage)
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка сети или сервера.')
        }
    }
)

const submitTask = async () => {
    if (!isDirty.value) {
        modalStore.resetBeforeClose()
        modalStore.closeModal()
        return
    }
    if (!validateForm() || isSubmitting.value) return
    await executeSubmitTask()
}

const { confirmAndDelete } = useEntityDelete({
    deleteAction: (id) => taskStore.removeTask(id),
    title: 'Удалить задачу?',
    message: 'Это действие нельзя будет отменить.',
    errorMessage: 'Не удалось удалить задачу.'
})

const handleDeleteTask = async () => {
    if (!currentTask.value?.id) {
        errorModalStore.openErrorModal('Невозможно удалить задачу. Задача не найдена.')
        return
    }
    await confirmAndDelete(currentTask.value.id)
}
</script>

<template>
    <AppForm @submit="submitTask" class="f fdc g24 form__container form">
        <div class="f fdc g12 falis w-100">
            <span>Дата и время</span>
            <DateTimeComboPicker
                v-model="dateTimeValue"
                :show-today="true"
                placeholder="Выберите дату и время"
            />
        </div>
        <div class="f fdc g12 falis w-100">
            <span>Выберите тип</span>
            <AppTabs
                v-model="taskType"
                :items="taskTypeItems"
                aria-label="Тип задачи"
            />
        </div>
        <AppTextarea
            id="taskDescription"
            v-model="taskDescription"
            name="task_description"
            label="Введите описание"
            placeholder="Описание"
            autocomplete="off"
            aria-label="Описание задачи"
        />
        <AppFormActions
            :loading="isSubmitting"
            :submit-text="isEditMode ? 'Сохранить' : 'Создать'"
            :submit-variant="isEditMode ? 'primary' : 'danger'"
            :delete-text="isEditMode ? 'Удалить' : ''"
            @delete="handleDeleteTask"
        />
    </AppForm>
</template>
