<script setup>
import { ref, onMounted } from 'vue'
import { useAuditLogStore } from '@/features/staff/stores/auditLogStore.js'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppTable from '@/shared/ui/display/AppTable.vue'

const auditStore = useAuditLogStore()

const expandedEventId = ref(null)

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
    { value: 'settings', label: 'Настройки' },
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
        settings: 'neutral',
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

const formatJsonPretty = (data) => {
    if (!data) return ''
    try {
        return JSON.stringify(data, null, 2)
    } catch {
        return String(data)
    }
}

const hasChanges = (event) => {
    return Boolean(event?.changes && Object.keys(event.changes).length > 0)
}

const hasMetadata = (event) => {
    return Boolean(event?.metadata && Object.keys(event.metadata).length > 0)
}

onMounted(() => {
    auditStore.fetchLogs()
})
</script>

<template>
    <div class="activity-log-view f fdc g18">
        
        <div class="activity-toolbar f fdc g12">
            <div class="f fw-w faic fjcsb g12">
                <div class="search-box f-g-1" style="max-width: 460px;">
                    <AppSearchBar id="activity-log-search" :model-value="auditStore.searchQuery"
                        placeholder="Поиск по действию, описанию, инициатору..."
                        aria-label="Поиск по журналу активности" @update:model-value="onSearchInput" />
                </div>

                <div class="filter-controls f fw-w faic g8">
                    <AppSelect :model-value="auditStore.selectedCategory" :options="categoryOptions"
                        placeholder="Категория" aria-label="Фильтр по категории" class="activity-filter-select"
                        style="min-width: 170px;" @update:model-value="onCategoryChange" />

                    <AppSelect :model-value="auditStore.selectedResult" :options="resultOptions" placeholder="Результат"
                        aria-label="Фильтр по результату" class="activity-filter-select" style="min-width: 150px;"
                        @update:model-value="onResultChange" />

                    <AppButton variant="secondary" class="h-40" title="Обновить журнал"
                        :loading="auditStore.isLoading" @click="auditStore.fetchLogs()">
                        <AppIcon name="update" :size="16" />
                        <span>Обновить</span>
                    </AppButton>
                </div>
            </div>

            
            <div class="date-pills f faic g6">
                <span class="date-pills-label text-muted">Период:</span>
                <AppButton v-for="pill in dateQuickFilters" :key="pill.id" variant="ghost" size="sm"
                    class="date-pill-btn" :class="{ active: activeDateFilter === pill.id }"
                    @click="applyDateFilter(pill)">
                    {{ pill.label }}
                </AppButton>

                <span v-if="auditStore.total > 0" class="total-counter text-muted ml-auto">
                    Всего записей: <strong>{{ auditStore.total }}</strong>
                </span>
            </div>
        </div>

        
        <AppCard variant="panel" padding="sm" scrollable class="activity-panel max__height__scroll scroll"
            :loading="auditStore.isLoading" loading-text="Загрузка журнала активности..."
            :empty="auditStore.logs.length === 0" empty-icon="search" empty-title="События не найдены"
            empty-description="Попробуйте изменить параметры поиска или сбросить фильтры">
            <template #empty-actions>
                <AppButton v-if="auditStore.hasActiveFilters" variant="primary" class="h-44 px-24"
                    @click="resetAllFilters">
                    Сбросить фильтры
                </AppButton>
            </template>

            
            <AppTable variant="activity" class="activity-list f fdc g8">
                
                <div class="activity-table-header">
                    <span>Время</span>
                    <span>Инициатор</span>
                    <span>Категория</span>
                    <span>Что сделано</span>
                    <span>Объект</span>
                    <span>Статус</span>
                    <span class="text-right">Детали</span>
                </div>

                
                <div v-for="event in auditStore.logs" :key="event.id" class="activity-row f fdc"
                    :class="{ 'activity-row--expanded': expandedEventId === event.id }">
                    <div class="activity-row-main faic pointer" @click="toggleExpand(event.id)">
                        
                        <div class="activity-cell-time f fdc">
                            <strong class="time-main">{{ event.formatted_time }}</strong>
                            <small class="text-muted channel-badge">{{ event.channel }}</small>
                        </div>

                        
                        <div class="activity-cell-actor f faic g8">
                            <AppAvatar :src="event.actor?.avatar || ''" :name="event.actor?.name || 'Система'"
                                size="sm" />
                            <div class="f fdc">
                                <span class="actor-name">{{ event.actor?.name || 'Система' }}</span>
                                <small class="actor-role text-muted">{{ event.actor?.role || 'Система' }}</small>
                            </div>
                        </div>

                        
                        <div class="activity-cell-action f fdc g4">
                            <AppBadge :variant="categoryBadgeVariant(event.category)" size="sm" pill>
                                {{ event.action_label || event.action }}
                            </AppBadge>
                            <code class="action-raw text-muted">{{ event.action }}</code>
                        </div>

                        
                        <div class="activity-cell-summary f fdc g2">
                            <span class="summary-text">{{ event.summary }}</span>
                            <small v-if="event.route" class="route-hint text-muted">
                                {{ event.http_method ? `[${event.http_method}] ` : '' }}{{ event.route }}
                            </small>
                        </div>

                        
                        <div class="activity-cell-subject">
                            <span v-if="event.subject_type" class="subject-tag">
                                {{ event.subject_type }} #{{ event.subject_id }}
                            </span>
                            <span v-else class="text-muted">—</span>
                        </div>

                        
                        <div class="activity-cell-result">
                            <AppBadge :variant="resultBadgeVariant(event.result)" size="sm">
                                {{ resultLabel(event.result) }}
                            </AppBadge>
                        </div>

                        
                        <div class="activity-cell-actions text-right">
                            <AppButton variant="ghost" size="sm"
                                :aria-expanded="expandedEventId === event.id" @click.stop="toggleExpand(event.id)">
                                <AppIcon :name="expandedEventId === event.id ? 'arrow-down' : 'search'" :size="14" />
                                <span>{{ expandedEventId === event.id ? 'Скрыть' : 'Детали' }}</span>
                            </AppButton>
                        </div>
                    </div>

                    
                    <div v-if="expandedEventId === event.id" class="activity-row-details f fdc g12">
                        <div class="details-grid">
                            
                            <AppCard variant="outline" padding="sm" class="detail-card">
                                <template #header>
                                    <h4 class="m-0 detail-section-title">Техническая информация</h4>
                                </template>
                                <div class="detail-kv-list f fdc g4">
                                    <div class="f fjcsb">
                                        <span class="text-muted">ID записи:</span>
                                        <strong>#{{ event.id }}</strong>
                                    </div>
                                    <div class="f fjcsb">
                                        <span class="text-muted">Request ID:</span>
                                        <code>{{ event.request_id || '—' }}</code>
                                    </div>
                                    <div class="f fjcsb">
                                        <span class="text-muted">Маршрут:</span>
                                        <code>{{ event.http_method }} {{ event.route || '—' }}</code>
                                    </div>
                                    <div class="f fjcsb">
                                        <span class="text-muted">Канал:</span>
                                        <span>{{ event.channel }}</span>
                                    </div>
                                </div>
                            </AppCard>

                            
                            <AppCard v-if="hasChanges(event)" variant="outline" padding="sm" class="detail-card">
                                <template #header>
                                    <h4 class="m-0 detail-section-title">Изменения (До / После)</h4>
                                </template>
                                <AppTable variant="plain" class="changes-table-wrapper">
                                    <table class="changes-table w-100">
                                        <thead>
                                            <tr>
                                                <th>Поле</th>
                                                <th>Было</th>
                                                <th>Стало</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="(val, key) in event.changes" :key="key">
                                                <td class="field-name"><code>{{ key }}</code></td>
                                                <td class="field-before">
                                                    {{ val?.before !== null && val?.before !== undefined ? val.before :
                                                    '—' }}
                                                </td>
                                                <td class="field-after">
                                                    {{ val?.after !== null && val?.after !== undefined ? val.after : '—'
                                                    }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </AppTable>
                            </AppCard>

                            
                            <AppCard v-if="hasMetadata(event)" variant="outline" padding="sm" class="detail-card">
                                <template #header>
                                    <h4 class="m-0 detail-section-title">Метаданные события</h4>
                                </template>
                                <pre class="detail-json-pre">{{ formatJsonPretty(event.metadata) }}</pre>
                            </AppCard>
                        </div>
                    </div>
                </div>
            </AppTable>

            <template v-if="auditStore.totalPages > 1" #footer>
                <div class="activity-pagination f fjcc faic w-100 py-12">
                    <AppPagination :current-page="auditStore.page" :total-pages="auditStore.totalPages"
                        @update:current-page="auditStore.setPage" />
                </div>
            </template>
        </AppCard>
    </div>
</template>
