<script setup>
import { useStaffCalendarActions } from '@/features/staff/composables/useStaffCalendarActions.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useUiPreferencesStore } from '@/app/stores/interface/uiPreferencesStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import CalendarDatePicker from '@/shared/ui/date-picker/CalendarDatePicker.vue'
import BigCalendar from '@/shared/ui/date-picker/BigCalendar.vue'
import FilterCalendar from '@/shared/ui/date-picker/FilterCalendar.vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { useSearchTarget } from '@/shared/lib/composables/useSearchTarget.js'

const modalStore = useModalStore()
const authStore = useAuthStore()
const toastStore = useToastStore()
const preferences = useUiPreferencesStore()
const { taskStore, deleteTask, editTask, openAddTaskModal, openViewTaskModal } =
    useStaffCalendarActions()
useSearchTarget('task_id', () => taskStore.tasks, openViewTaskModal)
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()
const calendarSelection = ref({ dates: [], startDate: null, endDate: null })
const getSelectedDates = computed(() => calendarSelection.value.dates)

const filterCriteria = ref([])

const now = new Date()
const activeCalendarMonth = ref(new Date(now.getFullYear(), now.getMonth(), 1))

watch(activeCalendarMonth, (month) => {
    const months = []
    for (let offset = -3; offset <= 3; offset++) {
        const date = new Date(month.getFullYear(), month.getMonth() + offset, 1)
        months.push({ year: date.getFullYear(), month: date.getMonth() })
    }
    taskStore.ensureBirthdayMonths(months)
}, { immediate: true })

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

const isDatepickerOpen = computed(
    () => modalStore.isModalVisible && modalStore.modalContent === CalendarDatePicker
)

function updateFilter(newFilter) {
    filterCriteria.value = newFilter
}

function updateSelectedDates(dates, selection) {
    calendarSelection.value = { dates, ...selection }
}

const toggleDatePicker = () => {
    if (isDatepickerOpen.value) {
        modalStore.closeModal()
        return
    }
    modalStore.openModal('Календарь', CalendarDatePicker, {
        modalWidth: '480px',
        modalClass: 'calendar-picker-modal',
        get month() {
            return activeCalendarMonth.value
        },
        get tasks() {
            return taskStore.tasks
        },
        initialSelection: calendarSelection.value,
        onDatesSelected: updateSelectedDates,
        onResetDates: handleResetDates,
        onMonthChange: updateCalendarMonth,
        onClose: () => modalStore.closeModal()
    })
}

function handleResetDates() {
    calendarSelection.value = { dates: [], startDate: null, endDate: null }
}

function resetSelectedDates() {
    handleResetDates()
    updateCalendarMonth(new Date())
}

onBeforeUnmount(() => {
    if (isDatepickerOpen.value) modalStore.closeModal({ skipHistory: true })
})
</script>

<template>
    <main class="main f g24">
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
            :task-source="taskStore"
            :actor-id="Number(authStore.account?.id) || null"
            :fullscreen="modalStore.isFullScreen"
            :menu-open-right="modalStore.isMenuOpenRight"
            :datepicker-visible="isDatepickerOpen"
            :datepicker-enabled="preferences.isDatepickerToggle"
            :calendar-view-mode="preferences.calendarViewMode"
            :grid-size="preferences.calendarGridSize"
            @update:grid-size="preferences.setAndPersistSetting('calendarGridSize', $event)"
            @update:calendar-view-mode="
                preferences.setAndPersistSetting('calendarViewMode', $event)
            "
            @toggle-datepicker="toggleDatePicker"
            @notify="toastStore.addToast"
            @delete-task="deleteTask"
            @edit-task="editTask"
            @add-task="openAddTaskModal"
            @view-task="openViewTaskModal"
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

.big-calendar {
    grid-area: Bg;
    grid-row: span 2;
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
