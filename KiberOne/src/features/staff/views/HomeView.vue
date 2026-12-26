<script setup>
import { useStaffCalendarActions } from '@/features/staff/composables/useStaffCalendarActions.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import CalendarDatePicker from '@/shared/ui/date-picker/CalendarDatePicker.vue'
import BigCalendar from '@/shared/ui/date-picker/BigCalendar.vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { ref, computed, reactive, watch, onMounted, onBeforeUnmount } from 'vue'
import { useSearchTarget } from '@/shared/lib/composables/useSearchTarget.js'

const modalStore = useModalStore()
const authStore = useAuthStore()
const toastStore = useToastStore()
const preferences = useUiPreferencesStore()
const { taskStore, deleteTask, editTask, openAddTaskModal, openViewTaskModal } =
    useStaffCalendarActions()
useSearchTarget('task_id', () => taskStore.tasks, openViewTaskModal)
const quickActions = useQuickActionsStore()
const calendarSelection = ref({ dates: [], startDate: null, endDate: null })
const getSelectedDates = computed(() => calendarSelection.value.dates)

const filterCriteria = ref([])

const now = new Date()
const activeCalendarMonth = ref(new Date(now.getFullYear(), now.getMonth(), 1))
const initialMonth = activeCalendarMonth.value.getTime()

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

const calendarFilterItems = ['Дни рождения', 'Задачи', 'Заметки']
const calendarFilterIcons = ['birthday', 'task', 'note']
const calendarFilterMapping = {
    'Дни рождения': 'happy',
    'Задачи': 'task',
    'Заметки': 'note'
}
const calendarFilterChecked = reactive({})

const applyCalendarFilter = () => {
    updateFilter(
        Object.keys(calendarFilterChecked)
            .filter(item => calendarFilterChecked[item])
            .map(item => calendarFilterMapping[item])
    )
}

const toggleCalendarFilter = (item) => {
    calendarFilterChecked[item] = !calendarFilterChecked[item]
    applyCalendarFilter()
}

calendarFilterItems.forEach(item => { calendarFilterChecked[item] = true })
applyCalendarFilter()

function registerCalendarActions() {
    quickActions.registerAction({
        id: 'home-add-task',
        label: 'Добавить мероприятие',
        icon: 'plus',
        order: 0,
        action: () => {
            const today = new Date()
            const date = getSelectedDates.value[0] || today
            openAddTaskModal(date, today.getHours())
        }
    })
    quickActions.registerAction({
        id: 'home-date-picker',
        label: 'Выбрать дату',
        icon: 'calendar',
        order: 5,
        action: toggleDatePicker
    })
    quickActions.registerAction({
        id: 'home-reset-dates',
        label: 'Сбросить выбранные даты',
        icon: 'reset-icon',
        order: 10,
        hidden: !getSelectedDates.value.length && activeCalendarMonth.value.getTime() === initialMonth,
        action: resetSelectedDates
    })
    quickActions.registerAction({
        id: 'home-calendar-filter',
        label: 'Фильтры календаря',
        icon: 'filter',
        order: 20,
        hidden: taskStore.isLoading || Boolean(taskStore.loadError),
        children: () => calendarFilterItems.map((item, index) => ({
            label: item,
            icon: calendarFilterChecked[item] ? 'check' : calendarFilterIcons[index],
            action: () => toggleCalendarFilter(item)
        }))
    })
}

onMounted(registerCalendarActions)
watch(
    [getSelectedDates, activeCalendarMonth, () => taskStore.isLoading, () => taskStore.loadError],
    registerCalendarActions
)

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
    quickActions.unregisterAction('home-add-task')
    quickActions.unregisterAction('home-date-picker')
    quickActions.unregisterAction('home-reset-dates')
    quickActions.unregisterAction('home-calendar-filter')
})
</script>

<template>
    <main class="main f g24">
        <BigCalendar
            :task-source="taskStore"
            :actor-id="Number(authStore.account?.id) || null"
            :fullscreen="modalStore.isFullScreen"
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
</style>
