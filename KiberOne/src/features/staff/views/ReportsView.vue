<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { fetchStaffReports, fetchStaffList } from '@/features/staff/services/staffApi.js'
import { computed, onMounted, ref } from 'vue'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import {
    formatDateInputValue,
    formatReportDate,
    normalizeReportPayload
} from '@/features/staff/lib/reportHelpers.js'
import { HOMEWORK_STATUS } from '@/shared/lib/homeworkStatus.js'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import DateTimeComboPicker from '@/shared/ui/date-picker/DateTimeComboPicker.vue'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import ReportTable from '@/features/staff/components/ReportTable.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const groupsStore = useGroupsStore()
const modulesStore = useModulesStore()

const today = new Date()
const monthAgo = new Date()
monthAgo.setDate(today.getDate() - 30)

const dateFrom = ref(formatDateInputValue(monthAgo))
const dateTo = ref(formatDateInputValue(today))
const groupId = ref('')
const moduleId = ref('')
const tutorId = ref('')
const stuckHours = ref(48)

const tutors = ref([])
const isLoading = ref(false)
const error = ref('')
const report = ref(normalizeReportPayload({}))


const groupOptions = computed(() => [
    { value: '', label: 'Все группы' },
    ...(groupsStore.groups || []).map((group) => ({
        value: String(group.id),
        label: group.name || `Группа ${group.id}`
    }))
])

const moduleOptions = computed(() => [
    { value: '', label: 'Все модули' },
    ...(modulesStore.modules || []).map((module) => ({
        value: String(module.id),
        label: module.name || `Модуль ${module.id}`
    }))
])

const tutorOptions = computed(() => [{ value: '', label: 'Все преподаватели' }, ...tutors.value])

const extractStaffOptions = (response) => {
    const data = unwrapApiData(response, [])
    const list = Array.isArray(data)
        ? data
        : Array.isArray(data?.staff)
          ? data.staff
          : Array.isArray(data?.users)
            ? data.users
            : []
    return list
        .map((staff) => {
            const fullName = [staff.first_name, staff.last_name]
                .filter(Boolean)
                .join(' ')
                .trim()
            const label = staff.name || staff.full_name || fullName || staff.email
            const id = staff.id ?? staff.user_id ?? staff.value
            if (!id || !label) return null
            return { value: String(id), label }
        })
        .filter(Boolean)
}

const loadFilterData = async () => {
    await Promise.allSettled([
        groupsStore.loadGroups(),
        modulesStore.loadModules(),
        fetchStaffList({ suppressErrorModal: true }).then((response) => {
            tutors.value = extractStaffOptions(response)
        })
    ])
}

const fetchReport = async () => {
    if (isLoading.value) return
    if (dateFrom.value && dateTo.value && dateFrom.value > dateTo.value) {
        error.value = 'Дата начала периода не может быть позже даты окончания.'
        return
    }
    isLoading.value = true
    error.value = ''
    try {
        const params = {}
        if (dateFrom.value) params.date_from = dateFrom.value
        if (dateTo.value) params.date_to = dateTo.value
        if (groupId.value) params.group_id = groupId.value
        if (moduleId.value) params.module_id = moduleId.value
        if (tutorId.value) params.tutor_id = tutorId.value
        if (stuckHours.value !== '' && stuckHours.value !== null) {
            const numeric = Number(stuckHours.value)
            if (Number.isFinite(numeric)) params.stuck_hours = numeric
        }

        const response = await fetchStaffReports({
            params,
            suppressErrorModal: true
        })
        report.value = normalizeReportPayload(response)
    } catch (err) {
        error.value = getApiErrorMessage(err, 'Не удалось загрузить отчёт.')
        report.value = normalizeReportPayload({})
    } finally {
        isLoading.value = false
    }
}

const resetFilters = () => {
    dateFrom.value = formatDateInputValue(monthAgo)
    dateTo.value = formatDateInputValue(today)
    groupId.value = ''
    moduleId.value = ''
    tutorId.value = ''
    stuckHours.value = 48
    void fetchReport()
}

const summary = computed(() => report.value.summary || {})
const attendanceByGroups = computed(() => report.value.attendanceByGroups || [])
const attendanceByModules = computed(() => report.value.attendanceByModules || [])
const attendanceByTutors = computed(() => report.value.attendanceByTutors || [])
const moduleCompletion = computed(() => report.value.moduleCompletion || [])
const homework = computed(() => report.value.homework || [])
const stuckReviews = computed(() => report.value.stuckReviews || [])

const attendanceGroupColumns = [
    { key: 'label', label: 'Группа' },
    { key: 'total', label: 'Всего' },
    { key: 'present', label: 'Посещено' },
    { key: 'absent', label: 'Пропущено' },
    {
        key: 'rate',
        label: 'Посещаемость',
        value: (row) => `${row.rate}%`,
        sortValue: (row) => Number(row.rate) || 0
    }
]

const attendanceModuleColumns = [
    { key: 'label', label: 'Модуль' },
    { key: 'total', label: 'Всего' },
    { key: 'present', label: 'Посещено' },
    { key: 'absent', label: 'Пропущено' },
    {
        key: 'rate',
        label: 'Посещаемость',
        value: (row) => `${row.rate}%`,
        sortValue: (row) => Number(row.rate) || 0
    }
]

const attendanceTutorColumns = [
    { key: 'label', label: 'Преподаватель' },
    { key: 'total', label: 'Всего' },
    { key: 'present', label: 'Посещено' },
    { key: 'absent', label: 'Пропущено' },
    {
        key: 'rate',
        label: 'Посещаемость',
        value: (row) => `${row.rate}%`,
        sortValue: (row) => Number(row.rate) || 0
    }
]

const moduleCompletionColumns = [
    { key: 'label', label: 'Модуль' },
    { key: 'groupName', label: 'Группа', value: (row) => row.groupName || '—' },
    { key: 'total', label: 'Всего занятий' },
    { key: 'completed', label: 'Пройдено' },
    {
        key: 'rate',
        label: 'Прогресс',
        value: (row) => `${row.rate}%`,
        sortValue: (row) => Number(row.rate) || 0
    }
]

const homeworkReportColumns = [
    { key: 'label', label: 'Раздел' },
    { key: 'total', label: 'Всего' },
    { key: 'checked', label: 'Проверено' },
    { key: 'pending', label: 'Ожидают' },
    { key: 'overdue', label: 'Просрочено' },
    {
        key: 'rate',
        label: 'Выполнение',
        value: (row) => `${row.rate}%`,
        sortValue: (row) => Number(row.rate) || 0
    }
]

const STUCK_REVIEW_STATUS_META = {
    [HOMEWORK_STATUS.SUBMITTED]: { label: 'Сдано', variant: 'info' },
    [HOMEWORK_STATUS.IN_REVIEW]: { label: 'На проверке', variant: 'warning' }
}

const getStuckStatusMeta = (status) =>
    STUCK_REVIEW_STATUS_META[String(status || '').toLowerCase()] || {
        label: '—',
        variant: 'muted'
    }

const stuckReviewColumns = [
    { key: 'homeworkTitle', label: 'Домашнее задание' },
    { key: 'studentName', label: 'Ученик', value: (row) => row.studentName || '—' },
    { key: 'groupName', label: 'Группа', value: (row) => row.groupName || '—' },
    { key: 'tutorName', label: 'Преподаватель', value: (row) => row.tutorName || '—' },
    {
        key: 'deadline',
        label: 'Срок сдачи',
        value: (row) => formatReportDate(row.deadline),
        sortValue: (row) => row.deadline || ''
    },
    {
        key: 'stuckHours',
        label: 'Часов ожидания',
        value: (row) => row.stuckHours ?? '—',
        sortValue: (row) => Number(row.stuckHours ?? -1)
    },
    {
        key: 'status',
        label: 'Статус',
        value: (row) => getStuckStatusMeta(row.status).label
    }
]

const statItems = computed(() => [
    {
        label: 'Посещаемость',
        value: `${summary.value.attendanceRate ?? 0}%`,
        hint: `Занятий: ${summary.value.attendanceTotal ?? 0}, пропусков: ${summary.value.attendanceAbsent ?? 0}`
    },
    {
        label: 'Выполнение модулей',
        value: `${summary.value.moduleCompletionRate ?? 0}%`,
        hint: `Модулей: ${summary.value.modulesCount ?? 0}`
    },
    {
        label: 'Домашние задания',
        value: `${summary.value.homeworkChecked ?? 0}/${summary.value.homeworkTotal ?? 0}`,
        hint: `Ожидают: ${summary.value.homeworkPending ?? 0}, просрочено: ${summary.value.homeworkOverdue ?? 0}`
    },
    {
        label: 'Зависшие проверки',
        value: summary.value.stuckReviewsCount ?? 0,
        hint: `Порог ожидания: ${stuckHours.value || 0} ч`
    }
])

onMounted(async () => {
    await loadFilterData()
    await fetchReport()
})

usePageActions(
    { id: 'reports-refresh', label: 'Обновить отчёт', icon: 'refresh', action: fetchReport },
    { id: 'reports-reset', label: 'Сбросить фильтры', icon: 'reset-icon', action: resetFilters }
)
</script>

<template>
    <div class="reports-page f fdc g24 h-100">
        <div class="scrollbar h-100 f fdc g24 reports-scroll app-table-scroll-region">
            <AppForm
                class="reports-filters f fdc g12"
                aria-label="Фильтры отчёта"
                @submit="fetchReport"
            >
                <div class="reports-filters-grid">
                    <div class="f fdc g6 reports-date-field">
                        <span class="app-select-label">Дата с</span>
                        <DateTimeComboPicker
                            id="report-date-from"
                            :model-value="dateFrom"
                            date-only
                            absolute-menu
                            placeholder="Выберите дату"
                            @update:model-value="dateFrom = $event"
                        />
                    </div>
                    <div class="f fdc g6 reports-date-field">
                        <span class="app-select-label">Дата по</span>
                        <DateTimeComboPicker
                            id="report-date-to"
                            :model-value="dateTo"
                            date-only
                            absolute-menu
                            placeholder="Выберите дату"
                            @update:model-value="dateTo = $event"
                        />
                    </div>
                    <AppSelect
                        v-if="groupOptions.length > 1"
                        id="report-group"
                        v-model="groupId"
                        name="group_id"
                        label="Группа"
                        :options="groupOptions"
                        :searchable="true"
                        :disabled="isLoading"
                    />
                    <AppSelect
                        v-if="moduleOptions.length > 1"
                        id="report-module"
                        v-model="moduleId"
                        name="module_id"
                        label="Модуль"
                        :options="moduleOptions"
                        :searchable="true"
                        :disabled="isLoading"
                    />
                    <AppSelect
                        v-if="tutorOptions.length > 1"
                        id="report-tutor"
                        v-model="tutorId"
                        name="tutor_id"
                        label="Преподаватель"
                        :options="tutorOptions"
                        :searchable="true"
                        :disabled="isLoading"
                    />
                    <AppInput
                        id="report-stuck-hours"
                        v-model="stuckHours"
                        type="number"
                        name="stuck_hours"
                        label="Порог зависания, ч"
                        autocomplete="off"
                        min="1"
                        :disabled="isLoading"
                    />
                </div>
                <div class="reports-actions f faic g12 fw-w">
                    <AppButton
                        type="submit"
                        variant="primary"
                        size="md"
                        class="px-24"
                        :loading="isLoading"
                        :disabled="isLoading"
                    >
                        Построить отчёт
                    </AppButton>
                    <AppButton
                        type="button"
                        variant="outline"
                        size="md"
                        class="px-24"
                        :disabled="isLoading"
                        @click="resetFilters"
                    >
                        Сбросить фильтры
                    </AppButton>
                </div>
            </AppForm>

            <AppLoading v-if="isLoading" text="Формируем отчёт..." />

            <AppEmptyState
                v-else-if="error"
                icon="security"
                title="Не удалось загрузить отчёт"
                :description="error"
                class="reports-state"
            >
                <AppButton variant="primary" size="md" class="px-24" @click="fetchReport"
                    >Повторить</AppButton
                >
            </AppEmptyState>

            <template v-else>
                <AppStatSummaryGrid v-if="report.hasContent" :items="statItems" />

                <AppEmptyState
                    v-if="!report.hasContent"
                    icon="module"
                    title="Нет данных за выбранный период"
                    description="Попробуйте изменить даты или сбросить фильтры."
                    class="reports-state"
                />

                <template v-else>
                    <section
                        class="report-section f fdc g12"
                        aria-labelledby="report-attendance-groups-title"
                    >
                        <h3 id="report-attendance-groups-title" class="report-section-title">
                            Посещаемость по группам
                        </h3>
                        <ReportTable
                            v-if="attendanceByGroups.length > 0"
                            :columns="attendanceGroupColumns"
                            :rows="attendanceByGroups"
                        />
                        <p v-else class="report-muted">Нет данных по группам.</p>
                    </section>

                    <section
                        class="report-section f fdc g12"
                        aria-labelledby="report-attendance-modules-title"
                    >
                        <h3 id="report-attendance-modules-title" class="report-section-title">
                            Посещаемость по модулям
                        </h3>
                        <ReportTable
                            v-if="attendanceByModules.length > 0"
                            :columns="attendanceModuleColumns"
                            :rows="attendanceByModules"
                        />
                        <p v-else class="report-muted">Нет данных по модулям.</p>
                    </section>

                    <section
                        class="report-section f fdc g12"
                        aria-labelledby="report-attendance-tutors-title"
                    >
                        <h3 id="report-attendance-tutors-title" class="report-section-title">
                            Посещаемость по преподавателям
                        </h3>
                        <ReportTable
                            v-if="attendanceByTutors.length > 0"
                            :columns="attendanceTutorColumns"
                            :rows="attendanceByTutors"
                        />
                        <p v-else class="report-muted">Нет данных по преподавателям.</p>
                    </section>

                    <section
                        class="report-section f fdc g12"
                        aria-labelledby="report-modules-title"
                    >
                        <h3 id="report-modules-title" class="report-section-title">
                            Выполнение модулей
                        </h3>
                        <ReportTable
                            v-if="moduleCompletion.length > 0"
                            :columns="moduleCompletionColumns"
                            :rows="moduleCompletion"
                        />
                        <p v-else class="report-muted">Нет данных о выполнении модулей.</p>
                    </section>

                    <section
                        class="report-section f fdc g12"
                        aria-labelledby="report-homework-title"
                    >
                        <h3 id="report-homework-title" class="report-section-title">
                            Домашние задания
                        </h3>
                        <ReportTable
                            v-if="homework.length > 0"
                            :columns="homeworkReportColumns"
                            :rows="homework"
                        />
                        <p v-else class="report-muted">Нет данных по домашним заданиям.</p>
                    </section>

                    <section class="report-section f fdc g12" aria-labelledby="report-stuck-title">
                        <h3 id="report-stuck-title" class="report-section-title">
                            Зависшие проверки
                        </h3>
                        <ReportTable
                            v-if="stuckReviews.length > 0"
                            :columns="stuckReviewColumns"
                            :rows="stuckReviews"
                        >
                            <template #cell-status="{ row }">
                                <AppBadge :variant="getStuckStatusMeta(row.status).variant" size="sm">
                                    {{ getStuckStatusMeta(row.status).label }}
                                </AppBadge>
                            </template>
                        </ReportTable>
                        <p v-else class="report-muted">Зависших проверок нет.</p>
                    </section>
                </template>
            </template>
        </div>
    </div>
</template>

<style scoped>
.reports-page {
    color: var(--interactive-color);
    min-height: 0;
}

.reports-filters,
.report-section,
.reports-state {
    padding: var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.reports-filters-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--gap-12);
}

.reports-filters-grid :deep(.app-input-label),
.reports-filters-grid :deep(.app-select-label) {
    font-size: var(--font-size-12);
    font-weight: 600;
    color: var(--interactive-color);
}

.reports-date-field {
    min-width: 0;
}

.reports-filters :deep(.date-only-trigger) {
    height: 44px !important;
    min-height: 44px !important;
    padding: 0 var(--padding-12) !important;
    border-radius: var(--ui-radius) !important;
    background: var(--surface-control) !important;
    color: var(--interactive-color) !important;
    box-shadow: var(--shadow-outline-surface) !important;
    font-size: var(--font-size-13) !important;
    font-weight: 500 !important;
    line-height: 1.2;
    gap: var(--gap-8);
}

.reports-filters :deep(.date-only-trigger .task__date) {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: inherit;
    font-weight: inherit;
}

.reports-filters :deep(.date-only-trigger svg) {
    width: 18px;
    height: 18px;
    flex: 0 0 18px;
    color: var(--interactive-color);
}

.reports-filters :deep(.date-picker-menu) {
    width: min(360px, calc(calc(100vw / var(--ui-scale, 1)) - 24px)) !important;
    left: 0;
    right: auto;
    top: calc(100% + 6px) !important;
    z-index: 1200;
    padding: var(--padding-12) !important;
    border-radius: var(--ui-radius) !important;
    background: var(--surface-raised) !important;
    color: var(--text-primary) !important;
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.reports-actions {
    gap: var(--gap-8);
}

.reports-alert {
    padding: var(--padding-12) var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-selected);
    color: var(--status-danger-text);
    font-size: var(--font-size-12);
}

.report-section-title {
    margin: 0;
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--interactive-color);
}

.report-muted {
    margin: 0;
    font-size: var(--font-size-12);
    color: var(--blue__white-mutted-7);
}

.reports-state {
    min-height: 220px;
    text-align: center;
}

.reports-state h3 {
    margin: 0;
    font-size: var(--font-size-14);
    font-weight: 700;
    color: var(--interactive-color);
}

@container page (max-width: 1040px) {
    .reports-filters-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@container page (max-width: 768px) {
    .reports-page {
        gap: var(--gap-12);
    }

    .reports-scroll {
        gap: var(--gap-12);
    }

    .reports-filters,
    .report-section,
    .reports-state {
        padding: var(--padding-12);
        border-radius: var(--ui-radius);
    }

    .reports-filters {
        gap: var(--gap-8);
    }

    .reports-filters-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--gap-8);
    }

    .reports-filters-grid > :nth-child(3),
    .reports-filters-grid > :nth-child(4),
    .reports-filters-grid > :nth-child(5) {
        grid-column: 1 / -1;
    }

    .reports-filters-grid :deep(.app-input-label),
    .reports-filters-grid :deep(.app-select-label) {
        font-size: var(--font-size-12);
        margin-bottom: var(--padding-2);
    }

    .reports-filters-grid :deep(.input) {
        height: 40px;
        min-height: 40px;
        padding: 0 var(--padding-12);
        font-size: var(--font-size-12);
    }

    .reports-filters-grid :deep(.app-select-trigger) {
        height: 40px;
        min-height: 40px;
        padding: 0 var(--padding-12);
        font-size: var(--font-size-12);
    }

    .reports-filters-grid :deep(.app-input-floating-placeholder) {
        font-size: var(--font-size-12);
    }

    .reports-filters :deep(.date-only-trigger) {
        height: 40px !important;
        min-height: 40px !important;
        padding: 0 var(--padding-12) !important;
        border-radius: var(--ui-radius) !important;
        font-size: var(--font-size-12) !important;
    }

    .reports-filters :deep(.date-only-trigger svg) {
        width: 16px;
        height: 16px;
        flex-basis: 16px;
    }

    .reports-filters :deep(.date-picker-menu) {
        width: min(340px, calc(calc(100vw / var(--ui-scale, 1)) - 20px)) !important;
        padding: var(--padding-8) !important;
    }

    .reports-actions {
        width: 100%;
        gap: var(--gap-8);
    }

    .reports-actions .btn {
        flex: 1 1 140px;
        white-space: normal;
        line-height: 1.15;
    }

    .report-section-title {
        font-size: var(--font-size-13);
    }

    .report-muted {
        font-size: var(--font-size-12);
    }
}

@media (prefers-reduced-motion: reduce) {
    .reports-page * {
        transition: none !important;
        animation: none !important;
    }
}
</style>
