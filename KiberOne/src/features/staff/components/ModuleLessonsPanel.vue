<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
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
const successModalStore = useSuccessModalStore()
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
                    successModalStore.opensuccessModal('Готово', 'Занятия отменены.')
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

const formatDateTime = (value) => {
    if (!value) return '—'
    const normalized = String(value).replace(' ', 'T')
    const date = new Date(normalized)
    if (Number.isNaN(date.getTime())) return value
    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
}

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

        <AppLoading
            v-if="isLoading && lessons.length === 0"
            text="Загрузка занятий..."
            class="p-16"
        />

        <div v-else-if="lessons.length === 0" class="empty-lessons f fdc faic fjcc g6 p-16">
            <span>В этом модуле ещё нет занятий.</span>
            <span class="f-s-12 text-muted"
                >Добавьте занятие или создайте его через посещаемость.</span
            >
        </div>

        <div v-else class="lesson-list f fdc g12">
            <div class="lesson-bulk-bar f fdc g12">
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

            <div
                v-for="lesson in lessons"
                :key="lesson.id"
                class="lesson-row f faic fjcsb g12 fw-w"
                @click="openLessonRowMenu(lesson, $event)"
                @contextmenu.prevent="openLessonActionsMenu(lesson, $event)"
            >
                <div class="lesson-row__main f faic g12">
                    <AppCheckbox
                        v-if="lesson.status !== 'cancelled'"
                        :id="`lesson-select-${lesson.id}`"
                        :name="`lesson_select_${lesson.id}`"
                        :model-value="isSelected(lesson.id)"
                        :aria-label="`Выбрать занятие №${lesson.lesson_number}`"
                        :disabled="isBulkCancelling"
                        @update:model-value="(checked) => toggleLesson(lesson.id, checked)"
                    />
                    <div class="lesson-number f faic fjcc">{{ lesson.lesson_number }}</div>
                    <div class="f fdc g4">
                        <span class="font-weight-700">{{ formatDateTime(lesson.starts_at) }}</span>
                        <span class="f-s-12 text-muted">
                            Посещаемость: {{ lesson.present_count || 0 }} /
                            {{ lesson.attendance_count || 0 }} (нет: {{ lesson.absent_count || 0 }})
                            • ДЗ: {{ lesson.homework_count || 0 }}
                        </span>
                    </div>
                </div>

                <div class="lesson-row__actions f faic g8 fw-w">
                    <AppBadge :variant="statusVariant(lesson.status)" class="f-s-12">
                        {{ statusLabel(lesson.status) }}
                    </AppBadge>
                    <AppButton
                        type="button"
                        variant="secondary"
                        icon-only
                        class="row-actions-btn"
                        title="Действия занятия"
                        aria-label="Действия занятия"
                        hint-u="Действия занятия"
                        @click.stop="openLessonActionsMenu(lesson, $event)"
                        @contextmenu.stop.prevent="openLessonActionsMenu(lesson, $event)"
                    >
                        <AppIcon name="dots-horizontal" size="20" />
                    </AppButton>
                </div>
            </div>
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

.lesson-row {
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--border__line) inset;
}

.lesson-number {
    width: 34px;
    height: 34px;
    flex-shrink: 0;
    border-radius: var(--border-radius-50);
    background: var(--main-color);
    color: var(--white);
    font-weight: 700;
}

.empty-lessons {
    border-radius: var(--border-radius-12);
    background: var(--surface-primary);
    text-align: center;
}

.p-16 {
    padding: var(--padding-16);
}

.lesson-bulk-bar {
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--border__line) inset;
}

.lesson-cancel-reason {
    flex: 1 1 240px;
    min-width: 200px;
}

@media (max-width: 768px) {
    .module-lessons-panel {
        margin-top: 4px;
        padding-top: 10px;
        gap: 8px;
    }

    .lesson-row {
        padding: 10px;
        gap: 8px;
        align-items: stretch;
    }

    .lesson-row__main {
        align-items: flex-start;
        gap: 8px;
    }

    .lesson-number {
        width: 28px;
        height: 28px;
        font-size: var(--font-size-11);
    }

    .lesson-row__actions {
        width: 100%;
        gap: var(--gap-6);
        justify-content: flex-start;
    }

    .lesson-bulk-bar .btn {
        width: 100%;
    }

    .lesson-cancel-reason {
        flex: 1 1 100%;
        min-width: 0;
        width: 100%;
    }

    .empty-lessons {
        padding: var(--padding-12);
        font-size: var(--font-size-12);
    }
}
</style>
