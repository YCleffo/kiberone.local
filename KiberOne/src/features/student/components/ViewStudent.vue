<script setup>
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import { ref, onMounted, computed, watch } from 'vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import TempPasswordModal from '@/features/staff/components/TempPasswordModal.vue'
import LoginLinkModal from '@/features/staff/components/LoginLinkModal.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { isAdminRole } from '@/features/auth/lib/roleLabels.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'

const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()
const authStore = useAuthStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()

const currentStudent = computed(() => studentDirectoryStore.currentStudent)
const currentStudentName = computed(() => {
    const student = currentStudent.value
    return (
        `${student?.first_name || ''} ${student?.last_name || ''}`.trim() ||
        `ID: ${student?.id || ''}`
    )
})
const currentStudentIsPlaceholder = computed(() => isPlaceholderEmail(currentStudent.value?.email))
const canIssueTemporaryPassword = computed(
    () => authStore.account?.actor_type === 'staff' && isAdminRole(authStore.account?.role)
)
const canGenerateLoginLink = computed(
    () => authStore.account?.actor_type === 'staff' && authStore.account?.isSuperAdmin === true
)
const isIssuingPassword = ref(false)
const isGeneratingLoginLink = ref(false)

const generateLoginLink = async () => {
    const student = currentStudent.value
    if (!student?.id || !canGenerateLoginLink.value || isGeneratingLoginLink.value) return
    isGeneratingLoginLink.value = true
    try {
        const response = await api.post(
            apiConfig.studentLoginLink,
            { student_id: student.id },
            { suppressErrorModal: true }
        )
        const responseData = response.data || {}
        const payload =
            responseData.data && typeof responseData.data === 'object'
                ? responseData.data
                : responseData
        if (responseData.success && payload.url) {
            modalStore.openModal('Ссылка для входа', LoginLinkModal, {
                studentName: currentStudentName.value,
                url: payload.url,
                expiresAt: payload.expires_at || ''
            })
            return
        }
        errorModalStore.openErrorModal(
            responseData?.error?.message ||
                responseData?.message ||
                'Не удалось создать ссылку для входа.'
        )
    } catch (error) {
        errorModalStore.openErrorModal(
            error?._normalizedMessage ||
                error?.response?.data?.error?.message ||
                error?.response?.data?.message ||
                'Не удалось создать ссылку для входа.'
        )
    } finally {
        isGeneratingLoginLink.value = false
    }
}

const executeIssueTemporaryPassword = async () => {
    const student = currentStudent.value
    if (!student?.id) return
    try {
        const response = await api.post(apiConfig.resetAccountPassword, {
            id: student.id,
            actor_type: 'student'
        })
        const responseData = response.data || {}
        const payload =
            responseData.data && typeof responseData.data === 'object'
                ? responseData.data
                : responseData
        if (responseData.success) {
            const tempPassword = payload.tempPassword || responseData.tempPassword
            if (!tempPassword) {
                errorModalStore.openErrorModal('Не удалось сбросить пароль.')
                return
            }
            const login =
                payload.login ||
                payload.email ||
                responseData.login ||
                responseData.email ||
                student.email ||
                ''
            const placeholderEmail = Boolean(
                payload.placeholderEmail ??
                responseData.placeholderEmail ??
                isPlaceholderEmail(login)
            )
            modalStore.openModal('Временный пароль', TempPasswordModal, {
                studentName: currentStudentName.value,
                login,
                tempPassword,
                emailed: Boolean(payload.emailed ?? responseData.emailed),
                mustChangePassword: Boolean(
                    payload.mustChangePassword ?? responseData.mustChangePassword ?? true
                ),
                placeholderEmail,
                message: payload.message || responseData.message || ''
            })
            return
        }
        errorModalStore.openErrorModal(
            responseData?.error?.message || responseData?.message || 'Не удалось сбросить пароль.'
        )
    } catch (error) {
        errorModalStore.openErrorModal(
            error?._normalizedMessage ||
                error?.response?.data?.error?.message ||
                error?.response?.data?.message ||
                'Ошибка при сбросе пароля.'
        )
    }
}

const issueTemporaryPassword = async () => {
    if (!currentStudent.value?.id || isIssuingPassword.value) return
    await confirmAction({
        message: `Выдать временный пароль ученику ${currentStudentName.value}? Все текущие сессии будут завершены, при входе ученик должен будет сменить временный пароль.`,
        action: async () => {
            if (isIssuingPassword.value) return
            isIssuingPassword.value = true
            try {
                await executeIssueTemporaryPassword()
            } finally {
                isIssuingPassword.value = false
            }
        }
    })
}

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

const parseMetricValue = (value) => {
    if (value === null || value === undefined) return null
    const text = String(value).trim().replace(',', '.')
    if (!text) return null
    const parsed = Number(text)
    return Number.isFinite(parsed) ? parsed : null
}

const parseTimeMetricValue = (value) => {
    if (value === null || value === undefined) return null
    const text = String(value).trim().replace(',', '.')
    if (!text) return null
    if (text.includes(':')) {
        const parts = text.split(':')
        if (parts.length !== 2) return null
        const minutes = Number(parts[0])
        const seconds = Number(parts[1])
        if (!Number.isFinite(minutes) || !Number.isFinite(seconds)) return null
        const total = minutes * 60 + seconds
        return total > 0 ? total : null
    }
    const parsed = Number(text)
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null
}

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
    [
        attendance.student_id || attendance.user_id,
        attendance.lesson_id ?? '',
        attendance.starts_at ?? attendance.date ?? ''
    ].join(':')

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
        .filter(
            (att) =>
                Number(att.student_id ?? att.user_id) ===
                Number(studentDirectoryStore.currentStudent.id)
        )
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
                case 'typing_typed':
                    valA = parseMetricValue(a[attendanceSortColumn.value]) ?? 0
                    valB = parseMetricValue(b[attendanceSortColumn.value]) ?? 0
                    break
                case 'typing_time':
                    valA = parseTimeMetricValue(a.typing_time) ?? 0
                    valB = parseTimeMetricValue(b.typing_time) ?? 0
                    break
                case 'typed_word':
                    valA = parseMetricValue(a.typed_word) ?? 0
                    valB = parseMetricValue(b.typed_word) ?? 0
                    break
                case 'speed':
                    valA = parseMetricValue(a.typing_speed) ?? 0
                    valB = parseMetricValue(b.typing_speed) ?? 0
                    break
                case 'accuracy':
                    valA = parseMetricValue(a.typing_accuracy) ?? 0
                    valB = parseMetricValue(b.typing_accuracy) ?? 0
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

const viewHistoryColumns = [
    { key: 'index', label: '№', width: 'minmax(44px, 56px)', align: 'center' },
    { key: 'date', label: 'Дата', width: 'minmax(130px, 1fr)', sortable: true },
    { key: 'present', label: 'Присутствовал', width: 'minmax(130px, 1fr)', sortable: true },
    { key: 'cyberon', label: 'Кибероны', width: 'minmax(100px, 0.8fr)', sortable: true },
    { key: 'typed_word', label: 'Слов', width: 'minmax(90px, 0.7fr)', sortable: true },
    { key: 'speed', label: 'Скорость', width: 'minmax(100px, 0.8fr)', sortable: true },
    { key: 'accuracy', label: 'Точность', width: 'minmax(110px, 0.8fr)', sortable: true },
    { key: 'typing_time', label: 'Время', width: 'minmax(100px, 0.8fr)', sortable: true },
    { key: 'typing_typed', label: 'Символы', width: 'minmax(100px, 0.8fr)', sortable: true },
    { key: 'trainerName', label: 'Тренажёр', width: 'minmax(140px, 1fr)', sortable: true }
]

const viewHistoryRowClass = (row) => ({ 'absent-row': !row.present })

watch(gridColumnsView, (newVal) => {
    document.documentElement.style.setProperty('--grid-columns', newVal)
})

const totalPresent = computed(() => studentAttendanceDays.value.filter((a) => a.present).length)
const totalAbsent = computed(() => studentAttendanceDays.value.filter((a) => !a.present).length)
const totalCyberon = computed(() =>
    studentAttendanceDays.value.reduce((sum, a) => sum + (Number(a.cyberon) || 0), 0)
)

const activeTab = ref('history')
const studentTabs = [
    { value: 'history', label: 'История посещений' },
    { value: 'charts', label: 'График динамики' },
    { value: 'records', label: 'Рекорды' }
]
const selectedChartTrainer = ref('')
const hoveredPoint = ref(null)

const selectTrainer = (value) => {
    selectedChartTrainer.value = value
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

const chartData = computed(() => {
    if (!studentTypingRows.value) return []
    return studentTypingRows.value
        .filter((att) => isSameTrainer(att.selected_trainer, selectedChartTrainer.value))
        .map((att) => ({
            date: new Date(att.date),
            dateStr: att.date,
            speed: parseMetricValue(att.typing_speed),
            accuracy: parseMetricValue(att.typing_accuracy)
        }))
        .filter((item) => item.speed !== null && !Number.isNaN(item.date.getTime()))
        .sort((a, b) => a.date - b.date)
})

const chartScale = computed(() => {
    if (chartData.value.length === 0) return { step: 25, max: 100 }
    const maxVal = Math.max(...chartData.value.map((d) => d.speed), 100)
    const step = Math.ceil(maxVal / 4 / 10) * 10 || 25
    return { step, max: step * 4 }
})

const getY = (val) => {
    const maxVal = chartScale.value.max || 1
    return (
        chartHeight - padding.bottom - (val / maxVal) * (chartHeight - padding.top - padding.bottom)
    )
}

const chartPoints = computed(() => {
    if (chartData.value.length === 0) return []

    return chartData.value.map((d, index) => {
        const x =
            padding.left +
            (index / (chartData.value.length - 1 || 1)) *
                (chartWidth - padding.left - padding.right)
        const y = getY(d.speed)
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
    const { step } = chartScale.value
    return [0, step, step * 2, step * 3, step * 4]
})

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

const getStoreRecordForTrainer = (field) => {
    const userId = studentDirectoryStore.currentStudent?.id
    const trainerId = selectedChartTrainer.value
    if (!userId || !trainerId) return '---'

    const rawTrainerRecords = attendanceStore.records?.[userId]?.[trainerId]
    if (!rawTrainerRecords) return '---'

    const trainerRecords = rawTrainerRecords?.data ?? rawTrainerRecords
    const record =
        trainerRecords?.all && typeof trainerRecords.all === 'object'
            ? trainerRecords.all
            : trainerRecords && trainerRecords.typing_time !== undefined
              ? trainerRecords
              : null
    if (!record) return '---'

    const value = record[field]
    if (value === null || value === undefined) return '---'
    if (field === 'typing_time' && String(value).trim().toLowerCase() === 'all') return '---'
    const text = String(value).trim()
    return text === '' ? '---' : text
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
    await Promise.all(options.value.map((opt) => fetchRecordsForTrainer(opt.value, userId)))
}

const pickBestRecord = (field, mode = 'max') => {
    let best = null
    for (const row of studentTypingRows.value) {
        if (!hasTypingRecordValue(row)) continue
        const numeric =
            field === 'typing_time'
                ? parseTimeMetricValue(row[field])
                : parseMetricValue(row[field])
        if (numeric === null) continue
        if (best === null || (mode === 'min' ? numeric < best.numeric : numeric > best.numeric)) {
            best = {
                value: row[field],
                numeric,
                trainer: row.selected_trainer
            }
        }
    }
    return best
}

const summarySpeed = computed(() => pickBestRecord('typing_speed'))
const summaryAccuracy = computed(() => pickBestRecord('typing_accuracy'))
const summaryTypedWord = computed(() => pickBestRecord('typed_word'))
const summaryTyped = computed(() => pickBestRecord('typing_typed'))
const summaryTime = computed(() => pickBestRecord('typing_time', 'min'))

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
        <div class="student-profile-info f faic fjcsb g12 fwrap">
            <div class="f fdc g6">
                <span class="student-profile-email">
                    {{ currentStudent?.email || 'Эл. почта не указана' }}
                </span>
                <AppBadge v-if="currentStudentIsPlaceholder" variant="warning" size="sm">
                    Email-заглушка
                </AppBadge>
            </div>
            <div class="student-profile-actions f faic g8 fwrap">
                <AppButton
                    v-if="canGenerateLoginLink && currentStudent?.id"
                    variant="primary"
                    class="h-44 px-24"
                    :loading="isGeneratingLoginLink"
                    :disabled="isGeneratingLoginLink"
                    @click="generateLoginLink"
                >
                    Выдать ссылку входа
                </AppButton>
                <AppButton
                    v-if="canIssueTemporaryPassword && currentStudent?.id"
                    variant="primary"
                    class="h-44 px-24"
                    :loading="isIssuingPassword"
                    :disabled="isIssuingPassword"
                    @click="issueTemporaryPassword"
                >
                    Выдать временный пароль
                </AppButton>
            </div>
        </div>

        <AppTabs v-model="activeTab" :items="studentTabs" class="student-tabs f g24" />

        <div v-if="activeTab === 'history'" class="view-history-table">
            <AppDataTable
                :columns="viewHistoryColumns"
                :rows="filteredAttendance"
                :columns-template="gridColumnsView"
                :row-key="(row, index) => row.rowKey || index"
                :row-class="viewHistoryRowClass"
                :empty="filteredAttendance.length === 0"
                empty-title="Нет посещений"
                @header-click="sortAttendanceBy($event.sortable ? $event.key : null)"
            >
                <template #header="{ column }">
                    <span>{{ column.label }}</span>
                    <span v-if="attendanceSortColumn === column.key" class="view-sort-mark">
                        {{ attendanceSortDirection === 'asc' ? '▲' : '▼' }}
                    </span>
                </template>
                <template #cell-index="{ index }">{{ index + 1 }}</template>
                <template #cell-date="{ row }">{{ formatDate(row.date) }}</template>
                <template #cell-present="{ row }">
                    <AppBadge :variant="row.present ? 'success' : 'danger'" size="sm">
                        {{ row.present ? 'Был' : 'Не был' }}
                    </AppBadge>
                </template>
                <template #cell-cyberon="{ row }">{{ row.cyberon || '---' }}</template>
                <template #cell-typed_word="{ row }">{{ row.typed_word || '---' }}</template>
                <template #cell-speed="{ row }">{{ row.typing_speed || '---' }}</template>
                <template #cell-accuracy="{ row }">{{ row.typing_accuracy || '---' }}</template>
                <template #cell-typing_time="{ row }">{{ row.typing_time || '---' }}</template>
                <template #cell-typing_typed="{ row }">{{ row.typing_typed || '---' }}</template>
                <template #cell-trainerName="{ row }">{{
                    getTrainerLabel(row.selected_trainer)
                }}</template>
            </AppDataTable>

            <AppDataTable
                v-if="filteredAttendance.length > 0"
                class="view-history-summary"
                :columns="viewHistoryColumns"
                :rows="[{}]"
                :columns-template="gridColumnsView"
                row-key="summary"
            >
                <template #cell-index>Итого</template>
                <template #cell-date></template>
                <template #cell-present>
                    <AppBadge variant="success" size="sm">Был {{ totalPresent }}</AppBadge>
                    <AppBadge variant="danger" size="sm">Не был {{ totalAbsent }}</AppBadge>
                </template>
                <template #cell-cyberon>{{ totalCyberon }}</template>
                <template #cell-typed_word>{{ summaryTypedWord?.value ?? '—' }}</template>
                <template #cell-speed>{{
                    summarySpeed
                        ? summarySpeed.value + ' (' + getTrainerLabel(summarySpeed.trainer) + ')'
                        : '—'
                }}</template>
                <template #cell-accuracy>{{ summaryAccuracy?.value ?? '—' }}</template>
                <template #cell-typing_time>{{ summaryTime?.value ?? '—' }}</template>
                <template #cell-typing_typed>{{ summaryTyped?.value ?? '—' }}</template>
                <template #cell-trainerName
                    >Рекорд:
                    {{
                        summarySpeed
                            ? summarySpeed.value +
                              ' зн/мин (' +
                              getTrainerLabel(summarySpeed.trainer) +
                              ')'
                            : '—'
                    }}</template
                >
            </AppDataTable>
        </div>

        <div v-else-if="activeTab === 'charts'" class="charts-tab f fdc falis">
            <div class="chart-controls f g24 faic mb20">
                <div class="control-item f fdc g6">
                    <label class="control-label">Тренажёр</label>
                    <AppSelect
                        :model-value="selectedChartTrainer"
                        :options="options"
                        placeholder="Выберите тренажёр"
                        :searchable="false"
                        aria-label="Тренажёр"
                        class="chart-select"
                        @update:model-value="selectTrainer"
                    />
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
                                <stop
                                    offset="0%"
                                    stop-color="var(--student-chart-line)"
                                    stop-opacity="0.4"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="var(--student-chart-line)"
                                    stop-opacity="0.0"
                                />
                            </linearGradient>
                        </defs>

                        <line
                            v-for="tick in yTicks"
                            :key="tick"
                            :x1="padding.left"
                            :y1="getY(tick)"
                            :x2="chartWidth - padding.right"
                            :y2="getY(tick)"
                            stroke="var(--student-chart-grid)"
                            stroke-dasharray="4,4"
                        />

                        <line
                            :x1="padding.left"
                            :y1="chartHeight - padding.bottom"
                            :x2="chartWidth - padding.right"
                            :y2="chartHeight - padding.bottom"
                            stroke="var(--student-chart-axis)"
                            stroke-width="2"
                        />
                        <line
                            :x1="padding.left"
                            :y1="padding.top"
                            :x2="padding.left"
                            :y2="chartHeight - padding.bottom"
                            stroke="var(--student-chart-axis)"
                            stroke-width="2"
                        />

                        <path :d="speedAreaPath" fill="url(#speed-grad)" />
                        <path
                            :d="speedLinePath"
                            fill="none"
                            stroke="var(--student-chart-line)"
                            stroke-width="3"
                        />

                        <circle
                            v-for="(p, i) in chartPoints"
                            :key="i"
                            :cx="p.x"
                            :cy="p.y"
                            r="5"
                            fill="var(--student-chart-line)"
                            stroke="var(--white)"
                            stroke-width="2"
                            class="chart-dot"
                            @mouseover="hoveredPoint = p"
                            @mouseleave="hoveredPoint = null"
                        />

                        <text
                            v-for="tick in yTicks"
                            :key="tick"
                            :x="padding.left - 10"
                            :y="getY(tick) + 4"
                            text-anchor="end"
                            fill="var(--student-chart-text)"
                            font-size="12"
                        >
                            {{ tick }}
                        </text>

                        <text
                            v-for="(p, i) in xLabels"
                            :key="i"
                            :x="p.x"
                            :y="chartHeight - padding.bottom + 20"
                            text-anchor="middle"
                            fill="var(--student-chart-text)"
                            font-size="10"
                        >
                            {{ p.label }}
                        </text>
                    </svg>

                    <div
                        v-if="hoveredPoint"
                        class="chart-tooltip"
                        :style="{ left: hoveredPoint.x + 'px', top: hoveredPoint.y - 65 + 'px' }"
                    >
                        <div class="tooltip-date">{{ formatDateShort(hoveredPoint.dateStr) }}</div>
                        <div class="tooltip-val speed">
                            Скорость: {{ hoveredPoint.speed }} зн/мин
                        </div>
                        <div class="tooltip-val acc">
                            Точность:
                            {{ hoveredPoint.accuracy !== null ? hoveredPoint.accuracy + '%' : '—' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div v-else-if="activeTab === 'records'" class="records-tab f fdc falis">
            <div class="chart-controls f g24 faic mb20">
                <div class="control-item f fdc g6">
                    <label class="control-label">Тренажёр</label>
                    <AppSelect
                        :model-value="selectedChartTrainer"
                        :options="options"
                        placeholder="Выберите тренажёр"
                        :searchable="false"
                        aria-label="Тренажёр"
                        class="chart-select"
                        @update:model-value="selectTrainer"
                    />
                </div>
            </div>

            <div class="records-grid g24">
                <div class="record-card all-time-card f fdc g12">
                    <h4 class="card-title">Личные рекорды</h4>
                    <div class="card-metrics f fdc g6">
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Мин. время:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer('typing_time')
                            }}</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. скорость:</span>
                            <span class="metric-value highlighted"
                                >{{ getStoreRecordForTrainer('typing_speed') }} зн/мин</span
                            >
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. точность:</span>
                            <span class="metric-value"
                                >{{ getStoreRecordForTrainer('typing_accuracy') }}%</span
                            >
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. набрано символов:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer('typing_typed')
                            }}</span>
                        </div>
                        <div class="metric-row f fjcsb">
                            <span class="metric-label">Макс. слов:</span>
                            <span class="metric-value">{{
                                getStoreRecordForTrainer('typed_word')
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
    flex: 1 1 auto;
    height: 100%;
    min-height: 0;
    overflow: hidden;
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

.student-profile-info {
    width: 100%;
    flex-shrink: 0;
    padding: var(--padding-12);
    margin-bottom: var(--gap-12);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.student-profile-actions {
    justify-content: flex-end;
}

.student-profile-email {
    color: var(--text-primary);
    font-size: var(--font-size-14);
    font-weight: 600;
    overflow-wrap: anywhere;
}

.student-tabs {
    flex-shrink: 0;
    margin-bottom: 24px;
    padding-bottom: var(--padding-12);
}

.charts-tab,
.records-tab {
    flex: 1 1 auto;
    width: 100%;
    min-height: 0;
    overflow: auto;
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    padding: var(--padding-24);
    text-align: left;
}

.chart-controls {
    margin-bottom: 20px;
    width: 100%;
}

.control-label {
    font-size: var(--font-size-13);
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
    border-radius: var(--ui-radius);
    text-align: left;
    font-size: var(--font-size-14);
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
    border-radius: var(--ui-radius);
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
    border-radius: var(--ui-radius);
    font-size: var(--font-size-12);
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
    font-size: var(--font-size-16);
    font-weight: 500;
}

.records-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    width: 100%;
}

.record-card {
    background: var(--student-chart-surface);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
    box-shadow: 0 0 0 1px var(--student-chart-accent-soft) inset;
}

.record-card.all-time-card {
    box-shadow: 0 0 0 2px var(--student-chart-accent-shadow) inset;
    background: var(--student-chart-accent-soft);
}

.card-title {
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--blue__white);
    margin: 0;
    padding-bottom: var(--padding-6);
}

.metric-row {
    font-size: var(--font-size-13);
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

.view-history-table {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: var(--gap-12);
    min-width: 0;
    min-height: 0;
    overflow: hidden;
}
.view-history-table :deep(.app-data-table:not(.view-history-summary)) {
    flex: 1 1 auto;
    min-width: 0;
    min-height: 0;
    overflow: auto;
}
.view-history-summary {
    flex: 0 0 auto;
    min-width: 0;
    max-width: 100%;
    overflow: auto;
}
.view-history-summary :deep(.app-data-table__cell) {
    font-weight: 700;
}
.view-sort-mark {
    font-size: var(--font-size-11);
}
</style>
