<script setup>
import { useAttendanceView } from '../composables/useAttendanceView.js'
import '@/features/staff/styles/attendance.css'
import '@/features/staff/styles/staff-layout.css'

import { onBeforeUnmount, ref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'

import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'

import AppIcon from '@/shared/ui/system/AppIcon.vue'

import AttendanceModuleControl from '@/features/staff/components/AttendanceModuleControl.vue'
import AttendanceDesktopTable from '@/features/staff/components/AttendanceDesktopTable.vue'
import AttendanceMobileList from '@/features/staff/components/AttendanceMobileList.vue'
import StaffStudentPicker from '@/features/staff/public/StaffStudentPicker.vue'

import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'

import AppForm from '@/shared/ui/forms/AppForm.vue'

const {
    errorModalStore, groupsStore, studentDirectoryStore, attendanceSortKey,
    attendanceSortDirection, toggleAttendanceSort, isFullscreen,
    isAttendanceLoading,
    canGenerateLoginLink, openViewStudent, openEditStudent, generateStudentLoginLink,
    handleDeleteAttendance, selectedDate, topDropdownStates, calendar, selectDate, isSelected,
    isHeadersControls, attendanceValues, selectedGroupId,
    selectedModule, openAddHomeworkWithGroup, mobileCont, container, retryAttendance, isMobile, selectGroup,
    selectGroupFromTop, resetGroup, preventTopDateOpenWithoutGroup,
    selectedGroupTopLabel, showTopSelection, uiState, selectedDateTopLabel,
    filteredStudents, attendanceSelection, selectedAttendanceIds, selectedAttendanceCount,
    toggleAttendanceStudentSelection, toggleAllAttendanceStudents, clearAttendanceSelection,
    setSelectedAttendancePresence, handleModuleChange, setFocus, handleAttendanceChange,
    handleUpdateItem, confirmSubmitAttendance, gridColumns, tableMinWidth, showMobileDropdowns,
    moduleControlLabel, isMounted
} = useAttendanceView()

const router = useRouter()
const modalStore = useModalStore()
const quickActions = useQuickActionsStore()

const pickerGroupId = ref('')

watch(
    () => topDropdownStates.groupDropdown,
    (open) => {
        if (open) {
            pickerGroupId.value = selectedGroupId.value ? String(selectedGroupId.value) : ''
        }
    }
)

watch(pickerGroupId, (value) => {
    if (!value) return
    const groupId = Number(value)
    if (!Number.isFinite(groupId) || groupId <= 0 || groupId === selectedGroupId.value) return
    selectGroupFromTop(groupId)
})

const openModuleControlModal = () => {
    modalStore.openModal('Управление модулем', AttendanceModuleControl, {
        modelValue: selectedModule.value,
        selectedGroupId: selectedGroupId.value,
        'onUpdate:modelValue': (value) => {
            selectedModule.value = value
        },
        onChange: (groupModule) => {
            handleModuleChange(groupModule)
            modalStore.closeModal()
        }
    })
}

const openDatePickerModal = () => {
    modalStore.openModal('Календарь', CalendarPickerPanel, {
        modalWidth: '480px',
        calendar,
        isSelected,
        dayTooltip: true,
        onSelectDate: (date) => {
            selectDate(date)
            modalStore.closeModal()
        }
    })
}

function registerQuickActions() {
    quickActions.registerAction({
        id: 'attendance-module',
        label: moduleControlLabel.value || 'Модуль',
        icon: 'module',
        order: 10,
        hidden: !isMounted.value || uiState.value !== 'ready',
        action: openModuleControlModal
    })
    quickActions.registerAction({
        id: 'attendance-mafia',
        label: 'Мафия в текущей группе',
        icon: 'group',
        order: 20,
        hidden: !isMounted.value || !selectedGroupId.value || uiState.value !== 'ready',
        action: () => router.push({ name: 'mafia', query: { group: selectedGroupId.value } })
    })
    quickActions.registerAction({
        id: 'attendance-save',
        label: 'Сохранить посещаемость',
        icon: 'check',
        order: 30,
        hidden:
            !isMounted.value ||
            isAttendanceLoading.value ||
            !selectedGroupId.value ||
            !selectedDate.value ||
            uiState.value !== 'ready',
        action: confirmSubmitAttendance
    })
    quickActions.registerAction({
        id: 'attendance-select-all',
        label: attendanceSelection.isAllSelected.value ? 'Снять выделение' : 'Выбрать всех',
        icon: attendanceSelection.isAllSelected.value ? 'reset-icon' : 'check-double',
        order: 40,
        hidden:
            !isMounted.value ||
            isAttendanceLoading.value ||
            !selectedGroupId.value ||
            !selectedDate.value ||
            uiState.value !== 'ready' ||
            filteredStudents.value.length === 0,
        action: toggleAllAttendanceStudents
    })
    quickActions.registerAction({
        id: 'attendance-mark-present',
        label: 'Отметить выбранных: Были',
        icon: 'check',
        order: 50,
        hidden:
            !isMounted.value ||
            uiState.value !== 'ready' ||
            selectedAttendanceCount.value === 0,
        action: () => setSelectedAttendancePresence(true)
    })
    quickActions.registerAction({
        id: 'attendance-mark-absent',
        label: 'Отметить выбранных: Не были',
        icon: 'cross',
        order: 60,
        danger: true,
        hidden:
            !isMounted.value ||
            uiState.value !== 'ready' ||
            selectedAttendanceCount.value === 0,
        action: () => setSelectedAttendancePresence(false)
    })
    quickActions.registerAction({
        id: 'attendance-clear-selection',
        label: 'Снять выделение',
        icon: 'reset-icon',
        order: 70,
        hidden:
            !isMounted.value ||
            uiState.value !== 'ready' ||
            selectedAttendanceCount.value === 0,
        action: clearAttendanceSelection
    })
    quickActions.registerAction({
        id: 'attendance-group',
        label: 'Группа',
        icon: 'group',
        order: 80,
        hidden: !isMounted.value || uiState.value !== 'ready',
        children: () => groupsStore.groups.map((group) => ({
            label: `${group.name} · ${group.day} ${group.time} · ${
                studentDirectoryStore.groupStudentCounts[group.id] || 0
            }`,
            icon: 'group',
            action: () => selectGroup(group.id)
        }))
    })
    quickActions.registerAction({
        id: 'attendance-reset-group',
        label: 'Сбросить выбранную группу',
        icon: 'reset-icon',
        order: 90,
        danger: true,
        hidden: !isMounted.value || !selectedGroupId.value ||
            (!showTopSelection.value && uiState.value !== 'ready'),
        action: resetGroup
    })
    quickActions.registerAction({
        id: 'attendance-date',
        label: 'Дата',
        icon: 'calendar',
        order: 100,
        hidden: !isMounted.value || uiState.value !== 'ready',
        action: openDatePickerModal
    })
    quickActions.registerAction({
        id: 'attendance-homework',
        label: 'Новое задание',
        icon: 'homework',
        order: 110,
        hidden: !isMounted.value || uiState.value !== 'ready',
        action: openAddHomeworkWithGroup
    })
}

onMounted(registerQuickActions)

// label/hidden читаются eagerly (метка модуля, загрузка, группа, дата, выделение) —
// перезаписываем регистрацию при изменении этих источников; children-геттер со
// списком групп остаётся ленивым.
watch(
    [
        () => moduleControlLabel.value,
        () => isMounted.value,
        () => uiState.value,
        () => isAttendanceLoading.value,
        () => selectedGroupId.value,
        () => selectedDate.value,
        () => filteredStudents.value.length,
        () => attendanceSelection.isAllSelected.value,
        () => selectedAttendanceCount.value
    ],
    registerQuickActions
)

const QUICK_ACTIONS_IDS = [
    'attendance-module',
    'attendance-mafia',
    'attendance-save',
    'attendance-select-all',
    'attendance-mark-present',
    'attendance-mark-absent',
    'attendance-clear-selection',
    'attendance-group',
    'attendance-reset-group',
    'attendance-date',
    'attendance-homework'
]

onBeforeUnmount(() => {
    QUICK_ACTIONS_IDS.forEach((id) => quickActions.unregisterAction(id))
})
</script>

<template>
    <div ref="container" class="group f fdc g24 attendance__page h-100">
        <div
            class="attendance-layout h-100 f fdc"
            :class="{ scrollbar: uiState !== 'ready', 'attendance-layout--table': uiState === 'ready' }"
        >
            <div
                class="max__height__scroll__container h-100 f fdc g24"
                :class="[
                    { height__on__time: isHeadersControls },
                    { 'dropdowns-hidden': !showMobileDropdowns }
                ]"
                ref="mobileCont"
            >
                <div
                    class="f fdc g24 h-100 m__g__6 m_t_6 attendance__container relative"
                    :class="[
                        { full__screen: isFullscreen },
                        { full__screen__attendance: isFullscreen, fjcc: isFullscreen }
                    ]"
                >
                    <div class="attendance-selection-stage f fdc g12">
                        <AppLoading
                            v-if="uiState === 'loading'"
                            key="loading"
                            text="Загрузка посещаемости"
                            class="attendance-loader fdc"
                        />

                        <div
                            v-else-if="showTopSelection"
                            key="selecting"
                            class="attendance-top-selection f fdc g12"
                        >
                            <div class="attendance-top-selection__row f faic g24">
                                <AppDropdown
                                    v-model="topDropdownStates.groupDropdown"
                                    class="attendance-top-dropdown"
                                    menu-class="attendance-top-dropdown__menu"
                                >
                                    <template #header="{ isOpen }">
                                        <AppButton
                                            size="md"
                                            class="dropdown__button attendance-top-dropdown__button f-s-16 w-100 f faic fjcsb"
                                            :class="{ active: isOpen }"
                                            :hint-u="
                                                !topDropdownStates.groupDropdown
                                                    ? 'Выбрать группу'
                                                    : ''
                                            "
                                        >
                                            <span :title="selectedGroupTopLabel">{{ selectedGroupTopLabel }}</span>
                                            <AppIcon
                                                name="arrow-down"
                                                color="currentColor"
                                                class="chevron-icon"
                                                :class="{ 'rotate-180': isOpen }"
                                            />
                                        </AppButton>
                                    </template>

                                    <StaffStudentPicker
                                        v-model:group="pickerGroupId"
                                        mode="group"
                                        search-placeholder="Поиск группы"
                                    />
                                </AppDropdown>

                                <AppDropdown
                                    v-if="selectedGroupId"
                                    v-model="topDropdownStates.datePickerDropdown"
                                    class="attendance-top-dropdown date-picker-dropdown"
                                    menu-class="attendance-top-dropdown__menu attendance-top-dropdown__menu--calendar scrollbar--hidden"
                                    @click.capture="preventTopDateOpenWithoutGroup"
                                >
                                    <template #header="{ isOpen }">
                                        <AppButton
                                            size="md"
                                            class="dropdown__button attendance-top-dropdown__button f-s-16 w-100 f faic fjcsb"
                                            :class="{ active: isOpen, disabled: !selectedGroupId }"
                                            :disabled="!selectedGroupId"
                                            :hint-u="
                                                selectedGroupId &&
                                                !topDropdownStates.datePickerDropdown
                                                    ? 'Выбрать дату'
                                                    : ''
                                            "
                                        >
                                            <span>{{ selectedDateTopLabel }}</span>
                                            <AppIcon
                                                name="arrow-down"
                                                color="currentColor"
                                                class="chevron-icon"
                                                :class="{ 'rotate-180': isOpen }"
                                            />
                                        </AppButton>
                                    </template>

                                    <div
                                        v-if="selectedGroupId"
                                        class="attendance-floating-calendar-body scrollbar--hidden"
                                    >
                                        <CalendarPickerPanel
                                            :calendar="calendar"
                                            :is-selected="isSelected"
                                            :day-tooltip="true"
                                            @select-date="selectDate"
                                        />
                                    </div>
                                </AppDropdown>
                            </div>
                        </div>
                    </div>
                    <AppEmptyState
                        v-if="uiState === 'error'"
                        title="Не удалось загрузить посещаемость"
                        action-text="Повторить"
                        @action-click="retryAttendance"
                    />
                    <AppEmptyState v-else-if="uiState === 'no-groups'" title="Нет групп" />
                    <AppEmptyState v-else-if="uiState === 'no-students'" title="Нет учеников" />
                    <AppEmptyState
                        v-else-if="uiState === 'empty-group'"
                        title="В группе нет учеников"
                        description="Выберите другую группу"
                    />
                    <AppEmptyState
                        v-else-if="uiState === 'selecting' && !selectedGroupId"
                        class="empty__message h-100 w-100 u__s"
                        title="Нет занятий на текущее время"
                        description="Выберите группу и дату"
                    />

                    <div
                        v-if="uiState === 'ready'"
                        class="table__attendance f fdc g24 m__g__6 h-100"
                        id="tableAttendance"
                        :class="[
                            { height__on__time: isHeadersControls },
                            { 'dropdowns-hidden': !showMobileDropdowns }
                        ]"
                    >
                        <AppForm
                            @submit="confirmSubmitAttendance"
                            @keydown.enter="
                                (e) => {
                                    if (
                                        e.target.tagName !== 'TEXTAREA' &&
                                        e.target.tagName !== 'BUTTON'
                                    )
                                        e.preventDefault()
                                }
                            "
                            class="f fdc g24 table__attendance__form h-100 relative"
                            :class="{ fjcc: isFullscreen }"
                        >
                            <AttendanceDesktopTable
                                v-if="!isMobile"
                                :filtered-students="filteredStudents"
                                :attendance-values="attendanceValues"
                                :grid-columns="gridColumns"
                                :table-min-width="tableMinWidth"
                                @paste-error="errorModalStore.openErrorModal"
                                :selected-student-ids="selectedAttendanceIds"
                                :is-all-selected="attendanceSelection.isAllSelected.value"
                                :can-generate-login-link="canGenerateLoginLink"
                                :sort-key="attendanceSortKey"
                                :sort-direction="attendanceSortDirection"
                                @sort-change="toggleAttendanceSort"
                                @open-view-student="openViewStudent"
                                @open-edit-student="openEditStudent"
                                @generate-login-link="generateStudentLoginLink"
                                @delete-attendance="handleDeleteAttendance"
                                @toggle-student-selection="toggleAttendanceStudentSelection"
                                @toggle-all-selection="toggleAllAttendanceStudents"
                                @set-focus="({ row, column }) => setFocus(row, column)"
                                @attendance-change="
                                    ({ index, isPresent }) =>
                                        handleAttendanceChange(index, isPresent)
                                "
                                @update:item="handleUpdateItem"
                            />

                            <AttendanceMobileList
                                v-else
                                :filtered-students="filteredStudents"
                                :attendance-values="attendanceValues"
                                :selected-student-ids="selectedAttendanceIds"
                                :can-generate-login-link="canGenerateLoginLink"
                                @open-view-student="openViewStudent"
                                @open-edit-student="openEditStudent"
                                @generate-login-link="generateStudentLoginLink"
                                @delete-attendance="handleDeleteAttendance"
                                @toggle-student-selection="toggleAttendanceStudentSelection"
                                @attendance-change="
                                    ({ index, isPresent }) =>
                                        handleAttendanceChange(index, isPresent)
                                "
                                @update:item="handleUpdateItem"
                            />
                        </AppForm>
                    </div>

                </div>
            </div>
        </div>
    </div>
</template>
<style src="./AttendanceView-global.css"></style>
