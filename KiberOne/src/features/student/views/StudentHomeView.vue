<script setup>
import { fetchTypingResults } from '@/features/student/services/studentApi.js'
import { isAbsentStatus } from '@/shared/lib/attendanceStatus.js'
import { computed, onMounted, ref } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useAttendanceStore } from '@/features/staff/public/attendance.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { toSchoolCalendarDate } from '@/shared/lib/dateHelpers.js'
import { buildWpmChartGeometry } from '@/features/typing/public/chart.js'

const modalStore = useModalStore()
const authStore = useAuthStore()
const attendanceStore = useAttendanceStore()
const typingSummary = ref(null)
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

const loadTypingSummary = async () => {
    try {
        const response = await fetchTypingResults({
            params: { limit: 40 }
        })
        const payload = unwrapApiData(response)
        if (!payload) return
        const chart = Array.isArray(payload.chart) ? payload.chart : []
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
    }
}

const entries = computed(() =>
    attendanceStore.attendance.flatMap((item) => {
        const date = toSchoolCalendarDate(item.date)
        if (!date) return []
        return [{ ...item, date, absent: isAbsentStatus(item.status) }]
    })
)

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
const typingMetrics = (entry) => [
    { label: 'Тренажёр', value: entry.selected_trainer },
    { label: 'Время печати', value: entry.typing_time },
    { label: 'Символы', value: entry.typing_typed },
    { label: 'Слова', value: entry.typed_word },
    { label: 'Скорость', value: entry.typing_speed },
    { label: 'Точность', value: entry.typing_accuracy }
]
const metricValue = (value) => value === null || value === undefined || value === '' ? '—' : value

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
            <header class="student-diary__header f faic fjcsb g12">
                <h1>Мой дневник</h1>
                <AppButton
                    v-if="!guideOpen"
                    variant="outline"
                    size="sm"
                    @click="guideOpen = true"
                >
                    Как пользоваться
                </AppButton>
            </header>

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

            <h2 class="student-diary__section-title">Мои занятия</h2>
            <AppEmptyState
                v-if="entries.length === 0"
                icon="calendar"
                title="Нет записей в дневнике!"
                class="empty__message w-100 u__s"
            />

            <div
                v-for="entry in entries"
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
                    <dl class="student-lesson__metrics">
                        <div v-for="metric in typingMetrics(entry)" :key="metric.label">
                            <dt>{{ metric.label }}</dt>
                            <dd>{{ metricValue(metric.value) }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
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

.student-diary__header h1 {
    font-size: var(--font-size-28);
    font-weight: 700;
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
    gap: var(--gap-10);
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
    padding: var(--padding-16) var(--padding-20);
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
    background: var(--accent-color);
    color: var(--text-on-accent);
    font-size: var(--font-size-13);
    padding: var(--padding-8);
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
    gap: var(--gap-10);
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
}
</style>
