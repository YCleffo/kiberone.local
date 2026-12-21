<script setup>
import { useStudentsDirectory } from '../composables/useStudentsDirectory.js'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import '@/features/staff/styles/staff-layout.css'

import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'

import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'

import { formatLastVisit } from '@/shared/lib/dateHelpers.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import { useSearchTarget } from '@/shared/lib/composables/useSearchTarget.js'

import AppButton from '@/shared/ui/actions/AppButton.vue'

const {
    studentDirectoryStore, modalStore, studentSortOptions, canIssueTemporaryPassword,
    canGenerateLoginLink, isStudentOnline, mobileContainer, isFilterOpen, filterActionLabel,
    showMobileSelection, openStudentId, mobileSortOptions, mobileCont, isFloatingActionsReady,
    floatingActionsTarget, floatingPaginationTarget, toggleDropdownStudent, toggleFilter,
    handleMobileSelectToggle, formattedDate, searchQuery, sortColumn, sortDirections, filters,
    currentPage, groupFilterOptions, birthYearFilterOptions, birthdateFilterOptions,
    contractFilterOptions, statusFilterOptions, filteredAndSortedData, paginatedData,
    paginatedDataMobile, isPaginationEnabled, totalPages, itemsPerPage, getStudentGroupId,
    getStudentGroupName, resetFilters, sortBy, canResetFilters, canResetOutsideEmptyState,
    openViewStudent, openChangeStudent, deleteStudent, confirmResetStudentPassword,
    openStudentActionsMenu, openStudentRowMenu, generateStudentLoginLink, openAddStutentForm,
    studentColumns, onStudentHeaderClick, studentRowClass, studentSelection,
    selectedStudentCount, isBulkTargetSelection, bulkMenuOptions, bulkMenuLabel, bulkMenuValue,
    canApplyBulkAction, resetBulkControls, applyBulkAction, toggleStudentSelection,
    toggleAllVisibleStudents, gridColumns, parsePhoneNumbers
} = useStudentsDirectory()

useSearchTarget('studentId', () => studentDirectoryStore.students, openViewStudent)
</script>
<template>
    <StaffDirectoryShell
        class="group students-page"
        :class="[{ full__screen: modalStore.isFullScreen === true }]"
    >
        <StaffDirectoryToolbar
            v-model="searchQuery"
            input-id="students-search"
            placeholder="Поиск по имени или фамилии"
            aria-label="Поиск учеников"
            class="mobile__vertical__gap__540 d__none__1040"
        >
        </StaffDirectoryToolbar>
        <div v-if="isFilterOpen" class="students-filter-panel f fdc g8">
            <div class="f faic fjcsb g8 w-100">
                <span class="students-filter-panel__title f faic g6">
                    <AppIcon name="filter" size="16" />
                    Фильтры
                </span>
                <AppButton
                    v-if="canResetOutsideEmptyState"
                    type="button"
                    variant="secondary"
                    size="sm"
                    @click="resetFilters"
                >
                    Сбросить фильтры
                </AppButton>
            </div>
            <div class="students-filter-panel__filters f g6 fw-w">
                <AppSelect
                    v-model="filters.groupId"
                    :options="groupFilterOptions"
                    placeholder="Все группы"
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.birthYear"
                    :options="birthYearFilterOptions"
                    placeholder="Год рождения"
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.birthdateMode"
                    :options="birthdateFilterOptions"
                    placeholder="День рождения"
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.contractMode"
                    :options="contractFilterOptions"
                    placeholder="Договор"
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.status"
                    :options="statusFilterOptions"
                    placeholder="Статус"
                    :searchable="false"
                    class="students-filter-select"
                />
            </div>
            <span class="students-filter-panel__title f faic g6">
                <AppIcon name="arrow-down" size="16" />
                Сортировка
            </span>
            <div class="students-filter-panel__grid f g6 fw-w">
                <AppButton
                    v-for="opt in studentSortOptions"
                    :key="opt.key"
                    :variant="sortColumn === opt.key ? 'primary' : 'outline'"
                    class="students-sort-btn f faic fjcc g6"
                    @click="sortBy(opt.key)"
                >
                    <AppIcon :name="opt.icon" size="15" />
                    <span>{{ opt.label }}</span>
                    <AppIcon
                        name="arrow-down"
                        size="13"
                        class="students-sort-btn__dir"
                        :class="{
                            'students-sort-btn__dir--active': sortColumn === opt.key,
                            'rotate-180':
                                sortColumn === opt.key && sortDirections[opt.key] === 'asc'
                        }"
                    />
                </AppButton>
            </div>
        </div>
        <AppEmptyState
            v-if="!studentDirectoryStore.isLoading && filteredAndSortedData.length === 0"
            icon="search"
            :title="
                canResetFilters
                    ? 'Ученики не найдены'
                    : 'Список учеников пока пуст'
            "
            :description="
                canResetFilters
                    ? 'Попробуйте изменить параметры поиска или сбросить фильтры'
                    : 'Добавьте первого ученика в систему'
            "
            class="table__no-data"
        >
            <AppButton
                v-if="canResetFilters"
                variant="outline"
                class="h-40 px-16 f-s-11"
                @click="resetFilters"
            >
                Сбросить фильтры
            </AppButton>
        </AppEmptyState>
        <AppDataTable
            v-else
            class="students-table"
            :columns="studentColumns"
            :rows="paginatedData"
            :columns-template="gridColumns"
            row-key="id"
            :row-class="studentRowClass"
            :loading="studentDirectoryStore.isLoading"
            :empty="paginatedData.length === 0"
            empty-title="Ученики не найдены"
            @header-click="onStudentHeaderClick"
            clickable-rows
            @row-click="openStudentRowMenu"
            @row-contextmenu="openStudentActionsMenu"
        >
            <template #header="{ column }">
                <AppCheckbox
                    v-if="column.key === 'selection'"
                    :model-value="studentSelection.isAllSelected.value"
                    id="students-table-select-all"
                    class="student-selection-check"
                    :disabled="paginatedData.length === 0"
                    aria-label="Выбрать всех учеников на странице"
                    @update:model-value="toggleAllVisibleStudents"
                    @click.stop
                />
                <template v-else>
                    <span>{{ column.label }}</span>
                    <span v-if="sortColumn === column.key" class="app-data-table__sort-mark">
                        {{ (sortDirections[column.key] || 'asc') === 'asc' ? '▲' : '▼' }}
                    </span>
                </template>
            </template>

            <template #cell-selection="{ row }">
                <AppCheckbox
                    :model-value="studentSelection.isSelected(row)"
                    :id="`student-row-${row.id}`"
                    class="student-selection-check"
                    :aria-label="`Выбрать ученика ${row.first_name} ${row.last_name}`"
                    @update:model-value="toggleStudentSelection(row)"
                    @click.stop
                />
            </template>

            <template #cell-index="{ index }">
                <span
                    class="student-index pointer"
                    @click.stop="openViewStudent(paginatedData[index])"
                >
                    {{
                        isPaginationEnabled
                            ? (currentPage - 1) * itemsPerPage + index + 1
                            : index + 1
                    }}
                </span>
            </template>

            <template #cell-name="{ row }">
                <div class="student-name-cell f g6">
                    <AppButton
                        type="button"
                        class="student-name-link f faic g8"
                        :title="`${row.first_name} ${row.last_name}`"
                        @click="openViewStudent(row)"
                    >
                        <AppAvatar :src="row.avatar || ''" :name="row.first_name + ' ' + row.last_name" size="table" aria-hidden="true" />
                        <span class="text-truncate">{{ row.first_name + ' ' + row.last_name }}</span>
                    </AppButton>
                    <span
                        v-if="isPlaceholderEmail(row.email)"
                        class="student-placeholder-icon"
                        title="Email-заглушка"
                        role="img"
                        aria-label="Email-заглушка"
                    >
                        <AppIcon name="mail-placeholder" size="16" />
                    </span>
                </div>
            </template>

            <template #cell-group="{ row }">
                <span :class="{ 'is-muted': !getStudentGroupId(row) }">{{
                    getStudentGroupName(row)
                }}</span>
            </template>

            <template #cell-birthdate="{ row }">
                <span :class="{ 'is-muted': !row.birthdate }">
                    {{
                        formattedDate(row.birthdate) ? formattedDate(row.birthdate) : 'Отсутствует'
                    }}
                </span>
            </template>

            <template #cell-status="{ row }">
                <span :class="{ 'is-muted': row.status === 'Неактивный' || !row.status }">
                    {{ row.status ? row.status : 'Отсутствует' }}
                </span>
            </template>

            <template #cell-last_visit="{ row }">
                <AppBadge
                    v-if="isStudentOnline(row)"
                    variant="success"
                    dot
                    class="student-online-badge f faic g6"
                >
                    В сети
                </AppBadge>
                <span v-else :class="['student-last-visit-text', { 'is-muted': !row.last_visit }]">
                    {{ formatLastVisit(row.last_visit, false, 'Никогда') }}
                </span>
            </template>

            <template #cell-contract="{ row }">
                <span :class="{ 'is-muted': row.contract === 'Нет' || !row.contract }">
                    {{ row.contract ? row.contract : 'Нет' }}
                </span>
            </template>

            <template #cell-parents="{ row }">
                <span class="text-truncate">{{ row.full_name_of_parents }}</span>
            </template>

            <template #cell-phone="{ row }">
                <span class="text-truncate">{{ row.phone_number }}</span>
            </template>

            <template #cell-actions="{ row }">
                <div class="student-row-actions f faic fjcc">
                    <AppButton
                        type="button"
                        variant="secondary"
                        icon-only
                        class="row-actions-btn"
                        title="Действия"
                        aria-label="Действия"
                        @click.stop="openStudentActionsMenu(row, $event)"
                        @contextmenu.stop.prevent="openStudentActionsMenu(row, $event)"
                    >
                        <AppIcon name="dots-horizontal" size="20" />
                    </AppButton>
                </div>
            </template>
        </AppDataTable>
        <StaffDirectoryMobileList ref="mobileContainer">
            <div class="filtered__mobile f fdc g6">
                <div class="f g12 fjcsb faic mobile__vertical__gap__540 w-100">
                    <AppSearchBar
                        id="students-mobile-search"
                        v-model="searchQuery"
                        placeholder="Поиск по имени или фамилии"
                        aria-label="Поиск учеников"
                    />
                    <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                        <div
                            v-if="selectedStudentCount > 0 && filteredAndSortedData.length > 0"
                            class="floating-bulk-controls f faic g6"
                        >
                            <AppSelect
                                v-model="bulkMenuValue"
                                :options="bulkMenuOptions"
                                :placeholder="bulkMenuLabel"
                                :show-back="isBulkTargetSelection"
                                back-label="Назад"
                                compact
                                class="floating-bulk-select"
                                @back="resetBulkControls"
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
                            v-if="filteredAndSortedData.length > 0"
                            class="floating-action-btn floating-select-all--mobile f faic fjcc pointer"
                            :class="{
                                'floating-action-btn--success':
                                    selectedStudentCount > 0 && studentSelection.isAllSelected.value
                            }"
                            :aria-label="
                                studentSelection.isAllSelected.value
                                    ? 'Снять выделение'
                                    : 'Выбрать всех'
                            "
                            :hint-u="
                                studentSelection.isAllSelected.value
                                    ? 'Снять выделение'
                                    : 'Выбрать всех'
                            "
                            @click="handleMobileSelectToggle"
                        >
                            <AppIcon
                                :name="
                                    studentSelection.isAllSelected.value
                                        ? 'reset-icon'
                                        : 'check-double'
                                "
                                size="24"
                                color="var(--white)"
                            />
                        </AppButton>
                        <AppButton
                            class="floating-action-btn floating-action-btn--success f faic fjcc pointer"
                            title="Добавить ученика"
                            aria-label="Добавить ученика"
                            hint-u="Добавить ученика"
                            @click="openAddStutentForm"
                        >
                            <AppIcon name="user-add" size="24" color="var(--white)" />
                        </AppButton>
                        <AppButton
                            v-if="canResetOutsideEmptyState && !isFilterOpen"
                            class="floating-action-btn floating-action-btn--danger f faic fjcc pointer"
                            title="Сбросить фильтры"
                            aria-label="Сбросить фильтры"
                            hint-u="Сбросить фильтры"
                            @click="resetFilters"
                        >
                            <AppIcon name="reset-icon" size="24" color="var(--white)" />
                        </AppButton>
                        <AppButton
                            @click="toggleFilter"
                            class="floating-action-btn f faic fjcc pointer"
                            :class="{ 'floating-action-btn--danger': isFilterOpen }"
                            :title="filterActionLabel"
                            :aria-label="filterActionLabel"
                            :hint-u="filterActionLabel"
                        >
                            <AppIcon
                                :name="isFilterOpen ? 'filter-open' : 'filter'"
                                size="24"
                                color="var(--white)"
                            />
                        </AppButton>
                    </teleport>
                </div>
                <div class="f fdc g12 mob__filter">
                    <div v-if="isFilterOpen" class="f fdc g6 students-mobile-filter-panel w-100">
                        <div class="students-mobile-filter-grid f g6 fw w-100">
                            <AppSelect
                                v-model="filters.groupId"
                                :options="groupFilterOptions"
                                placeholder="Все группы"
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.birthYear"
                                :options="birthYearFilterOptions"
                                placeholder="Год рождения"
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.birthdateMode"
                                :options="birthdateFilterOptions"
                                placeholder="День рождения"
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.contractMode"
                                :options="contractFilterOptions"
                                placeholder="Договор"
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.status"
                                :options="statusFilterOptions"
                                placeholder="Статус"
                                :searchable="false"
                                class="students-filter-select"
                            />
                        </div>
                        <div class="f faic g6 w-100">
                            <AppSelect
                                :model-value="sortColumn || ''"
                                :options="mobileSortOptions"
                                placeholder="Сортировка"
                                class="f-g-1 min-w-0"
                                @update:model-value="sortBy"
                                :searchable="false"
                            />
                            <AppButton
                                v-if="canResetOutsideEmptyState"
                                type="button"
                                variant="secondary"
                                icon-only
                                title="Сбросить фильтры"
                                aria-label="Сбросить фильтры"
                                hint-u="Сбросить фильтры"
                                @click="resetFilters"
                            >
                                <AppIcon name="reset-icon" size="18" />
                            </AppButton>
                        </div>
                    </div>
                </div>
            </div>
            <div
                class="scroll__dropdown w-100 f fdc g6 d__none__up__1040 students__view scrollbar"
                ref="mobileCont"
            >
                <AppMobileListItem
                    v-for="(student, index) in paginatedDataMobile"
                    :key="student.id"
                    compact
                    :is-open="openStudentId === student.id"
                    @toggle="toggleDropdownStudent(student.id, $event)"
                >
                    <template #header>
                        <AppCheckbox
                            v-if="showMobileSelection"
                            :model-value="studentSelection.isSelected(student)"
                            :id="`student-mobile-${student.id}`"
                            class="student-selection-check"
                            :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                            @update:model-value="toggleStudentSelection(student)"
                            @click.stop
                        />
                        <div class="f fjcsb faic g6 fwrap">
                            <AppAvatar :src="student.avatar || ''" :name="student.first_name + ' ' + student.last_name" :size="32" aria-hidden="true" />
                            <span
                                >{{
                                    isPaginationEnabled
                                        ? (currentPage - 1) * itemsPerPage + index + 1
                                        : index + 1
                                }}. {{ student.first_name + ' ' + student.last_name }}</span
                            >
                            <span
                                v-if="isPlaceholderEmail(student.email)"
                                class="student-placeholder-icon"
                                title="Email-заглушка"
                                role="img"
                                aria-label="Email-заглушка"
                            >
                                <AppIcon name="mail-placeholder" size="16" />
                            </span>
                            <span>{{ getStudentGroupName(student) }}</span>
                        </div>
                    </template>
                    <div class="student-card-section">
                        <div class="student-card-row" v-if="student.email">
                            <span class="student-card-label">Эл. почта</span>
                            <span class="student-card-value f faic g6 fwrap">
                                <span class="text-truncate">{{ student.email }}</span>
                                <AppBadge
                                    v-if="isPlaceholderEmail(student.email)"
                                    variant="warning"
                                    size="sm"
                                >
                                    Email-заглушка
                                </AppBadge>
                            </span>
                        </div>
                        <div class="student-card-divider" v-if="student.email" />
                        <div class="student-card-row">
                            <span class="student-card-label">День рождения</span>
                            <span
                                class="student-card-value"
                                :class="{ 'student-card-empty': !student.birthdate }"
                            >
                                {{ formattedDate(student.birthdate) || '—' }}
                            </span>
                        </div>
                        <div class="student-card-divider" />
                        <div class="student-card-row">
                            <span class="student-card-label">Договор</span>
                            <span class="student-card-value">{{ student.contract || 'Нет' }}</span>
                        </div>
                        <div class="student-card-divider" />
                        <div class="student-card-row">
                            <span class="student-card-label">Статус</span>
                            <span
                                class="student-card-value"
                                :class="{
                                    'student-status-active': student.status === 'Активный',
                                    'student-status-inactive':
                                        student.status && student.status !== 'Активный',
                                    'student-card-empty': !student.status
                                }"
                                >{{ student.status || '—' }}</span
                            >
                        </div>
                        <div class="student-card-divider" />
                        <div class="student-card-row">
                            <span class="student-card-label">Последний визит</span>
                            <span
                                class="student-card-value"
                                :class="{
                                    'student-status-active': isStudentOnline(student),
                                    'student-card-empty':
                                        !student.last_visit && !isStudentOnline(student)
                                }"
                            >
                                <AppBadge
                                    v-if="isStudentOnline(student)"
                                    variant="success"
                                    dot
                                    class="student-online-badge f faic g6"
                                >
                                    В сети
                                </AppBadge>
                                <template v-else>
                                    {{ formatLastVisit(student.last_visit, false, 'Никогда') }}
                                </template>
                            </span>
                        </div>
                    </div>

                    <div
                        class="student-card-section"
                        v-if="student.full_name_of_parents || student.phone_number"
                    >
                        <div
                            class="student-card-col f fdc falis"
                            v-if="student.full_name_of_parents"
                        >
                            <span class="student-card-label">ФИО Родителя</span>
                            <span class="student-card-value">{{
                                student.full_name_of_parents
                            }}</span>
                        </div>
                        <div
                            class="student-card-divider"
                            v-if="student.full_name_of_parents && student.phone_number"
                        />
                        <div class="student-card-col f fdc falis" v-if="student.phone_number">
                            <span class="student-card-label">Номер телефона</span>
                            <span class="f fwrap g6">
                                <a
                                    v-for="phone in parsePhoneNumbers(student.phone_number)"
                                    :key="phone"
                                    :href="`tel:${phone}`"
                                    class="student-card-phone"
                                    >{{ phone }}</a
                                >
                            </span>
                        </div>
                    </div>

                    <AppButton
                        variant="secondary"
                        block
                        class="student-btn-info"
                        @click="openViewStudent(student)"
                    >
                        Информация
                    </AppButton>
                    <div class="f g6 w-100">
                        <AppButton
                            variant="primary"
                            class="student-btn-edit f-g-1"
                            @click="openChangeStudent(student)"
                        >
                            Изменить
                        </AppButton>
                        <AppButton
                            v-if="canGenerateLoginLink"
                            variant="primary"
                            class="student-btn-edit f-g-1"
                            @click="generateStudentLoginLink(student)"
                        >
                            Ссылка входа
                        </AppButton>
                        <AppButton
                            v-if="canIssueTemporaryPassword"
                            variant="primary"
                            class="student-btn-edit f-g-1"
                            @click="confirmResetStudentPassword(student)"
                        >
                            Выдать временный пароль
                        </AppButton>
                        <AppButton
                            variant="danger"
                            class="student-btn-delete f-g-1"
                            @click="deleteStudent(student)"
                        >
                            Удалить
                        </AppButton>
                    </div>
                </AppMobileListItem>
            </div>
        </StaffDirectoryMobileList>

        <teleport v-if="isFloatingActionsReady && totalPages > 1" :to="floatingPaginationTarget">
            <AppPagination v-model:current-page="currentPage" :total-pages="totalPages" floating />
        </teleport>
    </StaffDirectoryShell>
</template>
<style src="./StudentsView-global.css"></style>
