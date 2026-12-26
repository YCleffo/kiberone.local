<script setup>
import { isAbsentStatus } from '@/shared/lib/attendanceStatus.js'
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useAttendanceStore } from '@/features/staff/public/attendance.js'
import { toSchoolCalendarDate } from '@/shared/lib/dateHelpers.js'

const attendanceStore = useAttendanceStore()
const entries = computed(() =>
    attendanceStore.attendance.flatMap((item) => {
        const date = toSchoolCalendarDate(item.date)
        if (!date) return []
        const absent = isAbsentStatus(item.status)
        return [{ ...item, date, absent }]
    })
)

const gridRef = ref(null)
const scrollRef = ref(null)
const hasScroll = ref(false)

const checkScroll = () => {
    const element = scrollRef.value
    hasScroll.value = Boolean(element && element.scrollHeight > element.clientHeight)
}
const resizeObserver = new ResizeObserver(checkScroll)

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
watch(
    scrollRef,
    (element, previousElement) => {
        if (previousElement) resizeObserver.unobserve(previousElement)
        if (element) resizeObserver.observe(element)
        checkScroll()
    },
    { flush: 'post' }
)
onBeforeUnmount(() => resizeObserver.disconnect())

const totalCyberons = computed(() =>
    entries.value.reduce((sum, item) => sum + Number(item.cyberon ?? 0), 0)
)
</script>

<template>
    <div class="cyberons-page">
        <AppLoading v-if="attendanceStore.studentLoading" text="Загрузка киберонов" />
        <AppEmptyState
            v-else-if="attendanceStore.studentLoadError || attendanceStore.studentCyberons == null"
            icon="cyberon"
            title="Не удалось загрузить баланс"
            action-label="Повторить"
            @action-click="attendanceStore.loadStudentAttendance()"
        />
        <div v-else class="cyberons__grid__view">
            <div class="cyberons__asside h-100 f fdc fjcsb">
                <h2>За занятия</h2>
                <h1>{{ totalCyberons }}</h1>
            </div>
            <div ref="gridRef" class="cyberons__grid" :class="{ 'has-scroll': hasScroll }">
                <AppEmptyState
                    v-if="entries.length === 0"
                    icon="cyberon"
                    title="История начислений киберонов пока пуста"
                    class="cyberons-empty w-100 h-100 u__s"
                />
                <div v-else ref="scrollRef" class="cyberons__grid__scroll scrollbar">
                    <div
                        v-for="entry in entries"
                        :key="entry.id"
                        class="cyberons__grid__item w-100"
                        :class="{
                            'is-empty': !entry.cyberon,
                            'is-restorative': entry.absent && entry.restorative
                        }"
                    >
                        <div class="cyberons__grid__item__day f fdc faic fjcc f-sh">
                            <div>
                                {{ entry.date.toLocaleDateString('ru-RU', { weekday: 'short' }) }}
                            </div>
                            <h2>{{ getDay(entry.date) }}</h2>
                            <div>{{ getMonth(entry.date) }}</div>
                        </div>
                        <div class="cyberons__grid__item__data f faic fjcc w-100">
                            <div :class="{ 'is-empty': !entry.cyberon }">
                                {{
                                    entry.absent && !entry.cyberon
                                        ? 'Пропуск'
                                        : `${entry.cyberon ?? 0}к`
                                }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="cyberons__asside h-100 f fdc fjcsb">
                <h2>На руках</h2>
                <h1>{{ attendanceStore.studentCyberons }}</h1>
            </div>
        </div>
    </div>
</template>

<style scoped>
.cyberons__grid__view {
    height: 100%;
    min-height: 0;
    display: grid;
    grid-template-columns: 358px minmax(0, 1fr);
    grid-template-rows: repeat(2, minmax(0, 1fr));
    gap: var(--gap-24);
    grid-template-areas: '. cyberons__grid' '. cyberons__grid';
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.cyberons__asside {
    background-color: var(--surface-control);
    border-radius: var(--ui-radius);
    color: var(--text-primary);
    padding: var(--padding-24);
    text-transform: uppercase;
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.cyberons__asside h2 {
    font-size: var(--font-size-40);
}

.cyberons__asside h1 {
    font-size: clamp(24px, 4cqw, 56px);
    overflow-wrap: anywhere;
}

.cyberons__grid .cyberons__grid__scroll {
    display: grid;
    gap: var(--gap-24);
    grid-template-columns: repeat(4, minmax(0, 1fr));
    grid-auto-rows: 120px;
    overflow: auto;
    height: 100%;
    min-height: 0;
    border-radius: var(--ui-radius);
}

.cyberons__grid.has-scroll {
    padding: var(--padding-24) var(--padding-12) var(--padding-24) var(--padding-24);
}

.cyberons__grid {
    grid-area: cyberons__grid;
    min-width: 0;
    min-height: 0;
    background-color: var(--surface-control);
    border-radius: var(--ui-radius);
    color: var(--text-primary);
    padding: var(--padding-24);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.cyberons__grid__item.is-restorative {
    box-shadow: 1px 0 0 0 var(--main-color);
    background-color: var(--surface-control);
    color: var(--interactive-color);
}

.cyberons__grid__item.is-empty .cyberons__grid__item__day {
    box-shadow: 1px 0 0 0 var(--white);
}

.cyberons__grid__item.is-empty {
    background-color: var(--red);
    color: var(--white);
}

.cyberons__grid__item {
    display: grid;
    grid-template-columns: 80px 1fr;
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    border-radius: var(--ui-radius);
    padding: 0 var(--padding-24) 0 0;
    height: 120px;
}

.cyberons__grid__item__day {
    box-shadow: 1px 0 0 0 var(--interactive-color);
    text-transform: uppercase;
    font-size: var(--font-size-20);
    line-height: 0.9;
}

.cyberons__grid__item__day h2 {
    font-size: var(--font-size-40);
}

.cyberons__grid__item__data .is-empty {
    font-size: clamp(16px, 3cqw, 33px);
    text-align: center;
    line-height: 1.1;
}

.cyberons__grid__item__data {
    min-width: 0;
    font-size: clamp(20px, 5cqw, 44px);
    overflow-wrap: anywhere;
}

@container page (max-width: 1580px) {
    .cyberons__grid__view {
        grid-template-columns: 308px minmax(0, 1fr);
    }

    .cyberons__grid .cyberons__grid__scroll {
        gap: var(--gap-12);
        grid-template-columns: repeat(2, minmax(0, 1fr));
        height: 100%;
        min-height: 0;
    }

    .cyberons__grid.has-scroll {
        padding: var(--padding-12) var(--padding-6) var(--padding-12) var(--padding-12);
    }

    .cyberons__grid {
        grid-area: cyberons__grid;
        background-color: var(--surface-control);
        border-radius: var(--ui-radius);
        color: var(--text-primary);
        padding: var(--padding-12);
    }

    .cyberons__grid__item {
        display: grid;
        grid-template-columns: 80px 1fr;
        padding: 0 var(--padding-12) 0 0;
    }
}

@container page (max-width: 1040px) {
    .cyberons__grid__view {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        grid-template-rows: 100px minmax(0, 1fr);
        grid-template-areas:
            '. .'
            'cyberons__grid cyberons__grid';
    }

    .cyberons__grid__item {
        display: grid;
        grid-template-columns: 80px 1fr;
    }

    .cyberons__grid__item__day {
        line-height: 0.9;
        font-size: var(--font-size-14);
    }

    .cyberons__grid.has-scroll {
        padding: var(--padding-6) 0 var(--padding-6) var(--padding-6);
    }

    .cyberons__grid {
        padding: var(--padding-6);
    }

    .cyberons__grid .cyberons__grid__scroll {
        gap: var(--gap-6);
        grid-template-columns: repeat(2, minmax(0, 1fr));
        height: 100%;
        min-height: 0;
    }

    .cyberons__asside h1 {
        font-size: clamp(20px, 4cqw, 40px);
    }

    .cyberons__asside h2 {
        font-size: var(--font-size-22);
    }

    .cyberons__asside {
        flex-direction: row;
        line-height: 1;
        align-items: center;
    }
}

@container page (max-width: 768px) {
    .cyberons__grid .cyberons__grid__scroll {
        gap: var(--gap-6);
        grid-template-columns: repeat(2, minmax(0, 1fr));
        height: 100%;
        min-height: 0;
    }

    .cyberons__grid__view {
        padding-bottom: var(--page-actions-clearance, var(--padding-6));
        grid-template-columns: minmax(0, 1fr);
        grid-template-rows: 68px minmax(0, 1fr) 68px;
        grid-template-areas:
            '.'
            'cyberons__grid'
            '.';
    }

    .cyberons__asside {
        padding: var(--padding-12);
        min-width: 0;
        gap: var(--gap-6);
    }

    .cyberons__asside h2 {
        font-size: clamp(15px, 5cqw, 22px);
    }

    .cyberons__asside h1 {
        font-size: clamp(20px, 7cqw, 40px);
    }

    .cyberons__asside:nth-child(3) {
        flex-direction: row-reverse;
    }
}

@container page (max-width: 420px) {
    .cyberons__grid .cyberons__grid__scroll {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
