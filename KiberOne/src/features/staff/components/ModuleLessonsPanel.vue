<script setup>
import { formatSchoolDateTime } from '@/shared/lib/dateHelpers.js'
import { computed, onMounted, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'

const props = defineProps({
    groupModule: {
        type: Object,
        required: true
    }
})

const emit = defineEmits([
    'add-lesson',
    'edit-lesson',
    'delete-lesson',
    'cancel-lesson',
    'open-homeworks'
])

const lessonsStore = useLessonsStore()
const errorModalStore = useErrorModalStore()
const toastStore = useToastStore()
const menuStore = useContextMenuStore()

const selectedIds = ref([])
const cancelReason = ref('')
const isBulkCancelling = ref(false)

const lessons = computed(() => lessonsStore.getLessons(props.groupModule.id))
const isLoading = computed(() => lessonsStore.isLoading)

const selectableLessons = computed(() =>
    lessons.value.filter((lesson) => lesson.status !== 'cancelled')
)
const allSelected = computed(
    () =>
        selectableLessons.value.length > 0 &&
        selectableLessons.value.every((lesson) => selectedIds.value.includes(Number(lesson.id)))
)

const isSelected = (lessonId) => selectedIds.value.includes(Number(lessonId))

const toggleLesson = (lessonId, checked) => {
    const id = Number(lessonId)
    if (!Number.isFinite(id)) return
    if (checked) {
        if (!selectedIds.value.includes(id)) selectedIds.value = [...selectedIds.value, id]
    } else {
        selectedIds.value = selectedIds.value.filter((item) => item !== id)
    }
}

const toggleAll = (checked) => {
    if (!checked) {
        selectedIds.value = []
        return
    }
    selectedIds.value = selectableLessons.value.map((lesson) => Number(lesson.id))
}

const cancelSelected = async () => {
    if (selectedIds.value.length === 0 || isBulkCancelling.value) return
    const count = selectedIds.value.length
    await confirmAction({
        title: 'Отменить выбранные занятия?',
        message: `Будет отменено занятий: ${count}. Посещаемость и домашние задания сохранятся.`,
        variant: 'danger',
        confirmText: 'Отменить занятия',
        action: async () => {
            isBulkCancelling.value = true
            try {
                const result = await lessonsStore.cancelLessons(
                    selectedIds.value,
                    cancelReason.value,
                    props.groupModule.id
                )
                if (result && result.success !== false) {
                    selectedIds.value = []
                    cancelReason.value = ''
                    await loadLessons(true)
                    toastStore.addToast({ message: 'Занятия отменены.' })
                    return true
                }
                errorModalStore.openErrorModal(result?.message || 'Не удалось отменить занятия.')
                return false
            } catch {
                errorModalStore.openErrorModal('Ошибка сети или сервера при отмене занятий.')
                return false
            } finally {
                isBulkCancelling.value = false
            }
        }
    })
}

const loadLessons = async (force = false) => {
    if (!props.groupModule?.id) return
    await lessonsStore.loadLessons(props.groupModule.id, force)
}

const openLessonActionsMenu = (lesson, event) => {
    if (!lesson) return
    const items = [
        {
            label: `Домашние задания (${lesson.homework_count || 0})`,
            icon: 'homework',
            action: () => emit('open-homeworks', lesson)
        },
        {
            label: 'Изменить занятие',
            icon: 'edit',
            action: () => emit('edit-lesson', lesson)
        }
    ]
    if (lesson.status !== 'cancelled') {
        items.push({
            label: 'Отменить занятие',
            icon: 'clock-off',
            danger: true,
            action: () => emit('cancel-lesson', lesson)
        })
    }
    items.push({
        label: 'Удалить занятие',
        icon: 'trash',
        danger: true,
        action: () => emit('delete-lesson', lesson)
    })
    event?.preventDefault?.()
    menuStore.showMenu(normalizeContextMenuEvent(event), items, lesson)
}

const openLessonRowMenu = (lesson, event) => {
    if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
    openLessonActionsMenu(lesson, event)
}

const formatDateTime = (value) => formatSchoolDateTime(value, '—')

const statusLabel = (status) => {
    if (status === 'completed') return 'Проведено'
    if (status === 'cancelled') return 'Отменено'
    return 'Запланировано'
}

const statusVariant = (status) => {
    if (status === 'completed') return 'success'
    if (status === 'cancelled') return 'danger'
    return 'warning'
}

const lessonColumns = [
    { key: 'selection', label: '', width: 48, align: 'center' },
    { key: 'lesson', label: 'Занятие', width: '2fr' },
    { key: 'status', label: 'Статус', width: '150px', align: 'center' },
    { key: 'actions', label: '', width: '64px', align: 'center' }
]

const onLessonRowClick = (row, rowIndex, event) => {
    openLessonRowMenu(row, event)
}

const onLessonRowContextmenu = (row, rowIndex, event) => {
    openLessonActionsMenu(row, event)
}

onMounted(() => {
    loadLessons()
})

watch(
    () => props.groupModule?.id,
    () => {
        selectedIds.value = []
        cancelReason.value = ''
        loadLessons()
    }
)

watch(
    () => lessons.value.map((lesson) => `${lesson.id}:${lesson.status}`).join(','),
    () => {
        const selectable = new Set(selectableLessons.value.map((lesson) => Number(lesson.id)))
        selectedIds.value = selectedIds.value.filter((id) => selectable.has(id))
    }
)

defineExpose({ reload: () => loadLessons(true) })
</script>

<template>
    <div class="module-lessons-panel f fdc g12">
        <div class="f faic fjcsb g12 fw-w">
            <div class="f fdc g4">
                <strong>Занятия модуля</strong>
                <span class="f-s-12 text-muted">
                    Посещаемость и домашние задания по каждому занятию
                </span>
            </div>
            <AppButton variant="primary" class="h-36 px-16 f-s-13" @click="emit('add-lesson')">
                + Добавить занятие
            </AppButton>
        </div>

        <div class="lesson-list f fdc g12">
            <div v-if="lessons.length > 0" class="lesson-bulk-bar f fdc g12">
                <div class="f faic fjcsb g12 fw-w">
                    <div class="f faic g6">
                        <AppCheckbox
                            id="lessons-select-all"
                            name="lessons_select_all"
                            :model-value="allSelected"
                            aria-label="Выбрать все занятия для отмены"
                            :disabled="selectableLessons.length === 0 || isBulkCancelling"
                            @update:model-value="toggleAll"
                        />
                        <span class="f-s-12">Выбрать все для отмены</span>
                    </div>
                    <span class="f-s-12 text-muted">
                        Отмена сохраняет посещаемость и домашние задания
                    </span>
                </div>
                <div v-if="selectedIds.length > 0" class="f faic g12 fw-w">
                    <AppInput
                        id="lessons-cancel-reason"
                        v-model="cancelReason"
                        name="cancel_reason"
                        label="Причина отмены (необязательно)"
                        placeholder="Например: перенос преподавателя"
                        autocomplete="off"
                        :disabled="isBulkCancelling"
                        class="lesson-cancel-reason"
                    />
                    <AppButton
                        variant="danger"
                        class="h-36 px-12 f-s-13"
                        :loading="isBulkCancelling"
                        :disabled="isBulkCancelling"
                        @click="cancelSelected"
                    >
                        Отменить выбранные ({{ selectedIds.length }})
                    </AppButton>
                </div>
            </div>

            <AppDataTable
                :columns="lessonColumns"
                :rows="lessons"
                row-key="id"
                :loading="isLoading && lessons.length === 0"
                loading-text="Загрузка занятий..."
                :empty="!isLoading && lessons.length === 0"
                empty-title="В этом модуле ещё нет занятий."
                empty-description="Добавьте занятие или создайте его через посещаемость."
                clickable-rows
                @row-click="onLessonRowClick"
                @row-contextmenu="onLessonRowContextmenu"
            >
                <template #cell-selection="{ row }">
                    <AppCheckbox
                        v-if="row.status !== 'cancelled'"
                        :id="`lesson-select-${row.id}`"
                        :name="`lesson_select_${row.id}`"
                        :model-value="isSelected(row.id)"
                        :aria-label="`Выбрать занятие №${row.lesson_number}`"
                        :disabled="isBulkCancelling"
                        @update:model-value="(checked) => toggleLesson(row.id, checked)"
                    />
                </template>

                <template #cell-lesson="{ row }">
                    <div class="lesson-cell f faic g12">
                        <div class="lesson-number f faic fjcc">{{ row.lesson_number }}</div>
                        <div class="f fdc g4">
                            <span class="font-weight-700">{{ formatDateTime(row.starts_at) }}</span>
                            <span class="f-s-12 text-muted">
                                Посещаемость: {{ row.present_count || 0 }} /
                                {{ row.attendance_count || 0 }} (нет: {{ row.absent_count || 0 }})
                                • ДЗ: {{ row.homework_count || 0 }}
                            </span>
                        </div>
                    </div>
                </template>

                <template #cell-status="{ row }">
                    <AppBadge :variant="statusVariant(row.status)" class="f-s-12">
                        {{ statusLabel(row.status) }}
                    </AppBadge>
                </template>

                <template #cell-actions="{ row }">
                    <AppButton
                        type="button"
                        variant="secondary"
                        icon-only
                        class="row-actions-btn"
                        title="Действия занятия"
                        aria-label="Действия занятия"
                        hint-u="Действия занятия"
                        @click.stop="openLessonActionsMenu(row, $event)"
                        @contextmenu.stop.prevent="openLessonActionsMenu(row, $event)"
                    >
                        <AppIcon name="dots-horizontal" size="20" />
                    </AppButton>
                </template>
            </AppDataTable>
        </div>
    </div>
</template>

<style scoped>
.module-lessons-panel {
    margin-top: var(--padding-12);
    padding-top: var(--padding-12);
    box-shadow: inset 0 1px 0 var(--border__line);
    width: 100%;
}

.lesson-list {
    width: 100%;
}

.lesson-number {
    width: 34px;
    height: 34px;
    flex-shrink: 0;
    border-radius: 100%;
    background: var(--surface-control);
    color: var(--text-primary);
    font-weight: 700;
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.lesson-bulk-bar {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--border__line) inset;
}

.lesson-cancel-reason {
    flex: 1 1 240px;
    min-width: 200px;
}

@container page (max-width: 768px) {
    .module-lessons-panel {
        margin-top: var(--padding-4);
        padding-top: var(--padding-12);
        gap: var(--gap-8);
    }

    .lesson-cell {
        align-items: flex-start;
        gap: var(--gap-8);
    }

    .lesson-number {
        width: 28px;
        height: 28px;
        font-size: var(--font-size-12);
    }

    .lesson-bulk-bar .btn {
        width: 100%;
    }

    .lesson-cancel-reason {
        flex: 1 1 100%;
        min-width: 0;
        width: 100%;
    }
}
</style>
