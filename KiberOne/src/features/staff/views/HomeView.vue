<script setup>
import CalendarDatePicker from '@/shared/ui/date-picker/CalendarDatePicker.vue'
import BigCalendar from '@/shared/ui/date-picker/BigCalendar.vue'
import FilterCalendar from '@/shared/ui/date-picker/FilterCalendar.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { ref, computed } from 'vue'

const modalStore = useModalStore()
modalStore.loadStateFromLocalStorage()
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()
const getSelectedDates = ref([])
const calendarDatePickerRef = ref(null)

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

const isDatepickerOpen = computed(() => modalStore.isDatepickerOpen)

function updateFilter(newFilter) {
    filterCriteria.value = newFilter
}

function updateSelectedDates(dates) {
    getSelectedDates.value = dates
}

const closeDatePicker = () => {
    modalStore.toggleSetting('isDatepickerOpen')
}

function handleResetDates() {
    getSelectedDates.value = []
}

function resetSelectedDates() {
    if (calendarDatePickerRef.value?.resetSelection) {
        calendarDatePickerRef.value.resetSelection()
    } else {
        handleResetDates()
    }
}
</script>

<template>
    <main class="main f g24">
        <Transition name="k-fade">
            <div
                v-show="isDatepickerOpen"
                class="datepicker-backdrop"
                @click="closeDatePicker"
            ></div>
        </Transition>
        <Transition name="k-modal">
            <div
                v-show="isDatepickerOpen"
                :class="[
                    'left__side f fdc g12 scrollbar scrollbar--hidden',
                    { open: isDatepickerOpen },
                    { full__screen: modalStore.isFullScreen }
                ]"
            >
                <div v-show="isDatepickerOpen" class="left__side__head f faic fjcsb">
                    <span class="left__side__title">Календарь</span>
                    <AppButton
                        class="left__side__close-btn f faic fjcc pointer"
                        aria-label="Закрыть календарь"
                        title="Закрыть календарь"
                        hint-u="Закрыть календарь"
                        @click="closeDatePicker"
                    >
                        <AppIcon name="cross" size="20" color="var(--white)" />
                    </AppButton>
                </div>
                <CalendarDatePicker
                    ref="calendarDatePickerRef"
                    :month="activeCalendarMonth"
                    @datesSelected="updateSelectedDates"
                    @reset-dates="handleResetDates"
                    @month-change="updateCalendarMonth"
                    class="calendar-date-picker"
                />
            </div>
        </Transition>
        <Teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
            <AppButton
                class="floating-action-btn calendar-reset-dates-btn f faic fjcc pointer"
                aria-label="Сбросить выбранные даты"
                title="Сбросить выбранные даты"
                hint-u="Сбросить выбранные даты"
                @click="resetSelectedDates"
            >
                <AppIcon name="reset-icon" size="24" color="var(--white)" />
            </AppButton>
            <FilterCalendar @updateFilter="updateFilter" />
        </Teleport>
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

.datepicker-backdrop {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 10000001;
    background: var(--black-solid-mutted-6);
}

.left__side {
    background-color: var(--surface-primary);
    overflow: auto;
    align-items: center;
    position: fixed;
    z-index: 10000002;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
    width: min(480px, calc(100dvw / var(--ui-scale, 1) - 24px)) !important;
    max-width: none !important;
    height: auto !important;
    max-height: calc(100dvh / var(--ui-scale, 1) - 24px);
    min-height: 0;
    flex: none;
    box-shadow: 0 18px 48px var(--black-solid-mutted-3);
}

.left__side.open.full__screen {
    z-index: 10000002;
}

.left__side.k-modal-enter-active,
.left__side.k-modal-leave-active {
    transition:
        opacity var(--motion-duration-medium, 220ms) var(--motion-ease-standard, ease),
        transform var(--motion-duration-medium, 220ms) var(--motion-ease-standard, ease);
}

.left__side.k-modal-enter-from,
.left__side.k-modal-leave-to {
    opacity: 0;
    transform: translate(-50%, -50%) scale(0.96);
}

.left__side__head {
    position: sticky;
    top: 0;
    z-index: 5;
    width: 100%;
    padding-bottom: var(--padding-6);
    background-color: var(--surface-primary);
}

.left__side__title {
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--interactive-color);
}

.left__side__close-btn {
    width: 36px;
    height: 36px;
    min-width: 36px;
    padding: 0 !important;
    border-radius: 100%;
    background-color: var(--interactive-color);
    color: var(--white);
}

@media (max-width: 1440px) {
    .main {
        gap: var(--gap-12);
    }

    .scrollbar {
        height: 100%;
        min-height: 0;
    }
}

@media (max-width: 1040px) {
    .main {
        width: 100%;
        min-width: 0;
        padding: 0;
        border-radius: 0 0 var(--ui-radius) var(--ui-radius);
    }

    .left__side.open {
        gap: var(--gap-6);
    }
}

@media (max-width: 768px) {
    .main {
        width: 100%;
        min-width: 0;
        padding: 0;
        border-radius: var(--ui-radius);
    }
}

@media (max-width: 420px) {
    .main {
        border-radius: 0 0 var(--ui-radius) var(--ui-radius);
        width: 100%;
        min-width: 0;
        padding: 0;
    }
}
</style>
