<script setup>
import { useGroupDirectory } from '../composables/useGroupDirectory.js'
import '@/features/staff/styles/staff-layout.css'
import { onBeforeUnmount, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'

import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'

import AppButton from '@/shared/ui/actions/AppButton.vue'

const {
    modalStore, canManageGroups, isHeadersControls,
    floatingPaginationTarget, isFloatingActionsReady, groupSearchQuery, groupSortKey, groupSortDirection, studentSearchQuery, studentSortKey,
    studentSortDirection, groupColumns, groupStudentColumns, onGroupHeaderClick,
    onGroupStudentHeaderClick, groupTableEmptyTitle, groupTableEmptyDescription, groupsLoading, studentsLoading, groupsError, studentsError, retryGroups, retryStudents, selectedGroupId,
    currentPage, sortedGroups, filteredGroups, selectedGroup, selectedGroupMeta,
    groupStudentCount, selectGroupFromPicker, openAddGroupFromPicker, totalPages,
    paginatedStudents, selectedGroupStudents, studentSelection, groupRowClass, groupStudentRowClass, bulkAction,
    bulkTargetGroupId, selectedStudentCount, bulkActionOptions, bulkGroupOptions,
    applyBulkAction, groupStats, formattedDate,
    getStudentName, selectGroup, closeGroup, openEditGroupForm, openChangeStudent, removeGroup,
    toggleStudentSelection, toggleAllVisibleStudents
} = useGroupDirectory()

const router = useRouter()
const quickActions = useQuickActionsStore()

function registerQuickActions() {
    quickActions.registerAction({
        id: 'group-picker',
        label: sortedGroups.value.length ? 'Группа' : 'Добавить группу',
        icon: 'group',
        order: 10,
        hidden: groupsLoading.value || Boolean(groupsError.value) || (!sortedGroups.value.length && !canManageGroups.value),
        action: sortedGroups.value.length ? undefined : openAddGroupFromPicker,
        children: sortedGroups.value.length ? () => [
            ...(canManageGroups.value
                ? [{ label: 'Добавить группу', icon: 'user-add', action: openAddGroupFromPicker }]
                : []),
            ...sortedGroups.value.map(group => ({
                label: group.name,
                icon: 'group',
                action: () => selectGroupFromPicker(group)
            }))
        ] : undefined
    })
    quickActions.registerAction({
        id: 'group-mafia',
        label: 'Мафия в этой группе',
        icon: 'group',
        order: 20,
        hidden: !selectedGroup.value,
        action: () => router.push({ name: 'mafia', query: { group: selectedGroup.value.id } })
    })
    quickActions.registerAction({
        id: 'group-edit',
        label: 'Редактировать группу',
        icon: 'edit',
        order: 30,
        hidden: !canManageGroups.value || !selectedGroup.value,
        action: () => openEditGroupForm(selectedGroup.value)
    })
    quickActions.registerAction({
        id: 'group-delete',
        label: 'Удалить группу',
        icon: 'trash',
        danger: true,
        order: 40,
        hidden: !canManageGroups.value || !selectedGroup.value,
        action: () => removeGroup(selectedGroup.value)
    })
    quickActions.registerAction({
        id: 'group-select-all',
        label: studentSelection.isAllSelected.value ? 'Снять выделение' : 'Выбрать всех',
        icon: studentSelection.isAllSelected.value ? 'reset-icon' : 'check-double',
        order: 50,
        hidden: !selectedGroupId.value || paginatedStudents.value.length === 0,
        action: toggleAllVisibleStudents
    })
    quickActions.registerAction({
        id: 'group-bulk',
        label: 'Массовые действия',
        icon: 'check-double',
        order: 60,
        hidden: selectedStudentCount.value === 0 || !selectedGroupId.value || paginatedStudents.value.length === 0,
        children: () => bulkActionOptions.map(option => (
            option.value === 'move'
                ? {
                    label: option.label,
                    children: () => {
                        bulkAction.value = 'move'
                        return bulkGroupOptions.map(group => ({
                            label: group.label,
                            action: () => {
                                bulkTargetGroupId.value = group.value
                                applyBulkAction()
                            }
                        }))
                    }
                }
                : {
                    label: option.label,
                    action: () => {
                        bulkAction.value = option.value
                        applyBulkAction()
                    }
                }
        ))
    })
}

onMounted(registerQuickActions)

// hidden/label читаются eagerly (права, выбранная группа, выделение) —
// перезаписываем регистрацию при изменении этих источников; children-геттеры
// со списком групп остаются ленивыми.
watch(
    [
        groupsLoading, groupsError, () => sortedGroups.value.length,
        () => canManageGroups.value,
        () => selectedGroup.value,
        () => studentSelection.isAllSelected.value,
        () => selectedGroupId.value,
        () => paginatedStudents.value.length,
        () => selectedStudentCount.value
    ],
    registerQuickActions
)

onBeforeUnmount(() => {
    ;['group-picker', 'group-mafia', 'group-edit', 'group-delete', 'group-select-all', 'group-bulk']
        .forEach(id => quickActions.unregisterAction(id))
})
</script>

<template>
    <StaffDirectoryShell
        class="group groups-page"
        :class="{ full__screen: modalStore.isFullScreen === true }"
    >
        <div
            class="groups-content f fdc g24 h-100"
            :class="[
                { height__on__time: isHeadersControls },
                { full__screen: modalStore.isFullScreen }
            ]"
        >
            <AppStatSummaryGrid v-if="sortedGroups.length && !groupsLoading && !groupsError" :items="groupStats" class="groups-stats" />

            <div class="groups-workspace scrollbar" :class="{ 'is-detail-open': selectedGroup }">
                <section v-if="!selectedGroup" class="groups-directory-panel f fdc g12">
                    <StaffDirectoryToolbar
                        v-if="!groupsLoading && !groupsError && sortedGroups.length > 0"
                        v-model="groupSearchQuery"
                        input-id="groups-search"
                        aria-label="Поиск групп"
                        placeholder="Поиск группы..."
                        class="admin-toolbar"
                    />

                    <AppEmptyState
                        v-if="groupsError"
                        title="Не удалось загрузить группы"
                        action-text="Повторить"
                        @action-click="retryGroups"
                    />
                    <AppDataTable
                        v-else
                        class="groups-table"
                        :columns="groupColumns"
                        :rows="filteredGroups"
                        :loading="groupsLoading"
                        row-key="id"
                        clickable-rows
                        :row-class="groupRowClass"
                        :empty="filteredGroups.length === 0"
                        :empty-title="groupTableEmptyTitle"
                        :empty-description="groupTableEmptyDescription"
                        @header-click="onGroupHeaderClick"
                        @row-click="selectGroup"
                    >
                        <template #header="{ column }">
                            <template v-if="column.key === 'actions'">Действия</template>
                            <template v-else>
                                <span>{{ column.label }}</span>
                                <span
                                    v-if="groupSortKey === column.key"
                                    class="app-data-table__sort-mark"
                                >
                                    {{ groupSortDirection === 'asc' ? '▲' : '▼' }}
                                </span>
                            </template>
                        </template>
                        <template #cell-name="{ row }">
                            <div class="group-table-name f fdc g4 min-w-0">
                                <strong class="text-truncate" :title="row.name">{{ row.name }}</strong>
                                <small class="text-truncate">ID: {{ row.id }}</small>
                            </div>
                        </template>
                        <template #cell-day="{ row }"
                            ><span>{{ row.day || '—' }}</span></template
                        >
                        <template #cell-time="{ row }"
                            ><span>{{ row.time || '—' }}</span></template
                        >
                        <template #cell-students="{ row }"
                            ><span>{{ groupStudentCount(row) }}</span></template
                        >
                        <template #cell-modules="{ row }"
                            ><span>{{ row.module_count ?? 0 }}</span></template
                        >
                        <template #cell-actions="{ row }">
                            <div class="group-row-actions f faic fjcc g6">
                                <AppButton
                                    v-if="canManageGroups"
                                    variant="primary"
                                    size="sm"
                                    icon="edit"
                                    icon-only
                                    title="Редактировать"
                                    aria-label="Редактировать группу"
                                    @click.stop="openEditGroupForm(row)"
                                />
                                <AppButton
                                    v-if="canManageGroups"
                                    variant="danger"
                                    size="sm"
                                    icon="trash"
                                    icon-only
                                    title="Удалить группу"
                                    aria-label="Удалить группу"
                                    @click.stop="removeGroup(row)"
                                />
                            </div>
                        </template>
                    </AppDataTable>
                </section>

                <section v-else class="groups-students-panel f fdc g12">
                    <div class="selected-group-heading f fjcsb faic g12">
                        <div class="selected-group-title f faic g12 min-w-0">
                            <AppButton
                                variant="secondary"
                                icon="arrow-down"
                                icon-only
                                class="btn-back-group"
                                title="Назад к группам"
                                @click="closeGroup"
                            />
                            <div class="f fdc g4 min-w-0">
                                <strong class="text-truncate" :title="selectedGroup.name">{{ selectedGroup.name }}</strong>
                                <span class="selected-group-schedule text-truncate">{{
                                    selectedGroupMeta
                                }}</span>
                            </div>
                        </div>
                        <div class="selected-group-actions f faic g6">
                            <AppButton
                                :to="{ name: 'mafia', query: { group: selectedGroup.id } }"
                                variant="primary"
                                size="sm"
                                icon="group"
                                aria-label="Мафия в этой группе"
                            >Мафия</AppButton>
                            <AppButton
                                v-if="canManageGroups"
                                variant="primary"
                                size="sm"
                                icon="edit"
                                icon-only
                                title="Редактировать группу"
                                aria-label="Редактировать группу"
                                @click="openEditGroupForm(selectedGroup)"
                            />
                            <AppButton
                                v-if="canManageGroups"
                                variant="danger"
                                size="sm"
                                icon="trash"
                                icon-only
                                title="Удалить группу"
                                aria-label="Удалить группу"
                                @click="removeGroup(selectedGroup)"
                            />
                        </div>
                    </div>

                    <StaffDirectoryToolbar
                        v-if="!studentsLoading && !studentsError && selectedGroupStudents.length > 0"
                        v-model="studentSearchQuery"
                        input-id="group-students-search"
                        aria-label="Поиск учеников группы"
                        placeholder="Поиск ученика..."
                        class="admin-toolbar"
                    />

                    <AppEmptyState
                        v-if="studentsError"
                        title="Не удалось загрузить учеников"
                        action-text="Повторить"
                        @action-click="retryStudents"
                    />
                    <AppDataTable
                        v-else
                        :loading="studentsLoading"
                        class="group-students-table"
                        :columns="groupStudentColumns"
                        :rows="paginatedStudents"
                        row-key="id"
                        :row-class="groupStudentRowClass"
                        :empty="paginatedStudents.length === 0"
                        :empty-title="selectedGroupStudents.length ? 'Ничего не найдено' : 'В группе нет учеников'"
                        :empty-description="selectedGroupStudents.length
                            ? 'Попробуйте изменить поисковый запрос'
                            : 'Добавьте учеников или отредактируйте состав группы'"
                        @header-click="onGroupStudentHeaderClick"
                    >
                        <template #header="{ column }">
                            <AppCheckbox
                                v-if="column.key === 'selection'"
                                :model-value="studentSelection.isAllSelected.value"
                                id="group-students-header-select-all"
                                :disabled="paginatedStudents.length === 0"
                                aria-label="Выбрать всех учеников группы"
                                @update:model-value="toggleAllVisibleStudents"
                                @click.stop
                            />
                            <template v-else-if="column.key === 'actions'">Действия</template>
                            <template v-else>
                                <span>{{ column.label }}</span>
                                <span
                                    v-if="studentSortKey === column.key"
                                    class="app-data-table__sort-mark"
                                >
                                    {{ studentSortDirection === 'asc' ? '▲' : '▼' }}
                                </span>
                            </template>
                        </template>
                        <template #cell-selection="{ row }">
                            <AppCheckbox
                                :model-value="studentSelection.isSelected(row)"
                                :id="`group-student-${row.id}`"
                                :aria-label="`Выбрать ученика ${getStudentName(row)}`"
                                @update:model-value="toggleStudentSelection(row)"
                                @click.stop
                            />
                        </template>
                        <template #cell-name="{ row }">
                            <div class="f fdc min-w-0">
                                <strong class="text-truncate">{{ getStudentName(row) }}</strong>
                                <small>ID: {{ row.id }}</small>
                            </div>
                        </template>
                        <template #cell-birthdate="{ row }"
                            ><span>{{ formattedDate(row.birthdate) }}</span></template
                        >
                        <template #cell-present="{ row }"
                            ><span>{{ row.present }}</span></template
                        >
                        <template #cell-absent="{ row }"
                            ><span>{{ row.absent }}</span></template
                        >
                        <template #cell-cyberon="{ row }"
                            ><span>{{ row.cyberon }}</span></template
                        >
                        <template #cell-status="{ row }"
                            ><span>{{ row.status || 'Не указан' }}</span></template
                        >
                        <template #cell-actions="{ row }">
                            <AppButton
                                variant="primary"
                                size="sm"
                                icon="edit"
                                icon-only
                                title="Редактировать"
                                aria-label="Редактировать"
                                @click="openChangeStudent(row)"
                            />
                        </template>
                    </AppDataTable>
                </section>
            </div>
        </div>
        <teleport v-if="isFloatingActionsReady && totalPages > 1" :to="floatingPaginationTarget">
            <AppPagination v-model:current-page="currentPage" :total-pages="totalPages" floating />
        </teleport>
    </StaffDirectoryShell>
</template>
<style scoped src="./GroupView-scoped.css"></style>
