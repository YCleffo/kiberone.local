<script setup>
import { getRoleLabel } from '@/features/auth/lib/roleLabels.js'
import { computed, ref, onMounted } from 'vue'
import { useAuditLogStore } from '@/features/staff/stores/auditLogStore.js'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import {
    getActivityCategoryBadgeVariant,
    getActivityResultBadgeVariant,
    getActivityResultLabel,
    formatActivityChannelLabel,
    getActivityMetadataEntries
} from '@/features/staff/lib/activityLogUtils.js'

const auditStore = useAuditLogStore()
const { isFloatingActionsReady, floatingPaginationTarget } = useFloatingActionsTarget()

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

const activityColumns = [
    { key: 'time', label: 'Время' },
    { key: 'actor', label: 'Инициатор' },
    { key: 'action', label: 'Категория' },
    { key: 'summary', label: 'Что сделано' },
    { key: 'subject', label: 'Объект' },
    { key: 'result', label: 'Статус' }
]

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

const onSearchInput = (val) => {
    auditStore.setSearch(val)
}

const onCategoryChange = (val) => {
    auditStore.setCategory(val || 'all')
}

const onResultChange = (val) => {
    auditStore.setResult(val || 'all')
}

const applyDateFilter = (filter) => {
    activeDateFilter.value = filter.id
    auditStore.setDateRange(filter.from, filter.to)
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
</script>

<template>
    <div class="activity-log-view f fdc g12 h-100">
        <div class="activity-toolbar f fdc g8">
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

            <div class="activity-date-row f faic fjcsb g8 fw-w">
                <div class="activity-date-pills f faic g6 fw-w">
                    <span class="activity-date-label">Период</span>
                    <AppButton
                        v-for="pill in dateQuickFilters"
                        :key="pill.id"
                        type="button"
                        class="activity-date-pill"
                        :class="{ active: activeDateFilter === pill.id }"
                        @click="applyDateFilter(pill)"
                    >
                        {{ pill.label }}
                    </AppButton>
                </div>
                <span class="activity-total">
                    Всего записей: <strong>{{ auditStore.total }}</strong>
                </span>
            </div>
        </div>

        <section class="activity-panel f fdc">
            <div class="activity-panel__scroll scrollbar f fdc">
                <div v-if="auditStore.isLoading" class="activity-state f fdc faic fjcc g8">
                    <AppSpinner />
                    <span>Загрузка журнала активности...</span>
                </div>

                <div
                    v-else-if="auditStore.logs.length === 0"
                    class="activity-state f fdc faic fjcc g8"
                >
                    <AppIcon name="search" size="36" color="var(--blue__white-mutted-4)" />
                    <strong>События не найдены</strong>
                    <p>Попробуйте изменить параметры поиска или сбросить фильтры</p>
                    <AppButton
                        v-if="auditStore.hasActiveFilters"
                        variant="outline"
                        class="h-40 px-16 f-s-10"
                        @click="resetAllFilters"
                    >
                        Сбросить фильтры
                    </AppButton>
                </div>

                <template v-else>
                    <div class="activity-table-header">
                        <AppButton
                            v-for="column in activityColumns"
                            :key="column.key"
                            type="button"
                            class="activity-th f faic g4"
                            :class="{ 'is-active': sortKey === column.key }"
                            :aria-sort="
                                sortKey === column.key
                                    ? sortDirection === 'asc'
                                        ? 'ascending'
                                        : 'descending'
                                    : 'none'
                            "
                            @click="toggleSort(column.key)"
                        >
                            <span>{{ column.label }}</span>
                            <span class="app-data-table__sort-mark app-data-table__sort-mark--hint" aria-hidden="true">
                                {{
                                    sortKey === column.key
                                        ? sortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}
                            </span>
                        </AppButton>
                        <span class="activity-th activity-th--static text-right">Детали</span>
                    </div>

                    <div
                        v-for="event in sortedLogs"
                        :key="event.id"
                        class="activity-row f fdc"
                        :class="{ 'activity-row--expanded': expandedEventId === event.id }"
                    >
                        <div class="activity-row-main pointer" @click="toggleExpand(event.id)">
                            <div class="activity-cell-time f fdc">
                                <strong class="time-main">{{ event.formatted_time }}</strong>
                                <small class="channel-badge">{{ event.channel }}</small>
                            </div>

                            <div class="activity-cell-actor f faic g8">
                                <AppAvatar
                                    :src="event.actor?.avatar || ''"
                                    :name="event.actor?.name || 'Система'"
                                    size="sm"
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

                            <div class="activity-cell-action f fdc g4">
                                <AppBadge
                                    :variant="categoryBadgeVariant(event.category)"
                                    size="sm"
                                    pill
                                >
                                    {{ event.action_label || event.action }}
                                </AppBadge>
                                <code class="action-raw">{{ event.action }}</code>
                            </div>

                            <div class="activity-cell-summary f fdc g2">
                                <span class="summary-text">{{ event.summary }}</span>
                                <small v-if="event.route" class="route-hint">
                                    {{ event.http_method ? `[${event.http_method}] ` : ''
                                    }}{{ event.route }}
                                </small>
                            </div>

                            <div class="activity-cell-subject">
                                <span v-if="event.subject_type" class="subject-tag">
                                    {{ event.subject_type }} #{{ event.subject_id }}
                                </span>
                                <span v-else class="activity-dash">—</span>
                            </div>

                            <div class="activity-cell-result">
                                <AppBadge :variant="resultBadgeVariant(event.result)" size="sm">
                                    {{ resultLabel(event.result) }}
                                </AppBadge>
                            </div>

                            <div class="activity-cell-actions text-right">
                                <AppButton
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    icon-only
                                    class="activity-details-btn"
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
                        </div>

                        <div v-if="expandedEventId === event.id" class="activity-row-details">
                            <div class="details-grid">
                                <AppCard variant="outline" padding="sm" class="detail-card">
                                    <template #header>
                                        <h4 class="detail-section-title">Событие</h4>
                                    </template>
                                    <div class="detail-kv-list f fdc">
                                        <div class="detail-kv-row">
                                            <span class="detail-kv-label">ID записи</span>
                                            <strong class="detail-kv-value">#{{ event.id }}</strong>
                                        </div>
                                        <div class="detail-kv-row">
                                            <span class="detail-kv-label">Время</span>
                                            <span class="detail-kv-value">{{
                                                event.formatted_time || '—'
                                            }}</span>
                                        </div>
                                        <div class="detail-kv-row">
                                            <span class="detail-kv-label">Инициатор</span>
                                            <span class="detail-kv-value">
                                                {{ event.actor?.name || 'Система' }}
                                                <small v-if="event.actor?.role">
                                                    · {{ getRoleLabel(event.actor.role) }}</small
                                                >
                                            </span>
                                        </div>
                                        <div class="detail-kv-row">
                                            <span class="detail-kv-label">Канал</span>
                                            <span class="detail-kv-value">{{
                                                formatChannelLabel(event.channel)
                                            }}</span>
                                        </div>
                                        <div v-if="event.subject_type" class="detail-kv-row">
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
                                        <div class="detail-kv-row">
                                            <span class="detail-kv-label">Метод</span>
                                            <code class="detail-kv-value">{{
                                                event.http_method
                                                    ? event.http_method.toUpperCase()
                                                    : '—'
                                            }}</code>
                                        </div>
                                        <div class="detail-kv-row">
                                            <span class="detail-kv-label">Маршрут</span>
                                            <code class="detail-kv-value">{{
                                                event.route || '—'
                                            }}</code>
                                        </div>
                                        <div class="detail-kv-row">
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
                                            class="detail-kv-row"
                                        >
                                            <span class="detail-kv-label">{{ entry.label }}</span>
                                            <span class="detail-kv-value">{{ entry.value }}</span>
                                        </div>
                                    </div>
                                </AppCard>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

        </section>
        <teleport
            v-if="isFloatingActionsReady && auditStore.totalPages > 1"
            :to="floatingPaginationTarget"
        >
            <AppPagination
                :current-page="auditStore.page"
                :total-pages="auditStore.totalPages"
                floating
                @update:current-page="auditStore.setPage"
            />
        </teleport>
    </div>
</template>

<style scoped>
.activity-log-view {
    min-height: 0;
    color: var(--interactive-color);
}

.activity-toolbar {
    flex-shrink: 0;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.activity-toolbar__row {
    min-width: 0;
}

.activity-search {
    min-width: 0;
    max-width: 460px;
}

.activity-filter-controls {
    min-width: 0;
}

.activity-filter-select {
    min-width: 170px;
}

.activity-filter-select :deep(.app-select-label) {
    display: none;
}

.activity-filter-select :deep(.app-select-trigger) {
    height: 40px !important;
    min-height: 40px !important;
    padding: 0 var(--padding-12) !important;
    border-radius: var(--ui-radius) !important;
    background: var(--surface-control) !important;
    color: var(--interactive-color) !important;
    box-shadow: var(--shadow-outline-surface) !important;
    font-size: var(--font-size-12) !important;
    font-weight: 500 !important;
}

.activity-filter-select :deep(.app-select-trigger svg) {
    width: 16px;
    height: 16px;
    flex-basis: 16px;
}

.activity-filter-select :deep(.app-select-placeholder) {
    font-size: var(--font-size-12) !important;
}

.activity-date-row {
    min-width: 0;
}

.activity-date-pills {
    gap: var(--gap-6);
}

.activity-date-label {
    font-size: var(--font-size-10);
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    color: var(--blue__white-mutted-6);
}

.activity-date-pill {
    min-height: 30px;
    padding: 0 var(--padding-10);
    border: none;
    border-radius: var(--ui-pill-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    color: var(--interactive-color);
    font-family: var(--kiberone-font-family);
    font-size: var(--font-size-10);
    font-weight: 700;
    letter-spacing: 0.2px;
    text-transform: uppercase;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.activity-date-pill.active {
    background-color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--white);
}

.activity-total {
    font-size: var(--font-size-11);
    color: var(--blue__white-mutted-6);
    white-space: nowrap;
}

.activity-total strong {
    color: var(--interactive-color);
    font-weight: 700;
}

.activity-panel {
    flex: 1 1 auto;
    min-height: 0;
    margin-top: var(--padding-2);
    padding: var(--padding-10) var(--padding-10) 0;
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    overflow: hidden;
}

.activity-panel__scroll {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 0 var(--padding-6) var(--padding-4);
    gap: 0;
    overscroll-behavior: contain;
}

.activity-state {
    min-height: 220px;
    padding: var(--padding-16);
    text-align: center;
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-12);
}

.activity-state strong {
    color: var(--interactive-color);
    font-size: var(--font-size-14);
    font-weight: 700;
}

.activity-state p {
    margin: 0;
    font-size: var(--font-size-11);
}

.activity-table-header,
.activity-row-main {
    display: grid;
    grid-template-columns: 104px 176px 168px minmax(180px, 1fr) 132px 92px 96px;
    gap: var(--gap-10);
    align-items: center;
}

.activity-table-header {
    position: sticky;
    top: 0;
    z-index: 6;
    padding: var(--padding-10) var(--padding-8) var(--padding-8);
    background-color: var(--surface-primary);
    box-shadow:
        inset 0 -1px 0 var(--blue__white-mutted-2),
        0 8px 0 0 var(--surface-primary);
    font-size: var(--font-size-10);
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    color: var(--blue__white-mutted-6);
}

.activity-table-header::before {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    top: -12px;
    height: 12px;
    background-color: var(--surface-primary);
}

.activity-th {
    display: inline-flex;
    align-items: center;
    gap: var(--gap-4);
    min-width: 0;
    padding: 0;
    border: none;
    background: var(--transparent);
    color: var(--blue__white-mutted-6);
    font: inherit;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    text-align: left;
    cursor: pointer;
    transition: color var(--app-transition-speed) var(--motion-ease-standard);
}


.activity-th.is-active {
    color: var(--interactive-color);
}

.activity-th--static {
    cursor: default;
}

.activity-th.is-active .app-data-table__sort-mark--hint {
    opacity: 1;
}

.activity-row {
    margin: 0;
    padding: 0;
    border-radius: 0 !important;
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-2);
    transition: background-color var(--app-transition-speed) var(--motion-ease-standard);
}

.activity-row:last-child {
    box-shadow: none;
}

.activity-row:hover,
.activity-row--expanded {
    background-color: var(--main-color-mutted-1);
}

.activity-row-main {
    padding: var(--padding-6) var(--padding-8);
    box-shadow: none;
}

.activity-cell-time {
    gap: var(--gap-2);
    min-width: 0;
}

.time-main {
    color: var(--interactive-color);
    font-size: var(--font-size-11);
    font-weight: 600;
    line-height: 1.25;
}

.channel-badge {
    font-size: var(--font-size-9);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    color: var(--blue__white-mutted-6);
}

.activity-cell-actor {
    min-width: 0;
}

.activity-actor-text {
    min-width: 0;
}

.actor-name {
    color: var(--interactive-color);
    font-size: var(--font-size-12);
    font-weight: 600;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.actor-role {
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-10);
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.activity-cell-action {
    min-width: 0;
    align-items: flex-start;
}

.action-raw {
    max-width: 100%;
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-10);
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.activity-cell-summary {
    min-width: 0;
}

.summary-text {
    color: var(--interactive-color);
    font-size: var(--font-size-12);
    font-weight: 500;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.route-hint {
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-10);
    font-family: monospace;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.activity-cell-subject {
    min-width: 0;
}

.subject-tag {
    display: inline-flex;
    max-width: 100%;
    padding: var(--padding-3) var(--padding-8);
    border-radius: var(--ui-radius);
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color);
    font-size: var(--font-size-10);
    font-weight: 600;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.activity-dash {
    color: var(--blue__white-mutted-5);
}

.activity-cell-actions {
    justify-self: end;
}

.activity-details-btn {
    border-radius: 100%;
}

.activity-row-details {
    padding: var(--padding-6) var(--padding-8) var(--padding-10);
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--gap-8);
}

.detail-card {
    min-width: 0;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.detail-card--wide {
    grid-column: 1 / -1;
}

.detail-card :deep(.app-card__header) {
    padding: 0 0 var(--padding-6);
}

.detail-section-title {
    margin: 0;
    font-size: var(--font-size-10);
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    color: var(--interactive-color);
}

.detail-kv-list {
    font-size: var(--font-size-12);
    line-height: 1.35;
    color: var(--interactive-color);
    overflow-wrap: anywhere;
}

.detail-kv-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--gap-12);
    padding: var(--padding-5) 0;
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
}

.detail-kv-row:last-child {
    box-shadow: none;
}

.detail-kv-label {
    flex: 0 0 auto;
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-11);
    line-height: 1.4;
}

.detail-kv-value {
    min-width: 0;
    margin-left: auto;
    text-align: right;
    color: var(--interactive-color);
    font-size: var(--font-size-12);
    font-weight: 600;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.detail-kv-value small {
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-11);
    font-weight: 400;
}

.detail-kv-code {
    font-family: monospace;
    font-size: var(--font-size-11);
    font-weight: 500;
    word-break: break-all;
}

.activity-changes-table {
    min-width: 0;
    font-size: var(--font-size-11);
}

@media (min-width: 1041px) {
    .activity-table-header {
        padding: var(--padding-8) var(--padding-10);
        font-size: var(--font-size-11);
    }

    .activity-row-main {
        padding: var(--padding-6) var(--padding-10);
    }

    .time-main {
        font-size: var(--font-size-13);
    }

    .channel-badge {
        font-size: var(--font-size-10);
    }

    .actor-name {
        font-size: var(--font-size-14);
    }

    .actor-role {
        font-size: var(--font-size-11);
    }

    .activity-cell-action :deep(.app-badge),
    .activity-cell-result :deep(.app-badge) {
        min-height: 24px;
        padding: var(--padding-3) var(--padding-10);
        font-size: var(--font-size-11);
    }

    .action-raw {
        font-size: var(--font-size-11);
    }

    .summary-text {
        font-size: var(--font-size-14);
    }

    .route-hint {
        font-size: var(--font-size-11);
    }

    .subject-tag {
        padding: var(--padding-4) var(--padding-9);
        font-size: var(--font-size-11);
    }

    .activity-date-label {
        font-size: var(--font-size-11);
    }

    .activity-date-pill {
        min-height: 32px;
        padding: 0 var(--padding-12);
        font-size: var(--font-size-11);
    }

    .activity-total {
        font-size: var(--font-size-12);
    }

    .activity-filter-select :deep(.app-select-trigger),
    .activity-filter-select :deep(.app-select-placeholder) {
        font-size: var(--font-size-13) !important;
    }

    .detail-section-title {
        font-size: var(--font-size-11);
    }

    .detail-kv-list {
        font-size: var(--font-size-12);
    }

    .activity-state {
        font-size: var(--font-size-13);
    }

    .activity-state strong {
        font-size: var(--font-size-15);
    }
}

@media (max-width: 1240px) {
    .activity-table-header,
    .activity-row-main {
        grid-template-columns: 92px 150px 150px minmax(160px, 1fr) 118px 84px 88px;
        gap: var(--gap-8);
    }
}

@media (max-width: 1040px) {
    .activity-log-view {
        gap: var(--gap-8);
    }

    .activity-toolbar {
        padding: var(--padding-10);
        border-radius: var(--ui-radius);
    }

    .activity-search {
        max-width: none;
        width: 100%;
        flex: 1 1 100%;
    }

    .activity-filter-controls {
        width: 100%;
    }

    .activity-filter-select {
        flex: 1 1 130px;
        min-width: 0;
    }

    .activity-panel {
        padding: var(--padding-8) var(--padding-8) 0;
        border-radius: var(--ui-radius);
    }

    .activity-table-header {
        display: none;
    }

    .activity-panel__scroll {
        padding: 0 var(--padding-2) var(--padding-6);
    }

    .activity-row {
        padding: var(--padding-10) var(--padding-8);
    }

    .activity-row-main {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: var(--gap-6);
        padding: 0;
        box-shadow: none;
    }

    .activity-cell-time {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: var(--gap-8);
    }

    .activity-cell-result {
        align-self: flex-start;
    }

    .activity-cell-summary {
        padding-top: var(--padding-2);
    }

    .activity-cell-actions {
        justify-self: auto;
        align-self: flex-end;
    }

    .activity-row-details {
        padding: var(--padding-6) 0 0;
    }

    .details-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 768px) {
    .activity-toolbar__row {
        align-items: stretch;
    }

    .activity-filter-controls {
        flex-wrap: wrap;
    }

    .activity-filter-select {
        flex: 1 1 120px;
    }

    .activity-refresh-btn {
        flex: 1 1 100%;
        justify-content: center;
    }

    .activity-date-label {
        width: 100%;
    }

    .activity-total {
        margin-left: 0;
    }

    .summary-text {
        font-size: var(--font-size-12);
    }
}
</style>
