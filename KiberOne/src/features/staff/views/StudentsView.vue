<script setup>
import { useStudentsDirectory } from '../composables/useStudentsDirectory.js'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import '@/features/staff/styles/staff-layout.css'
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import { useQuickActionsStore, usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'

import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'

import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppPageFooter from '@/shared/ui/actions/AppPageFooter.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'

import { formatLastVisit } from '@/shared/lib/dateHelpers.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import { useSearchTarget } from '@/shared/lib/composables/useSearchTarget.js'

import AppButton from '@/shared/ui/actions/AppButton.vue'

const {
    studentDirectoryStore, modalStore, studentSortOptions, canIssueTemporaryPassword,
    canGenerateLoginLink, isStudentOnline, mobileContainer, isFilterOpen, filterActionLabel,
    selectionMode, openStudentId, mobileSortOptions, mobileCont, toggleDropdownStudent, toggleFilter,
    formattedDate, searchQuery, sortColumn, sortDirections, filters,
    currentPage, groupFilterOptions, birthYearFilterOptions, birthdateFilterOptions,
    contractFilterOptions, statusFilterOptions, filteredAndSortedData, paginatedData,
    paginatedDataMobile, isPaginationEnabled, totalPages, itemsPerPage, getStudentGroupId,
    getStudentGroupName, resetFilters, sortBy, canResetFilters, canResetOutsideEmptyState,
    openViewStudent, openChangeStudent, deleteStudent, confirmResetStudentPassword,
    openStudentActionsMenu, openStudentRowMenu, generateStudentLoginLink, openAddStutentForm,
    studentColumns, onStudentHeaderClick, studentRowClass, studentSelection,
    selectedStudentCount, bulkMenuOptions, bulkMenuValue,
    resetBulkControls, applyBulkAction, toggleStudentSelection,
    toggleAllVisibleStudents, parsePhoneNumbers
} = useStudentsDirectory()

const quickActions = useQuickActionsStore()
const { loadStudents } = studentDirectoryStore
const loading = computed(() => studentDirectoryStore.isLoading)
const loadError = computed(() => studentDirectoryStore.loadError)
const hasStudents = computed(() =>
    !loading.value && !loadError.value && studentDirectoryStore.students.length > 0
)
const retry = () => loadStudents(true).catch(() => {})

useSearchTarget('studentId', () => studentDirectoryStore.students, openViewStudent)

const BULK_TARGET_ACTIONS = ['move', 'status', 'contract']

function registerQuickActions() {
    quickActions.registerAction({
        id: 'students-bulk',
        label: 'Массовые действия',
        icon: 'check-double',
        order: 20,
        hidden: selectedStudentCount.value === 0 || filteredAndSortedData.value.length === 0,
        children: () => {
            // Сброс уровня: меню массовых действий всегда открывается со списка действий.
            resetBulkControls()
            return bulkMenuOptions.value.map(option => (
            BULK_TARGET_ACTIONS.includes(option.value)
                ? {
                    label: option.label,
                    children: () => {
                        bulkMenuValue.value = option.value
                        return bulkMenuOptions.value.map(target => ({
                            label: target.label,
                            action: () => {
                                bulkMenuValue.value = target.value
                                applyBulkAction()
                            }
                        }))
                    }
                }
                : {
                    label: option.label,
                    action: () => {
                        bulkMenuValue.value = option.value
                        applyBulkAction()
                    }
                }
            ))
        }
    })
    quickActions.registerAction({
        id: 'students-add',
        label: 'Добавить ученика',
        icon: 'user-add',
        order: 30,
        action: openAddStutentForm
    })
    quickActions.registerAction({
        id: 'students-reset-filters',
        label: 'Сбросить фильтры',
        icon: 'reset-icon',
        danger: true,
        order: 40,
        hidden: !canResetOutsideEmptyState.value || isFilterOpen.value,
        action: resetFilters
    })
    quickActions.registerAction({
        id: 'students-filter',
        label: filterActionLabel.value,
        icon: isFilterOpen.value ? 'filter-open' : 'filter',
        order: 50,
        hidden: !hasStudents.value,
        action: toggleFilter
    })
}

onMounted(registerQuickActions)

// label/icon/hidden читаются eagerly, поэтому перезаписываем регистрацию только
// при изменении внешних reactive-источников; children-геттеры остаются ленивыми.
watch(
    [
        hasStudents,
        () => filteredAndSortedData.value.length,
        () => selectedStudentCount.value,
        () => canResetOutsideEmptyState.value,
        () => isFilterOpen.value,
        () => filterActionLabel.value
    ],
    registerQuickActions
)

onBeforeUnmount(() => {
    quickActions.unregisterAction('students-bulk')
    quickActions.unregisterAction('students-add')
    quickActions.unregisterAction('students-reset-filters')
    quickActions.unregisterAction('students-filter')
})

const studentEditOptions = computed(() => filteredAndSortedData.value)
usePageActions({
    id: 'students-edit',
    icon: 'edit',
    label: 'Редактировать ученика',
    order: 35,
    get hidden() {
        return !hasStudents.value || !studentEditOptions.value.length
    },
    children: () => studentEditOptions.value.map(student => ({
        label: [student.first_name, student.last_name].filter(Boolean).join(' '),
        action: () => openChangeStudent(student)
    }))
})
</script>
<template>
    <StaffDirectoryShell
        class="group students-page"
        :class="[{ full__screen: modalStore.isFullScreen === true }]"
    >
        <AppLoading v-if="loading" text="Загрузка учеников" />
        <AppEmptyState
            v-else-if="loadError"
            title="Не удалось загрузить учеников"
            action-text="Повторить"
            @action-click="retry"
        />
        <StaffDirectoryToolbar
            v-if="hasStudents"
            v-model="searchQuery"
            input-id="students-search"
            placeholder="Поиск по имени или фамилии"
            aria-label="Поиск учеников"
            class="mobile__vertical__gap__540"
        >
        </StaffDirectoryToolbar>
        <div v-if="hasStudents && isFilterOpen" class="students-filter-panel f fdc g8">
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
                    v-if="groupFilterOptions.length > 2"
                    v-model="filters.groupId"
                    :options="groupFilterOptions"
                    placeholder="Все группы"
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-if="birthYearFilterOptions.length > 1"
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
                    v-if="statusFilterOptions.length > 1"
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
                    size="sm"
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
            v-if="!loading && !loadError && filteredAndSortedData.length === 0"
            icon="search"
            :title="hasStudents ? 'Ничего не найдено' : 'Нет учеников'"
            :description="
                hasStudents
                    ? 'Попробуйте изменить параметры поиска или сбросить фильтры'
                    : 'Добавьте первого ученика в систему'
            "
            class="table__no-data"
        >
            <AppButton
                v-if="hasStudents && canResetFilters"
                variant="outline"
                class="h-40 px-16 f-s-12"
                @click="resetFilters"
            >
                Сбросить фильтры
            </AppButton>
        </AppEmptyState>
        <AppDataTable
            v-else-if="hasStudents"
            class="students-table"
            :class="{ 'has-selection': selectionMode }"
            :columns="studentColumns"
            :rows="paginatedData"
            row-key="id"
            :row-class="studentRowClass"
            :empty="paginatedData.length === 0"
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
                    class="student-selection-check if-center"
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
                    class="student-selection-check if-center"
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
                <div class="student-name-cell f faic g6">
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
                        class="student-placeholder-icon if faic"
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

            <template #cell-cyberons="{ row }">
                <span class="student-balance">{{ row.cyberons ?? 0 }}</span>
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
                        aria-label="Действия ученика"
                        @click.stop="openStudentActionsMenu(row, $event)"
                        @contextmenu.stop.prevent="openStudentActionsMenu(row, $event)"
                    >
                        <AppIcon name="dots-horizontal" size="20" />
                    </AppButton>
                </div>
            </template>
        </AppDataTable>
        <StaffDirectoryMobileList
            v-if="hasStudents && (filteredAndSortedData.length || isFilterOpen)"
            ref="mobileContainer"
        >
            <div v-if="isFilterOpen" class="filtered__mobile f fdc g6 students-mobile-filter-panel w-100">
                <div class="students-mobile-filter-grid f g6 fw w-100">
                    <AppSelect
                        v-if="groupFilterOptions.length > 2"
                        v-model="filters.groupId"
                        :options="groupFilterOptions"
                        placeholder="Все группы"
                        :searchable="false"
                        class="students-filter-select"
                    />
                    <AppSelect
                        v-if="birthYearFilterOptions.length > 1"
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
                        v-if="statusFilterOptions.length > 1"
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
            <div
                v-if="filteredAndSortedData.length"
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
                            v-if="selectionMode"
                            :model-value="studentSelection.isSelected(student)"
                            :id="`student-mobile-${student.id}`"
                            class="student-selection-check if-center"
                            :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                            @update:model-value="toggleStudentSelection(student)"
                            @click.stop
                        />
                        <div class="student-row-main f faic g6">
                            <AppAvatar :src="student.avatar || ''" :name="student.first_name + ' ' + student.last_name" :size="32" aria-hidden="true" />
                            <span class="student-row-name text-truncate" :hint-u="student.first_name + ' ' + student.last_name">
                                {{
                                    isPaginationEnabled
                                        ? (currentPage - 1) * itemsPerPage + index + 1
                                        : index + 1
                                }}. {{ student.first_name + ' ' + student.last_name }}
                            </span>
                            <span
                                v-if="isPlaceholderEmail(student.email)"
                                class="student-placeholder-icon if faic"
                                title="Email-заглушка"
                                role="img"
                                aria-label="Email-заглушка"
                            >
                                <AppIcon name="mail-placeholder" size="16" />
                            </span>
                            <div class="student-row-group f fdc">
                                <span class="text-truncate" :hint-u="getStudentGroupName(student)">{{ getStudentGroupName(student) }}</span>
                                <span
                                    class="student-balance f faic g6"
                                    hint-u="Кибероны на руках"
                                    :aria-label="'Кибероны на руках ' + (student.cyberons ?? 0)"
                                >
                                    <AppIcon name="cyberon" size="16" aria-hidden="true" />
                                    {{ student.cyberons ?? 0 }}
                                </span>
                            </div>
                        </div>
                    </template>
                    <div class="student-card-section">
                        <div class="student-card-row f faic fjcsb g6" v-if="student.email">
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
                        <div class="student-card-row f faic fjcsb g6">
                            <span class="student-card-label">День рождения</span>
                            <span
                                class="student-card-value"
                                :class="{ 'student-card-empty': !student.birthdate }"
                            >
                                {{ formattedDate(student.birthdate) || '—' }}
                            </span>
                        </div>
                        <div class="student-card-divider" />
                        <div class="student-card-row f faic fjcsb g6">
                            <span class="student-card-label">Договор</span>
                            <span class="student-card-value">{{ student.contract || 'Нет' }}</span>
                        </div>
                        <div class="student-card-divider" />
                        <div class="student-card-row f faic fjcsb g6">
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
                        <div class="student-card-row f faic fjcsb g6">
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

                    <div class="student-card-actions f faic fw g6">
                        <AppButton
                            variant="secondary" icon-only icon="eye" title="Информация" hint-u="Информация"
                            @click="openViewStudent(student)"
                        />
                        <AppButton
                            variant="primary" icon-only icon="edit" title="Изменить" hint-u="Изменить"
                            @click="openChangeStudent(student)"
                        />
                        <AppButton
                            v-if="canGenerateLoginLink"
                            variant="primary" icon-only icon="link" title="Ссылка входа" hint-u="Ссылка входа"
                            @click="generateStudentLoginLink(student)"
                        />
                        <AppButton
                            v-if="canIssueTemporaryPassword"
                            variant="secondary" icon-only icon="reset-icon"
                            title="Выдать временный пароль" hint-u="Выдать временный пароль"
                            @click="confirmResetStudentPassword(student)"
                        />
                        <AppButton
                            variant="danger" icon-only icon="trash" title="Удалить" hint-u="Удалить"
                            @click="deleteStudent(student)"
                        />
                    </div>
                </AppMobileListItem>
            </div>
        </StaffDirectoryMobileList>

        <AppPageFooter v-if="totalPages > 1">
            <AppPagination v-model:current-page="currentPage" :total-pages="totalPages" />
        </AppPageFooter>
    </StaffDirectoryShell>
</template>
<style src="./StudentsView-global.css"></style>
