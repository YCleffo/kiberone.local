<script setup>
import CalendarDatePicker from '@/shared/ui/date-picker/CalendarDatePicker.vue'
import BigCalendar from '@/shared/ui/date-picker/BigCalendar.vue'
import FilterCalendar from '@/shared/ui/date-picker/FilterCalendar.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { ref, computed } from 'vue'

const modalStore = useModalStore()
modalStore.loadStateFromLocalStorage()
const getSelectedDates = ref([])

const filterCriteria = ref([])

const now = new Date()
const activeCalendarMonth = ref(new Date(now.getFullYear(), now.getMonth(), 1))

function updateCalendarMonth(month) {
    if (!(month instanceof Date) || Number.isNaN(month.getTime())) return
    const current = activeCalendarMonth.value
    if (
        current &&
        current.getFullYear() === month.getFullYear() &&
        current.getMonth() === month.getMonth()
    ) {
        return
    }
    activeCalendarMonth.value = new Date(month.getFullYear(), month.getMonth(), 1)
}

const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const isDatepickerOpen = computed(() => modalStore.isDatepickerOpen)
const isDatepickerToggle = computed(() => modalStore.isDatepickerToggle)

function updateFilter(newFilter) {
    filterCriteria.value = newFilter
}

function updateSelectedDates(dates) {
    getSelectedDates.value = dates
}

const toggleDatepicker = () => {
    modalStore.toggleSetting('isDatepickerToggle')
}

const closeDatePicker = () => {
    modalStore.toggleSetting('isDatepickerOpen')
}

function handleResetDates() {
    getSelectedDates.value = []
}
</script>

<template>
    <main class="main f g24">
        <div v-if="isDatepickerOpen" class="datepicker-backdrop" @click="closeDatePicker"></div>
        <div
            :class="[
                'left__side f fdc g12 scrollbar scrollbar--hidden',
                { hidden: isMenuOpenRight },
                { open: isDatepickerOpen },
                { hidden: isDatepickerToggle },
                { full__screen: modalStore.isFullScreen }
            ]"
        >
            <AppButton
                v-if="isDatepickerOpen"
                variant="primary"
                class="w-100 h-44 hidden__pc"
                @click="closeDatePicker"
            >
                Закрыть</AppButton
            >
            <CalendarDatePicker
                :month="activeCalendarMonth"
                @datesSelected="updateSelectedDates"
                @reset-dates="handleResetDates"
                @month-change="updateCalendarMonth"
                class="calendar-date-picker"
            />
            <FilterCalendar @updateFilter="updateFilter" class="filter-calendar" />
        </div>
        <transition name="scale-0">
            <div v-if="!modalStore.isFullScreen" class="left__side__cont">
                <transition name="scale-0-rotate-90">
                    <span
                        v-if="!isMenuOpenRight"
                        @click="toggleDatepicker"
                        :class="[
                            'left__side__toggle__btn f faic fjcc pointer',
                            { dissable: isDatepickerToggle }
                        ]"
                        :title="isDatepickerToggle ? 'Показать календарь' : 'Скрыть календарь'"
                        :aria-label="isDatepickerToggle ? 'Показать календарь' : 'Скрыть календарь'"
                    >
                        <AppIcon name="arrow-down" color="var(--white)" />
                    </span>
                </transition>
            </div>
        </transition>
        <BigCalendar
            :selected-dates="getSelectedDates"
            :filter-criteria="filterCriteria"
            :active-month="activeCalendarMonth"
            @month-change="updateCalendarMonth"
            class="big-calendar"
        />
    </main>
</template>
<style scoped>
.main {
    gap: var(--gap-24);
    color: var(--white);
}

.left__side {
    flex: 0 0 426px;
    width: 100%;
    height: 100%;
    min-height: 0;
    overflow-y: auto;
    border-radius: var(--border-radius-30);
}

.hidden {
    display: none !important;
}

.calendar-date-picker {
    grid-area: Dp;
}

.big-calendar {
    grid-area: Bg;
    grid-row: span 2;
}

.filter-calendar {
    grid-area: Fl;
}

.left__side__cont {
    position: fixed;
    left: 32px;
    bottom: 32px;
    z-index: 999;
}

.left__side__toggle__btn.dissable {
    transform: scale(1) rotate(-90deg);
}

.left__side__toggle__btn {
    transition: all var(--app-transition-speed);
    transform: rotate(90deg);
    cursor: pointer;
    background-color: var(--interactive-color);
    box-shadow: 0 0 8px 0 var(--black-mutted-4);
    width: 44px;
    height: 44px;
    border-radius: var(--border-radius-30);
    z-index: 9999999;
    color: var(--white);
}

.hidden__pc {
    display: none;
}

.datepicker-backdrop {
    display: none;
}

@media (max-width: 1440px) {
    .main {
        gap: var(--gap-12);
    }

    .left__side__cont {
        bottom: var(--padding-24);
        left: var(--padding-24);
    }

    .scrollbar {
        height: 100%;
        min-height: 0;
    }

    .left__side {
        gap: var(--gap-12);
    }
}

@media (max-width: 1040px) {
    .hidden__pc {
        display: flex;
    }

    .datepicker-backdrop {
        display: block;
        position: fixed;
        inset: 0;
        z-index: 10000001;
        background: var(--transparent);
    }

    .main {
        width: 100%;
        min-width: 0;
        padding: 0;
        border-radius: var(--border-bottom-radius-30);
    }

    .left__side {
        display: none;
        gap: var(--gap-6);
    }

    .left__side__cont {
        display: none;
    }

    .left__side.open.full__screen {
        z-index: 999999999999999999999999999999999999999999999999999999999999999999999999999999999999999999999999999999;
        border-radius: var(--border-radius-0);
        top: 0;
        left: 0;
        width: 100dvw !important;
        height: 100dvh !important;
        max-width: 100dvw;
    }

    .left__side.open {
        background-color: var(--surface-primary);
        overflow: auto;
        display: flex !important;
        position: fixed;
        z-index: 10000002;
        inset: var(--padding-6);
        border-radius: var(--border-radius-30);
        padding: var(--padding-6);
        width: auto !important;
        max-width: none !important;
        height: auto !important;
        min-height: 0;
        flex: none;
    }

    .left__side.open :deep(.date__picker__wraper),
    .left__side.open :deep(.datepicker) {
        width: 100%;
        max-width: none;
    }

    .left__side.open :deep(.datepicker .days) {
        width: 100%;
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }

    .left__side.open :deep(.datepicker .day) {
        width: 100% !important;
        max-width: 100%;
    }

    .left__side__toggle__btn {
        display: none;
    }
}

@media (max-width: 768px) {
    .main {
        width: 100%;
        min-width: 0;
        padding: 0;
        border-radius: var(--border-radius-30);
    }

    .hidden__pc {
        position: sticky;
        top: 0;
        z-index: 9;
        height: 40px !important;
        font-size: var(--font-size-13);
        box-shadow: none;
    }

    .left__side.open :deep(.date__picker__wraper),
    .left__side.open .date__picker__wraper {
        flex-direction: column-reverse;
    }
}

@media (max-width: 420px) {
    .main {
        border-radius: var(--border-bottom-radius-30);
        width: 100%;
        min-width: 0;
        padding: 0;
    }
}
</style>
