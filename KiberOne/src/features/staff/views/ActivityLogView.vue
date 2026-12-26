<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { getRoleLabel } from '@/shared/lib/roleLabels.js'
import { computed, ref, onMounted } from 'vue'
import { useAuditLogStore } from '@/features/staff/stores/auditLogStore.js'
import AppPageFooter from '@/shared/ui/actions/AppPageFooter.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import {
    getActivityCategoryBadgeVariant,
    getActivityResultBadgeVariant,
    getActivityResultLabel,
    formatActivityChannelLabel,
    getActivityMetadataEntries
} from '@/features/staff/lib/activityLogUtils.js'

const auditStore = useAuditLogStore()

const expandedEventId = ref(null)
const sortKey = computed(() => auditStore.sortBy)
const sortDirection = computed(() => auditStore.sortDirection)
const changeSortKey = ref('')
const changeSortDirection = ref('asc')

const changeColumns = [
    { key: 'field', label: 'Поле', sortable: true },
    { key: 'before', label: 'Было', sortable: true },
    { key: 'after', label: 'Стало', sortable: true }
]

const toggleChangesSort = (column) => {
    if (!column?.sortable) return
    if (changeSortKey.value === column.key) {
        changeSortDirection.value = changeSortDirection.value === 'asc' ? 'desc' : 'asc'
        return
    }
    changeSortKey.value = column.key
    changeSortDirection.value = 'asc'
}

const getChangeRows = (event) => {
    const rows = Object.entries(event?.changes || {}).map(([key, val]) => ({
        key,
        field: key,
        before: val?.before,
        after: val?.after
    }))
    if (!changeSortKey.value) return rows
    const direction = changeSortDirection.value === 'desc' ? -1 : 1
    const collator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })
    return rows.sort(
        (a, b) =>
            collator.compare(
                String(a[changeSortKey.value] ?? ''),
                String(b[changeSortKey.value] ?? '')
            ) * direction
    )
}

const activityColumns = computed(() => [
    { key: 'time', label: 'Время', width: 120 },
    { key: 'actor', label: 'Инициатор', minWidth: 160 },
    { key: 'action', label: 'Категория', minWidth: 160 },
    { key: 'summary', label: 'Что сделано', minWidth: 180, width: '2fr' },
    { key: 'subject', label: 'Объект', minWidth: 130 },
    { key: 'result', label: 'Статус', width: 110 }
].map(column => ({
    ...column,
    sortable: true,
    ariaSort: sortKey.value === column.key ? (sortDirection.value === 'asc' ? 'ascending' : 'descending') : 'none'
})).concat({ key: 'details', label: 'Детали', width: 84, align: 'center' }))

const sortedLogs = computed(() => auditStore.logs || [])

const toggleSort = (key) => {
    const nextDirection = sortKey.value === key && sortDirection.value === 'asc' ? 'desc' : 'asc'
    auditStore.setSort(key, nextDirection)
}

const categoryOptions = [
    { value: 'all', label: 'Все категории' },
    { value: 'attendance', label: 'Посещаемость' },
    { value: 'note', label: 'Заметки' },
    { value: 'task', label: 'Задачи' },
    { value: 'group', label: 'Группы' },
    { value: 'student', label: 'Ученики' },
    { value: 'module', label: 'Модули' },
    { value: 'staff', label: 'Сотрудники' },
    { value: 'auth', label: 'Авторизация' },
    { value: 'settings', label: 'Настройки' }
]

const resultOptions = [
    { value: 'all', label: 'Все результаты' },
    { value: 'success', label: 'Успешно' },
    { value: 'failure', label: 'Ошибка' },
    { value: 'denied', label: 'Отказано' }
]

const dateQuickFilters = [
    { id: 'all', label: 'Все время', from: '', to: '' },
    {
        id: 'today',
        label: 'Сегодня',
        from: new Date().toISOString().slice(0, 10),
        to: new Date().toISOString().slice(0, 10)
    },
    {
        id: '7days',
        label: '7 дней',
        from: new Date(Date.now() - 7 * 86400000).toISOString().slice(0, 10),
        to: new Date().toISOString().slice(0, 10)
    },
    {
        id: '30days',
        label: '30 дней',
        from: new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10),
        to: new Date().toISOString().slice(0, 10)
    }
]

const activeDateFilter = ref('all')

const onDateFilterChange = ({ value }) => {
    const filter = dateQuickFilters.find((item) => item.id === value)
    if (filter) auditStore.setDateRange(filter.from, filter.to)
}

const onSearchInput = (val) => {
    auditStore.setSearch(val)
}

const onCategoryChange = (val) => {
    auditStore.setCategory(val || 'all')
}

const onResultChange = (val) => {
    auditStore.setResult(val || 'all')
}

const toggleExpand = (id) => {
    expandedEventId.value = expandedEventId.value === id ? null : id
}

const resetAllFilters = () => {
    activeDateFilter.value = 'all'
    auditStore.resetFilters()
}

const categoryBadgeVariant = getActivityCategoryBadgeVariant
const resultBadgeVariant = getActivityResultBadgeVariant
const resultLabel = getActivityResultLabel
const formatChannelLabel = formatActivityChannelLabel
const getMetadataEntries = getActivityMetadataEntries

const hasChanges = (event) => {
    return Boolean(event?.changes && Object.keys(event.changes).length > 0)
}

const hasMetadata = (event) => {
    return getMetadataEntries(event?.metadata).length > 0
}

onMounted(() => {
    auditStore.fetchLogs()
})

usePageActions(
    { id: 'activity-refresh', label: 'Обновить журнал', icon: 'refresh', action: () => auditStore.fetchLogs() },
    { id: 'activity-reset', label: 'Сбросить фильтры', icon: 'reset-icon', action: resetAllFilters }
)
</script>

<template>
    <div class="activity-log-view f fdc g12 h-100">
        <div v-if="auditStore.logs.length || auditStore.hasActiveFilters" class="activity-toolbar f fdc g8">
            <div class="activity-toolbar__row f fw-w faic fjcsb g8">
                <div class="activity-search f-g-1">
                    <AppSearchBar
                        id="activity-log-search"
                        :model-value="auditStore.searchQuery"
                        placeholder="Поиск по действию, описанию, инициатору..."
                        aria-label="Поиск по журналу активности"
                        @update:model-value="onSearchInput"
                    />
                </div>

                <div class="activity-filter-controls f fw-w faic g6">
                    <AppSelect
                        :model-value="auditStore.selectedCategory"
                        :options="categoryOptions"
                        placeholder="Категория"
                        aria-label="Фильтр по категории"
                        class="activity-filter-select"
                        @update:model-value="onCategoryChange"
                    />

                    <AppSelect
                        :model-value="auditStore.selectedResult"
                        :options="resultOptions"
                        placeholder="Результат"
                        aria-label="Фильтр по результату"
                        class="activity-filter-select"
                        @update:model-value="onResultChange"
                    />

                    <AppButton
                        variant="outline"
                        size="sm"
                        class="activity-refresh-btn"
                        title="Обновить журнал"
                        :loading="auditStore.isLoading"
                        @click="auditStore.fetchLogs()"
                    >
                        <AppIcon name="refresh" :size="16" />
                        <span>Обновить</span>
                    </AppButton>
                </div>
            </div>

            <div class="activity-date-row f fdc g6 w-100">
                <div class="f faic fjcsb g8 fw-w">
                    <span class="activity-date-label">Период</span>
                    <span class="activity-total">
                        Всего записей: <strong>{{ auditStore.total }}</strong>
                    </span>
                </div>
                <AppTabs
                    v-model="activeDateFilter"
                    :items="dateQuickFilters"
                    variant="pills"
                    size="sm"
                    class="activity-date-tabs"
                    aria-label="Быстрый фильтр по периоду"
                    @change="onDateFilterChange"
                />
            </div>
        </div>

        <section class="activity-panel f fdc">
            <div class="activity-panel__scroll scrollbar f fdc">
                <div v-if="auditStore.isLoading" class="activity-state f fdc faic fjcc g8">
                    <AppSpinner />
                    <span>Загрузка журнала активности...</span>
                </div>

                <AppEmptyState
                    v-else-if="auditStore.error"
                    title="Не удалось загрузить журнал"
                    :description="auditStore.error"
                    action-text="Повторить"
                    @action-click="auditStore.fetchLogs()"
                />
                <div
                    v-else-if="auditStore.logs.length === 0"
                    class="activity-state f fdc faic fjcc g8"
                >
                    <AppIcon name="search" size="36" color="var(--blue__white-mutted-4)" />
                    <strong>{{ auditStore.hasActiveFilters ? 'Ничего не найдено' : 'Нет записей' }}</strong>
                    <p v-if="auditStore.hasActiveFilters">Попробуйте изменить параметры поиска или сбросить фильтры</p>
                    <AppButton
                        v-if="auditStore.hasActiveFilters"
                        variant="outline"
                        class="h-40 px-16 f-s-12"
                        @click="resetAllFilters"
                    >
                        Сбросить фильтры
                    </AppButton>
                </div>

                <AppDataTable v-else class="activity-data-table" :columns="activityColumns" :rows="sortedLogs" mobile-summary-key="summary"
                    :expanded-row-key="expandedEventId" clickable-rows
                    @row-click="event => toggleExpand(event.id)"
                    @header-click="column => column.sortable && toggleSort(column.key)">
                    <template #header="{ column }">
                            <span>{{ column.label }}</span>
                            <span v-if="column.sortable" class="app-data-table__sort-mark app-data-table__sort-mark--hint" aria-hidden="true">
                                {{
                                    sortKey === column.key
                                        ? sortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}
                            </span>
                    </template>
                    <template #cell-time="{ row: event }">
                            <div class="activity-cell-time f fdc g2">
                                <strong class="time-main">{{ event.formatted_time }}</strong>
                                <small class="channel-badge">{{ formatChannelLabel(event.channel) }}</small>
                            </div>
                    </template>
                    <template #cell-actor="{ row: event }">
                            <div class="activity-cell-actor f faic g8">
                                <AppAvatar
                                    :src="event.actor?.avatar || ''"
                                    :name="event.actor?.name || 'Система'"
                                    size="table"
                                />
                                <div class="activity-actor-text f fdc">
                                    <span class="actor-name">{{
                                        event.actor?.name || 'Система'
                                    }}</span>
                                    <small class="actor-role">{{
                                        getRoleLabel(event.actor?.role, 'Система')
                                    }}</small>
                                </div>
                            </div>
                    </template>
                    <template #cell-action="{ row: event }">
                            <div class="activity-cell-action f fdc g4 falis">
                                <AppBadge
                                    :variant="categoryBadgeVariant(event.category)"
                                    size="sm"
                                    pill
                                >
                                    {{ event.action_label || event.action }}
                                </AppBadge>
                                <code class="action-raw">{{ event.action }}</code>
                            </div>
                    </template>
                    <template #cell-summary="{ row: event }">
                            <div class="activity-cell-summary f fdc g2">
                                <span class="summary-text">{{ event.summary }}</span>
                                <small v-if="event.route" class="route-hint">
                                    {{ event.http_method ? `[${event.http_method}] ` : ''
                                    }}{{ event.route }}
                                </small>
                            </div>
                    </template>
                    <template #cell-subject="{ row: event }">
                            <div class="activity-cell-subject">
                                <span v-if="event.subject_type" class="subject-tag if">
                                    {{ event.subject_type }} #{{ event.subject_id }}
                                </span>
                                <span v-else class="activity-dash">—</span>
                            </div>
                    </template>
                    <template #cell-result="{ row: event }">
                            <div class="activity-cell-result">
                                <AppBadge :variant="resultBadgeVariant(event.result)" size="sm">
                                    {{ resultLabel(event.result) }}
                                </AppBadge>
                            </div>
                    </template>
                    <template #cell-details="{ row: event }">
                            <div class="activity-cell-actions text-right">
                                <AppButton
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    icon-only
                                    :title="
                                        expandedEventId === event.id
                                            ? 'Скрыть детали'
                                            : 'Показать детали'
                                    "
                                    :aria-label="
                                        expandedEventId === event.id
                                            ? 'Скрыть детали'
                                            : 'Показать детали'
                                    "
                                    :hint-u="
                                        expandedEventId === event.id
                                            ? 'Скрыть детали'
                                            : 'Показать детали'
                                    "
                                    :aria-expanded="expandedEventId === event.id"
                                    @click.stop="toggleExpand(event.id)"
                                >
                                    <AppIcon
                                        :name="expandedEventId === event.id ? 'arrow-down' : 'eye'"
                                        :size="16"
                                    />
                                </AppButton>
                            </div>
                    </template>
                    <template #row-details="{ row: event }">
                        <div class="activity-row-details">
                            <div class="details-grid">
                                <AppCard variant="outline" padding="sm" class="detail-card">
                                    <template #header>
                                        <h4 class="detail-section-title">Событие</h4>
                                    </template>
                                    <div class="detail-kv-list f fdc">
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">ID записи</span>
                                            <strong class="detail-kv-value">#{{ event.id }}</strong>
                                        </div>
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Время</span>
                                            <span class="detail-kv-value">{{
                                                event.formatted_time || '—'
                                            }}</span>
                                        </div>
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Инициатор</span>
                                            <span class="detail-kv-value">
                                                {{ event.actor?.name || 'Система' }}
                                                <small v-if="event.actor?.role">
                                                    · {{ getRoleLabel(event.actor.role) }}</small
                                                >
                                            </span>
                                        </div>
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Канал</span>
                                            <span class="detail-kv-value">{{
                                                formatChannelLabel(event.channel)
                                            }}</span>
                                        </div>
                                        <div v-if="event.subject_type" class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Объект</span>
                                            <span class="detail-kv-value"
                                                >{{ event.subject_type }} #{{
                                                    event.subject_id
                                                }}</span
                                            >
                                        </div>
                                    </div>
                                </AppCard>

                                <AppCard variant="outline" padding="sm" class="detail-card">
                                    <template #header>
                                        <h4 class="detail-section-title">Запрос</h4>
                                    </template>
                                    <div class="detail-kv-list f fdc">
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Метод</span>
                                            <code class="detail-kv-value">{{
                                                event.http_method
                                                    ? event.http_method.toUpperCase()
                                                    : '—'
                                            }}</code>
                                        </div>
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Маршрут</span>
                                            <code class="detail-kv-value">{{
                                                event.route || '—'
                                            }}</code>
                                        </div>
                                        <div class="detail-kv-row f falis fjcsb g12">
                                            <span class="detail-kv-label">Request ID</span>
                                            <code class="detail-kv-value detail-kv-code">{{
                                                event.request_id || '—'
                                            }}</code>
                                        </div>
                                    </div>
                                </AppCard>

                                <AppCard
                                    v-if="hasChanges(event)"
                                    variant="outline"
                                    padding="sm"
                                    class="detail-card detail-card--wide"
                                >
                                    <template #header>
                                        <h4 class="detail-section-title">
                                            Изменения (было → стало)
                                        </h4>
                                    </template>
                                    <AppDataTable
                                        class="activity-changes-table"
                                        :columns="changeColumns"
                                        :columns-template="'minmax(140px, 1fr) minmax(160px, 1.5fr) minmax(160px, 1.5fr)'"
                                        :rows="getChangeRows(event)"
                                        :row-key="(row, index) => row.key || index"
                                        @header-click="toggleChangesSort"
                                    >
                                        <template #header="{ column }">
                                            <span>{{ column.label }}</span>
                                            <span
                                                v-if="changeSortKey === column.key"
                                                class="app-data-table__sort-mark"
                                            >
                                                {{ changeSortDirection === 'asc' ? '▲' : '▼' }}
                                            </span>
                                        </template>
                                        <template #cell-field="{ row }"
                                            ><code>{{ row.field }}</code></template
                                        >
                                        <template #cell-before="{ row }">{{
                                            row.before !== null && row.before !== undefined
                                                ? row.before
                                                : '—'
                                        }}</template>
                                        <template #cell-after="{ row }">{{
                                            row.after !== null && row.after !== undefined
                                                ? row.after
                                                : '—'
                                        }}</template>
                                    </AppDataTable>
                                </AppCard>

                                <AppCard
                                    v-if="hasMetadata(event)"
                                    variant="outline"
                                    padding="sm"
                                    class="detail-card detail-card--wide"
                                >
                                    <template #header>
                                        <h4 class="detail-section-title">Дополнительные данные</h4>
                                    </template>
                                    <div class="detail-kv-list f fdc">
                                        <div
                                            v-for="entry in getMetadataEntries(event.metadata)"
                                            :key="entry.key"
                                            class="detail-kv-row f falis fjcsb g12"
                                        >
                                            <span class="detail-kv-label">{{ entry.label }}</span>
                                            <span class="detail-kv-value">{{ entry.value }}</span>
                                        </div>
                                    </div>
                                </AppCard>
                            </div>
                        </div>
                    </template>
                </AppDataTable>
            </div>

        </section>
        <AppPageFooter v-if="auditStore.totalPages > 1">
            <AppPagination
                :current-page="auditStore.page"
                :total-pages="auditStore.totalPages"
                @update:current-page="auditStore.setPage"
            />
        </AppPageFooter>
    </div>
</template>

<style scoped src="./ActivityLogView-scoped.css"></style>
