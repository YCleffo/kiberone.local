<script setup>
import { computed } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useTaskStore } from '@/features/staff/stores/taskStore.js'
import TaskForm from '@/features/staff/forms/TaskForm.vue'
import { translateTaskType } from '@/shared/ui/date-picker/bigCalendarUtils.js'
import { formatDateRu } from '@/shared/lib/dateHelpers.js'

const modalStore = useModalStore()
const taskStore = useTaskStore()

const currentTask = computed(() => taskStore.currentTask)

const openChangeTaskModal = () => {
    const task = currentTask.value
    if (task) {
        modalStore.openModal(translateTaskType(task.title) + ' | Редактирование', TaskForm, {
            mode: 'edit',
            task
        })
    }
}

const formatTime = (time) => {
    if (!time) return ''
    const parts = time.split(':')
    const hour = parts[0].padStart(2, '0')
    const minute = parts[1] ? parts[1].padStart(2, '0') : '00'
    return `${hour}:${minute}`
}
</script>
<template>
    <div class="view__modal f fdc g24 fjcs">
        <div class="view__task__item f falis w-100 g12">
            <p>Дата и время</p>
            <span class="w-100 f fjcc"
                >{{ formatDateRu(currentTask?.date) }} | {{ formatTime(currentTask?.time) }}</span
            >
        </div>
        <div class="view__task__item f falis w-100 g12">
            <p>Описание</p>
            <span class="w-100 f fjcc">{{ currentTask?.description || 'Без описания' }}</span>
        </div>
        <AppFormActions
            submit-text="Редактировать"
            submit-type="button"
            height="44"
            @submit="openChangeTaskModal"
        />
    </div>
</template>
<style scoped>
.view__task__item {
    font-size: var(--font-size-18);
}

.view__task__item p {
    width: 240px;
    padding: var(--padding-12);
    color: var(--interactive-color);
    box-shadow: 0 0 0 2px var(--interactive-color) inset;
    border-radius: var(--ui-radius);
}

.view__task__item span {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-control);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

@container page (max-width: 768px) {
    .view__task__item {
        flex-wrap: wrap;
    }

    .view__task__item p {
        flex-grow: 1;
    }

    .view__task__item span {
        text-align: center;
        justify-content: center;
    }
}
</style>
