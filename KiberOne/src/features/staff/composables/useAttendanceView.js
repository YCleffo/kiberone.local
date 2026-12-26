import { useAttendanceFilters } from './useAttendanceFilters.js'
import { useAttendanceViewport } from './useAttendanceViewport.js'
import { useAttendanceRecords } from './useAttendanceRecords.js'
import { toSchoolCalendarDate } from '@/shared/lib/dateHelpers.js'
import { ATTENDANCE_STATUS } from '@/shared/lib/attendanceStatus.js'
import { ref, onMounted, computed, onBeforeUnmount, watch } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { HomeworkForm } from '@/features/homework/public/editor.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import { useStudentRowSelection } from './useStudentRowSelection.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { useAttendanceStudentActions } from '@/features/staff/composables/useAttendanceStudentActions.js'
import {
    formatAttendanceDate,
    normalizeAttendancePresence,
    createAttendanceRow as createPureAttendanceRow
} from '@/features/staff/lib/attendanceUtils.js'
import {
    getActiveGroupBySchedule,
    getGroupDate
} from '@/features/staff/composables/useGroupSelection.js'

export function useAttendanceView() {
    const errorModalStore = useErrorModalStore()
    const toastStore = useToastStore()
    const modalStore = useModalStore()
    const groupsStore = useGroupsStore()
    const studentDirectoryStore = useStudentDirectoryStore()
    const attendanceStore = useAttendanceStore()
    const groupModulesStore = useGroupModulesStore()
    const lessonsStore = useLessonsStore()
    const currentLesson = ref(null)
    const attendanceSortKey = ref('name')
    const attendanceSortDirection = ref('asc')

    const toggleAttendanceSort = (columnKey) => {
        if (!columnKey) return
        if (attendanceSortKey.value === columnKey) {
            attendanceSortDirection.value = attendanceSortDirection.value === 'asc' ? 'desc' : 'asc'
        } else {
            attendanceSortKey.value = columnKey
            attendanceSortDirection.value = 'asc'
        }
    }

    const isFullscreen = computed(() => modalStore.isFullScreen)

    const videoContainer = ref(null)
    const hasVerticalScroll = ref(false)
    const wheelSetupTimeouts = new Set()
    const isAttendanceLoading = ref(true)
    const isInitialLoad = ref(true)
    const referenceError = ref(false)
    const recordsError = ref(false)
    const isAttendanceTableReady = ref(false)
    let attendanceTableRevealTimeout = null
    const attendanceVersion = { load: 0, edit: 0 }
    const INITIAL_REFERENCE_LOAD_TIMEOUT_MS = 15000

    const withInitialLoadTimeout = (request) => {
        let timeoutId = null
        const timeout = new Promise((_, reject) => {
            timeoutId = setTimeout(
                () => reject(new Error('Attendance reference load timed out')),
                INITIAL_REFERENCE_LOAD_TIMEOUT_MS
            )
        })

        return Promise.race([request, timeout]).finally(() => clearTimeout(timeoutId))
    }

    const scheduleVideoWheelSetup = () => {
        const timeoutId = setTimeout(() => {
            wheelSetupTimeouts.delete(timeoutId)
            checkVerticalScroll()
            if (videoContainer.value) {
                videoContainer.value.addEventListener('wheel', handleWheel)
            }
        }, 200)
        wheelSetupTimeouts.add(timeoutId)
    }

    const { canGenerateLoginLink, openViewStudent, openEditStudent, generateStudentLoginLink } =
        useAttendanceStudentActions()

    const handleDeleteAttendance = async ({ student, attendance } = {}) => {
        const attendanceId = attendance?.id
        if (!attendanceId) return
        const studentName = [student?.first_name, student?.last_name].filter(Boolean).join(' ')
        await confirmAction({
            title: 'Удалить отметку посещаемости?',
            message: studentName
                ? `Отметка посещаемости для ученика ${studentName} будет удалена.`
                : 'Отметка посещаемости будет удалена.',
            variant: 'danger',
            confirmText: 'Удалить',
            action: async () => {
                const result = await attendanceStore.deleteAttendanceRecord(attendanceId)
                if (!result?.success) {
                    errorModalStore.openErrorModal(
                        result?.message || 'Не удалось удалить отметку посещаемости.'
                    )
                    return false
                }
                if (selectedGroupId.value && selectedDate.value) {
                    await handleDateSelection({ preferSelectedModule: true })
                } else {
                    const index = attendanceValues.value.findIndex(
                        (row) => String(row?.id) === String(attendanceId)
                    )
                    if (index !== -1) {
                        attendanceValues.value[index] = createAttendanceRow(
                            filteredStudents.value[index],
                            {
                                lesson_id: currentLesson.value?.id,
                                date: selectedDate.value
                                    ? formatDateForRequest(selectedDate.value)
                                    : ''
                            }
                        )
                    }
                }
                toastStore.addToast({ message: 'Отметка удалена' })
                return true
            }
        })
    }

    // DatePicker
    const taskDay = ref('')
    const selectedDates = ref([])
    const selectedDate = ref(null)
    const topDropdownStates = ref({
        groupDropdown: false,
        datePickerDropdown: false
    })

    const closeTopDropdowns = () => {
        topDropdownStates.value.groupDropdown = false
        topDropdownStates.value.datePickerDropdown = false
    }

    const calendar = useCalendarGrid()
    const { currentDate } = calendar

    const selectDate = (dateObj) => {
        checkSafety(() => {
            isDirty.value = false
            attendanceVersion.edit++
            selectedDates.value = [dateObj.date]
            selectedDate.value = dateObj.date
            taskDay.value = dateObj.date
            closeTopDropdowns()

            handleDateSelection()
            groupAndDateSelected.value = selectedGroupId.value && selectedDate.value
        })

        scheduleVideoWheelSetup()
    }

    const isSelected = (dateObj) => {
        return (
            selectedDate.value &&
            dateObj.date instanceof Date &&
            selectedDate.value.toDateString() === dateObj.date.toDateString()
        )
    }

    const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)

    const attendanceValues = ref([])

    const currentFocus = ref({ row: 0, column: 0 })
    const currentTime = ref('')
    const intervalId = ref(null)
    const autoGroupIntervalId = ref(null)
    const selectedGroupId = ref(null)
    const autoSelectedGroupId = ref(null)
    const selectedModule = ref(null)

    const openAddHomeworkWithGroup = () => {
        modalStore.openModal('Новое задание', HomeworkForm, {
            lesson_id: currentLesson.value?.id,
            group_id: selectedGroupId.value
        })
    }

    const groupAndDateSelected = ref(null)
    const mobileCont = ref(null)
    const stickyLeft = 330
    const stickyTop = 120
    const stickyRight = 150
    const stickyBottom = 50

    const isDirty = ref(false)
    const { checkSafety } = useFormSafety(isDirty, null, { guardModalClose: false })

    const markAttendanceDirty = () => {
        attendanceVersion.edit++
        isDirty.value = true
    }

    const applyActiveGroupSelection = (activeGroup) => {
        autoSelectedGroupId.value = activeGroup.id
        selectedGroupId.value = activeGroup.id
        selectedDate.value = toSchoolCalendarDate(new Date())
        selectedDates.value = [selectedDate.value]
        currentDate.value = new Date(selectedDate.value)
        groupAndDateSelected.value = selectedGroupId.value && selectedDate.value
    }

    const preloadActiveGroupSelection = () => {
        if (selectedGroupId.value) return false
        const activeGroup = getActiveGroupBySchedule(groupsStore.groups)
        if (!activeGroup) return false
        applyActiveGroupSelection(activeGroup)
        return true
    }

    const selectGroupByTime = async () => {
        if (referenceError.value || isInitialLoad.value || !studentDirectoryStore.students.length) return
        const activeGroup = getActiveGroupBySchedule(groupsStore.groups)
        const currentGroupWasAutoSelected =
            autoSelectedGroupId.value &&
            Number(autoSelectedGroupId.value) === Number(selectedGroupId.value)

        if (!activeGroup) {
            if (currentGroupWasAutoSelected && !isDirty.value) {
                selectedGroupId.value = null
                selectedDate.value = null
                selectedDates.value = []
                taskDay.value = ''
                groupAndDateSelected.value = null
                attendanceValues.value = []
                isAttendanceTableReady.value = false
                autoSelectedGroupId.value = null
            }
            return
        }

        if (selectedGroupId.value && !currentGroupWasAutoSelected) {
            return
        }

        if (
            currentGroupWasAutoSelected &&
            isDirty.value &&
            Number(selectedGroupId.value) !== Number(activeGroup.id)
        ) {
            return
        }

        if (Number(selectedGroupId.value) === Number(activeGroup.id) && selectedDate.value) {
            return
        }

        applyActiveGroupSelection(activeGroup)

        await handleDateSelection()
    }

    const { container, checkVerticalScroll, isMobile, handleWheel } = useAttendanceViewport({
        hasVerticalScroll,
        mobileCont
    })

    const selectGroup = (group_id) => {
        checkSafety(() => {
            isDirty.value = false
            attendanceVersion.edit++
            autoSelectedGroupId.value = null
            const group = groupsStore.groups.find((g) => g.id === group_id)
            if (group) {
                selectedDate.value = getGroupDate(group.day)
                selectedDates.value = [selectedDate.value]
                currentDate.value = new Date(selectedDate.value)
            }

            selectedGroupId.value = group_id
            closeTopDropdowns()
            groupAndDateSelected.value = selectedGroupId.value && selectedDate.value

            handleDateSelection()

            scheduleVideoWheelSetup()
        })
    }

    const selectGroupFromTop = (group_id) => {
        checkSafety(() => {
            isDirty.value = false
            attendanceVersion.edit++
            autoSelectedGroupId.value = null
            const group = groupsStore.groups.find((g) => g.id === group_id)
            selectedGroupId.value = group_id
            selectedDate.value = null
            selectedDates.value = []
            taskDay.value = ''

            if (group) {
                currentDate.value = getGroupDate(group.day)
            }

            topDropdownStates.value.groupDropdown = false
            topDropdownStates.value.datePickerDropdown = false
            setTimeout(() => {
                topDropdownStates.value.datePickerDropdown = true
            }, 10)

            groupAndDateSelected.value = null

            scheduleVideoWheelSetup()
        })
    }

    const resetGroup = () => {
        checkSafety(() => {
            isDirty.value = false
            attendanceVersion.edit++
            autoSelectedGroupId.value = null
            selectedGroupId.value = null
            selectedDate.value = null
            selectedDates.value = []
            taskDay.value = ''
            closeTopDropdowns()
            groupAndDateSelected.value = null

            attendanceValues.value = []
            isAttendanceTableReady.value = false
        })
    }

    const preventTopDateOpenWithoutGroup = (event) => {
        if (selectedGroupId.value) return

        event.stopPropagation()
        topDropdownStates.value.datePickerDropdown = false
    }

    const {
        selectedGroup,
        moduleCount,
        selectedGroupTopLabel,
        showTopSelection,
        uiState,
        selectedDateLabel,
        selectedDateTopLabel,
        filteredStudents
    } = useAttendanceFilters({
        groupsStore,
        studentDirectoryStore,
        groupModulesStore,
        attendanceSortKey,
        attendanceSortDirection,
        isAttendanceLoading,
        isInitialLoad,
        referenceError,
        recordsError,
        isAttendanceTableReady,
        selectedDate,
        selectedGroupId
    })

    const { selection: attendanceSelection, selectionMode, clearSelection } = useStudentRowSelection(filteredStudents, {
        id: 'attendance',
        order: 40,
        enabled: () => uiState.value === 'ready'
    })
    const selectedAttendanceIds = computed(() => [...attendanceSelection.selectedIds.value])
    const selectedAttendanceCount = computed(() => attendanceSelection.selectedCount.value)

    const toggleAttendanceStudentSelection = (student) => {
        attendanceSelection.toggleSelect(student)
    }

    const toggleAllAttendanceStudents = () => {
        attendanceSelection.toggleSelectAll(filteredStudents.value)
    }

    const setSelectedAttendancePresence = async (isPresent) => {
        const ids = new Set(selectedAttendanceIds.value.map(String))
        if (ids.size === 0) return

        await confirmAction({
            title: 'Изменить посещаемость?',
            variant: 'warning',
            confirmText: isPresent ? 'Были' : 'Не были',
            cancelText: 'Отмена',
            message: `Проставить выбранным ученикам (${ids.size}) статус "${isPresent ? 'Были' : 'Не были'}"?`,
            action: () => {
                attendanceValues.value.forEach((attendance, index) => {
                    if (!attendance) return
                    const rowIds = [
                        attendance.user_id,
                        attendance.student_id,
                        attendance.studentId,
                        filteredStudents.value[index]?.id
                    ]
                    const isSelectedRow = rowIds.some(
                        (id) => id !== null && id !== undefined && id !== '' && ids.has(String(id))
                    )
                    if (!isSelectedRow) return

                    attendance.status = isPresent
                        ? ATTENDANCE_STATUS.PRESENT
                        : ATTENDANCE_STATUS.ABSENT
                    attendance.present = isPresent ? 1 : 0
                    attendance.absent = isPresent ? 0 : 1
                    attendance.isChecked = isPresent
                })
                markAttendanceDirty()
            }
        })
    }

    const formatDateForRequest = formatAttendanceDate
    const createAttendanceRow = (student, record = null) =>
        createPureAttendanceRow(student, record, {
            selectedDate: selectedDate.value,
            selectedGroupId: selectedGroupId.value
        })

    const {
        handleModuleChange,
        handleDateSelection,
        setFocus,
        handleKeyNavigation,
        getCurrentTime,
        handleAttendanceChange,
        handleUpdateItem,
        confirmSubmitAttendance
    } = useAttendanceRecords({
        errorModalStore,
        toastStore,
        attendanceStore,
        groupModulesStore,
        lessonsStore,
        currentLesson,
        isAttendanceLoading,
        recordsError,
        attendanceVersion,
        selectedDate,
        attendanceValues,
        currentFocus,
        selectedGroupId,
        selectedModule,
        stickyLeft,
        stickyTop,
        stickyRight,
        stickyBottom,
        isDirty,
        markAttendanceDirty,
        selectedGroup,
        filteredStudents,
        formatDateForRequest,
        createAttendanceRow
    })

    const loadReferences = async () => {
        isInitialLoad.value = true
        referenceError.value = false
        isAttendanceLoading.value = true
        preloadActiveGroupSelection()

        const groupsRequest = withInitialLoadTimeout(groupsStore.loadGroups())
        const studentsRequest = withInitialLoadTimeout(studentDirectoryStore.loadStudents())
        const backgroundSelection = groupsRequest
            .then(() => {
                preloadActiveGroupSelection()
            })
            .catch(() => {})

        const initialRequests = await Promise.allSettled([
            groupsRequest,
            studentsRequest,
            backgroundSelection
        ])

        isInitialLoad.value = false

        const [groupsResult, studentsResult] = initialRequests
        referenceError.value = groupsResult.status === 'rejected' || studentsResult.status === 'rejected'
        if (referenceError.value || !groupsStore.groups.length || !studentDirectoryStore.students.length) {
            isAttendanceLoading.value = false
            return
        }
        if (selectedGroupId.value && selectedDate.value) {
            await handleDateSelection()
        } else {
            await selectGroupByTime()
            if (!selectedGroupId.value || !selectedDate.value) isAttendanceLoading.value = false
        }
    }

    const retryAttendance = () => referenceError.value ? loadReferences() : handleDateSelection()

    onMounted(async () => {
        window.addEventListener('keydown', handleKeyNavigation)
        await loadReferences()
        currentTime.value = getCurrentTime()
        intervalId.value = setInterval(() => {
            currentTime.value = getCurrentTime()
        }, 1000)

        autoGroupIntervalId.value = setInterval(() => {
            void selectGroupByTime()
        }, 60000)

        watch(
            () => filteredStudents.value,
            (students) => {
                const existingByUserId = new Map(
                    attendanceValues.value
                        .filter(Boolean)
                        .map((attendance) => [
                            attendance.user_id || attendance.studentId,
                            attendance
                        ])
                )
                attendanceValues.value = students.map((student) => {
                    const existing = existingByUserId.get(student.id)
                    if (existing) {
                        const { present, absent } = normalizeAttendancePresence(existing)
                        existing.studentId = student.id
                        existing.user_id = student.id
                        existing.group_id =
                            existing.group_id || selectedGroupId.value || student.group_id || ''
                        existing.date =
                            existing.date ||
                            (selectedDate.value ? formatDateForRequest(selectedDate.value) : '')
                        existing.present = present
                        existing.absent = absent
                        existing.isChecked = present === 1
                        return existing
                    }

                    return createAttendanceRow(student)
                })
            },
            { immediate: true }
        )

        watch(
            () => groupsStore.groups,
            (newGroups) => {
                if (newGroups.length > 0) {
                    selectGroupByTime()
                }
            },
            { immediate: true }
        )
    })

    const handleResize = () => {
        checkVerticalScroll()
    }

    const baseColumns = computed(() => [
        ...(selectionMode.value ? [[52, '52px']] : []),
        [48, '48px'],
        [220, '320px'],
        [148, '0.6fr'],
        [150, '0.7fr']
    ])

    const gridColumns = computed(() =>
        baseColumns.value.map(([min, max]) => `minmax(${min}px, ${max})`).join(' ')
    )
    const tableMinWidth = computed(() => baseColumns.value.reduce((sum, [width]) => sum + width, 0))

    const moduleControlLabel = computed(() => selectedModule.value
        ? 'Открыть модуль: ' + selectedModule.value.name
        : 'Открыть управление модулем'
    )

    watch(
        [isAttendanceLoading, selectedGroupId, selectedDate],
        ([isLoading, group_id, date]) => {
            if (attendanceTableRevealTimeout) {
                clearTimeout(attendanceTableRevealTimeout)
                attendanceTableRevealTimeout = null
            }

            isAttendanceTableReady.value = false

            if (!isLoading && group_id && date) {
                isAttendanceTableReady.value = true
            }
        },
        { immediate: true }
    )

    watch(
        [selectedGroupId, selectedDate],
        ([newGroup, newDate]) => {
            if (newGroup && newDate) closeTopDropdowns()
        },
        { immediate: true }
    )

    watch(
        showTopSelection,
        (isShown) => {
            if (!isShown) {
                closeTopDropdowns()
            }
        },
        { immediate: true }
    )

    watch([selectedGroupId, selectedDate, selectedModule], clearSelection)

    watch(selectedGroupId, () => {
        selectedModule.value = null
    })

    onMounted(() => {
        handleResize()
        window.addEventListener('resize', handleResize)
    })

    onBeforeUnmount(() => {
        window.removeEventListener('resize', handleResize)
    })

    onBeforeUnmount(() => {
        window.removeEventListener('keydown', handleKeyNavigation)
        clearInterval(intervalId.value)
        clearInterval(autoGroupIntervalId.value)
        if (attendanceTableRevealTimeout) {
            clearTimeout(attendanceTableRevealTimeout)
            attendanceTableRevealTimeout = null
        }
        wheelSetupTimeouts.forEach((timeoutId) => clearTimeout(timeoutId))
        wheelSetupTimeouts.clear()
        videoContainer.value?.removeEventListener('wheel', handleWheel)
    })

    const isMounted = ref(false)
    onMounted(() => {
        isMounted.value = true
    })

    return {
        errorModalStore,
        groupsStore,
        studentDirectoryStore,
        attendanceSortKey,
        attendanceSortDirection,
        toggleAttendanceSort,
        isFullscreen,
        isAttendanceLoading,
        isAttendanceTableReady,
        canGenerateLoginLink,
        openViewStudent,
        openEditStudent,
        generateStudentLoginLink,
        handleDeleteAttendance,
        selectedDate,
        topDropdownStates,
        calendar,
        selectDate,
        isSelected,
        isHeadersControls,
        attendanceValues,
        selectedGroupId,
        selectedModule,
        openAddHomeworkWithGroup,
        mobileCont,
        container,
        retryAttendance,
        isMobile,
        selectGroup,
        selectGroupFromTop,
        resetGroup,
        preventTopDateOpenWithoutGroup,
        moduleCount,
        selectedGroupTopLabel,
        showTopSelection,
        uiState,
        selectedDateLabel,
        selectedDateTopLabel,
        filteredStudents,
        attendanceSelection,
        selectedAttendanceIds,
        selectedAttendanceCount,
        toggleAttendanceStudentSelection,
        toggleAllAttendanceStudents,
        selectionMode,
        setSelectedAttendancePresence,
        handleModuleChange,
        setFocus,
        handleAttendanceChange,
        handleUpdateItem,
        confirmSubmitAttendance,
        gridColumns,
        tableMinWidth,
        moduleControlLabel,
        isMounted
    }
}
