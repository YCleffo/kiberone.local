<script setup>
import { computed, onMounted, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import {
    formatDateInputValue,
    formatReportDate,
    normalizeReportPayload
} from '@/features/staff/lib/reportHelpers.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import DateTimeComboPicker from '@/shared/ui/date-picker/DateTimeComboPicker.vue'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import ReportTable from '@/features/staff/components/ReportTable.vue'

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

const trainers = ref([])
const isLoading = ref(false)
const error = ref('')
const report = ref(normalizeReportPayload({}))

const hasLoaded = ref(false)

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

const tutorOptions = computed(() => [{ value: '', label: 'Все преподаватели' }, ...trainers.value])

const extractTrainers = (response) => {
    const data = unwrapApiData(response, [])
    const list = Array.isArray(data)
        ? data
        : Array.isArray(data?.trainers)
          ? data.trainers
          : Array.isArray(data?.staff)
            ? data.staff
            : Array.isArray(data?.users)
              ? data.users
              : []
    return list
        .map((trainer) => {
            const fullName = [trainer.first_name, trainer.last_name]
                .filter(Boolean)
                .join(' ')
                .trim()
            const label = trainer.name || trainer.full_name || fullName || trainer.email
            const id = trainer.id ?? trainer.user_id ?? trainer.value
            if (!id || !label) return null
            return { value: String(id), label }
        })
        .filter(Boolean)
}

const loadFilterData = async () => {
    await Promise.allSettled([
        groupsStore.loadGroups(),
        modulesStore.loadModules(),
        api.get(apiConfig.trainers, { suppressErrorModal: true }).then((response) => {
            trainers.value = extractTrainers(response)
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

        const response = await api.get(apiConfig.staffReports, {
            params,
            suppressErrorModal: true
        })
        report.value = normalizeReportPayload(response)
        hasLoaded.value = true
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
    { key: 'status', label: 'Статус', value: (row) => row.status || '—' }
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
</script>

<template>
    <div class="reports-page f fdc g24 h-100">
        <div class="scrollbar h-100 f fdc g24 reports-scroll">
            <form
                class="reports-filters f fdc g12"
                aria-label="Фильтры отчёта"
                @submit.prevent="fetchReport"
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
                        id="report-group"
                        v-model="groupId"
                        name="group_id"
                        label="Группа"
                        :options="groupOptions"
                        :searchable="true"
                        :disabled="isLoading"
                    />
                    <AppSelect
                        id="report-module"
                        v-model="moduleId"
                        name="module_id"
                        label="Модуль"
                        :options="moduleOptions"
                        :searchable="true"
                        :disabled="isLoading"
                    />
                    <AppSelect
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
                        class="h-44 px-24"
                        :loading="isLoading"
                        :disabled="isLoading"
                    >
                        Построить отчёт
                    </AppButton>
                    <AppButton
                        type="button"
                        variant="outline"
                        class="h-44 px-24"
                        :disabled="isLoading"
                        @click="resetFilters"
                    >
                        Сбросить фильтры
                    </AppButton>
                </div>
            </form>

            <div v-if="error" class="reports-alert" role="alert">{{ error }}</div>

            <AppLoading v-if="isLoading && !hasLoaded" text="Формируем отчёт..." />

            <AppEmptyState
                v-else-if="error && !hasLoaded"
                icon="security"
                title="Не удалось загрузить отчёт"
                :description="error"
                class="reports-state"
            >
                <AppButton variant="primary" class="h-44 px-24" @click="fetchReport"
                    >Повторить</AppButton
                >
            </AppEmptyState>

            <template v-else>
                <AppStatSummaryGrid :items="statItems" />

                <AppEmptyState
                    v-if="hasLoaded && !report.hasContent"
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
                        />
                        <p v-else class="report-muted">Зависших проверок нет.</p>
                    </section>
                </template>
            </template>
        </div>
    </div>
</template>

<style scoped>
.reports-page {
    color: var(--blue__white);
    min-height: 0;
}

.reports-scroll {
    padding-bottom: 84px;
}

.reports-filters,
.report-section,
.reports-state {
    padding: 16px;
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.reports-filters-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
}

.reports-filters-grid :deep(.app-input-label),
.reports-filters-grid :deep(.app-select-label) {
    font-size: 11px;
    font-weight: 600;
    color: var(--blue__white);
}

.reports-date-field {
    min-width: 0;
}

.reports-filters :deep(.date-only-trigger) {
    height: 44px !important;
    min-height: 44px !important;
    padding: 0 12px !important;
    border-radius: 24px !important;
    background: var(--surface-control) !important;
    color: var(--blue__white) !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
    font-size: 13px !important;
    font-weight: 500 !important;
    line-height: 1.2;
    gap: 8px;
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
    color: var(--blue__white);
}

.reports-filters :deep(.date-picker-menu) {
    width: min(360px, calc(100vw - 24px)) !important;
    left: 0;
    right: auto;
    top: calc(100% + 6px) !important;
    z-index: 1200;
    padding: 12px !important;
    border-radius: 24px !important;
    background: var(--interactive-color) !important;
    color: var(--white) !important;
}

.reports-actions {
    gap: 8px;
}

.reports-alert {
    padding: 10px 14px;
    border-radius: var(--border-radius-12);
    background: var(--surface-selected);
    color: var(--status-danger-text);
    font-size: 12px;
}

.report-section-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: var(--blue__white);
}

.report-muted {
    margin: 0;
    font-size: 12px;
    color: var(--blue__white-mutted-7);
}

.report-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.report-table {
    width: 100%;
    min-width: 520px;
    border-collapse: collapse;
    color: var(--blue__white);
    font-size: 12.5px;
}

.report-table th,
.report-table td {
    padding: 8px 10px;
    text-align: left;
    vertical-align: middle;
}

.report-table th {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: var(--blue__white-mutted-6);
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.report-table td {
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.report-table tbody tr:last-child td {
    box-shadow: none;
}

.reports-state {
    min-height: 220px;
    padding: 16px;
    text-align: center;
}

.reports-state h3 {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: var(--blue__white);
}

@media (max-width: 1040px) {
    .reports-filters-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .reports-page {
        gap: 12px;
    }

    .reports-scroll {
        gap: 12px;
    }

    .reports-filters,
    .report-section,
    .reports-state {
        padding: 12px;
        border-radius: 24px;
    }

    .reports-filters {
        gap: 8px;
    }

    .reports-filters-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    .reports-filters-grid > :nth-child(3),
    .reports-filters-grid > :nth-child(4),
    .reports-filters-grid > :nth-child(5) {
        grid-column: 1 / -1;
    }

    .reports-filters-grid :deep(.app-input-label),
    .reports-filters-grid :deep(.app-select-label) {
        font-size: 10px;
        margin-bottom: 2px;
    }

    .reports-filters-grid :deep(.input) {
        height: 40px;
        min-height: 40px;
        padding: 0 10px;
        font-size: 12px;
    }

    .reports-filters-grid :deep(.app-select-trigger) {
        height: 40px;
        min-height: 40px;
        padding: 0 10px;
        font-size: 12px;
    }

    .reports-filters-grid :deep(.app-input-floating-placeholder) {
        font-size: 12px;
    }

    .reports-filters :deep(.date-only-trigger) {
        height: 40px !important;
        min-height: 40px !important;
        padding: 0 10px !important;
        border-radius: 20px !important;
        font-size: 12px !important;
    }

    .reports-filters :deep(.date-only-trigger svg) {
        width: 16px;
        height: 16px;
        flex-basis: 16px;
    }

    .reports-filters :deep(.date-picker-menu) {
        width: min(340px, calc(100vw - 20px)) !important;
        padding: 8px !important;
    }

    .reports-actions {
        width: 100%;
        gap: 8px;
    }

    .reports-actions .btn {
        flex: 1 1 140px;
        height: 40px !important;
        min-height: 40px;
        padding: 0 10px;
        font-size: 10.5px;
        white-space: normal;
        line-height: 1.15;
    }

    .report-section-title {
        font-size: 13px;
    }

    .report-table-wrap {
        overflow: visible;
    }

    .report-table {
        min-width: 0;
        font-size: 12px;
    }

    .report-table thead {
        display: none;
    }

    .report-table,
    .report-table tbody,
    .report-table tr,
    .report-table td {
        display: block;
        width: 100%;
    }

    .report-table tr {
        padding: 6px 0;
        box-shadow: inset 0 -1px 0 var(--divider-color);
    }

    .report-table tbody tr:last-child {
        box-shadow: none;
    }

    .report-table td {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 3px 0;
        box-shadow: none;
        text-align: right;
        overflow-wrap: anywhere;
    }

    .report-table td::before {
        content: attr(data-label);
        flex: 0 0 auto;
        max-width: 45%;
        text-align: left;
        font-size: 9.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: var(--blue__white-mutted-6);
    }

    .report-table td:first-child {
        padding-top: 4px;
        font-weight: 700;
        color: var(--blue__white);
    }

    .report-muted {
        font-size: 11px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .reports-page * {
        transition: none !important;
        animation: none !important;
    }
}
</style>
