<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'

const props = defineProps({
    groupModule: {
        type: Object,
        required: true
    },
    expanded: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['activate', 'complete', 'toggle-lessons'])

const totalLessons = computed(() =>
    Number(props.groupModule.total_lessons ?? props.groupModule.module_lessons_count ?? props.groupModule.lessons_count ?? 0)
)
const completedLessons = computed(() => Number(props.groupModule.completed_lessons ?? 0))
const lessonsCreated = computed(() => Number(props.groupModule.lessons_created ?? 0))
const homeworkCount = computed(() => Number(props.groupModule.homework_count ?? 0))
const progress = computed(() => {
    const value = Number(props.groupModule.progress ?? 0)
    if (Number.isFinite(value)) return Math.min(100, Math.max(0, value))
    return totalLessons.value > 0 ? Math.min(100, Math.round((completedLessons.value / totalLessons.value) * 100)) : 0
})

const statusLabel = computed(() => {
    if (props.groupModule.status === 'active') return 'Активен'
    if (props.groupModule.status === 'completed') return 'Завершен'
    if (props.groupModule.status === 'cancelled') return 'Отменён'
    return 'Запланирован'
})

const statusVariant = computed(() => {
    if (props.groupModule.status === 'active') return 'success'
    if (props.groupModule.status === 'completed') return 'secondary'
    return 'warning'
})

const formatDate = (dateString) => {
    if (!dateString) return '—'
    return new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' }).format(
        new Date(dateString)
    )
}
</script>

<template>
    <div
        class="module-card f fdc fjcsb"
        :class="{
            'active-module': groupModule.status === 'active',
            'passed-module': groupModule.status === 'completed'
        }"
    >
        <div class="module-card-header f fjcsb faic">
            <AppBadge :variant="statusVariant" class="module-badge">{{ statusLabel }}</AppBadge>
            <span class="f-s-13 text-muted">Позиция: {{ groupModule.position }}</span>
        </div>

        <div class="module-card-body f fdc g12">
            <h4 class="module-title">{{ groupModule.module_name || groupModule.name || 'Учебный модуль' }}</h4>
            <p v-if="groupModule.module_description || groupModule.description" class="module-desc">
                {{ groupModule.module_description || groupModule.description }}
            </p>

            <div class="module-stats f faic fw-w g12 text-muted f-s-13">
                <span>Уроков: {{ completedLessons }} / {{ totalLessons }}</span>
                <span>Создано занятий: {{ lessonsCreated }}</span>
                <span>ДЗ: {{ homeworkCount }}</span>
            </div>

            <div class="module-progress f fdc g6">
                <div class="module-progress-head f faic fjcsb f-s-12">
                    <span>Прогресс модуля</span>
                    <strong>{{ progress }}%</strong>
                </div>
                <div class="module-progress-track">
                    <div class="module-progress-fill" :style="{ width: `${progress}%` }"></div>
                </div>
            </div>
        </div>

        <div class="module-card-footer f fdc g8">
            <div v-if="groupModule.started_at" class="date-row f faic g6 f-s-12 text-muted">
                <span>Начат: {{ formatDate(groupModule.started_at) }}</span>
            </div>
            <div v-if="groupModule.finished_at" class="date-row f faic g6 f-s-12 text-muted">
                <span>Завершен: {{ formatDate(groupModule.finished_at) }}</span>
            </div>

            <div class="f faic g8 m_t_8 fw-w">
                <AppButton
                    variant="outline"
                    class="h-36 px-16 f-s-13 action-btn"
                    @click="emit('toggle-lessons')"
                >
                    <AppIcon name="arrow-down" size="14" :class="{ 'rotate-180': expanded }" />
                    {{ expanded ? 'Скрыть занятия' : `Занятия и ДЗ (${lessonsCreated})` }}
                </AppButton>
                <AppButton
                    v-if="groupModule.status === 'planned'"
                    variant="primary"
                    class="h-36 px-16 f-s-13 action-btn"
                    @click="emit('activate')"
                >
                    Сделать активным
                </AppButton>
                <AppButton
                    v-if="groupModule.status === 'active'"
                    variant="outline"
                    class="h-36 px-16 f-s-13 action-btn"
                    @click="emit('complete')"
                >
                    Завершить модуль
                </AppButton>
            </div>

            <slot />
        </div>
    </div>
</template>

<style scoped>
.module-stats {
    gap: var(--gap-12);
}

.module-progress {
    width: 100%;
}

.module-progress-track {
    height: 6px;
    border-radius: 999px;
    background: var(--white-mutted-1);
    overflow: hidden;
}

.module-progress-fill {
    height: 100%;
    border-radius: inherit;
    background: var(--interactive-color);
    transition: width var(--motion-duration-standard);
}

.action-btn {
    flex: 1 1 140px;
}
</style>
