<script setup>
import { computed, onMounted } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useTaskStore } from '@/features/staff/stores/taskStore.js'
import TaskForm from '@/features/staff/forms/TaskForm.vue'

const modalStore = useModalStore()
const taskStore = useTaskStore()

const currentTask = computed(() => taskStore.currentTask)

onMounted(() => {
    const taskId = modalStore.currentModalTaskId
    if (taskId) {
        taskStore.loadCurrentTask(taskId)
    }
})

const taskTypeTranslations = {
    task: 'Задача',
    note: 'Заметка',
    happy: 'День рождения'
}

const translateTaskType = (type) => {
    return taskTypeTranslations[type] || type
}

const openChangeTaskModal = () => {
    const task = currentTask.value
    if (task) {
        modalStore.openModal(translateTaskType(task.title) + ' | Редактирование', TaskForm, {
            mode: 'edit',
            task
        })
    }
}

const formatDate = (dateString) => {
    if (!dateString) return ''
    const date = new Date(dateString)
    if (isNaN(date.getTime())) {
        return ''
    }
    const formattedDate = date.toLocaleDateString('default', {
        month: 'long',
        day: 'numeric',
        year: 'numeric'
    })
    return formattedDate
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
                >{{ formatDate(currentTask?.date) }} | {{ formatTime(currentTask?.time) }}</span
            >
        </div>
        <div class="view__task__item f falis w-100 g12">
            <p>Описание</p>
            <span class="w-100 f fjcc">{{ currentTask?.description || 'Без описания' }}</span>
        </div>
        <div>
            <AppButton variant="danger" class="f-s-16 h-80 w-100" @click="openChangeTaskModal()">
                Редактировать
            </AppButton>
        </div>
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
    background-color: var(--interactive-color);
    color: var(--white);
}

@media (max-width: 768px) {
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
