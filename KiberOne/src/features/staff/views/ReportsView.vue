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
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'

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

const tutorOptions = computed(() => [
    { value: '', label: 'Все преподаватели' },
    ...trainers.value
])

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
            const fullName = [trainer.first_name, trainer.last_name].filter(Boolean).join(' ').trim()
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
        api
            .get(apiConfig.trainers, { suppressErrorModal: true })
            .then((response) => {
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
        <div class="scroll h-100 f fdc g24 reports-scroll">
            <form class="reports-filters f fdc g12" aria-label="Фильтры отчёта" @submit.prevent="fetchReport">
                <div class="reports-filters-grid">
                    <AppInput id="report-date-from" v-model="dateFrom" type="date" name="date_from"
                        label="Дата с" autocomplete="off" :disabled="isLoading" />
                    <AppInput id="report-date-to" v-model="dateTo" type="date" name="date_to"
                        label="Дата по" autocomplete="off" :disabled="isLoading" />
                    <AppSelect id="report-group" v-model="groupId" name="group_id" label="Группа"
                        :options="groupOptions" :searchable="true" :disabled="isLoading" />
                    <AppSelect id="report-module" v-model="moduleId" name="module_id" label="Модуль"
                        :options="moduleOptions" :searchable="true" :disabled="isLoading" />
                    <AppSelect id="report-tutor" v-model="tutorId" name="tutor_id" label="Преподаватель"
                        :options="tutorOptions" :searchable="true" :disabled="isLoading" />
                    <AppInput id="report-stuck-hours" v-model="stuckHours" type="number" name="stuck_hours"
                        label="Порог зависания, ч" autocomplete="off" min="1" :disabled="isLoading" />
                </div>
                <div class="f faic g12 fw-w">
                    <AppButton type="submit" variant="primary" class="h-44 px-24" :loading="isLoading"
                        :disabled="isLoading">
                        Построить отчёт
                    </AppButton>
                    <AppButton type="button" variant="outline" class="h-44 px-24" :disabled="isLoading"
                        @click="resetFilters">
                        Сбросить фильтры
                    </AppButton>
                </div>
            </form>

            <div v-if="error" class="reports-alert" role="alert">{{ error }}</div>

            <AppLoading v-if="isLoading && !hasLoaded" text="Формируем отчёт..." />

            <AppEmptyState v-else-if="error && !hasLoaded" icon="security"
                title="Не удалось загрузить отчёт" :description="error" class="reports-state">
                <AppButton variant="primary" class="h-44 px-24" @click="fetchReport">Повторить</AppButton>
            </AppEmptyState>

            <template v-else>
                <AppStatSummaryGrid :items="statItems" />

                <AppEmptyState v-if="hasLoaded && !report.hasContent" icon="module"
                    title="Нет данных за выбранный период"
                    description="Попробуйте изменить даты или сбросить фильтры."
                    class="reports-state" />

                <template v-else>
                    <section class="report-section f fdc g12" aria-labelledby="report-attendance-groups-title">
                        <h3 id="report-attendance-groups-title" class="report-section-title">
                            Посещаемость по группам
                        </h3>
                        <div v-if="attendanceByGroups.length > 0" class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Группа</th>
                                        <th scope="col">Всего</th>
                                        <th scope="col">Посещено</th>
                                        <th scope="col">Пропущено</th>
                                        <th scope="col">Посещаемость</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in attendanceByGroups" :key="row.key">
                                        <td>{{ row.label }}</td>
                                        <td>{{ row.total }}</td>
                                        <td>{{ row.present }}</td>
                                        <td>{{ row.absent }}</td>
                                        <td>{{ row.rate }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="report-muted">Нет данных по группам.</p>
                    </section>

                    <section class="report-section f fdc g12" aria-labelledby="report-attendance-modules-title">
                        <h3 id="report-attendance-modules-title" class="report-section-title">
                            Посещаемость по модулям
                        </h3>
                        <div v-if="attendanceByModules.length > 0" class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Модуль</th>
                                        <th scope="col">Всего</th>
                                        <th scope="col">Посещено</th>
                                        <th scope="col">Пропущено</th>
                                        <th scope="col">Посещаемость</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in attendanceByModules" :key="row.key">
                                        <td>{{ row.label }}</td>
                                        <td>{{ row.total }}</td>
                                        <td>{{ row.present }}</td>
                                        <td>{{ row.absent }}</td>
                                        <td>{{ row.rate }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="report-muted">Нет данных по модулям.</p>
                    </section>

                    <section class="report-section f fdc g12" aria-labelledby="report-attendance-tutors-title">
                        <h3 id="report-attendance-tutors-title" class="report-section-title">
                            Посещаемость по преподавателям
                        </h3>
                        <div v-if="attendanceByTutors.length > 0" class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Преподаватель</th>
                                        <th scope="col">Всего</th>
                                        <th scope="col">Посещено</th>
                                        <th scope="col">Пропущено</th>
                                        <th scope="col">Посещаемость</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in attendanceByTutors" :key="row.key">
                                        <td>{{ row.label }}</td>
                                        <td>{{ row.total }}</td>
                                        <td>{{ row.present }}</td>
                                        <td>{{ row.absent }}</td>
                                        <td>{{ row.rate }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="report-muted">Нет данных по преподавателям.</p>
                    </section>

                    <section class="report-section f fdc g12" aria-labelledby="report-modules-title">
                        <h3 id="report-modules-title" class="report-section-title">Выполнение модулей</h3>
                        <div v-if="moduleCompletion.length > 0" class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Модуль</th>
                                        <th scope="col">Группа</th>
                                        <th scope="col">Всего занятий</th>
                                        <th scope="col">Пройдено</th>
                                        <th scope="col">Прогресс</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in moduleCompletion" :key="row.key">
                                        <td>{{ row.label }}</td>
                                        <td>{{ row.groupName || '—' }}</td>
                                        <td>{{ row.total }}</td>
                                        <td>{{ row.completed }}</td>
                                        <td>{{ row.rate }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="report-muted">Нет данных о выполнении модулей.</p>
                    </section>

                    <section class="report-section f fdc g12" aria-labelledby="report-homework-title">
                        <h3 id="report-homework-title" class="report-section-title">Домашние задания</h3>
                        <div v-if="homework.length > 0" class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Раздел</th>
                                        <th scope="col">Всего</th>
                                        <th scope="col">Проверено</th>
                                        <th scope="col">Ожидают</th>
                                        <th scope="col">Просрочено</th>
                                        <th scope="col">Выполнение</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in homework" :key="row.key">
                                        <td>{{ row.label }}</td>
                                        <td>{{ row.total }}</td>
                                        <td>{{ row.checked }}</td>
                                        <td>{{ row.pending }}</td>
                                        <td>{{ row.overdue }}</td>
                                        <td>{{ row.rate }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="report-muted">Нет данных по домашним заданиям.</p>
                    </section>

                    <section class="report-section f fdc g12" aria-labelledby="report-stuck-title">
                        <h3 id="report-stuck-title" class="report-section-title">Зависшие проверки</h3>
                        <div v-if="stuckReviews.length > 0" class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Домашнее задание</th>
                                        <th scope="col">Ученик</th>
                                        <th scope="col">Группа</th>
                                        <th scope="col">Преподаватель</th>
                                        <th scope="col">Срок сдачи</th>
                                        <th scope="col">Часов ожидания</th>
                                        <th scope="col">Статус</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in stuckReviews" :key="row.key">
                                        <td>{{ row.homeworkTitle }}</td>
                                        <td>{{ row.studentName || '—' }}</td>
                                        <td>{{ row.groupName || '—' }}</td>
                                        <td>{{ row.tutorName || '—' }}</td>
                                        <td>{{ formatReportDate(row.deadline) }}</td>
                                        <td>{{ row.stuckHours ?? '—' }}</td>
                                        <td>{{ row.status || '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="report-muted">Зависших проверок нет.</p>
                    </section>
                </template>
            </template>
        </div>
    </div>
</template>

<style scoped>
.reports-page {
    color: var(--text-primary);
    min-height: 0;
}

.reports-scroll {
    padding-bottom: var(--padding-24);
}

.reports-filters,
.report-section,
.reports-state {
    padding: var(--padding-24);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.reports-filters-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--gap-12);
}

.reports-alert {
    padding: var(--padding-12) var(--padding-24);
    border-radius: var(--border-radius-12);
    background: var(--surface-selected);
    color: var(--status-danger-text);
    font-size: var(--font-size-14);
}

.report-section-title {
    margin: 0;
    font-size: var(--font-size-18, 18px);
    font-weight: 700;
    color: var(--text-primary);
}

.report-muted {
    margin: 0;
    font-size: var(--font-size-14);
    color: var(--text-secondary);
}

.report-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.report-table {
    width: 100%;
    min-width: 560px;
    border-collapse: collapse;
    color: var(--text-primary);
    font-size: var(--font-size-14);
}

.report-table th,
.report-table td {
    padding: var(--padding-12);
    text-align: left;
    vertical-align: middle;
}

.report-table th {
    font-size: var(--font-size-12);
    font-weight: 700;
    text-transform: uppercase;
    color: var(--text-secondary);
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.report-table td {
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.report-table tbody tr:last-child td {
    box-shadow: none;
}

.reports-state {
    min-height: 320px;
    text-align: center;
}

@media (max-width: 1040px) {
    .reports-filters-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .reports-filters-grid {
        grid-template-columns: 1fr;
    }
}

@media (prefers-reduced-motion: reduce) {
    .reports-page * {
        transition: none !important;
        animation: none !important;
    }
}
</style>
