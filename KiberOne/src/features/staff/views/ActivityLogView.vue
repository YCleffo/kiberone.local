<script setup>
import { computed, ref, onMounted } from 'vue'
import { useAuditLogStore } from '@/features/staff/stores/auditLogStore.js'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'

const auditStore = useAuditLogStore()

const expandedEventId = ref(null)
const sortKey = ref('')
const sortDirection = ref('asc')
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

const activitySortValue = (event, key) => {
    switch (key) {
        case 'time':
            return event.created_at || event.sort_time || event.formatted_time || ''
        case 'actor':
            return `${event.actor?.name || 'Система'} ${event.actor?.role || ''}`
        case 'action':
            return `${event.action_label || event.action || ''} ${event.action || ''}`
        case 'summary':
            return `${event.summary || ''} ${event.route || ''}`
        case 'subject':
            return event.subject_type ? `${event.subject_type} ${event.subject_id ?? ''}` : ''
        case 'result':
            return resultLabel(event.result)
        default:
            return ''
    }
}

const sortedLogs = computed(() => {
    const logs = [...(auditStore.logs || [])]
    if (!sortKey.value) return logs
    const direction = sortDirection.value === 'desc' ? -1 : 1
    const collator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })
    return logs.sort((a, b) => {
        const left = activitySortValue(a, sortKey.value)
        const right = activitySortValue(b, sortKey.value)
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction
        }
        return collator.compare(String(left ?? ''), String(right ?? '')) * direction
    })
})

const toggleSort = (key) => {
    if (sortKey.value === key) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
        return
    }
    sortKey.value = key
    sortDirection.value = 'asc'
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

const categoryBadgeVariant = (category) => {
    const map = {
        attendance: 'success',
        note: 'info',
        task: 'primary',
        group: 'warning',
        student: 'info',
        module: 'primary',
        staff: 'warning',
        auth: 'secondary',
        settings: 'neutral'
    }
    return map[category] || 'default'
}

const resultBadgeVariant = (result) => {
    if (result === 'success') return 'success'
    if (result === 'denied') return 'warning'
    return 'danger'
}

const resultLabel = (result) => {
    if (result === 'success') return 'Успешно'
    if (result === 'denied') return 'Запрещено'
    return 'Ошибка'
}

const metadataKeyLabels = {
    account_type: 'Тип аккаунта',
    user_id: 'ID пользователя',
    student_id: 'ID ученика',
    staff_id: 'ID сотрудника',
    group_id: 'ID группы',
    module_id: 'ID модуля',
    lesson_id: 'ID занятия',
    homework_id: 'ID задания',
    ip: 'IP-адрес',
    ip_address: 'IP-адрес',
    user_agent: 'Устройство',
    source: 'Источник',
    referer: 'Откуда переход',
    session_id: 'ID сессии'
}

const metadataValueLabels = {
    staff: 'Сотрудник',
    student: 'Ученик',
    parent: 'Родитель',
    admin: 'Администратор',
    superadmin: 'Суперадмин',
    web: 'Веб-интерфейс',
    webapp: 'Веб-приложение',
    api: 'API'
}

const formatChannelLabel = (channel) => {
    const key = String(channel || '').toLowerCase()
    if (metadataValueLabels[key]) return metadataValueLabels[key]
    return key ? key.toUpperCase() : '—'
}

const formatMetadataValue = (value) => {
    if (value === null || value === undefined || value === '') return '—'
    if (typeof value === 'boolean') return value ? 'Да' : 'Нет'
    if (Array.isArray(value)) {
        return value.length ? value.map(formatMetadataValue).join(', ') : '—'
    }
    if (typeof value === 'object') {
        try {
            return JSON.stringify(value)
        } catch {
            return String(value)
        }
    }
    const text = String(value)
    return metadataValueLabels[text.toLowerCase()] || text
}

const getMetadataEntries = (metadata) => {
    if (!metadata || typeof metadata !== 'object') return []
    const flat = {}
    const collect = (source, prefix = '') => {
        for (const [key, value] of Object.entries(source)) {
            const fullKey = prefix ? `${prefix}.${key}` : key
            if (value && typeof value === 'object' && !Array.isArray(value) && !prefix) {
                collect(value, key)
            } else {
                flat[fullKey] = value
            }
        }
    }
    collect(metadata)
    return Object.entries(flat).map(([key, value]) => ({
        key,
        label: metadataKeyLabels[key] || key.replace(/_/g, ' '),
        value: formatMetadataValue(value)
    }))
}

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
                        class="h-40 px-12 f-s-10 activity-refresh-btn"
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
                    <button
                        v-for="pill in dateQuickFilters"
                        :key="pill.id"
                        type="button"
                        class="activity-date-pill"
                        :class="{ active: activeDateFilter === pill.id }"
                        @click="applyDateFilter(pill)"
                    >
                        {{ pill.label }}
                    </button>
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
                        <button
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
                            <span class="activity-sort-mark" aria-hidden="true">
                                {{
                                    sortKey === column.key
                                        ? sortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}
                            </span>
                        </button>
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
                                        event.actor?.role || 'Система'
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
                                    variant="outline"
                                    size="sm"
                                    class="activity-details-btn h-32 px-10 f-s-10"
                                    :aria-expanded="expandedEventId === event.id"
                                    @click.stop="toggleExpand(event.id)"
                                >
                                    <AppIcon
                                        :name="
                                            expandedEventId === event.id ? 'arrow-down' : 'search'
                                        "
                                        :size="14"
                                    />
                                    <span>{{
                                        expandedEventId === event.id ? 'Скрыть' : 'Детали'
                                    }}</span>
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
                                                    · {{ event.actor.role }}</small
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
                                                class="activity-sort-mark"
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

            <footer v-if="auditStore.totalPages > 1" class="activity-pagination f fjcc faic">
                <AppPagination
                    :current-page="auditStore.page"
                    :total-pages="auditStore.totalPages"
                    @update:current-page="auditStore.setPage"
                />
            </footer>
        </section>
    </div>
</template>

<style scoped>
.activity-log-view {
    min-height: 0;
    color: var(--blue__white);
}

.activity-toolbar {
    flex-shrink: 0;
    padding: 10px 12px;
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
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
    padding: 0 12px !important;
    border-radius: 20px !important;
    background: var(--surface-control) !important;
    color: var(--blue__white) !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
    font-size: 12px !important;
    font-weight: 500 !important;
}

.activity-filter-select :deep(.app-select-trigger svg) {
    width: 16px;
    height: 16px;
    flex-basis: 16px;
}

.activity-filter-select :deep(.app-select-placeholder) {
    font-size: 12px !important;
}

.activity-refresh-btn {
    height: 40px !important;
    min-height: 40px !important;
    padding: 0 12px !important;
    border-radius: 20px !important;
    font-size: 10px !important;
    white-space: nowrap;
}

.activity-date-row {
    min-width: 0;
}

.activity-date-pills {
    gap: 6px;
}

.activity-date-label {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    color: var(--blue__white-mutted-6);
}

.activity-date-pill {
    min-height: 30px;
    padding: 0 10px;
    border: none;
    border-radius: 999px;
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    color: var(--blue__white);
    font-family: var(--kiberone-font-family);
    font-size: 10px;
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

.activity-date-pill:hover {
    background-color: var(--main-color-mutted-1);
}

.activity-date-pill.active {
    background-color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--white);
}

.activity-total {
    font-size: 10.5px;
    color: var(--blue__white-mutted-6);
    white-space: nowrap;
}

.activity-total strong {
    color: var(--blue__white);
    font-weight: 700;
}

.activity-panel {
    flex: 1 1 auto;
    min-height: 0;
    margin-top: 2px;
    padding: 10px 10px 0;
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    overflow: hidden;
}

.activity-panel__scroll {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 0 6px 4px;
    gap: 0;
    overscroll-behavior: contain;
}

.activity-state {
    min-height: 220px;
    padding: 16px;
    text-align: center;
    color: var(--blue__white-mutted-6);
    font-size: 12px;
}

.activity-state strong {
    color: var(--blue__white);
    font-size: 14px;
    font-weight: 700;
}

.activity-state p {
    margin: 0;
    font-size: 11px;
}

.activity-table-header,
.activity-row-main {
    display: grid;
    grid-template-columns: 104px 176px 168px minmax(180px, 1fr) 132px 92px 96px;
    gap: 10px;
    align-items: center;
}

.activity-table-header {
    position: sticky;
    top: 0;
    z-index: 6;
    padding: 10px 8px 8px;
    background-color: var(--surface-primary);
    box-shadow:
        inset 0 -1px 0 var(--blue__white-mutted-2),
        0 8px 0 0 var(--surface-primary);
    font-size: 9.5px;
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
    gap: 4px;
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

.activity-th:hover,
.activity-th.is-active {
    color: var(--blue__white);
}

.activity-th--static {
    cursor: default;
}

.activity-sort-mark {
    flex: 0 0 auto;
    font-size: 8px;
    line-height: 1;
    opacity: 0.55;
}

.activity-th.is-active .activity-sort-mark {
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
    padding: 6px 8px;
    box-shadow: none;
}

.activity-cell-time {
    gap: 2px;
    min-width: 0;
}

.time-main {
    color: var(--blue__white);
    font-size: 11px;
    font-weight: 600;
    line-height: 1.25;
}

.channel-badge {
    font-size: 9px;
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
    color: var(--blue__white);
    font-size: 12px;
    font-weight: 600;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.actor-role {
    color: var(--blue__white-mutted-6);
    font-size: 10px;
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
    font-size: 9.5px;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.activity-cell-summary {
    min-width: 0;
}

.summary-text {
    color: var(--blue__white);
    font-size: 12px;
    font-weight: 500;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.route-hint {
    color: var(--blue__white-mutted-6);
    font-size: 9.5px;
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
    padding: 3px 8px;
    border-radius: 10px;
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: 10px;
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
    height: 30px !important;
    min-height: 30px !important;
    padding: 0 8px !important;
    border-radius: 999px !important;
    font-size: 9.5px !important;
    gap: 4px;
    white-space: nowrap;
}

.activity-row-details {
    padding: 6px 8px 10px;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

.detail-card {
    min-width: 0;
    padding: 10px 12px;
    border-radius: 16px;
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.detail-card--wide {
    grid-column: 1 / -1;
}

.detail-card :deep(.app-card__header) {
    padding: 0 0 6px;
}

.detail-section-title {
    margin: 0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    color: var(--blue__white);
}

.detail-kv-list {
    font-size: 11.5px;
    line-height: 1.35;
    color: var(--blue__white);
    overflow-wrap: anywhere;
}

.detail-kv-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 5px 0;
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
}

.detail-kv-row:last-child {
    box-shadow: none;
}

.detail-kv-label {
    flex: 0 0 auto;
    color: var(--blue__white-mutted-6);
    font-size: 11px;
    line-height: 1.4;
}

.detail-kv-value {
    min-width: 0;
    margin-left: auto;
    text-align: right;
    color: var(--blue__white);
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.detail-kv-value small {
    color: var(--blue__white-mutted-6);
    font-size: 10.5px;
    font-weight: 400;
}

.detail-kv-code {
    font-family: monospace;
    font-size: 10.5px;
    font-weight: 500;
    word-break: break-all;
}

.activity-changes-table {
    min-width: 0;
    font-size: 11px;
}

.activity-pagination {
    flex-shrink: 0;
    padding: 8px 12px;
    box-shadow: inset 0 1px 0 var(--blue__white-mutted-2);
}

@media all and (min-width: 1041px) {
    .activity-table-header {
        padding: 8px 10px;
        font-size: 10.5px;
    }

    .activity-row-main {
        padding: 6px 10px;
    }

    .time-main {
        font-size: 12.5px;
    }

    .channel-badge {
        font-size: 10px;
    }

    .actor-name {
        font-size: 13.5px;
    }

    .actor-role {
        font-size: 11px;
    }

    .activity-cell-action :deep(.app-badge),
    .activity-cell-result :deep(.app-badge) {
        min-height: 24px;
        padding: 3px 10px;
        font-size: 11px;
    }

    .action-raw {
        font-size: 10.5px;
    }

    .summary-text {
        font-size: 13.5px;
    }

    .route-hint {
        font-size: 10.5px;
    }

    .subject-tag {
        padding: 4px 9px;
        font-size: 11px;
    }

    .activity-details-btn {
        height: 34px !important;
        min-height: 34px !important;
        padding: 0 12px !important;
        font-size: 10.5px !important;
        gap: 6px;
    }

    .activity-date-label {
        font-size: 11px;
    }

    .activity-date-pill {
        min-height: 32px;
        padding: 0 12px;
        font-size: 10.5px;
    }

    .activity-total {
        font-size: 11.5px;
    }

    .activity-filter-select :deep(.app-select-trigger),
    .activity-filter-select :deep(.app-select-placeholder) {
        font-size: 13px !important;
    }

    .activity-refresh-btn {
        font-size: 10.5px !important;
    }

    .detail-section-title {
        font-size: 11px;
    }

    .detail-kv-list {
        font-size: 12px;
    }

    .detail-json-pre {
        font-size: 11px;
    }

    .activity-state {
        font-size: 13px;
    }

    .activity-state strong {
        font-size: 15px;
    }
}

@media all and (max-width: 1280px) {
    .activity-table-header,
    .activity-row-main {
        grid-template-columns: 92px 150px 150px minmax(160px, 1fr) 118px 84px 88px;
        gap: 8px;
    }
}

@media all and (max-width: 1040px) {
    .activity-log-view {
        gap: 8px;
    }

    .activity-toolbar {
        padding: 10px;
        border-radius: 24px;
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
        padding: 8px 8px 0;
        border-radius: 24px;
    }

    .activity-table-header {
        display: none;
    }

    .activity-panel__scroll {
        padding: 0 2px 6px;
    }

    .activity-row {
        padding: 10px 8px;
        margin: 0;
        border-radius: 0 !important;
        box-shadow: inset 0 -1px 0 var(--blue__white-mutted-2);
    }

    .activity-row:last-child {
        box-shadow: none;
    }

    .activity-row-main {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 6px;
        padding: 0;
        box-shadow: none;
    }

    .activity-cell-time {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .activity-cell-result {
        align-self: flex-start;
    }

    .activity-cell-summary {
        padding-top: 2px;
    }

    .activity-cell-actions {
        justify-self: auto;
        align-self: flex-end;
    }

    .activity-row-details {
        padding: 6px 0 0;
    }

    .details-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media all and (max-width: 640px) {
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
        font-size: 11.5px;
    }
}
</style>
