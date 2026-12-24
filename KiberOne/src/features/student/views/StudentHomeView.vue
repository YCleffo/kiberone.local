<script setup>
import { fetchTypingResults } from '@/features/student/services/studentApi.js'
import { isAbsentStatus } from '@/shared/lib/attendanceStatus.js'
import { computed, onMounted, ref, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useAttendanceStore } from '@/features/staff/public/attendance.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { toSchoolCalendarDate } from '@/shared/lib/dateHelpers.js'
import { buildWpmChartGeometry } from '@/features/typing/public/chart.js'
import { TYPING_SUBMODE_LABELS } from '@/features/typing/public/typingEngine.js'

const modalStore = useModalStore()
const authStore = useAuthStore()
const attendanceStore = useAttendanceStore()
const typingSummary = ref(null)
const typingByDate = ref({})
const guideOpen = ref(true)
const guideKey = computed(() => `kiberone.student.diary-guide.v1.${authStore.account?.id}`)

const guideSteps = [
    {
        icon: 'calendar',
        title: 'Дневник',
        description: 'Смотри, когда ты был на занятиях, и сколько киберонов заработал.'
    },
    {
        icon: 'keyboard',
        title: 'Тренажёр',
        description: 'Тренируйся печатать и следи за своими рекордами.'
    },
    {
        icon: 'chat',
        title: 'Чат',
        description: 'Открывай чат, чтобы общаться с ребятами и преподавателем.'
    },
    {
        icon: 'menu-dots',
        title: 'Меню',
        description: 'Нажми на свой профиль или кнопку меню на телефоне. Там задания, игры, кибероны и настройки.'
    }
]

const completeGuide = () => {
    guideOpen.value = false
    try {
        localStorage.setItem(guideKey.value, 'seen')
    } catch {
        // The guide can still be closed when storage is unavailable.
    }
}

const dateKeyOf = (date) => {
    const y = date.getFullYear()
    const m = String(date.getMonth() + 1).padStart(2, '0')
    const d = String(date.getDate()).padStart(2, '0')
    return `${y}-${m}-${d}`
}

const loadTypingSummary = async () => {
    try {
        const response = await fetchTypingResults({
            params: { limit: 200 }
        })
        const payload = unwrapApiData(response)
        if (!payload) return
        const chart = Array.isArray(payload.chart) ? payload.chart : []
        const records = Array.isArray(payload.records) ? payload.records : []
        const byDate = {}
        for (const record of records) {
            const key = String(record.date || '')
            if (!key) continue
            const wpm = Number(record.wpm || 0)
            const current = byDate[key]
            if (!current) {
                byDate[key] = { ...record, sessions: 1 }
                continue
            }
            current.sessions += 1
            if (wpm > Number(current.wpm || 0)) {
                const sessions = current.sessions
                byDate[key] = { ...record, sessions }
            }
        }
        typingByDate.value = byDate
        typingSummary.value = {
            todayBestWpm: Number(payload.today_best_wpm || 0),
            todayCount: Number(payload.today_count || 0),
            bestWpm: Number(payload.best_wpm || 0),
            bestAccuracy: Number(payload.best_accuracy || 0),
            chartPoints: buildWpmChartGeometry(
                chart.map((item, index) => ({
                    second: index + 1,
                    wpm: Number(item.wpm || 0),
                    rawWpm: Number(item.wpm || 0),
                    errors: 0
                }))
            )
        }
    } catch {
        typingSummary.value = null
        typingByDate.value = {}
    }
}

const entries = computed(() =>
    attendanceStore.attendance.flatMap((item) => {
        const date = toSchoolCalendarDate(item.date)
        if (!date) return []
        return [{ ...item, date, dateKey: dateKeyOf(date), absent: isAbsentStatus(item.status) }]
    })
)

const entriesByKey = computed(() => {
    const map = new Map()
    for (const entry of entries.value) {
        const list = map.get(entry.dateKey) || []
        list.push(entry)
        map.set(entry.dateKey, list)
    }
    return map
})

const monthShortNames = [
    'янв',
    'фев',
    'мар',
    'апр',
    'мая',
    'июн',
    'июл',
    'авг',
    'сен',
    'окт',
    'ноя',
    'дек'
]

const getDay = (date) => date.getDate()
const getMonth = (date) => monthShortNames[date.getMonth()]

const todayKey = ref(dateKeyOf(new Date()))

const viewMonth = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1))

const monthLabel = computed(() =>
    viewMonth.value.toLocaleDateString('ru-RU', { month: 'long', year: 'numeric' })
)

const canGoNext = computed(() => {
    const now = new Date()
    return (
        viewMonth.value.getFullYear() < now.getFullYear() ||
        (viewMonth.value.getFullYear() === now.getFullYear() &&
            viewMonth.value.getMonth() < now.getMonth())
    )
})

const calendarWeeks = computed(() => {
    const year = viewMonth.value.getFullYear()
    const month = viewMonth.value.getMonth()
    const firstDay = new Date(year, month, 1)
    const offset = (firstDay.getDay() + 6) % 7
    const daysInMonth = new Date(year, month + 1, 0).getDate()
    const cells = []
    for (let i = 0; i < offset; i += 1) {
        cells.push(null)
    }
    for (let day = 1; day <= daysInMonth; day += 1) {
        const date = new Date(year, month, day)
        const key = dateKeyOf(date)
        const dayEntries = entriesByKey.value.get(key) || []
        const typing = typingByDate.value[key]
        cells.push({
            key,
            day,
            isToday: key === todayKey.value,
            isFuture: date.getTime() > new Date(dateKeyOf(new Date())).getTime(),
            hasEntry: dayEntries.length > 0,
            absent: dayEntries.length > 0 && dayEntries.every((entry) => entry.absent),
            cyberon: dayEntries.reduce((sum, entry) => sum + Number(entry.cyberon || 0), 0),
            wpm: typing ? Math.round(Number(typing.wpm || 0)) : 0
        })
    }
    while (cells.length % 7 !== 0) {
        cells.push(null)
    }
    const weeks = []
    for (let i = 0; i < cells.length; i += 7) {
        weeks.push(cells.slice(i, i + 7))
    }
    return weeks
})

const selectedKey = ref(null)
const userNavigated = ref(false)

const latestKeyInMonth = (year, month) => {
    let latest = null
    for (const entry of entries.value) {
        if (entry.date.getFullYear() !== year || entry.date.getMonth() !== month) continue
        if (!latest || entry.date.getTime() > latest.date.getTime()) latest = entry
    }
    return latest ? latest.dateKey : null
}

watch(viewMonth, (month) => {
    selectedKey.value = latestKeyInMonth(month.getFullYear(), month.getMonth())
})

watch(
    entries,
    (list) => {
        if (userNavigated.value || list.length === 0) return
        const latest = [...list].sort((a, b) => b.date.getTime() - a.date.getTime())[0]
        selectedKey.value = latest.dateKey
        viewMonth.value = new Date(latest.date.getFullYear(), latest.date.getMonth(), 1)
    },
    { immediate: true }
)

const shiftMonth = (delta) => {
    userNavigated.value = true
    viewMonth.value = new Date(viewMonth.value.getFullYear(), viewMonth.value.getMonth() + delta, 1)
}

const selectDay = (cell) => {
    if (!cell || cell.isFuture || !cell.hasEntry) return
    selectedKey.value = cell.key
}

const selectedEntries = computed(() => entriesByKey.value.get(selectedKey.value) || [])

const formatElapsed = (ms) => {
    const total = Math.max(0, Math.round(Number(ms || 0) / 1000))
    const minutes = Math.floor(total / 60)
    const seconds = String(total % 60).padStart(2, '0')
    return `${minutes}:${seconds}`
}

const typingMetrics = (entry) => {
    const record = typingByDate.value[entry.dateKey]
    if (!record) return []
    return [
        { label: 'Тренажёр', value: TYPING_SUBMODE_LABELS[record.mode] || record.mode },
        { label: 'Время печати', value: formatElapsed(record.elapsed_ms) },
        { label: 'Символы', value: record.chars },
        { label: 'Слова', value: record.words },
        { label: 'Скорость', value: `${Math.round(Number(record.wpm || 0))} слов/мин` },
        { label: 'Точность', value: `${Math.round(Number(record.accuracy || 0))}%` }
    ]
}

onMounted(() => {
    try {
        guideOpen.value = localStorage.getItem(guideKey.value) !== 'seen'
    } catch {
        guideOpen.value = true
    }
    void attendanceStore.loadStudentAttendance()
    void loadTypingSummary()
})
</script>

<template>
    <main class="main f" :class="[{ full__screen: modalStore.isFullScreen === true }]">
        <div class="student-diary scrollbar w-100">
            <div v-if="!guideOpen" class="student-diary__header f faic fjce g12">
                <AppButton
                    variant="outline"
                    size="sm"
                    @click="guideOpen = true"
                >
                    Как пользоваться
                </AppButton>
            </div>

            <section v-if="guideOpen" class="student-guide" aria-labelledby="student-guide-title">
                <div class="student-guide__header f faic fjcsb g12">
                    <h2 id="student-guide-title">Что где находится?</h2>
                    <AppButton variant="ghost" icon="check" size="sm" @click="completeGuide">
                        Понятно
                    </AppButton>
                </div>
                <div class="student-guide__steps">
                    <div v-for="step in guideSteps" :key="step.title" class="student-guide__step">
                        <div class="student-guide__icon"><AppIcon :name="step.icon" size="24" /></div>
                        <div>
                            <h3>{{ step.title }}</h3>
                            <p>{{ step.description }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="typingSummary" class="student-typing-card f fdc g12">
                <div class="f faic fjcsb g12 fw-w">
                    <div>
                        <h3>Рекорды печати</h3>
                        <p>
                            Тренировок сегодня: {{ typingSummary.todayCount }} · лучший результат
                            {{ Math.round(typingSummary.todayBestWpm) }} слов/мин
                        </p>
                    </div>
                    <div class="f faic g12 fw-w">
                        <span class="app-chip app-chip--solid">
                            Рекорд: {{ Math.round(typingSummary.bestWpm) }} слов/мин
                        </span>
                        <span class="app-chip app-chip--solid">
                            Точность: {{ Math.round(typingSummary.bestAccuracy) }}%
                        </span>
                    </div>
                </div>
                <svg
                    v-if="typingSummary.chartPoints"
                    viewBox="0 0 600 150"
                    class="student-typing-chart"
                    role="img"
                    aria-label="График рекордов печати"
                >
                    <polyline
                        :points="typingSummary.chartPoints.wpmPolyline"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="3"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </section>

            <template v-if="entries.length > 0">
                <h2 class="student-diary__section-title">Календарь занятий</h2>

                <section class="student-calendar" aria-label="Календарь занятий">
                    <div class="student-calendar__header f faic fjcsb g12">
                        <h3>{{ monthLabel }}</h3>
                        <div class="f faic g6">
                            <AppButton
                                variant="ghost"
                                size="sm"
                                aria-label="Предыдущий месяц"
                                @click="shiftMonth(-1)"
                            >
                                <AppIcon name="arrow-down" size="20" color="currentColor" class="rotate-90" />
                            </AppButton>
                            <AppButton
                                variant="ghost"
                                size="sm"
                                aria-label="Следующий месяц"
                                :disabled="!canGoNext"
                                @click="shiftMonth(1)"
                            >
                                <AppIcon name="arrow-down" size="20" color="currentColor" class="rotate-minus-90" />
                            </AppButton>
                        </div>
                    </div>

                    <div class="student-calendar__weekdays" aria-hidden="true">
                        <span v-for="name in ['пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс']" :key="name">
                            {{ name }}
                        </span>
                    </div>

                    <div class="student-calendar__grid">
                        <template v-for="(week, weekIndex) in calendarWeeks" :key="weekIndex">
                            <template v-for="cell in week" :key="cell ? cell.key : `empty-${weekIndex}`">
                                <span v-if="!cell" class="student-calendar__cell student-calendar__cell--empty" />
                                <button
                                    v-else
                                    type="button"
                                    class="student-calendar__cell u__s"
                                    :class="{
                                        'student-calendar__cell--today': cell.isToday,
                                        'student-calendar__cell--future': cell.isFuture,
                                        'student-calendar__cell--entry': cell.hasEntry,
                                        'student-calendar__cell--absent': cell.absent,
                                        'student-calendar__cell--selected': cell.key === selectedKey
                                    }"
                                    :disabled="cell.isFuture || !cell.hasEntry"
                                    :aria-label="`${cell.day}, занятий: ${cell.hasEntry ? 1 : 0}`"
                                    @click="selectDay(cell)"
                                >
                                    <span class="student-calendar__day">{{ cell.day }}</span>
                                    <span v-if="cell.hasEntry" class="student-calendar__dot" />
                                    <span v-if="cell.wpm > 0" class="student-calendar__wpm">{{ cell.wpm }}</span>
                                    <span v-else-if="cell.hasEntry && cell.cyberon > 0" class="student-calendar__cyberon">
                                        +{{ cell.cyberon }}
                                    </span>
                                </button>
                            </template>
                        </template>
                    </div>

                    <div class="student-calendar__legend f faic g12 fw-w">
                        <span class="f faic g6"><span class="student-calendar__dot" /> занятие</span>
                        <span class="f faic g6"><span class="student-calendar__dot student-calendar__dot--absent" /> пропуск</span>
                        <span class="f faic g6"><span class="student-calendar__wpm">42</span> скорость печати</span>
                    </div>
                </section>

                <AppEmptyState
                    v-if="selectedEntries.length === 0"
                    icon="calendar"
                    title="За выбранный день занятий нет"
                    class="empty__message w-100 u__s"
                />

                <div
                    v-for="entry in selectedEntries"
                    :key="entry.id"
                    class="student-lesson"
                    :class="{ 'student-lesson--absent': entry.absent }"
                >
                    <div class="student-lesson__date">
                        <span>{{ entry.date.toLocaleDateString('ru-RU', { weekday: 'short' }) }}</span>
                        <strong>{{ getDay(entry.date) }}</strong>
                        <span>{{ getMonth(entry.date) }}</span>
                    </div>
                    <div class="student-lesson__body">
                        <div class="f faic fjcsb g12 fw-w">
                            <span class="student-lesson__status">
                                {{ entry.absent ? 'Пропуск занятия' : 'Занятие' }}
                                <span v-if="entry.restorative"> · Восстановительное</span>
                            </span>
                            <span class="student-lesson__reward f faic g6">
                                <AppIcon name="cyberon" size="20" />
                                Кибероны {{ entry.cyberon ?? 0 }}
                            </span>
                        </div>
                        <dl v-if="typingMetrics(entry).length" class="student-lesson__metrics">
                            <div v-for="metric in typingMetrics(entry)" :key="metric.label">
                                <dt>{{ metric.label }}</dt>
                                <dd>{{ metric.value }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </template>

            <AppEmptyState
                v-else
                icon="calendar"
                title="Нет записей в дневнике!"
                class="empty__message w-100 u__s"
            />
        </div>
    </main>
</template>
<style scoped>
.main {
    gap: var(--gap-24);
    color: var(--interactive-color);
}

.student-diary {
    display: flex;
    flex-direction: column;
    gap: var(--gap-16);
    min-height: 0;
    min-width: 0;
    padding: var(--padding-4);
}

.student-diary > * {
    flex-shrink: 0;
}

.student-diary__header {
    flex-wrap: wrap;
}

.student-diary__section-title,
.student-guide h2 {
    font-size: var(--font-size-18);
    font-weight: 700;
}

.student-guide {
    padding: var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    display: grid;
    gap: var(--gap-12);
}

.student-guide__steps {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
    gap: var(--gap-12);
}

.student-guide__step {
    min-width: 0;
    display: flex;
    align-items: flex-start;
    gap: var(--gap-12);
}

.student-guide__icon {
    flex: 0 0 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border-radius: var(--ui-radius);
    background: var(--surface-selected);
}

.student-guide__step h3 {
    font-size: var(--font-size-15);
    font-weight: 600;
    margin-bottom: var(--padding-4);
}

.student-guide__step p {
    font-size: var(--font-size-13);
    line-height: 1.4;
    color: var(--text-secondary);
}

.student-typing-card {
    width: 100%;
    padding: var(--padding-16) var(--padding-24);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.student-typing-card h3 {
    font-size: var(--font-size-18);
    font-weight: 700;
}

.student-typing-card p {
    margin-top: var(--padding-4);
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.student-typing-chart {
    width: 100%;
    height: 120px;
    color: var(--interactive-color);
}

.student-calendar {
    display: flex;
    flex-direction: column;
    gap: var(--gap-12);
    padding: var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.student-calendar__header h3 {
    font-size: var(--font-size-16);
    font-weight: 700;
    text-transform: capitalize;
}

.student-calendar__weekdays {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: var(--gap-6);
    color: var(--text-secondary);
    font-size: var(--font-size-12);
    text-align: center;
}

.student-calendar__grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: var(--gap-6);
}

.student-calendar__cell {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 2px;
    min-height: 52px;
    border: 0;
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--text-primary);
    font-size: var(--font-size-14);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.student-calendar__cell--empty {
    background: var(--transparent);
    box-shadow: none;
}

.student-calendar__cell:not(:disabled) {
    cursor: pointer;
}

.student-calendar__cell--future {
    opacity: 0.45;
}

.student-calendar__cell--entry {
    background: var(--surface-selected);
    font-weight: 600;
}

.student-calendar__cell--absent {
    background: var(--status-danger-fill);
    color: var(--white);
}

.student-calendar__cell--today {
    box-shadow: inset 0 0 0 2px var(--interactive-color);
}

.student-calendar__cell--selected {
    box-shadow: inset 0 0 0 2px var(--interactive-color);
    background: var(--interactive-color);
    color: var(--white);
}

.student-calendar__cell--selected.student-calendar__cell--absent {
    background: var(--status-danger-fill);
}

.student-calendar__dot {
    width: 6px;
    height: 6px;
    border-radius: 100%;
    background: var(--status-success-text, var(--interactive-color));
}

.student-calendar__dot--absent {
    background: var(--status-danger-text);
}

.student-calendar__wpm {
    font-size: var(--font-size-11);
    font-weight: 700;
    color: inherit;
    opacity: 0.85;
}

.student-calendar__cyberon {
    font-size: var(--font-size-11);
    opacity: 0.85;
}

.student-calendar__legend {
    color: var(--text-secondary);
    font-size: var(--font-size-12);
}

.student-lesson {
    display: flex;
    gap: var(--gap-12);
    background: var(--surface-control);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
}

.student-lesson__date {
    flex: 0 0 88px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: var(--gap-4);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    color: var(--text-primary);
    font-size: var(--font-size-13);
    padding: var(--padding-8);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.student-lesson--absent .student-lesson__date {
    background: var(--status-danger-fill);
    color: var(--white);
}

.student-lesson__date strong {
    font-size: var(--font-size-30);
    font-weight: 700;
    line-height: 1;
}

.student-lesson__body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: var(--gap-12);
}

.student-lesson__status,
.student-lesson__reward {
    font-weight: 600;
    font-size: var(--font-size-14);
}

.student-lesson--absent .student-lesson__status {
    color: var(--status-danger-text);
}

.student-lesson__metrics {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 104px), 1fr));
    gap: var(--gap-6);
}

.student-lesson__metrics > div {
    min-width: 0;
    padding: var(--padding-8);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
}

.student-lesson__metrics dt {
    color: var(--text-secondary);
    font-size: var(--font-size-11);
}

.student-lesson__metrics dd {
    font-size: var(--font-size-14);
    font-weight: 600;
    overflow-wrap: anywhere;
}

@media (max-width: 768px) {
    .student-lesson__date {
        flex-basis: 58px;
    }

    .student-lesson {
        padding: var(--padding-8);
        gap: var(--gap-8);
    }

    .student-calendar__cell {
        min-height: 44px;
    }
}
</style>