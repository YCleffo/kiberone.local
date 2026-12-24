<script setup>
import { useStudentCredentials } from '../composables/useStudentCredentials.js'
import { toSchoolCalendarDate, toValidDate } from '@/shared/lib/dateHelpers.js'
import { fetchStudentTypingResults } from '@/features/staff/public/typingResults.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { buildWpmChartGeometry } from '@/features/typing/public/chart.js'

import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import { ref, onMounted, computed, watch } from 'vue'
import { useStudentDirectoryStore } from '@/features/staff/public/studentDirectory.js'
import { useAttendanceStore } from '@/features/staff/public/attendance.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { ProfileIdentityCard } from '@/features/profile/public/profileView.js'
import StudentForm from '../forms/StudentForm.vue'

const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()
const authStore = useAuthStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const currentStudent = computed(() => studentDirectoryStore.currentStudent)
const editStudent = () => {
    if (!currentStudent.value?.id) return
    modalStore.openModal('Редактирование ученика', StudentForm, { mode: 'edit', student: currentStudent.value })
}
const formattedBirthdate = computed(() => {
    const date = toSchoolCalendarDate(currentStudent.value?.birthdate)
    return date?.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' }) || ''
})
const currentStudentName = computed(() => {
    const student = currentStudent.value
    return (
        `${student?.first_name || ''} ${student?.last_name || ''}`.trim() ||
        `ID: ${student?.id || ''}`
    )
})
const {
    currentStudentIsPlaceholder, canIssueTemporaryPassword, canGenerateLoginLink,
    isIssuingPassword, isGeneratingLoginLink, generateLoginLink, issueTemporaryPassword
} = useStudentCredentials({
    authStore, modalStore, errorModalStore, currentStudent, currentStudentName
})

const attendanceSortColumn = ref('date')
const attendanceSortDirection = ref('desc')

const parseMetricValue = (value) => {
    if (value === null || value === undefined) return null
    const text = String(value).trim().replace(',', '.')
    if (!text) return null
    const parsed = Number(text)
    return Number.isFinite(parsed) ? parsed : null
}

const getAttendanceDayKey = (attendance) =>
    [
        attendance.student_id || attendance.user_id,
        attendance.lesson_id ?? '',
        attendance.starts_at ?? attendance.date ?? ''
    ].join(':')

const formatDate = (dateStr) => {
    const date = toSchoolCalendarDate(dateStr)
    if (!date) return '---'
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
                byDay.set(key, { ...attendance, rowKey: key })
            }
        })

    return Array.from(byDay.values())
})

const filteredAttendance = computed(() => {
    const data = [...studentAttendanceDays.value]

    if (attendanceSortColumn.value) {
        const direction = attendanceSortDirection.value === 'asc' ? 1 : -1
        data.sort((a, b) => {
            let valA, valB
            switch (attendanceSortColumn.value) {
                case 'date':
                    valA = toValidDate(a.date)
                    valB = toValidDate(b.date)
                    break
                case 'present':
                    valA = a.present ? 1 : 0
                    valB = b.present ? 1 : 0
                    break
                case 'cyberon':
                    valA = parseMetricValue(a.cyberon) ?? 0
                    valB = parseMetricValue(b.cyberon) ?? 0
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

const columnWidthsView = ref(['40px', '240px', '150px', '160px'])
const gridColumnsView = computed(() =>
    columnWidthsView.value.map((w) => `minmax(${w}, 40px)`).join(' ')
)

const viewHistoryColumns = [
    { key: 'index', label: '№', width: 'minmax(44px, 56px)', align: 'center' },
    { key: 'date', label: 'Дата', width: 'minmax(130px, 1fr)', sortable: true },
    { key: 'present', label: 'Присутствовал', width: 'minmax(130px, 1fr)', sortable: true },
    { key: 'cyberon', label: 'Кибероны', width: 'minmax(100px, 0.8fr)', sortable: true }
]

const viewHistoryRowClass = (row) => ({ 'absent-row': !row.present })

const typingSummary = ref(null)

const loadTypingSummary = async () => {
    const studentId = currentStudent.value?.id
    if (!studentId) {
        typingSummary.value = null
        return
    }

    try {
        const response = await fetchStudentTypingResults(studentId)
        const payload = unwrapApiData(response)
        if (!payload) {
            typingSummary.value = null
            return
        }

        const chart = Array.isArray(payload.chart) ? payload.chart : []
        typingSummary.value = {
            todayCount: Number(payload.today_count || 0),
            todayBestWpm: Number(payload.today_best_wpm || 0),
            bestWpm: Number(payload.best_wpm || 0),
            bestAccuracy: Number(payload.best_accuracy || 0),
            records: Array.isArray(payload.records) ? payload.records.slice(0, 8) : [],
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

watch(gridColumnsView, (newVal) => {
    document.documentElement.style.setProperty('--grid-columns', newVal)
})

onMounted(async () => {
    document.documentElement.style.setProperty('--grid-columns-view', gridColumnsView.value)
    await attendanceStore.loadAttendance()
    void loadTypingSummary()
})
</script>

<template>
    <div class="student-profile-container f fdc">
        <ProfileIdentityCard
            :first-name="currentStudent?.first_name"
            :last-name="currentStudent?.last_name"
            :avatar="currentStudent?.avatar || ''"
            :email="currentStudent?.email || ''"
            :birthdate="formattedBirthdate"
            show-birthdate
            :can-edit="Boolean(currentStudent?.id)"
            @edit="editStudent"
        >
            <template #meta>
                <AppBadge v-if="currentStudentIsPlaceholder" variant="warning" size="sm">
                    Email-заглушка
                </AppBadge>
            </template>
            <template #actions>
                <AppButton
                    v-if="canGenerateLoginLink && currentStudent?.id"
                    variant="primary"
                    size="md"
                    class="px-24"
                    :loading="isGeneratingLoginLink"
                    :disabled="isGeneratingLoginLink"
                    @click="generateLoginLink"
                >
                    Выдать ссылку входа
                </AppButton>
                <AppButton
                    v-if="canIssueTemporaryPassword && currentStudent?.id"
                    variant="primary"
                    size="md"
                    class="px-24"
                    :loading="isIssuingPassword"
                    :disabled="isIssuingPassword"
                    @click="issueTemporaryPassword"
                >
                    Выдать временный пароль
                </AppButton>
            </template>
        </ProfileIdentityCard>

        <section v-if="typingSummary" class="view-typing-card f fdc g12">
            <div class="f faic fjcsb g12 fw-w">
                <div>
                    <h3>Рекорды печати</h3>
                    <p>
                        Тренировок сегодня: {{ typingSummary.todayCount }} · лучший результат
                        {{ Math.round(typingSummary.todayBestWpm) }} слов/мин
                    </p>
                </div>
                <div class="f faic g12 fw-w">
                    <span class="app-chip app-chip--solid">
                        Рекорд: {{ Math.round(typingSummary.bestWpm) }} слов/мин
                    </span>
                    <span class="app-chip app-chip--solid">
                        Точность: {{ Math.round(typingSummary.bestAccuracy) }}%
                    </span>
                </div>
            </div>
            <svg
                v-if="typingSummary.chartPoints"
                viewBox="0 0 600 150"
                class="view-typing-chart"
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
            <div v-if="typingSummary.records.length" class="view-typing-records f fdc g6">
                <div
                    v-for="record in typingSummary.records"
                    :key="record.id"
                    class="view-typing-record f faic fjcsb g6"
                >
                    <span>{{ formatDate(record.date) }}</span>
                    <span>
                        {{ Math.round(record.wpm) }} слов/мин · точность
                        {{ Math.round(record.accuracy) }}%
                    </span>
                </div>
            </div>
            <p v-else class="view-typing-empty">Тренировок ещё не было</p>
        </section>

        <div class="view-history-table f fdc g12">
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
                    <span v-if="attendanceSortColumn === column.key" class="app-data-table__sort-mark">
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
            </AppDataTable>

        </div>
    </div>
</template>
<style scoped src="./ViewStudent-scoped.css"></style>