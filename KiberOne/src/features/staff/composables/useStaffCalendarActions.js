import { useTaskStore } from '@/features/staff/stores/taskStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import ViewTask from '@/features/staff/components/ViewTask.vue'
import TaskForm from '@/features/staff/forms/TaskForm.vue'
import {
    taskTypeTranslations,
    translateTaskType
} from '@/shared/ui/date-picker/bigCalendarUtils.js'

export function useStaffCalendarActions() {
    const taskStore = useTaskStore()
    const modalStore = useModalStore()
    const errorModalStore = useErrorModalStore()
    const deleteTask = async (taskId) => {
        const task = taskStore.setCurrentTask(taskId)
        const label = taskTypeTranslations[task?.title] || 'задачу'
        await confirmAction({
            title: 'Удалить запись календаря?',
            variant: 'danger',
            confirmText: 'Удалить',
            message: 'Вы уверены, что хотите удалить ' + label + '?',
            action: async () => {
                if (task?.id) {
                    if (!(await taskStore.removeTask(task.id))) return false
                    modalStore.closeModal({ skipGuard: true })
                } else {
                    errorModalStore.openErrorModal(
                        'Невозможно удалить',
                        label + '. ',
                        label + ' не найдена.'
                    )
                    return false
                }
            },
            successTitle: 'Успех',
            successMessage: 'Запись календаря удалена'
        })
    }

    const editTask = (task) => {
        taskStore.setCurrentTask(task)
        if (task) {
            modalStore.openModal(translateTaskType(task.title) + ' | Редактирование', TaskForm, {
                mode: 'edit',
                task
            })
        } else {
            errorModalStore.openErrorModal('Невозможно отредактировать ', 'Задача не найдена.')
        }
    }

    const openAddTaskModal = (date, hour) => {
        const formattedHour = `${hour.toString().padStart(2, '0')}:00:00`
        modalStore.openModal('Добавление в календарь', TaskForm, {
            mode: 'create',
            hour: formattedHour
        })
        taskStore.setSelectedDate(date)
    }

    const openViewTaskModal = (task) => {
        if (task) {
            taskStore.setCurrentTask(task)
            modalStore.openModal(translateTaskType(task.title) + ' | Просмотр', ViewTask)
        } else {
            errorModalStore.openErrorModal('Задача не найдена.')
        }
    }

    return { taskStore, deleteTask, editTask, openAddTaskModal, openViewTaskModal }
}
