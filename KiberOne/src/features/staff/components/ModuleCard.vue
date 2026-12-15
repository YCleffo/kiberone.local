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
    Number(
        props.groupModule.total_lessons ??
            props.groupModule.module_lessons_count ??
            props.groupModule.lessons_count ??
            0
    )
)
const completedLessons = computed(() => Number(props.groupModule.completed_lessons ?? 0))
const lessonsCreated = computed(() => Number(props.groupModule.lessons_created ?? 0))
const homeworkCount = computed(() => Number(props.groupModule.homework_count ?? 0))
const progress = computed(() => {
    const value = Number(props.groupModule.progress ?? 0)
    if (Number.isFinite(value)) return Math.min(100, Math.max(0, value))
    return totalLessons.value > 0
        ? Math.min(100, Math.round((completedLessons.value / totalLessons.value) * 100))
        : 0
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
    return new Intl.DateTimeFormat('ru-RU', {
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    }).format(new Date(dateString))
}
</script>

<template>
    <article
        class="module-card f fdc"
        :class="{
            'active-module': groupModule.status === 'active',
            'passed-module': groupModule.status === 'completed',
            'is-expanded': expanded
        }"
    >
        <button
            type="button"
            class="module-card-head f faic g12 w-100"
            :aria-expanded="expanded"
            @click="emit('toggle-lessons')"
        >
            <span class="module-position f faic fjcc">{{ groupModule.position }}</span>
            <span class="module-head-main f fdc g4">
                <span class="module-title-row f faic g8 fw-w">
                    <span class="module-title">
                        {{ groupModule.module_name || groupModule.name || 'Учебный модуль' }}
                    </span>
                    <AppBadge :variant="statusVariant" class="module-badge">{{
                        statusLabel
                    }}</AppBadge>
                </span>
                <span
                    v-if="groupModule.module_description || groupModule.description"
                    class="module-desc"
                >
                    {{ groupModule.module_description || groupModule.description }}
                </span>
            </span>
            <span class="module-head-right f faic g8">
                <span class="module-progress-value">{{ progress }}%</span>
                <AppIcon
                    name="arrow-down"
                    size="18"
                    class="module-chevron"
                    :class="{ 'rotate-180': expanded }"
                />
            </span>
        </button>

        <div class="module-card-body f fdc g8">
            <div class="module-stats f faic fw-w g6">
                <span class="module-stat">Уроков: {{ completedLessons }} / {{ totalLessons }}</span>
                <span class="module-stat">Занятий: {{ lessonsCreated }}</span>
                <span class="module-stat">ДЗ: {{ homeworkCount }}</span>
            </div>

            <div class="module-progress">
                <div class="module-progress-track">
                    <div class="module-progress-fill" :style="{ width: `${progress}%` }"></div>
                </div>
            </div>

            <div
                v-if="groupModule.started_at || groupModule.finished_at"
                class="module-dates f faic fw-w g8"
            >
                <span v-if="groupModule.started_at" class="module-date">
                    Начат: {{ formatDate(groupModule.started_at) }}
                </span>
                <span v-if="groupModule.finished_at" class="module-date">
                    Завершен: {{ formatDate(groupModule.finished_at) }}
                </span>
            </div>

            <div class="module-actions f faic g8 fw-w">
                <AppButton
                    variant="outline"
                    class="h-36 px-12 f-s-11 action-btn"
                    @click.stop="emit('toggle-lessons')"
                >
                    <AppIcon name="arrow-down" size="14" :class="{ 'rotate-180': expanded }" />
                    {{ expanded ? 'Скрыть занятия' : `Занятия и ДЗ (${lessonsCreated})` }}
                </AppButton>
                <AppButton
                    v-if="groupModule.status === 'planned'"
                    variant="primary"
                    class="h-36 px-12 f-s-11 action-btn"
                    @click.stop="emit('activate')"
                >
                    Сделать активным
                </AppButton>
                <AppButton
                    v-if="groupModule.status === 'active'"
                    variant="outline"
                    class="h-36 px-12 f-s-11 action-btn"
                    @click.stop="emit('complete')"
                >
                    Завершить модуль
                </AppButton>
            </div>

            <div v-if="expanded" class="module-lessons-dropdown">
                <slot />
            </div>
        </div>
    </article>
</template>

<style scoped>
.module-card {
    width: 100%;
    min-width: 0;
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    color: var(--blue__white);
    overflow: hidden;
    transition:
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard);
}

.module-card:hover {
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4);
}

.module-card.active-module {
    box-shadow: inset 0 0 0 2px var(--blue__white);
}

.module-card.is-expanded {
    background-color: var(--surface-primary);
}

.module-card-head {
    border: none;
    background: var(--transparent);
    padding: 12px 16px;
    text-align: left;
    font: inherit;
    color: var(--blue__white);
    cursor: pointer;
}

.module-position {
    width: 32px;
    height: 32px;
    flex: 0 0 32px;
    border-radius: 999px;
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color);
    font-size: 12px;
    font-weight: 700;
}

.module-head-main {
    flex: 1 1 auto;
    min-width: 0;
}

.module-title-row {
    min-width: 0;
}

.module-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.25;
    color: var(--blue__white);
    overflow-wrap: anywhere;
}

.module-badge {
    font-size: 10px;
    min-height: 20px;
    padding: 0 8px;
    flex: 0 0 auto;
}

.module-desc {
    margin: 0;
    font-size: 12px;
    line-height: 1.35;
    color: var(--blue__white-mutted-7);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.module-head-right {
    flex: 0 0 auto;
}

.module-progress-value {
    font-size: 13px;
    font-weight: 700;
    color: var(--blue__white);
}

.module-chevron {
    color: var(--blue__white);
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
}

.rotate-180 {
    transform: rotate(180deg);
}

.module-card-body {
    padding: 0 16px 12px;
    gap: 8px;
}

.module-stats {
    gap: 6px;
}

.module-stat {
    display: inline-flex;
    align-items: center;
    padding: 3px 8px;
    border-radius: 999px;
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white-mutted-7);
    font-size: 11px;
    line-height: 1.2;
    white-space: nowrap;
}

.module-progress-track {
    height: 6px;
    border-radius: 999px;
    background-color: var(--main-color-mutted-1);
    overflow: hidden;
}

.module-progress-fill {
    height: 100%;
    border-radius: inherit;
    background-color: var(--interactive-color);
    transition: width var(--motion-duration-standard);
}

.module-dates {
    gap: 8px;
}

.module-date {
    font-size: 11px;
    color: var(--blue__white-mutted-6);
}

.module-actions {
    gap: 8px;
}

.module-actions .action-btn {
    flex: 0 0 auto;
    width: max-content;
    min-width: max-content;
    min-height: 36px !important;
    height: auto !important;
    padding: 0 12px !important;
    border-radius: 20px !important;
    font-size: 10.5px !important;
    white-space: nowrap;
    line-height: 1.15;
}

.module-lessons-dropdown {
    width: 100%;
    padding-top: 4px;
}

@media all and (max-width: 768px) {
    .module-card {
        border-radius: 24px;
    }

    .module-card-head {
        padding: 10px 12px;
        gap: 10px;
    }

    .module-position {
        width: 28px;
        height: 28px;
        flex-basis: 28px;
        font-size: 11px;
    }

    .module-title {
        font-size: 13px;
    }

    .module-desc {
        font-size: 11px;
    }

    .module-progress-value {
        font-size: 12px;
    }

    .module-card-body {
        padding: 0 12px 12px;
    }

    .module-stat {
        font-size: 10px;
        padding: 3px 7px;
    }

    .module-actions .action-btn {
        flex: 1 1 140px;
        width: auto;
        min-width: 0;
        min-height: 36px !important;
        font-size: 10px !important;
        padding: 0 8px !important;
        white-space: normal;
    }
}
</style>
