<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({
    rangeLabel: {
        type: String,
        default: ''
    },
    eventsCount: {
        type: Number,
        default: 0
    },
    days: {
        type: Array,
        default: () => []
    }
})

const emit = defineEmits(['previous-month', 'next-month', 'open-task'])

const isBirthday = (task) => task?.direction === 'happy' || task?.title === 'happy'

const taskIcon = (task) => {
    const direction = task?.direction || (isBirthday(task) ? 'happy' : 'note')
    if (direction === 'happy') return 'birthday'
    if (direction === 'task') return 'task'
    return 'note'
}

const taskType = (task) => {
    const direction = task?.direction || (isBirthday(task) ? 'happy' : 'note')
    return {
        task: 'Задача',
        note: 'Заметка',
        happy: 'День рождения'
    }[direction] || direction
}

const formattedDate = (birthdate) => {
    if (!birthdate) return ''
    const value = String(birthdate)
    const parts = value.includes('.') ? value.split('.') : value.split('-')
    if (parts.length !== 3) return value
    const date = value.includes('.')
        ? new Date(Number(parts[2]), Number(parts[1]) - 1, Number(parts[0]))
        : new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
    if (Number.isNaN(date.getTime())) return value
    return date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' })
}
</script>

<template>
    <div class="schedule-view scrollbar f fdc g12">
        <div class="schedule-header f faic fjcsb g12">
            <AppButton
                class="schedule-nav-btn f faic fjcc pointer"
                aria-label="Предыдущий месяц"
                hint-u="Предыдущий месяц"
                @click="emit('previous-month')"
            >
                <AppIcon name="arrow-down" size="18" color="var(--interactive-color)" class="rotate-90" />
            </AppButton>
            <div class="schedule-heading f fdc faic g2 f-g-1">
                <span class="schedule-range">{{ rangeLabel }}</span>
                <span class="schedule-subtitle">Событий: {{ eventsCount }}</span>
            </div>
            <AppButton
                class="schedule-nav-btn f faic fjcc pointer"
                aria-label="Следующий месяц"
                hint-u="Следующий месяц"
                @click="emit('next-month')"
            >
                <AppIcon
                    name="arrow-down"
                    size="18"
                    color="var(--interactive-color)"
                    class="rotate-minus-90"
                />
            </AppButton>
        </div>

        <div v-if="days.length === 0" class="schedule-empty f fdc faic fjcc g6">
            <AppIcon name="calendar" size="32" color="var(--blue__white-mutted-4)" />
            <span>В этом месяце событий нет</span>
        </div>

        <div v-else class="schedule-days-list f fdc g12">
            <section v-for="day in days" :key="day.key" class="schedule-day f fdc g6">
                <div
                    class="schedule-day__title f faic fjcsb g8"
                    :class="{ 'current-day': day.isToday }"
                >
                    <span class="schedule-day__name f faic g6 fw-w">
                        <span class="schedule-day__weekday">{{ day.weekday }}</span>
                        <span class="schedule-day__date">{{ day.dayLabel }}</span>
                        <span v-if="day.isToday" class="schedule-today-tag">Сегодня</span>
                    </span>
                    <span class="schedule-day__count">{{ day.tasks.length }}</span>
                </div>
                <div class="f fdc g6">
                    <article
                        v-for="task in day.tasks"
                        :key="task.id ?? `${task.date}-${task.time}-${task.description}`"
                        class="schedule-task f fdc g6 pointer"
                        @click="emit('open-task', task)"
                    >
                        <div class="schedule-task__head f faic fjcsb g8">
                            <span class="schedule-task__time">{{ (task.time || '00:00').slice(0, 5) }}</span>
                            <span class="schedule-task__type f faic g4">
                                <AppIcon :name="taskIcon(task)" size="14" />
                                {{ taskType(task) }}
                            </span>
                        </div>
                        <div class="schedule-task__body f fdc">
                            <span class="schedule-task__title">
                                {{ task.description || taskType(task) }}
                            </span>
                            <template v-if="isBirthday(task)">
                                <span class="schedule-task__line">Группа: {{ task.group_name || 'Группа не указана' }}</span>
                                <span class="schedule-task__line">Дата: {{ formattedDate(task.date) || 'Дата' }}</span>
                                <span class="schedule-task__line">
                                    Исполняется: {{ task.age ? task.age + ' лет' : 'Нет данных' }}
                                </span>
                            </template>
                        </div>
                    </article>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.schedule-view {
    flex: 1;
    min-width: 0;
    min-height: 0;
    overflow-y: auto;
    background-color: var(--surface-primary);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
    display: flex;
    flex-direction: column;
    gap: var(--gap-10);
    overscroll-behavior: contain;
}
.schedule-header {
    position: sticky;
    top: -12px;
    z-index: 5;
    min-height: 44px;
    margin: calc(-1 * var(--padding-12)) calc(-1 * var(--padding-12)) 0;
    padding: var(--padding-10) var(--padding-12);
    background-color: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
}
.schedule-heading { min-width: 0; text-align: center; }
.schedule-range {
    color: var(--interactive-color);
    font-size: var(--font-size-15);
    font-weight: 700;
    line-height: 1.2;
    text-align: center;
}
.schedule-subtitle {
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-11);
    font-weight: 600;
    line-height: 1.2;
}
.schedule-nav-btn {
    width: 36px;
    height: 36px;
    padding: 0 !important;
    border-radius: 100%;
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-3);
    color: var(--interactive-color);
    flex: 0 0 36px;
}
.schedule-empty {
    min-height: 180px;
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-12);
    font-weight: 600;
    text-align: center;
    padding: var(--padding-32) var(--padding-12);
}
.schedule-days-list { gap: var(--gap-10); }
.schedule-day__title {
    min-height: 36px;
    color: var(--interactive-color);
    font-size: var(--font-size-12);
    font-weight: 700;
    padding: var(--padding-2) var(--padding-2) 0;
}
.schedule-day__name { min-width: 0; gap: var(--gap-6); }
.schedule-day__weekday { color: var(--interactive-color); }
.schedule-day__date {
    color: var(--blue__white-mutted-6);
    font-weight: 600;
}
.schedule-day__title.current-day .schedule-day__weekday,
.schedule-day__title.current-day .schedule-day__date {
    color: var(--red);
}
.schedule-today-tag {
    padding: var(--padding-1) var(--padding-7);
    border-radius: var(--ui-pill-radius);
    background: var(--red);
    color: var(--white);
    font-size: var(--font-size-9);
    font-weight: 700;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}
.schedule-day__count {
    min-width: 20px;
    height: 20px;
    padding: 0 var(--padding-6);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--ui-pill-radius);
    background: var(--main-color-mutted-1);
    color: var(--interactive-color);
    font-size: var(--font-size-10);
    font-weight: 700;
}
.schedule-task {
    --schedule-accent: var(--main-color);
    position: relative;
    padding: var(--padding-8) var(--padding-10) var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow:
        inset 0 0 0 1px var(--blue__white-mutted-2),
        inset 3px 0 0 0 var(--schedule-accent);
    transition:
        background-color var(--app-transition-speed),
        box-shadow var(--app-transition-speed);
}
.schedule-task:hover {
    background: var(--main-color-mutted-1);
    box-shadow:
        inset 0 0 0 1px var(--blue__white-mutted-4),
        inset 3px 0 0 0 var(--schedule-accent);
}
.schedule-task__type svg path {
    stroke: var(--schedule-accent) !important;
}
.schedule-task__time {
    padding: var(--padding-2) var(--padding-8);
    border-radius: var(--ui-pill-radius);
    background: var(--main-color-mutted-1);
    color: var(--interactive-color);
    font-size: var(--font-size-11);
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}
.schedule-task__type {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-10);
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    white-space: nowrap;
}
.schedule-task__type svg {
    color: var(--schedule-accent);
    flex: 0 0 auto;
}
.schedule-task__body {
    padding-top: var(--padding-4);
    background-image: repeating-linear-gradient(
        var(--transparent) 0px,
        var(--transparent) 23px,
        var(--blue__white-mutted-1) 23px,
        var(--blue__white-mutted-1) 24px
    );
    background-position: 0 4px;
}
.schedule-task__title {
    color: var(--interactive-color);
    font-size: var(--font-size-13);
    font-weight: 600;
    line-height: 24px;
    overflow-wrap: anywhere;
}
.schedule-task__line {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-11);
    line-height: 24px;
    overflow-wrap: anywhere;
}
@media (max-width: 540px) {
    .schedule-view { padding: var(--padding-10); gap: var(--gap-8); }
    .schedule-header { top: -10px; margin: calc(-1 * var(--padding-10)) calc(-1 * var(--padding-10)) 0; padding: var(--padding-8) var(--padding-10); }
    .schedule-task { padding: var(--padding-8) var(--padding-10) var(--padding-8) var(--padding-12); }
    .schedule-day__title { font-size: var(--font-size-12); }
    .schedule-range { font-size: var(--font-size-14); }
    .schedule-subtitle { font-size: var(--font-size-10); }
    .schedule-nav-btn { width: 32px; height: 32px; flex: 0 0 32px; }
    .schedule-task__time { font-size: var(--font-size-11); }
    .schedule-task__type { font-size: var(--font-size-10); }
    .schedule-task__title { font-size: var(--font-size-12); }
    .schedule-task__line { font-size: var(--font-size-11); }
}
</style>
