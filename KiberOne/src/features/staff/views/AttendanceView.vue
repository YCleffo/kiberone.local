<script setup>
import { useAttendanceView } from '../composables/useAttendanceView.js'
import AppFloatingPopover from '@/shared/ui/navigation/menus/AppFloatingPopover.vue'
import '@/features/staff/styles/attendance.css'
import '@/features/staff/styles/staff-layout.css'

import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'

import AppIcon from '@/shared/ui/system/AppIcon.vue'

import AttendanceModuleControl from '@/features/staff/components/AttendanceModuleControl.vue'
import AttendanceDesktopTable from '@/features/staff/components/AttendanceDesktopTable.vue'
import AttendanceMobileList from '@/features/staff/components/AttendanceMobileList.vue'

import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'

import AppForm from '@/shared/ui/forms/AppForm.vue'

const {
    errorModalStore, groupsStore, studentDirectoryStore, attendanceSortKey,
    attendanceSortDirection, toggleAttendanceSort, isFullscreen, isFloatingActionsReady,
    floatingActionsTarget, isAttendanceLoading, isAttendanceTableReady, selectionPanelMode,
    canGenerateLoginLink, openViewStudent, openEditStudent, generateStudentLoginLink,
    handleDeleteAttendance, selectedDate, topDropdownStates, calendar, selectDate, isSelected,
    isHeadersControls, isMenuOpenRight, isMenuOpenLeft, attendanceValues, selectedGroupId,
    selectedModule, openAddHomeworkWithGroup, mobileCont, isMobile, selectGroup,
    selectGroupFromTop, resetGroup, preventTopDateOpenWithoutGroup, moduleCount,
    selectedGroupTopLabel, showTopSelection, uiState, selectedDateLabel, selectedDateTopLabel,
    filteredStudents, attendanceSelection, selectedAttendanceIds, selectedAttendanceCount,
    toggleAttendanceStudentSelection, toggleAllAttendanceStudents, clearAttendanceSelection,
    setSelectedAttendancePresence, handleModuleChange, setFocus, handleAttendanceChange,
    handleUpdateItem, confirmSubmitAttendance, gridColumns, tableMinWidth, showMobileDropdowns,
    showModuleControl, moduleControlLabel, groupSelectionActionLabel, dateSelectionActionLabel,
    toggleSelectionPanel, isMounted
} = useAttendanceView()
</script>

<template>
    <div class="group f fdc g24 attendance__page h-100">
        <div
            class="attendance-layout h-100 f fdc"
            :class="{ scrollbar: !isAttendanceTableReady, 'attendance-layout--table': isAttendanceTableReady }"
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
                        { full__screen__attendance: isFullscreen }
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
                            v-if="showTopSelection"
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
                                            class="dropdown__button attendance-top-dropdown__button f-s-16 w-100 h-45 f faic fjcsb"
                                            :class="{ active: isOpen }"
                                            :hint-u="
                                                !topDropdownStates.groupDropdown
                                                    ? 'Выбрать группу'
                                                    : ''
                                            "
                                        >
                                            <span>{{ selectedGroupTopLabel }}</span>
                                            <AppIcon
                                                name="arrow-down"
                                                color="currentColor"
                                                class="chevron-icon"
                                                :class="{ 'rotate-180': isOpen }"
                                            />
                                        </AppButton>
                                    </template>

                                    <div
                                        class="attendance-top-dropdown__scroll dropdown__menu__scroll f fdc g6 scrollbar"
                                    >
                                        <AppButton
                                            v-for="group in groupsStore.groups"
                                            :key="group.id"
                                            class="attendance-top-dropdown__item f fjcsb faic g12 pointer"
                                            :class="{ active: selectedGroupId === group.id }"
                                            @click.stop="selectGroupFromTop(group.id)"
                                        >
                                            <span>Группа: {{ group.name }}</span>
                                            <div class="attendance-top-dropdown__meta f g12">
                                                <span
                                                    >Учеников:
                                                    {{
                                                        studentDirectoryStore.groupStudentCounts[
                                                            group.id
                                                        ] || 0
                                                    }}</span
                                                >
                                                <span>Модулей: {{ moduleCount(group) }}</span>
                                            </div>
                                        </AppButton>
                                        <AppEmptyState
                                            v-if="groupsStore.groups.length === 0"
                                            title="Групп пока нет"
                                            class="attendance-floating-empty"
                                        />
                                    </div>
                                </AppDropdown>

                                <AppDropdown
                                    v-model="topDropdownStates.datePickerDropdown"
                                    class="attendance-top-dropdown date-picker-dropdown"
                                    menu-class="attendance-top-dropdown__menu attendance-top-dropdown__menu--calendar scrollbar--hidden"
                                    @click.capture="preventTopDateOpenWithoutGroup"
                                >
                                    <template #header="{ isOpen }">
                                        <AppButton
                                            class="dropdown__button attendance-top-dropdown__button f-s-16 w-100 h-45 f faic fjcsb"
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
                                        class="attendance-floating-calendar-body"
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
                        v-if="uiState === 'selecting' && (!selectedGroupId || !selectedDate)"
                        class="empty__message h-100 w-100 u__s"
                        title="Пожалуйста, выберите группу и дату!"
                        description="На текущий день, или время нет подходящих групп."
                    />

                    <AppFloatingPopover
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :target="floatingActionsTarget"
                        v-model="showModuleControl"
                        class="module-opener-floating f faic g6"
                        panel-class="absolute-module-control"
                    >
                        <template #trigger>
                            <AppButton
                                :aria-expanded="showModuleControl"
                                class="floating-action-btn module-opener-btn"
                                :class="{ active: showModuleControl }"
                                :aria-label="moduleControlLabel"
                                :hint-u="moduleControlLabel"
                                @click="
                                    () => {
                                        showMobileDropdowns = false
                                        showModuleControl = !showModuleControl
                                    }
                                "
                            >
                                <AppIcon name="module" size="24" color="var(--white)" />
                            </AppButton>
                        </template>
                        <AttendanceModuleControl
                            v-model="selectedModule"
                            :selected-group-id="selectedGroupId"
                            @change="handleModuleChange"
                        />
                    </AppFloatingPopover>

                    <teleport v-if="isMounted && isFloatingActionsReady && selectedGroupId" :to="floatingActionsTarget">
                        <AppButton
                            :to="{ name: 'mafia', query: { group: selectedGroupId } }"
                            class="floating-action-btn f faic fjcc pointer"
                            aria-label="Мафия в текущей группе"
                            hint-u="Мафия в текущей группе"
                        >
                            <AppIcon name="group" size="24" color="var(--white)" />
                        </AppButton>
                    </teleport>

                    <div
                        v-if="isAttendanceTableReady"
                        class="table__attendance f fdc g24 m__g__6 h-100"
                        id="tableAttendance"
                        :class="[
                            { width__auto: isMenuOpenRight },
                            { width__auto: isMenuOpenLeft },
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

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId &&
                            selectedDate
                        "
                        :to="floatingActionsTarget"
                    >
                        <AppButton
                            class="floating-action-btn floating-action-btn--success f faic fjcc pointer"
                            aria-label="Сохранить посещаемость"
                            hint-u="Сохранить посещаемость"
                            @click="confirmSubmitAttendance"
                        >
                            <AppIcon name="check" size="24" color="var(--white)" />
                        </AppButton>
                    </teleport>

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId &&
                            selectedDate &&
                            filteredStudents.length > 0
                        "
                        :to="floatingActionsTarget"
                    >
                        <AppButton
                            class="floating-action-btn floating-select-all--mobile f faic fjcc pointer"
                            :class="{
                                'floating-action-btn--success':
                                    attendanceSelection.isAllSelected.value
                            }"
                            :aria-label="
                                attendanceSelection.isAllSelected.value
                                    ? 'Снять выделение'
                                    : 'Выбрать всех'
                            "
                            :hint-u="
                                attendanceSelection.isAllSelected.value
                                    ? 'Снять выделение'
                                    : 'Выбрать всех'
                            "
                            @click="toggleAllAttendanceStudents"
                        >
                            <AppIcon
                                :name="
                                    attendanceSelection.isAllSelected.value
                                        ? 'reset-icon'
                                        : 'check-double'
                                "
                                size="24"
                                color="var(--white)"
                            />
                        </AppButton>
                    </teleport>

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedAttendanceCount > 0
                        "
                        :to="floatingActionsTarget"
                    >
                        <AppButton
                            class="floating-action-btn floating-action-btn--success f faic fjcc pointer"
                            aria-label="Отметить выбранных: Были"
                            hint-u="Отметить выбранных: Были"
                            @click="setSelectedAttendancePresence(true)"
                        >
                            <AppIcon name="check" size="24" color="var(--white)" />
                        </AppButton>
                        <AppButton
                            class="floating-action-btn floating-action-btn--danger f faic fjcc pointer"
                            aria-label="Отметить выбранных: Не были"
                            hint-u="Отметить выбранных: Не были"
                            @click="setSelectedAttendancePresence(false)"
                        >
                            <AppIcon name="cross" size="24" color="var(--white)" />
                        </AppButton>
                        <AppButton
                            class="floating-action-btn f faic fjcc pointer"
                            aria-label="Снять выделение"
                            hint-u="Снять выделение"
                            @click="clearAttendanceSelection"
                        >
                            <AppIcon name="reset-icon" size="24" color="var(--white)" />
                        </AppButton>
                    </teleport>

                    <AppFloatingPopover
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :target="floatingActionsTarget"
                        :model-value="showMobileDropdowns && selectionPanelMode === 'group'"
                        @update:model-value="showMobileDropdowns = $event"
                        class="attendance-floating-select"
                        panel-class="attendance-floating-popover attendance-floating-popover--groups"
                    >
                        <template #trigger>
                            <AppButton
                                :aria-expanded="
                                    showMobileDropdowns && selectionPanelMode === 'group'
                                "
                                class="floating-action-btn f faic fjcc pointer"
                                :class="{
                                    active: showMobileDropdowns && selectionPanelMode === 'group'
                                }"
                                :aria-label="groupSelectionActionLabel"
                                :hint-u="groupSelectionActionLabel"
                                @click.stop="toggleSelectionPanel('group')"
                            >
                                <AppIcon name="group" size="24" color="var(--white)" />
                            </AppButton>
                        </template>

                        <div class="attendance-floating-group-list scrollbar f fdc g6">
                            <AppButton
                                v-for="group in groupsStore.groups"
                                :key="group.id"
                                class="attendance-floating-group-option f fjcsb faic g12 pointer"
                                :class="{ active: selectedGroupId === group.id }"
                                @click="selectGroup(group.id)"
                            >
                                <span>{{ group.name }}</span>
                                <span
                                    >{{ group.day }} {{ group.time }} ·
                                    {{
                                        studentDirectoryStore.groupStudentCounts[group.id] || 0
                                    }}</span
                                >
                            </AppButton>
                            <AppEmptyState
                                v-if="groupsStore.groups.length === 0"
                                title="Групп пока нет"
                                class="attendance-floating-empty"
                            />
                        </div>
                    </AppFloatingPopover>

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :to="floatingActionsTarget"
                    >
                        <AppButton
                            class="floating-action-btn floating-action-btn--danger f faic fjcc pointer"
                            aria-label="Сбросить выбранную группу"
                            hint-u="Сбросить выбранную группу"
                            @click="resetGroup"
                        >
                            <AppIcon name="reset-icon" size="24" color="var(--white)" />
                        </AppButton>
                    </teleport>

                    <AppFloatingPopover
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :target="floatingActionsTarget"
                        :model-value="showMobileDropdowns && selectionPanelMode === 'date'"
                        @update:model-value="showMobileDropdowns = $event"
                        class="attendance-floating-select"
                        panel-class="attendance-floating-popover attendance-floating-popover--calendar date-picker-dropdown"
                    >
                        <template #trigger>
                            <AppButton
                                :aria-expanded="
                                    showMobileDropdowns && selectionPanelMode === 'date'
                                "
                                class="floating-action-btn f faic fjcc pointer"
                                :class="{
                                    active: showMobileDropdowns && selectionPanelMode === 'date'
                                }"
                                :aria-label="dateSelectionActionLabel"
                                :hint-u="dateSelectionActionLabel"
                                @click.stop="toggleSelectionPanel('date')"
                            >
                                <AppIcon name="calendar" size="24" color="var(--white)" />
                            </AppButton>
                        </template>

                        <div class="attendance-selected-date">
                            {{ selectedDateLabel }}
                        </div>
                        <div class="attendance-floating-calendar-body">
                            <CalendarPickerPanel
                                :calendar="calendar"
                                :is-selected="isSelected"
                                :day-tooltip="true"
                                @select-date="selectDate"
                            />
                        </div>
                    </AppFloatingPopover>

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :to="floatingActionsTarget"
                    >
                        <AppButton
                            class="floating-action-btn f faic fjcc pointer"
                            aria-label="Новое задание"
                            hint-u="Новое задание"
                            @click="openAddHomeworkWithGroup"
                        >
                            <AppIcon name="homework" size="24" color="var(--white)" />
                        </AppButton>
                    </teleport>
                </div>
            </div>
        </div>
    </div>
</template>
<style src="./AttendanceView-global.css"></style>
