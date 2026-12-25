<script setup>
import { formatSchoolDateTime } from '@/shared/lib/dateHelpers.js'
import { fetchLessonDetails } from '@/features/staff/services/staffApi.js'
import { onMounted, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useHomeworkStore } from '@/features/homework/public/homework.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { HomeworkForm, CheckHomeworkSubmissions } from '@/features/homework/public/editor.js'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'

const props = defineProps({
    lessonId: {
        type: [Number, String],
        required: true
    },
    lessonNumber: {
        type: [Number, String],
        default: ''
    },
    groupId: {
        type: [Number, String],
        default: null
    },
    groupModuleId: {
        type: [Number, String],
        default: null
    },
    onChanged: {
        type: Function,
        default: null
    }
})

const modalStore = useModalStore()
const homeworkStore = useHomeworkStore()
const menuStore = useContextMenuStore()

const homeworks = ref([])
const isLoading = ref(false)

const loadLesson = async () => {
    isLoading.value = true
    try {
        const response = await fetchLessonDetails(props.lessonId)
        const data = response?.data?.data ?? response?.data ?? {}
        homeworks.value = Array.isArray(data.homeworks) ? data.homeworks : []
    } catch {
        homeworks.value = []
    } finally {
        isLoading.value = false
    }
}

const notifyChanged = async () => {
    if (typeof props.onChanged === 'function') {
        await props.onChanged()
    }
}

const openAddHomework = () => {
    modalStore.openModal('Новое домашнее задание', HomeworkForm, {
        lesson_id: props.lessonId,
        group_id: props.groupId,
        onCreated: async () => {
            await loadLesson()
            await notifyChanged()
        }
    })
}

const openCheckSubmissions = (homework) => {
    modalStore.openModal(`Ответы: ${homework.title}`, CheckHomeworkSubmissions, { homework })
}

const openEditHomework = (homework) => {
    modalStore.openModal('Редактирование домашнего задания', HomeworkForm, {
        mode: 'edit',
        homework,
        onSaved: async () => {
            await loadLesson()
            await notifyChanged()
            await homeworkStore.fetchHomeworks(true)
        }
    })
}

const deleteHomework = async (homework) => {
    await confirmAction({
        title: 'Удалить домашнее задание?',
        message: `Задание «${homework.title}» и все ответы учеников будут удалены.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const ok = await homeworkStore.deleteHomework(homework.id)
            if (ok) {
                await loadLesson()
                await notifyChanged()
            }
            return ok
        }
    })
}

const openHomeworkActionsMenu = (homework, event) => {
    if (!homework) return
    const items = [
        {
            label: 'Проверить ответы',
            icon: 'eye',
            action: () => openCheckSubmissions(homework)
        },
        {
            label: 'Редактировать задание',
            icon: 'edit',
            action: () => openEditHomework(homework)
        },
        {
            label: 'Удалить задание',
            icon: 'trash',
            danger: true,
            action: () => deleteHomework(homework)
        }
    ]
    event?.preventDefault?.()
    menuStore.showMenu(normalizeContextMenuEvent(event), items, homework)
}

const openHomeworkRowMenu = (homework, event) => {
    if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
    openHomeworkActionsMenu(homework, event)
}

const homeworkColumns = [
    { key: 'homework', label: 'Домашнее задание', width: '2fr' },
    { key: 'stats', label: 'Ответы', width: 'minmax(220px, 1fr)' },
    { key: 'actions', label: '', width: '64px', align: 'center' }
]

const onHomeworkRowClick = (row, rowIndex, event) => {
    openHomeworkRowMenu(row, event)
}

const onHomeworkRowContextmenu = (row, rowIndex, event) => {
    openHomeworkActionsMenu(row, event)
}

const formatDeadline = (value) => formatSchoolDateTime(value, 'Без дедлайна')

onMounted(() => {
    loadLesson()
})
</script>

<template>
    <div class="lesson-homeworks f fdc g12">
        <div class="f faic fjcsb g12 fw-w">
            <div class="f fdc g4">
                <strong
                    >Домашние задания занятия{{ lessonNumber ? ` №${lessonNumber}` : '' }}</strong
                >
                <span class="f-s-12 text-muted">
                    Занятие: ID {{ lessonId
                    }}<template v-if="groupModuleId"> · модуль {{ groupModuleId }}</template>
                </span>
            </div>
            <AppButton variant="primary" class="h-40 px-16" @click="openAddHomework">
                + Добавить ДЗ
            </AppButton>
        </div>

        <AppDataTable
            :columns="homeworkColumns"
            :rows="homeworks"
            row-key="id"
            :loading="isLoading"
            loading-text="Загрузка..."
            :empty="!isLoading && homeworks.length === 0"
            empty-title="Для этого занятия ещё нет домашних заданий."
            empty-description="Создайте ДЗ, чтобы оно появилось у учеников группы."
            clickable-rows
            @row-click="onHomeworkRowClick"
            @row-contextmenu="onHomeworkRowContextmenu"
        >
            <template #cell-homework="{ row }">
                <div class="f faic fjcsb g12 fw-w">
                    <div class="f fdc g4">
                        <strong>{{ row.title }}</strong>
                        <span class="f-s-12 text-muted"
                            >Дедлайн: {{ formatDeadline(row.deadline_at) }}</span
                        >
                    </div>
                    <AppBadge variant="default" class="f-s-12">ID {{ row.id }}</AppBadge>
                </div>
            </template>

            <template #cell-stats="{ row }">
                <div class="f faic fw-w g12 f-s-12 text-muted">
                    <span>Назначено: {{ row.assigned_count }}</span>
                    <span>Ответов: {{ row.submissions_count }}</span>
                    <span>Принято: {{ row.accepted_count }}</span>
                    <span>На проверке: {{ row.pending_count }}</span>
                </div>
            </template>

            <template #cell-actions="{ row }">
                <AppButton
                    type="button"
                    variant="secondary"
                    icon-only
                    class="row-actions-btn"
                    title="Действия задания"
                    aria-label="Действия задания"
                    hint-u="Действия задания"
                    @click.stop="openHomeworkActionsMenu(row, $event)"
                    @contextmenu.stop.prevent="openHomeworkActionsMenu(row, $event)"
                >
                    <AppIcon name="dots-horizontal" size="20" />
                </AppButton>
            </template>
        </AppDataTable>
    </div>
</template>

<style scoped>
.p-16 {
    padding: var(--padding-16);
}
</style>
