<script setup>
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppTimePicker from '@/shared/ui/forms/fields/AppTimePicker.vue'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'

const props = defineProps({
    modelValue: {
        type: String,
        default: ''
    },
    placeholder: {
        type: String,
        default: 'Выберите дату и время'
    },
    showToday: {
        type: Boolean,
        default: false
    },
    dateOnly: {
        type: Boolean,
        default: false
    },
    absoluteMenu: {
        type: Boolean,
        default: true
    }
})
const emit = defineEmits(['update:modelValue'])

const isOpen = ref(false)
const step = ref('date')
const selectedDate = ref(null)
const selectedTime = ref('12:00')

const currentTime = ref('')
const todayDateFormatted = ref('')
const intervalId = ref(null)

const getCurrentTime = () => {
    return new Date().toLocaleTimeString('ru-RU', {
        hour: '2-digit',
        minute: '2-digit'
    })
}

const getTodayDateFormatted = () => {
    return new Date().toLocaleDateString('ru-RU', {
        weekday: 'long',
        day: 'numeric',
        month: 'long'
    })
}

const {
    currentDate,
    localizedDaysOfWeek,
    localizedMonths,
    currentMonthName,
    currentYear,
    dates,
    isToday,
    viewMode,
    years,
    yearsRangeTitle,
    selectMonth,
    selectYear,
    prevBtnAction,
    nextBtnAction,
    goToToday
} = useCalendarGrid()

const selectedDateLabel = computed(() => {
    if (!selectedDate.value) return ''
    return selectedDate.value.toLocaleDateString('ru-RU', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    })
})

const selectToday = () => {
    goToToday()
}

const selectDate = (dateObj) => {
    selectedDate.value = dateObj.date
    emitValue()
    if (props.dateOnly) {
        isOpen.value = false
        return
    }
    step.value = 'time'
}

const confirmTime = () => {
    emitValue()
    isOpen.value = false
}

watch(isOpen, (open) => {
    if (open) step.value = 'date'
})

const isSelected = (dateObj) => {
    return (
        selectedDate.value &&
        dateObj &&
        dateObj.date.toDateString() === selectedDate.value.toDateString()
    )
}

const parseDateValue = (value) => {
    if (props.dateOnly) {
        const datePart = String(value).slice(0, 10)
        const [year, month, day] = datePart.split('-').map(Number)
        if (!year || !month || !day) return null
        const parsed = new Date(year, month - 1, day)
        return Number.isNaN(parsed.getTime()) ? null : parsed
    }
    let normalized = String(value).replace(' ', 'T')
    if (normalized.length > 16) {
        normalized = normalized.substring(0, 16)
    }
    const parsed = new Date(normalized)
    return Number.isNaN(parsed.getTime()) ? null : parsed
}

const emitValue = () => {
    if (selectedDate.value) {
        const d = selectedDate.value
        const year = d.getFullYear()
        const month = String(d.getMonth() + 1).padStart(2, '0')
        const day = String(d.getDate()).padStart(2, '0')
        if (props.dateOnly) {
            emit('update:modelValue', `${year}-${month}-${day}`)
        } else {
            emit('update:modelValue', `${year}-${month}-${day}T${selectedTime.value}`)
        }
    } else {
        emit('update:modelValue', '')
    }
}

watch(selectedTime, () => {
    if (!props.dateOnly) emitValue()
})

watch(
    () => props.modelValue,
    (newVal) => {
        if (newVal) {
            const parsed = parseDateValue(newVal)
            if (parsed) {
                selectedDate.value = parsed
                currentDate.value = new Date(parsed)
                if (!props.dateOnly) {
                    const normalized = String(newVal).replace(' ', 'T')
                    const parts = normalized.split('T')
                    if (parts.length > 1) {
                        selectedTime.value = parts[1].substring(0, 5)
                    }
                }
            }
        } else {
            selectedDate.value = null
        }
    },
    { immediate: true }
)

onMounted(() => {
    if (props.showToday) {
        currentTime.value = getCurrentTime()
        todayDateFormatted.value = getTodayDateFormatted()
        intervalId.value = setInterval(() => {
            currentTime.value = getCurrentTime()
            todayDateFormatted.value = getTodayDateFormatted()
        }, 1000)
    }
})

onBeforeUnmount(() => {
    if (intervalId.value) {
        clearInterval(intervalId.value)
    }
})
</script>

<template>
    <AppDropdown
        v-model="isOpen"
        :absolute="absoluteMenu"
        :menu-class="dateOnly ? 'date-picker-menu scrollbar--hidden' : 'scrollbar--hidden'"
        class="date-picker-dropdown"
    >
        <template #header="{ isOpen }">
            <span
                class="dropdown__button f-s-16 w-100 f faic fjcsb"
                :class="{
                    active: isOpen,
                    'h-80': showToday,
                    'h-55': !showToday,
                    'date-only-trigger': dateOnly
                }"
            >
                <div class="task__date" v-if="showToday">
                    {{
                        selectedDate
                            ? 'Выбранная дата: ' +
                              selectedDate.toLocaleDateString('ru-RU', {
                                  weekday: 'long',
                                  day: 'numeric',
                                  month: 'long'
                              }) +
                              ' | Время: ' +
                              selectedTime
                            : placeholder
                    }}
                    | Сегодня: <span>{{ todayDateFormatted }}&nbsp;| Время: {{ currentTime }}</span>
                </div>
                <div class="task__date" v-else-if="dateOnly">
                    {{
                        selectedDate
                            ? selectedDate.toLocaleDateString('ru-RU', {
                                  day: '2-digit',
                                  month: '2-digit',
                                  year: 'numeric'
                              })
                            : placeholder
                    }}
                </div>
                <div class="task__date" v-else>
                    {{
                        selectedDate
                            ? selectedDate.toLocaleDateString('ru-RU', {
                                  weekday: 'long',
                                  day: 'numeric',
                                  month: 'long',
                                  year: 'numeric'
                              }) +
                              ' | Время: ' +
                              selectedTime
                            : placeholder
                    }}
                </div>
                <AppIcon
                    name="arrow-down"
                    :style="{
                        transform: isOpen ? 'scaleY(-1)' : 'none',
                        transition: 'transform var(--app-transition-speed, 0.3s)'
                    }"
                />
            </span>
        </template>

        <div class="f fdc g24">
            <CalendarPickerPanel
                v-if="dateOnly || step === 'date'"
                :current-date="currentDate"
                :view-mode="viewMode"
                :current-month-name="currentMonthName"
                :current-year="currentYear"
                :years-range-title="yearsRangeTitle"
                :localized-months="localizedMonths"
                :localized-days-of-week="localizedDaysOfWeek"
                :dates="dates"
                :years="years"
                :is-selected="isSelected"
                :is-today="isToday"
                @update:view-mode="viewMode = $event"
                @select-date="selectDate"
                @select-today="selectToday"
                @select-month="selectMonth"
                @select-year="selectYear"
                @previous="prevBtnAction"
                @next="nextBtnAction"
            />

            <div v-else class="date-picker-time-step f fdc g12">
                <div class="f faic fjcsb g12">
                    <AppButton
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="step = 'date'"
                    >
                        Назад
                    </AppButton>
                    <span class="date-picker-time-step__date">{{ selectedDateLabel }}</span>
                </div>
                <div class="date-picker-time-step__picker f fdc g12">
                    <span class="f faic">Время</span>
                    <AppTimePicker v-model="selectedTime" />
                </div>
                <div class="f fjcc">
                    <AppButton type="button" variant="primary" size="sm" @click="confirmTime">
                        Готово
                    </AppButton>
                </div>
            </div>
        </div>
    </AppDropdown>
</template>
