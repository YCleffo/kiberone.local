<script setup>
import { computed, onMounted } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { toValidDate } from '@/shared/lib/dateHelpers.js'

const modalStore = useModalStore()
const attendanceStore = useAttendanceStore()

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
onMounted(attendanceStore.loadStudentAttendance)
</script>

<template>
    <main class="main f" :class="[{ full__screen: modalStore.isFullScreen === true }]">
        <AppEmptyState
            v-if="entries.length === 0"
            icon="calendar"
            title="Нет записей в дневнике!"
            class="empty__message w-100 h-100 u__s"
        />
        <div class="scrollbar f fdc g24 user__calendar w-100" v-else>
            <div class="f faic g12 fw-w student-home-actions">
                <AppButton to="/progress" variant="primary" class="h-44 px-24">
                    Успеваемость
                </AppButton>
                <AppButton to="/notifications" variant="outline" class="h-44 px-24">
                    Уведомления
                </AppButton>
            </div>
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
    border-radius: var(--border-radius-30);
    height: 130px;
}

.user__calendar__day div:nth-child(2) {
    font-size: 40px;
}

.user__calendar__day {
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    line-height: 1.1;
    width: 160px;
    box-shadow: 1px 0 0 0 var(--white);
    font-size: 20px;
}

.user__calendar__day__data {
    width: 100%;
    margin: 12px 24px;
    overflow: auto;
    border-radius: var(--border-radius-30);
}

.student-home-actions {
    width: 100%;
}

.user__calendar__day__data__item {
    white-space: nowrap;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    background-color: var(--surface-raised);
    color: var(--interactive-color);
    border-radius: var(--border-radius-30);
    height: 80px;
    padding: var(--padding-12) var(--padding-24);
    font-size: 17px;
    display: flex;
    align-items: center;
    justify-content: center;
}
</style>
