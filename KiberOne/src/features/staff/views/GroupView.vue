<script setup>
import { useGroupDirectory } from '../composables/useGroupDirectory.js'
import AppFloatingPopover from '@/shared/ui/navigation/menus/AppFloatingPopover.vue'
import '@/features/staff/styles/staff-layout.css'

import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'

import AppButton from '@/shared/ui/actions/AppButton.vue'

const {
    modalStore, canManageGroups, isMenuOpenRight, isMenuOpenLeft, isHeadersControls,
    isFloatingActionsReady, floatingActionsTarget, floatingPaginationTarget, isGroupPickerOpen,
    groupSearchQuery, groupSortKey, groupSortDirection, studentSearchQuery, studentSortKey,
    studentSortDirection, groupColumns, groupStudentColumns, onGroupHeaderClick,
    onGroupStudentHeaderClick, groupTableEmptyTitle, groupTableEmptyDescription, selectedGroupId,
    currentPage, sortedGroups, filteredGroups, selectedGroup, selectedGroupMeta,
    groupStudentCount, selectGroupFromPicker, openAddGroupFromPicker, totalPages,
    paginatedStudents, studentSelection, groupRowClass, groupStudentRowClass, bulkAction,
    bulkTargetGroupId, selectedStudentCount, bulkActionOptions, bulkGroupOptions,
    shouldShowBulkGroupPicker, canApplyBulkAction, applyBulkAction, groupStats, formattedDate,
    getStudentName, selectGroup, closeGroup, openEditGroupForm, openChangeStudent, removeGroup,
    toggleStudentSelection, toggleAllVisibleStudents
} = useGroupDirectory()
</script>

<template>
    <StaffDirectoryShell
        class="group groups-page"
        :class="{ full__screen: modalStore.isFullScreen === true }"
    >
        <AppFloatingPopover
            v-if="isFloatingActionsReady"
            v-model="isGroupPickerOpen"
            :target="floatingActionsTarget"
            class="group-picker-floating relative"
            :class="{ open: isGroupPickerOpen }"
            panel-class="group-picker-dropdown f fdc g6 scrollbar"
        >
            <template #trigger="{ toggle }">
                <AppButton
                    class="floating-action-btn group-picker-btn f faic fjcc pointer"
                    :class="{ 'floating-action-btn--success': isGroupPickerOpen }"
                    aria-label="Выбрать группу"
                    hint-u="Выбрать группу"
                    @click="toggle"
                    :aria-expanded="isGroupPickerOpen"
                >
                    <AppIcon name="group" size="24" color="var(--white)" />
                </AppButton>
            </template>
            <div class="group-picker-dropdown__head f faic fjcsb g8">
                <strong>Группы</strong>
                <AppButton
                    v-if="canManageGroups"
                    variant="primary"
                    size="sm"
                    icon="user-add"
                    icon-only
                    class="group-picker-add"
                    aria-label="Добавить группу"
                    title="Добавить группу"
                    @click="openAddGroupFromPicker"
                />
            </div>
            <AppButton
                v-for="group in sortedGroups"
                :key="group.id"
                type="button"
                class="group-picker-item f faic fjcsb g8"
                :class="{ active: Number(selectedGroupId) === Number(group.id) }"
                @click="selectGroupFromPicker(group)"
            >
                <span class="group-picker-item-main f fdc g2 min-w-0">
                    <strong class="text-truncate">{{ group.name }}</strong>
                    <small class="text-truncate">{{ groupStudentCount(group) }} учеников</small>
                </span>
                <AppIcon
                    v-if="Number(selectedGroupId) === Number(group.id)"
                    name="check"
                    size="18"
                    color="var(--interactive-color)"
                />
            </AppButton>
            <span v-if="!sortedGroups.length" class="group-picker-empty">Групп пока нет</span>
        </AppFloatingPopover>

        <Teleport
            v-if="isFloatingActionsReady && selectedGroupId && paginatedStudents.length > 0"
            :to="floatingActionsTarget"
        >
            <div v-if="selectedStudentCount > 0" class="floating-bulk-controls f faic g6">
                <AppSelect
                    v-model="bulkAction"
                    :options="bulkActionOptions"
                    placeholder="Сначала выберите действие"
                    compact
                    class="floating-bulk-select"
                    :searchable="false"
                />
                <AppSelect
                    v-if="shouldShowBulkGroupPicker"
                    v-model="bulkTargetGroupId"
                    :options="bulkGroupOptions"
                    placeholder="Выберите группу"
                    compact
                    class="floating-bulk-select"
                    :searchable="false"
                />
                <AppButton
                    variant="primary"
                    icon-only
                    class="floating-bulk-apply"
                    title="Применить"
                    aria-label="Применить"
                    hint-u="Применить"
                    :disabled="!canApplyBulkAction"
                    @click="applyBulkAction"
                >
                    <AppIcon name="check" size="20" color="var(--white)" />
                </AppButton>
            </div>
            <AppButton
                class="floating-action-btn floating-select-all--mobile f faic fjcc pointer"
                :class="{
                    'floating-action-btn--success':
                        selectedStudentCount > 0 && studentSelection.isAllSelected.value
                }"
                :aria-label="
                    studentSelection.isAllSelected.value ? 'Снять выделение' : 'Выбрать всех'
                "
                :hint-u="studentSelection.isAllSelected.value ? 'Снять выделение' : 'Выбрать всех'"
                @click="toggleAllVisibleStudents"
            >
                <AppIcon
                    :name="studentSelection.isAllSelected.value ? 'reset-icon' : 'check-double'"
                    size="24"
                    color="var(--white)"
                />
            </AppButton>
        </Teleport>

        <div
            class="groups-content f fdc g24 h-100"
            :class="[
                { width__auto: isMenuOpenRight },
                { width__auto: isMenuOpenLeft },
                { height__on__time: isHeadersControls },
                { full__screen: modalStore.isFullScreen }
            ]"
        >
            <AppStatSummaryGrid :items="groupStats" class="groups-stats" />

            <div class="groups-workspace" :class="{ 'is-detail-open': selectedGroup }">
                <section v-if="!selectedGroup" class="groups-directory-panel f fdc g12">
                    <StaffDirectoryToolbar
                        v-model="groupSearchQuery"
                        input-id="groups-search"
                        aria-label="Поиск групп"
                        placeholder="Поиск группы..."
                        class="admin-toolbar"
                    />

                    <AppDataTable
                        class="groups-table"
                        :columns="groupColumns"
                        :rows="filteredGroups"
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
                                <strong class="text-truncate">{{ selectedGroup.name }}</strong>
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
                        v-model="studentSearchQuery"
                        input-id="group-students-search"
                        aria-label="Поиск учеников группы"
                        placeholder="Поиск ученика..."
                        class="admin-toolbar"
                    />

                    <AppDataTable
                        class="group-students-table"
                        :columns="groupStudentColumns"
                        :rows="paginatedStudents"
                        row-key="id"
                        :row-class="groupStudentRowClass"
                        :empty="paginatedStudents.length === 0"
                        empty-title="В этой группе пока нет учеников"
                        empty-description="Добавьте учеников или отредактируйте состав группы"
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
