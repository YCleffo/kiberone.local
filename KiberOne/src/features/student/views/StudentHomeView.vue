<script setup>
import { computed, onMounted, ref } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { toValidDate } from '@/shared/lib/dateHelpers.js'
import { buildWpmChartGeometry } from '@/features/typing/typingEngine.js'

const modalStore = useModalStore()
const attendanceStore = useAttendanceStore()
const typingSummary = ref(null)

const loadTypingSummary = async () => {
    try {
        const response = await api.get(apiConfig.studentTypingResults, {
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
        const date = toValidDate(item.date)
        if (!date) return []
        return [{ ...item, date, absent: item.status === 'absent' || item.status === 'excused' }]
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
onMounted(() => {
    void attendanceStore.loadStudentAttendance()
    void loadTypingSummary()
})
</script>

<template>
    <main class="main f" :class="[{ full__screen: modalStore.isFullScreen === true }]">
        <div class="scrollbar f fdc g24 user__calendar w-100">
            <div class="f faic g12 fw-w student-home-actions">
                <AppButton to="/progress" variant="primary" class="h-44 px-24">
                    Успеваемость
                </AppButton>
                <AppButton to="/notifications" variant="outline" class="h-44 px-24">
                    Уведомления
                </AppButton>
                <AppButton to="/typing" variant="outline" class="h-44 px-24">
                    Тренажёр печати
                </AppButton>
            </div>

            <section v-if="typingSummary" class="student-typing-card f fdc g12">
                <div class="f faic fjcsb g12 fw-w">
                    <div>
                        <h3>Рекорды печати</h3>
                        <p>
                            Сегодня: {{ typingSummary.todayCount }} сессий · лучший
                            {{ Math.round(typingSummary.todayBestWpm) }} WPM
                        </p>
                    </div>
                    <div class="f faic g12 fw-w">
                        <span class="student-typing-pill">
                            Лучший WPM: {{ Math.round(typingSummary.bestWpm) }}
                        </span>
                        <span class="student-typing-pill">
                            Точность: {{ Math.round(typingSummary.bestAccuracy) }}%
                        </span>
                        <AppButton to="/typing" variant="primary" class="h-40 px-16">
                            Продолжить
                        </AppButton>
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

            <AppEmptyState
                v-if="entries.length === 0"
                icon="calendar"
                title="Нет записей в дневнике!"
                class="empty__message w-100 h-100 u__s"
            />

            <div
                v-for="entry in entries"
                :key="entry.id"
                class="user__calendar__day__row w-100 f faic f-sh"
                :class="{ none: entry.absent }"
            >
                <div class="user__calendar__day f fdc faic fjcc f-sh">
                    <div>{{ entry.date.toLocaleDateString('ru-RU', { weekday: 'short' }) }}</div>
                    <div>{{ getDay(entry.date) }}</div>
                    <div>{{ getMonth(entry.date) }}</div>
                </div>
                <div
                    class="user__calendar__day__data scrollbar"
                    :class="{ 'scrollbar--danger': entry.absent }"
                >
                    <div class="f g24 faic">
                        <div class="user__calendar__day__data__item">
                            Кибероны: {{ entry.cyberon ?? 0 }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Восстановительное: {{ entry.restorative ? 'да' : 'нет' }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Тренажёр: {{ entry.selected_trainer || 'не выбран' }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Время печати: {{ entry.typing_time ?? 'не печатал' }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Напечатано символов: {{ entry.typing_typed ?? 'не печатал' }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Напечатано слов: {{ entry.typed_word ?? 'не печатал' }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Скорость печати: {{ entry.typing_speed ?? 'не печатал' }}
                        </div>
                        <div class="user__calendar__day__data__item">
                            Аккуратность: {{ entry.typing_accuracy ?? 'не печатал' }}
                        </div>
                    </div>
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

.user__calendar__day__row.none {
    background-color: var(--red);
}

.user__calendar__day__row {
    background-color: var(--interactive-color);
    color: var(--white);
    border-radius: var(--ui-radius);
    height: 130px;
}

.user__calendar__day div:nth-child(2) {
    font-size: var(--font-size-40);
}

.user__calendar__day {
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    line-height: 1.1;
    width: 160px;
    box-shadow: 1px 0 0 0 var(--white);
    font-size: var(--font-size-20);
}

.user__calendar__day__data {
    width: 100%;
    margin: 12px 24px;
    overflow: auto;
    border-radius: var(--ui-radius);
}

.student-home-actions {
    width: 100%;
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
    margin-top: 4px;
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.student-typing-pill {
    padding: var(--padding-8) var(--padding-12);
    border-radius: var(--ui-pill-radius);
    background: var(--surface-selected);
    color: var(--interactive-color);
    font-size: var(--font-size-13);
    font-weight: 600;
}

.student-typing-chart {
    width: 100%;
    height: 120px;
    color: var(--interactive-color);
}

.user__calendar__day__data__item {
    white-space: nowrap;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    background-color: var(--surface-raised);
    color: var(--interactive-color);
    border-radius: var(--ui-radius);
    height: 80px;
    padding: var(--padding-12) var(--padding-24);
    font-size: var(--font-size-17);
    display: flex;
    align-items: center;
    justify-content: center;
}
</style>
