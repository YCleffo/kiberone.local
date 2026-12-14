<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'

const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()

const searchQuery = ref('')
const attendanceSortColumn = ref('date')
const attendanceSortDirection = ref('desc')

const options = computed(() => {
    return attendanceStore.trainers.map((trainer) => {
        const fullName = [trainer.first_name, trainer.last_name].filter(Boolean).join(' ').trim()
        const label = trainer.name || fullName || trainer.title || `Тренажер ${trainer.id}`
        const value = trainer.value ?? trainer.id ?? trainer.name ?? label

        return {
            label,
            value
        }
    })
})

const getTrainerLabel = (value) => {
    const found = options.value.find(
        (opt) => String(opt.value || '').trim() === String(value || '').trim()
    )
    return found ? found.label : value || '---'
}

const isSameTrainer = (left, right) => String(left ?? '').trim() === String(right ?? '').trim()

const typingRecordFields = [
    'typing_time',
    'typing_typed',
    'typed_word',
    'typing_speed',
    'typing_accuracy'
]

const hasTypingValue = (value) =>
    value !== null && value !== undefined && value.toString().trim() !== ''

const hasTypingRecordValue = (record) =>
    typingRecordFields.some((field) => hasTypingValue(record?.[field]))

const normalizeTypingRecord = (record = {}) => ({
    id: record.id ?? null,
    selected_trainer: record.selected_trainer ?? '',
    typing_time: record.typing_time ?? '',
    typing_typed: record.typing_typed ?? '',
    typed_word: record.typed_word ?? '',
    typing_speed: record.typing_speed ?? '',
    typing_accuracy: record.typing_accuracy ?? ''
})

const getAttendanceDayKey = (attendance) =>
    [attendance.student_id || attendance.user_id, attendance.lesson_id ?? '', attendance.starts_at ?? attendance.date ?? ''].join(':')

const getTypingRowsForAttendance = (attendance) => {
    const typingRecords = Array.isArray(attendance.typingRecords)
        ? attendance.typingRecords.map(normalizeTypingRecord)
        : []

    if (typingRecords.length > 0) {
        return typingRecords.map((record) => ({
            ...attendance,
            ...record,
            typingRecords,
            rowKey: `${getAttendanceDayKey(attendance)}:${record.id ?? record.selected_trainer}`
        }))
    }

    return [
        {
            ...attendance,
            rowKey: `${getAttendanceDayKey(attendance)}:attendance`
        }
    ]
}

const formatDate = (dateStr) => {
    if (!dateStr) return '---'
    const date = new Date(dateStr)
    return date.toLocaleDateString('ru-RU', {
        weekday: 'short',
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    })
}

const sortAttendanceBy = (column) => {
    if (attendanceSortColumn.value === column) {
        attendanceSortDirection.value = attendanceSortDirection.value === 'asc' ? 'desc' : 'asc'
    } else {
        attendanceSortColumn.value = column
        attendanceSortDirection.value = 'asc'
    }
}

const studentAttendanceDays = computed(() => {
    if (!studentDirectoryStore.currentStudent) return []

    const byDay = new Map()
    attendanceStore.attendance
        .filter((att) => Number(att.student_id ?? att.user_id) === Number(studentDirectoryStore.currentStudent.id))
        .forEach((attendance) => {
            const key = getAttendanceDayKey(attendance)
            if (!byDay.has(key)) {
                byDay.set(key, attendance)
            }
        })

    return Array.from(byDay.values())
})

const studentTypingRows = computed(() => {
    if (!studentDirectoryStore.currentStudent) return []

    return studentAttendanceDays.value.flatMap(getTypingRowsForAttendance)
})

const filteredAttendance = computed(() => {
    let data = [...studentTypingRows.value]

    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase()
        data = data.filter(
            (att) =>
                (att.typed_word || '').toLowerCase().includes(q) ||
                getTrainerLabel(att.selected_trainer).toLowerCase().includes(q)
        )
    }

    if (attendanceSortColumn.value) {
        const direction = attendanceSortDirection.value === 'asc' ? 1 : -1
        data.sort((a, b) => {
            let valA, valB
            switch (attendanceSortColumn.value) {
                case 'date':
                    valA = new Date(a.date)
                    valB = new Date(b.date)
                    break
                case 'present':
                    valA = a.present ? 1 : 0
                    valB = b.present ? 1 : 0
                    break
                case 'cyberon':
                case 'typing_time':
                case 'typing_typed':
                    valA = Number(a[attendanceSortColumn.value]) || 0
                    valB = Number(b[attendanceSortColumn.value]) || 0
                    break
                case 'typed_word':
                    valA = Number(a.typed_word) || 0
                    valB = Number(b.typed_word) || 0
                    break
                case 'speed':
                    valA = Number(a.typing_speed) || 0
                    valB = Number(b.typing_speed) || 0
                    break
                case 'accuracy':
                    valA = Number(a.typing_accuracy) || 0
                    valB = Number(b.typing_accuracy) || 0
                    break
                case 'trainerName':
                    valA = getTrainerLabel(a.selected_trainer)
                    valB = getTrainerLabel(b.selected_trainer)
                    break
                default:
                    valA = 0
                    valB = 0
            }
            if (valA < valB) return -1 * direction
            if (valA > valB) return 1 * direction
            return 0
        })
    }

    return data
})

const columnWidthsView = ref([
    '40px',
    '240px',
    '150px',
    '160px',
    '160px',
    '240px',
    '160px',
    '160px',
    '160px',
    '350px'
])
const gridColumnsView = computed(() =>
    columnWidthsView.value.map((w) => `minmax(${w}, 40px)`).join(' ')
)

watch(gridColumnsView, (newVal) => {
    document.documentElement.style.setProperty('--grid-columns', newVal)
})

const totalPresent = computed(() => studentAttendanceDays.value.filter((a) => a.present).length)
const totalAbsent = computed(() => studentAttendanceDays.value.filter((a) => !a.present).length)
const totalCyberon = computed(() =>
    studentAttendanceDays.value.reduce((sum, a) => sum + (Number(a.cyberon) || 0), 0)
)

const bestRecords = ref({})
const activeTab = ref('history')
const studentTabs = [
    { value: 'history', label: 'История посещений' },
    { value: 'charts', label: 'График динамики' },
    { value: 'records', label: 'Рекорды по времени' }
]
const selectedChartTrainer = ref('')
const trainerDropdownOpen = ref(false)
const durationDropdownOpen = ref(false)
const recordsTrainerDropdownOpen = ref(false)
const selectedChartDuration = ref('all')
const hoveredPoint = ref(null)

const selected_trainer_label = computed(() => {
    const found = options.value.find(
        (opt) => String(opt.value ?? '') === String(selectedChartTrainer.value ?? '')
    )
    return found ? found.label : 'Выберите тренажёр'
})

const selectedDurationLabel = computed(() => {
    if (selectedChartDuration.value === 'all') return 'Все'
    return selectedChartDuration.value + ' сек'
})

const selectTrainer = (value) => {
    selectedChartTrainer.value = value
    trainerDropdownOpen.value = false
}

const selectRecordsTrainer = (value) => {
    selectedChartTrainer.value = value
    recordsTrainerDropdownOpen.value = false
}

const selectDuration = (value) => {
    selectedChartDuration.value = value
    durationDropdownOpen.value = false
}

const chartWidth = 600
const chartHeight = 300
const padding = { top: 20, right: 30, bottom: 40, left: 50 }

watch(
    options,
    (newOpts) => {
        if (newOpts.length > 0 && !selectedChartTrainer.value) {
            selectedChartTrainer.value = newOpts[0].value
        }
    },
    { immediate: true }
)

const availableDurations = computed(() => {
    const durations = new Set()
    studentTypingRows.value.forEach((att) => {
        if (isSameTrainer(att.selected_trainer, selectedChartTrainer.value) && att.typing_time) {
            const time = String(att.typing_time || '').trim()
            if (time) {
                durations.add(time)
            }
        }
    })
    return Array.from(durations).sort((a, b) => parseInt(a) - parseInt(b))
})

const chartData = computed(() => {
    if (!studentTypingRows.value) return []
    return studentTypingRows.value
        .filter((att) => {
            const matchesTrainer = isSameTrainer(att.selected_trainer, selectedChartTrainer.value)
            if (!matchesTrainer) return false
            if (selectedChartDuration.value === 'all') return true
            return (
                String(att.typing_time || '').trim() ===
                String(selectedChartDuration.value || '').trim()
            )
        })
        .map((att) => ({
            date: new Date(att.date),
            dateStr: att.date,
            speed: parseFloat(att.typing_speed) || 0,
            accuracy: parseFloat(att.typing_accuracy) || 0
        }))
        .sort((a, b) => a.date - b.date)
})

const chartPoints = computed(() => {
    if (chartData.value.length === 0) return []
    const speeds = chartData.value.map((d) => d.speed)
    const maxVal = Math.max(...speeds, 100)
    const minVal = 0

    return chartData.value.map((d, index) => {
        const x =
            padding.left +
            (index / (chartData.value.length - 1 || 1)) *
            (chartWidth - padding.left - padding.right)
        const y =
            chartHeight -
            padding.bottom -
            ((d.speed - minVal) / (maxVal - minVal || 1)) *
            (chartHeight - padding.top - padding.bottom)
        return {
            x,
            y,
            speed: d.speed,
            accuracy: d.accuracy,
            dateStr: d.dateStr
        }
    })
})

const speedLinePath = computed(() => {
    return chartPoints.value.map((p, i) => (i === 0 ? 'M' : 'L') + p.x + ' ' + p.y).join(' ')
})

const speedAreaPath = computed(() => {
    if (chartPoints.value.length === 0) return ''
    return (
        speedLinePath.value +
        ` L ${chartPoints.value[chartPoints.value.length - 1].x} ${chartHeight - padding.bottom}` +
        ` L ${chartPoints.value[0].x} ${chartHeight - padding.bottom} Z`
    )
})

const yTicks = computed(() => {
    if (chartPoints.value.length === 0) return [0, 25, 50, 75, 100]
    const speeds = chartData.value.map((d) => d.speed)
    const maxVal = Math.max(...speeds, 100)
    const step = Math.ceil(maxVal / 4 / 10) * 10 || 25
    return [0, step, step * 2, step * 3, step * 4]
})

const getY = (val) => {
    const speeds = chartData.value.map((d) => d.speed)
    const maxVal = Math.max(...speeds, 100)
    const minVal = 0
    return (
        chartHeight -
        padding.bottom -
        ((val - minVal) / (maxVal - minVal)) * (chartHeight - padding.top - padding.bottom)
    )
}

const xLabels = computed(() => {
    if (chartPoints.value.length === 0) return []
    const len = chartPoints.value.length
    if (len === 1) {
        return [{ x: chartPoints.value[0].x, label: formatDateShort(chartPoints.value[0].dateStr) }]
    } else if (len <= 5) {
        return chartPoints.value.map((p) => ({ x: p.x, label: formatDateShort(p.dateStr) }))
    } else {
        return [
            { x: chartPoints.value[0].x, label: formatDateShort(chartPoints.value[0].dateStr) },
            {
                x: chartPoints.value[Math.floor(len / 2)].x,
                label: formatDateShort(chartPoints.value[Math.floor(len / 2)].dateStr)
            },
            {
                x: chartPoints.value[len - 1].x,
                label: formatDateShort(chartPoints.value[len - 1].dateStr)
            }
        ]
    }
})

const formatDateShort = (dateStr) => {
    if (!dateStr) return ''
    const date = new Date(dateStr)
    return date.toLocaleDateString('ru-RU', { month: 'short', day: 'numeric' })
}

const getStoreRecordForTrainer = (duration, field) => {
    const userId = studentDirectoryStore.currentStudent?.id
    const trainerId = selectedChartTrainer.value
    if (!userId || !trainerId) return '---'

    const trainerRecords = attendanceStore.records?.[userId]?.[trainerId]
    if (!trainerRecords) return '---'

    const record = trainerRecords[duration]
    if (!record) return '---'

    return record[field] ?? '---'
}

const readRecordFromStore = (userId, trainerId) => {
    return attendanceStore.records?.[userId]?.[trainerId] ?? null
}

const fetchRecordsForTrainer = async (trainerId, userId) => {
    if (!trainerId) return null
    await attendanceStore.fetchRecords(trainerId, userId)
    const rec = readRecordFromStore(userId, trainerId)
    return rec || null
}

const fetchAllTrainersRecords = async (userId) => {
    const map = {}
    for (const opt of options.value) {
        const rec = await fetchRecordsForTrainer(opt.value, userId)
        map[opt.value] = rec
    }
    bestRecords.value = map
}

const bestDayRecords = computed(() => {
    const rows = studentTypingRows.value.filter(hasTypingRecordValue)
    if (!rows.length) return null

    const bestEntry = rows.reduce((max, curr) => {
        if ((Number(curr.typing_speed) || 0) > (Number(max.typing_speed) || 0)) {
            return curr
        }
        return max
    }, rows[0])

    return bestEntry
})

const bestDaySpeed = computed(() => bestDayRecords.value?.typing_speed ?? null)
const bestDayTrainer = computed(() =>
    bestDayRecords.value ? getTrainerLabel(bestDayRecords.value.selected_trainer) : null
)
const bestDayTypedWord = computed(() => bestDayRecords.value?.typed_word ?? null)
const bestDayAccuracy = computed(() => bestDayRecords.value?.typing_accuracy ?? null)
const bestDayTime = computed(() => bestDayRecords.value?.typing_time ?? null)
const bestDayTyped = computed(() => bestDayRecords.value?.typing_typed ?? null)

onMounted(async () => {
    document.documentElement.style.setProperty('--grid-columns-view', gridColumnsView.value)
    await attendanceStore.loadAttendance()
    await attendanceStore.loadTrainers()
    const userId = studentDirectoryStore.currentStudent?.id
    if (userId) {
        await fetchAllTrainersRecords(userId)
    }
})
</script>

<template>
    <div class="student-profile-container f fdc">
        <AppTabs v-model="activeTab" :items="studentTabs" class="student-tabs f g24" />

        <div v-if="activeTab === 'history'" class="table__stock scroll">
            <div class="table__stock__row header" :style="{ gridTemplateColumns: gridColumnsView }">
                <div class="table__stock__cell">№</div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('date')">
                    Дата
                    <span v-if="attendanceSortColumn === 'date'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('present')">
                    Присутствовал
                    <span v-if="attendanceSortColumn === 'present'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('cyberon')">
                    Кибероны
                    <span v-if="attendanceSortColumn === 'cyberon'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('typed_word')">
                    Слов
                    <span v-if="attendanceSortColumn === 'typed_word'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('speed')">
                    Скорость
                    <span v-if="attendanceSortColumn === 'speed'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('accuracy')">
                    Точность
                    <span v-if="attendanceSortColumn === 'accuracy'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('typing_time')">
                    Время
                    <span v-if="attendanceSortColumn === 'typing_time'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('typing_typed')">
                    Символы
                    <span v-if="attendanceSortColumn === 'typing_typed'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
                <div class="table__stock__cell pointer" @click="sortAttendanceBy('trainerName')">
                    Тренажёр
                    <span v-if="attendanceSortColumn === 'trainerName'">{{
                        attendanceSortDirection === 'asc' ? '▲' : '▼'
                        }}</span>
                </div>
            </div>

            <div v-for="(att, idx) in filteredAttendance" :key="att.rowKey || idx" class="table__stock__row"
                :class="{ 'absent-row': !att.present }" :style="{ gridTemplateColumns: gridColumnsView }">
                <div class="table__stock__cell">{{ idx + 1 }}</div>
                <div class="table__stock__cell">{{ formatDate(att.date) }}</div>
                <div class="table__stock__cell">
                    <AppBadge :variant="att.present ? 'success' : 'danger'" size="sm">
                        {{ att.present ? 'Был' : 'Не был' }}
                    </AppBadge>
                </div>
                <div class="table__stock__cell">{{ att.cyberon || '---' }}</div>
                <div class="table__stock__cell">{{ att.typed_word || '---' }}</div>
                <div class="table__stock__cell">{{ att.typing_speed || '---' }}</div>
                <div class="table__stock__cell">{{ att.typing_accuracy || '---' }}</div>
                <div class="table__stock__cell">{{ att.typing_time || '---' }}</div>
                <div class="table__stock__cell">{{ att.typing_typed || '---' }}</div>
                <div class="table__stock__cell">{{ getTrainerLabel(att.selected_trainer) }}</div>
            </div>

            <div v-if="filteredAttendance.length === 0" class="table__stock__row"
                :style="{ gridTemplateColumns: gridColumnsView }">
                <div class="table__stock__cell all__colums__grid no-shadow">Нет посещений</div>
            </div>

            <div v-else class="table__stock__row summary" :style="{ gridTemplateColumns: gridColumnsView }">
                <div class="table__stock__cell" />
                <div class="table__stock__cell">Итого</div>
                <div class="table__stock__cell">
                    <AppBadge variant="success" size="sm">Был {{ totalPresent }}</AppBadge>
                    <AppBadge variant="danger" size="sm">Не был {{ totalAbsent }}</AppBadge>
                </div>
                <div class="table__stock__cell">{{ totalCyberon }}</div>
                <div class="table__stock__cell">{{ bestDayTypedWord ?? '—' }}</div>
                <div class="table__stock__cell">
                    {{ bestDaySpeed ? bestDaySpeed + ' (' + bestDayTrainer + ')' : '—' }}
                </div>
                <div class="table__stock__cell">{{ bestDayAccuracy ?? '—' }}</div>
                <div class="table__stock__cell">{{ bestDayTime ?? '—' }}</div>
                <div class="table__stock__cell">{{ bestDayTyped ?? '—' }}</div>
                <div class="table__stock__cell">
                    Рекорд:
                    {{ bestDaySpeed ? bestDaySpeed + ' зн/мин (' + bestDayTrainer + ')' : '—' }}
                </div>
            </div>
        </div>

        <div v-else-if="activeTab === 'charts'" class="charts-tab f fdc falis">
            <div class="chart-controls f g24 faic mb20">
                <div class="control-item f fdc g6">
                    <label class="control-label">Тренажёр</label>
                    <AppDropdown v-model="trainerDropdownOpen" :label="selected_trainer_label"
                        menu-class="chart-select-menu">
                        <AppButton v-for="opt in options" :key="opt.value"
                            class="dropdown__menu__iteam__white w-100"
                            :class="{ active: isSameTrainer(selectedChartTrainer, opt.value) }"
                            @click.stop="selectTrainer(opt.value)">
                            {{ opt.label }}
                        </AppButton>
                    </AppDropdown>
                </div>
                <div class="control-item f fdc g6">
                    <label class="control-label">Длительность</label>
                    <AppDropdown v-model="durationDropdownOpen" :label="selectedDurationLabel"
                        menu-class="chart-select-menu">
                        <AppButton class="dropdown__menu__iteam__white w-100"
                            :class="{ active: selectedChartDuration === 'all' }" @click.stop="selectDuration('all')">
                            Все
                        </AppButton>
                        <AppButton v-for="dur in availableDurations" :key="dur"
                            class="dropdown__menu__iteam__white w-100"
                            :class="{ active: selectedChartDuration === dur }" @click.stop="selectDuration(dur)">
                            {{ dur }} сек
                        </AppButton>
                    </AppDropdown>
                </div>
            </div>

            <div class="chart-wrapper relative f faic fjcc">
                <AppEmptyState
                    v-if="chartData.length === 0"
                    title="Для выбранного периода нет результатов."
                    class="no-data-msg"
                />
                <div v-else class="svg-container">
                    <svg :viewBox="`0 0 ${chartWidth} ${chartHeight}`" class="progress-svg">
                        <defs>
                            <linearGradient id="speed-grad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="var(--student-chart-line)" stop-opacity="0.4" />
                                <stop offset="100%" stop-color="var(--student-chart-line)" stop-opacity="0.0" />
                            </linearGradient>
                        </defs>

                        <line v-for="tick in yTicks" :key="tick" :x1="padding.left" :y1="getY(tick)"
                            :x2="chartWidth - padding.right" :y2="getY(tick)" stroke="var(--student-chart-grid)"
                            stroke-dasharray="4,4" />

                        <line :x1="padding.left" :y1="chartHeight - padding.bottom" :x2="chartWidth - padding.right"
                            :y2="chartHeight - padding.bottom" stroke="var(--student-chart-axis)" stroke-width="2" />
                        <line :x1="padding.left" :y1="padding.top" :x2="padding.left" :y2="chartHeight - padding.bottom"
                            stroke="var(--student-chart-axis)" stroke-width="2" />

                        <path :d="speedAreaPath" fill="url(#speed-grad)" />
                        <path :d="speedLinePath" fill="none" stroke="var(--student-chart-line)" stroke-width="3" />

                        <circle v-for="(p, i) in chartPoints" :key="i" :cx="p.x" :cy="p.y" r="5"
                            fill="var(--student-chart-line)" stroke="var(--white)" stroke-width="2" class="chart-dot"
                            @mouseover="hoveredPoint = p" @mouseleave="hoveredPoint = null" />

                        <text v-for="tick in yTicks" :key="tick" :x="padding.left - 10" :y="getY(tick) + 4"
                            text-anchor="end" fill="var(--student-chart-text)" font-size="12">
                            {{ tick }}
                        </text>

                        <text v-for="(p, i) in xLabels" :key="i" :x="p.x" :y="chartHeight - padding.bottom + 20"
                            text-anchor="middle" fill="var(--student-chart-text)" font-size="10">
                            {{ p.label }}
                        </text>
                    </svg>

                    <div v-if="hoveredPoint" class="chart-tooltip"
                        :style="{ left: hoveredPoint.x + 'px', top: hoveredPoint.y - 65 + 'px' }">
                        <div class="tooltip-date">{{ formatDateShort(hoveredPoint.dateStr) }}</div>
                        <div class="tooltip-val speed">
                            Скорость: {{ hoveredPoint.speed }} зн/мин
                        </div>
                        <div class="tooltip-val acc">Точность: {{ hoveredPoint.accuracy }}%</div>
                    </div>
                </div>
            </div>
        </div>

        <div v-else-if="activeTab === 'records'" class="records-tab f fdc falis">
            <div class="chart-controls f g24 faic mb20">
                <div class="control-item f fdc g6">
                    <label class="control-label">Тренажёр</label>
                    <AppDropdown v-model="recordsTrainerDropdownOpen" :label="selected_trainer_label"
                        menu-class="chart-select-menu">
                        <AppButton v-for="opt in options" :key="opt.value"
                            class="dropdown__menu__iteam__white w-100"
                            :class="{ active: isSameTrainer(selectedChartTrainer, opt.value) }"
                            @click.stop="selectRecordsTrainer(opt.value)">
                            {{ opt.label }}
                        </AppButton>
                    </AppDropdown>
                </div>
            </div>

            <div class="records-grid g24">
                <div class="record-card all-time-card f fdc g12">
                    <h4 class="card-title">Общий рекорд (Всё время)</h4>
                    <div class="card-metrics f fdc g6">
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. скорость:</span>
                            <span class="metric-value highlighted">{{ getStoreRecordForTrainer('all', 'typing_speed') }}
                                зн/мин</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. точность:</span>
                            <span class="metric-value">{{ getStoreRecordForTrainer('all', 'typing_accuracy') }}%</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. набрано символов:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer('all', 'typing_typed')
                                }}</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. слов:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer('all', 'typed_word')
                                }}</span>
                        </div>
                    </div>
                </div>

                <div v-for="dur in availableDurations" :key="dur" class="record-card f fdc g12">
                    <h4 class="card-title">Рекорд на {{ dur }} секунд</h4>
                    <div class="card-metrics f fdc g6">
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. скорость:</span>
                            <span class="metric-value highlighted">{{ getStoreRecordForTrainer(dur, 'typing_speed') }}
                                зн/мин</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. точность:</span>
                            <span class="metric-value">{{ getStoreRecordForTrainer(dur, 'typing_accuracy') }}%</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. набрано символов:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer(dur, 'typing_typed')
                                }}</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. слов:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer(dur, 'typed_word')
                                }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<style scoped>
.student-profile-container {
    width: 100%;
    --student-chart-line: var(--main-color);
    --student-chart-grid: var(--blue__white-mutted-2);
    --student-chart-axis: var(--blue__white-mutted-7);
    --student-chart-text: var(--blue__white-mutted-7);
    --student-chart-surface: var(--black-mutted-1);
    --student-chart-hover: var(--white-mutted-1);
    --student-chart-active: var(--white-mutted-3);
    --student-chart-accent-soft: var(--main-color-mutted-1);
    --student-chart-accent-shadow: var(--main-color-mutted-3);
    --student-chart-muted-text: var(--white-mutted-5);
}

.student-tabs {
    margin-bottom: 24px;
    padding-bottom: var(--padding-12);
}

.tab-link {
    background: none;
    padding: var(--padding-12) var(--padding-12);
    font-size: 15px;
    font-weight: 600;
    color: var(--blue__white);
    cursor: pointer;
    border-radius: 8px;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

.tab-link:hover {
    background: var(--student-chart-accent-soft);
}

.tab-link.active {
    background: var(--main-color);
    color: var(--white);
}

.charts-tab,
.records-tab {
    background: var(--surface-primary);
    border-radius: 16px;
    padding: var(--padding-24);
    text-align: left;
}

.chart-controls {
    margin-bottom: 20px;
    width: 100%;
}

.control-label {
    font-size: 13px;
    color: var(--blue__white);
    font-weight: 500;
}

:deep(.chart-select-menu) {
    min-width: 180px;
}

:deep(.chart-select-menu .dropdown__menu__iteam__white) {
    background-color: var(--transparent);
    color: var(--white);
    padding: var(--padding-6) var(--padding-12);
    border-radius: 8px;
    text-align: left;
    font-size: 14px;
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

:deep(.chart-select-menu .dropdown__menu__iteam__white:hover) {
    background-color: var(--student-chart-hover);
}

:deep(.chart-select-menu .dropdown__menu__iteam__white.active) {
    background-color: var(--student-chart-active);
    font-weight: 600;
}

.chart-wrapper {
    width: 100%;
    background: var(--student-chart-surface);
    border-radius: var(--border-radius-12);
    padding: var(--padding-24);
    min-height: 340px;
}

.svg-container {
    position: relative;
    width: 100%;
}

.progress-svg {
    width: 100%;
    overflow: visible;
}

.chart-dot {
    cursor: pointer;
    transition:
        r var(--app-transition-speed) var(--motion-ease-standard),
        fill-opacity var(--app-transition-speed) var(--motion-ease-standard);
}

.chart-dot:hover {
    r: 8;
}

.chart-tooltip {
    position: absolute;
    background: var(--main-color);
    color: var(--white);
    padding: var(--padding-6) var(--padding-12);
    border-radius: 8px;
    font-size: 12px;
    pointer-events: none;
    z-index: 100;
    transform: translateX(-50%);
    transition:
        left var(--app-transition-speed) var(--motion-ease-standard),
        top var(--app-transition-speed) var(--motion-ease-standard);
    box-shadow: 0 0 0 1px var(--student-chart-active) inset;
}

.tooltip-date {
    font-weight: bold;
    margin-bottom: 4px;
    padding-bottom: var(--padding-6);
}

.tooltip-val.speed {
    color: var(--white);
}

.tooltip-val.acc {
    color: var(--white);
}

.no-data-msg {
    color: var(--blue__white);
    font-size: 16px;
    font-weight: 500;
}

.records-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    width: 100%;
}

.record-card {
    background: var(--student-chart-surface);
    border-radius: var(--border-radius-12);
    padding: var(--padding-12);
    box-shadow: 0 0 0 1px var(--student-chart-accent-soft) inset;
}

.record-card.all-time-card {
    box-shadow: 0 0 0 2px var(--student-chart-accent-shadow) inset;
    background: var(--student-chart-accent-soft);
}

.card-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--blue__white);
    margin: 0;
    padding-bottom: var(--padding-6);
}

.metric-row {
    font-size: 13px;
}

.metric-label {
    color: var(--student-chart-muted-text);
}

.metric-value {
    font-weight: 600;
    color: var(--blue__white);
}

.metric-value.highlighted {
    color: var(--student-chart-line);
}

.table__stock {
    max-height: 100%;
    min-height: 0;
    width: 100%;
    display: grid;
}

.table__stock__row {
    display: grid;
    grid-template-columns: var(--grid-columns-view, minmax(0, 1fr));
    min-width: max-content;
}

.table__stock__row.summary .table__stock__cell {
    font-weight: 600;
}

.table__stock__row.summary {
    position: sticky;
    background-color: var(--surface-primary);
    bottom: 0;
}

.table__stock__row:nth-child(1) .table__stock__cell:nth-last-child(1) span,
.table__stock__row:nth-child(1) .table__stock__cell:nth-last-child(2) span,
.table__stock__row:nth-child(1) .table__stock__cell:nth-last-child(3) span,
.table__stock__row:nth-child(1) .table__stock__cell:nth-child(1) span {
    display: inline;
}

.table__stock__row .table__stock__cell:nth-last-child(1) {
    text-align: center;
}

.table__stock__row .table__stock__cell:nth-last-child(2) {
    text-align: center;
}

@media all and (max-width: 768px) {
    .table__stock__row .table__stock__cell:nth-child(2) {
        position: static;
    }
}
</style>
