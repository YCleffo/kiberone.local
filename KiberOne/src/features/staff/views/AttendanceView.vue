<script setup>
import { ref, onMounted, computed, onBeforeUnmount, onUnmounted, watch, nextTick } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import ViewStudent from '@/features/student/components/ViewStudent.vue'
import StudentForm from '@/features/student/forms/StudentForm.vue'
import HomeworkForm from '@/features/homework/forms/HomeworkForm.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import AttendanceModuleControl from '@/features/staff/components/AttendanceModuleControl.vue'
import AttendanceDesktopTable from '@/features/staff/components/AttendanceDesktopTable.vue'
import AttendanceMobileList from '@/features/staff/components/AttendanceMobileList.vue'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'

const errorModalStore = useErrorModalStore()
const successModalStore = useSuccessModalStore()
const toastStore = useToastStore()
const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()
const groupModulesStore = useGroupModulesStore()
const lessonsStore = useLessonsStore()
const currentLesson = ref(null)

const isFullscreen = computed(() => modalStore.isFullScreen)
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()

const videoContainer = ref(null)
const hasVerticalScroll = ref(false)
const wheelSetupTimeouts = new Set()
const isAttendanceLoading = ref(true)
const isInitialLoad = ref(true)
const isAttendanceTableReady = ref(false)
const selectionPanelMode = ref('group')
let attendanceTableRevealTimeout = null
let attendanceLoadId = 0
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

const openViewStudent = (student) => {
    if (!student) return
    studentDirectoryStore.setCurrentStudent(student)
    modalStore.openModal(student.first_name + ' ' + student.last_name + ' | Просмотр', ViewStudent)
}

const openEditStudent = (student) => {
    if (!student) return
    studentDirectoryStore.setCurrentStudent(student)
    modalStore.openModal(
        student.first_name + ' ' + student.last_name + ' | Редактирование',
        StudentForm,
        { mode: 'edit', student }
    )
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

const {
    currentDate,
    localizedDaysOfWeek,
    localizedMonths,
    currentMonthName,
    currentYear,
    dates,
    isToday,
    viewMode,
    years,
    yearsRangeTitle,
    selectMonth,
    selectYear,
    prevBtnAction,
    nextBtnAction
} = useCalendarGrid()

const selectDate = (dateObj) => {
    checkSafety(() => {
        selectedDates.value = [dateObj.date]
        selectedDate.value = dateObj.date
        taskDay.value = dateObj.date
        closeTopDropdowns()
        showMobileDropdowns.value = false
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
const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const isMenuOpenLeft = computed(() => modalStore.isMenuOpenLeft)

const attendanceValues = ref([])
modalStore.loadStateFromLocalStorage()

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
const { checkSafety } = useFormSafety(isDirty)

let isInitializing = false
watch(
    attendanceValues,
    () => {
        if (!isInitializing) {
            isDirty.value = true
        }
    },
    { deep: true }
)

import {
    getActiveGroupBySchedule,
    getGroupDate
} from '@/features/staff/composables/useGroupSelection.js'

const applyActiveGroupSelection = (activeGroup) => {
    autoSelectedGroupId.value = activeGroup.id
    selectedGroupId.value = activeGroup.id
    selectedDate.value = new Date()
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

const checkVerticalScroll = () => {
    const grid = document.querySelector('.table__grid')
    if (grid) {
        hasVerticalScroll.value = grid.scrollHeight > grid.clientHeight
    }
}

const isMobile = ref(false)

const checkScreenSize = () => {
    const isNowMobile = window.innerWidth <= 768

    if (isNowMobile !== isMobile.value) {
        isMobile.value = isNowMobile
    }
}

onMounted(() => {
    checkScreenSize()
    window.addEventListener('resize', checkScreenSize)
})

onUnmounted(() => {
    window.removeEventListener('resize', checkScreenSize)
})

let isScrolling = false

const handleWheel = (event) => {
    if (isScrolling) return

    isScrolling = true

    requestAnimationFrame(() => {
        const grid = document.querySelector('.table__grid')
        if (grid) {
            event.preventDefault()

            if (isMobile.value) {
                if (mobileCont.value) {
                    mobileCont.value.scrollBy({
                        top: event.deltaY * 3,
                        behavior: 'smooth'
                    })
                }
            } else {
                if (event.shiftKey) {
                    grid.scrollBy({
                        left: event.deltaY * 3,
                        behavior: 'smooth'
                    })
                } else if (hasVerticalScroll.value) {
                    grid.scrollBy({
                        top: event.deltaY * 3,
                        behavior: 'smooth'
                    })
                } else {
                    grid.scrollBy({
                        left: event.deltaY * 3,
                        behavior: 'smooth'
                    })
                }
            }
        } else {
            event.preventDefault()

            if (isMobile.value && mobileCont.value) {
                mobileCont.value.scrollBy({
                    top: event.deltaY * 3,
                    behavior: 'smooth'
                })
            }
        }
    })
}

const selectGroup = (group_id) => {
    checkSafety(() => {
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
        showMobileDropdowns.value = false
        handleDateSelection()

        scheduleVideoWheelSetup()
    })
}

const selectGroupFromTop = (group_id) => {
    checkSafety(() => {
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
        showMobileDropdowns.value = false
        groupAndDateSelected.value = null

        scheduleVideoWheelSetup()
    })
}

const resetGroup = () => {
    checkSafety(() => {
        autoSelectedGroupId.value = null
        selectedGroupId.value = null
        selectedDate.value = null
        selectedDates.value = []
        taskDay.value = ''
        closeTopDropdowns()
        groupAndDateSelected.value = null
        showMobileDropdowns.value = false
        attendanceValues.value = []
        isAttendanceTableReady.value = false
    })
}

const preventTopDateOpenWithoutGroup = (event) => {
    if (selectedGroupId.value) return

    event.stopPropagation()
    topDropdownStates.value.datePickerDropdown = false
}

const selectedGroup = computed(() =>
    groupsStore.groups.find((group) => group.id === selectedGroupId.value)
)

const moduleCount = (group) =>
    groupModulesStore.groupModulesByGroup[group.id]?.length ?? group.module_count ?? 0

const selectedGroupTopLabel = computed(() => {
    if (!selectedGroup.value) return 'Выберите группу'

    const studentsCount = studentDirectoryStore.groupStudentCounts[selectedGroup.value.id] || 0
    const modulesCount = moduleCount(selectedGroup.value)
    return `Группа: ${selectedGroup.value.name} (Учеников: ${studentsCount}, Модулей: ${modulesCount})`
})

const showTopSelection = computed(
    () =>
        isAttendanceLoading.value ||
        isInitialLoad.value ||
        !selectedGroupId.value ||
        !selectedDate.value
)

// uiState — single source of truth for content area
// 'loading' → spinner; 'selecting' → group/date pickers; 'ready' → table
const uiState = computed(() => {
    if (isAttendanceLoading.value || isInitialLoad.value) return 'loading'
    if (!selectedGroupId.value || !selectedDate.value) return 'selecting'
    if (isAttendanceTableReady.value) return 'ready'
    return 'loading'
})

const selectedDateLabel = computed(() => {
    if (!selectedDate.value) return 'Дата не выбрана'

    return selectedDate.value.toLocaleDateString('ru-RU', {
        weekday: 'long',
        day: 'numeric',
        month: 'long'
    })
})

const selectedDateTopLabel = computed(() =>
    selectedDate.value ? `Выбранная дата: ${selectedDateLabel.value}` : 'Выберите дату'
)

const filteredStudents = computed(() =>
    selectedGroupId.value
        ? studentDirectoryStore.students.filter(
              (student) =>
                  Number(student.current_membership?.group_id ?? student.group_id) ===
                  Number(selectedGroupId.value)
          )
        : []
)

const attendanceSelection = useSelectionSet(filteredStudents)
const selectedAttendanceIds = computed(() => [...attendanceSelection.selectedIds.value])
const selectedAttendanceCount = computed(() => attendanceSelection.selectedCount.value)

const toggleAttendanceStudentSelection = (student) => {
    attendanceSelection.toggleSelect(student)
}

const toggleAllAttendanceStudents = () => {
    attendanceSelection.toggleSelectAll(filteredStudents.value)
}

const clearAttendanceSelection = () => {
    attendanceSelection.clearSelection()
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

                attendance.status = isPresent ? 'present' : 'absent'
                attendance.present = isPresent ? 1 : 0
                attendance.absent = isPresent ? 0 : 1
                attendance.isChecked = isPresent
            })
            isDirty.value = true
        }
    })
}

const formatDateForRequest = (date) => {
    const year = date.getFullYear()
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')
    return `${year}-${month}-${day}`
}

const typingRecordFields = [
    'typing_time',
    'typing_typed',
    'typed_word',
    'typing_speed',
    'typing_accuracy'
]

const hasTypingValue = (value) =>
    value !== null && value !== undefined && value.toString().trim() !== ''

const hasTypingRecordValue = (record) =>
    typingRecordFields.some((field) => hasTypingValue(record?.[field]))

const sameTrainer = (left, right) => String(left ?? '').trim() === String(right ?? '').trim()

const normalizeTypingRecord = (record = {}) => ({
    selected_trainer: record.selected_trainer ?? '',
    typing_time: record.typing_time ?? '',
    typing_typed: record.typing_typed ?? '',
    typed_word: record.typed_word ?? '',
    typing_speed: record.typing_speed ?? '',
    typing_accuracy: record.typing_accuracy ?? ''
})

const getEntryTypingRecords = (entry) => {
    if (Array.isArray(entry?.typingRecords)) {
        return entry.typingRecords.map(normalizeTypingRecord)
    }

    const typingRecord = normalizeTypingRecord(entry)
    return typingRecord.selected_trainer ? [typingRecord] : []
}

const getTypingRecordForTrainer = (attendance, trainerId) => {
    if (!attendance || !trainerId || !Array.isArray(attendance.typingRecords)) return null
    return (
        attendance.typingRecords.find((record) =>
            sameTrainer(record.selected_trainer, trainerId)
        ) || null
    )
}

const applyTypingRecordToAttendance = (attendance, typingRecord) => {
    typingRecordFields.forEach((field) => {
        attendance[field] = typingRecord?.[field] ?? ''
    })
}

const syncActiveTypingRecord = (attendance) => {
    if (!attendance?.selected_trainer) return
    if (!Array.isArray(attendance.typingRecords)) {
        attendance.typingRecords = []
    }

    let record = getTypingRecordForTrainer(attendance, attendance.selected_trainer)
    if (!record) {
        record = normalizeTypingRecord({ selected_trainer: attendance.selected_trainer })
        attendance.typingRecords.push(record)
    }

    typingRecordFields.forEach((field) => {
        record[field] = attendance[field] ?? ''
    })
}

const extractTypingRecords = (records) => {
    const byTrainer = new Map()

    records.forEach((record) => {
        getEntryTypingRecords(record).forEach((typingRecord) => {
            if (!typingRecord.selected_trainer) return
            byTrainer.set(String(typingRecord.selected_trainer).trim(), typingRecord)
        })
    })

    return Array.from(byTrainer.values())
}

const buildTypingRecordsPayload = (attendance) => {
    if (attendance?.selected_trainer) {
        syncActiveTypingRecord(attendance)
    }

    const records = Array.isArray(attendance?.typingRecords)
        ? attendance.typingRecords.map(normalizeTypingRecord)
        : []

    return records.filter((record) => record.selected_trainer && hasTypingRecordValue(record))
}

const refreshSelectedTrainerRecords = async () => {
    const requestsByKey = new Map()

    attendanceValues.value.forEach((attendance) => {
        if (!attendance?.user_id || !attendance?.selected_trainer) return

        const key = `${attendance.user_id}_${attendance.selected_trainer}`
        if (!requestsByKey.has(key)) {
            requestsByKey.set(
                key,
                attendanceStore.fetchRecords(attendance.selected_trainer, attendance.user_id)
            )
        }
    })

    await Promise.all([...requestsByKey.values()])
}

const normalizeAttendancePresence = (record = null) => {
    if (record?.status) {
        const present = ['present', 'late'].includes(record.status) ? 1 : 0
        return { present, absent: 1 - present }
    }

    const rawPresent = record?.present
    const rawAbsent = record?.absent
    let present
    let absent

    if (hasTypingValue(rawPresent)) {
        present = Number(rawPresent) === 1 ? 1 : 0
    } else if (hasTypingValue(rawAbsent)) {
        present = Number(rawAbsent) === 1 ? 0 : 1
    } else {
        present = 1
    }

    if (hasTypingValue(rawAbsent)) {
        absent = Number(rawAbsent) === 1 ? 1 : 0
    } else {
        absent = present === 1 ? 0 : 1
    }

    if (present === 1) absent = 0
    if (present === 0 && absent === 0) absent = 1

    return { present, absent }
}

const createAttendanceRow = (student, record = null, typingRecords = []) => {
    const { present, absent } = normalizeAttendancePresence(record)
    const status = record?.status || (present === 1 ? 'present' : 'absent')
    const date =
        record?.date || (selectedDate.value ? formatDateForRequest(selectedDate.value) : '')

    return {
        id: record?.id || '',
        student_id: student.id,
        studentId: student.id,
        user_id: student.id,
        group_id: record?.group_id || selectedGroupId.value || student.group_id || '',
        date,
        status,
        present,
        absent,
        additional_cyberon: record?.additional_cyberon ?? '',
        penalty: record?.penalty ?? '',
        penalty_count: record?.penalty_count ?? '',
        cyberon: record?.cyberon ?? '',
        restorative: record?.restorative ?? 0,
        created_by_staff_id: record?.created_by_staff_id ?? null,
        updated_by_staff_id: record?.updated_by_staff_id ?? null,
        created_by_staff_name: record?.created_by_staff_name ?? '',
        updated_by_staff_name: record?.updated_by_staff_name ?? '',
        created_at: record?.created_at ?? null,
        updated_at: record?.updated_at ?? null,
        selected_trainer: '',
        typingRecords,
        typing_time: '',
        typing_typed: '',
        typed_word: '',
        typing_speed: '',
        typing_accuracy: '',
        isChecked: present === 1
    }
}

const handleModuleChange = async (groupModule) => {
    if (!groupModule) return
    selectedModule.value = groupModule
    await handleDateSelection({ preferSelectedModule: true })
}

const resolveTargetModule = (groupModules, selected, preferSelectedModule) => {
    const matched = selected ? groupModules.find((m) => Number(m.id) === Number(selected.id)) : null
    if (
        matched &&
        (preferSelectedModule || matched.status === 'active' || matched.status === 'planned')
    ) {
        return matched
    }
    if (!preferSelectedModule) {
        const activeOrPlanned =
            groupModules.find((m) => m.status === 'active') ||
            groupModules.find((m) => m.status === 'planned')
        if (activeOrPlanned) return activeOrPlanned
    }
    return matched || groupModules[0] || null
}

const handleDateSelection = async ({ preferSelectedModule = false } = {}) => {
    if (!selectedGroupId.value || !selectedDate.value) {
        return
    }

    const formattedDate = formatDateForRequest(selectedDate.value)
    const loadId = ++attendanceLoadId
    isAttendanceLoading.value = true

    try {
        const groupModules = await groupModulesStore.loadGroupModules(selectedGroupId.value)
        if (loadId !== attendanceLoadId) return

        if (!groupModules || groupModules.length === 0) {
            attendanceValues.value = []
            isAttendanceLoading.value = false
            return
        }

        const allLessons = await lessonsStore.loadGroupLessons(selectedGroupId.value)
        if (loadId !== attendanceLoadId) return

        const selectedGm = selectedModule.value
            ? groupModules.find((m) => Number(m.id) === Number(selectedModule.value.id))
            : null
        const lessonsOnDate = allLessons.filter(
            (lesson) => lesson.starts_at && String(lesson.starts_at).slice(0, 10) === formattedDate
        )

        let targetLesson = null
        let targetModule = selectedGm

        if (selectedGm) {
            targetLesson =
                lessonsOnDate.find(
                    (lesson) => Number(lesson.group_module_id) === Number(selectedGm.id)
                ) || null
        }

        if (!targetLesson && !preferSelectedModule) {
            const fallbackLesson = lessonsOnDate[0] || null
            if (fallbackLesson) {
                targetLesson = fallbackLesson
                targetModule =
                    groupModules.find(
                        (m) => Number(m.id) === Number(fallbackLesson.group_module_id)
                    ) || selectedGm
            }
        }

        if (!targetLesson) {
            targetModule = resolveTargetModule(
                groupModules,
                selectedModule.value,
                preferSelectedModule
            )
            if (!targetModule) {
                attendanceValues.value = []
                isAttendanceLoading.value = false
                return
            }

            const groupTime = selectedGroup.value?.time || '18:00'
            const startsAt = `${formattedDate} ${groupTime.length === 5 ? groupTime + ':00' : groupTime}`
            const createRes = await lessonsStore.createLesson(targetModule.id, {
                starts_at: startsAt
            })
            if (loadId !== attendanceLoadId) return
            targetLesson = createRes?.data?.id
                ? createRes.data
                : lessonsStore
                      .getLessons(targetModule.id)
                      .find(
                          (l) => l.starts_at && String(l.starts_at).slice(0, 10) === formattedDate
                      ) || null
        }

        if (!targetLesson) {
            throw new Error('Не удалось определить урок')
        }

        selectedModule.value = targetModule || selectedModule.value
        currentLesson.value = targetLesson
        lessonsStore.setCurrentLesson(targetLesson)

        const loadedAttendance = await attendanceStore.loadLessonAttendance(targetLesson.id)
        if (loadId !== attendanceLoadId) return

        const students = filteredStudents.value
        const recordsByStudent = new Map()
        loadedAttendance.forEach((entry) => {
            const key = entry.student_id
            if (!recordsByStudent.has(key)) {
                recordsByStudent.set(key, [])
            }
            recordsByStudent.get(key).push(entry)
        })

        isInitializing = true
        attendanceValues.value = students.map((student) => {
            const dayRecords = recordsByStudent.get(student.id) || []
            const record = dayRecords[0]
            const typingRecords = extractTypingRecords(dayRecords)
            if (!student.id) {
                return null
            }
            return createAttendanceRow(
                student,
                record || { lesson_id: targetLesson.id, date: formattedDate },
                typingRecords
            )
        })
        attendanceValues.value.forEach((att) => {
            if (att && att.student_id && att.selected_trainer) {
                attendanceStore.fetchRecords(att.selected_trainer, att.student_id)
            }
        })
        nextTick(() => {
            isInitializing = false
            isDirty.value = false
        })
    } catch {
        if (loadId !== attendanceLoadId) return

        attendanceValues.value = []
        isDirty.value = false
        errorModalStore.openErrorModal(
            'Не удалось загрузить данные о посещаемости для выбранного урока. Пожалуйста, попробуйте снова.'
        )
    } finally {
        if (loadId === attendanceLoadId) {
            isAttendanceLoading.value = false
        }
    }
}

const setFocus = (row, column) => {
    removeActiveClass(currentFocus.value.row, currentFocus.value.column)
    currentFocus.value = { row, column }
    findCell(row, column)?.classList.add('active-cell')
}

const findCell = (row, column) =>
    document.querySelector(`[data-row="${row}"][data-column="${column}"]`)

const handleKeyNavigation = (event) => {
    const navigationKeys = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight']

    if (!navigationKeys.includes(event.key)) {
        return
    }

    const isFocusedOnField =
        event.target.tagName === 'INPUT' ||
        event.target.tagName === 'SELECT' ||
        event.target.closest('.select-wrapper')

    if (isFocusedOnField) {
        if (!event.altKey) {
            return
        }
    }

    event.preventDefault()

    const rows = filteredStudents.value.length
    const { row, column } = currentFocus.value
    const visibleColumns = Array.from(document.querySelectorAll(`[data-row="${row}"][data-column]`))
        .filter((element) => element.offsetParent !== null)
        .map((element) => Number(element.dataset.column))
    const currentColumnIndex = visibleColumns.indexOf(column)

    removeActiveClass(row, column)

    if (event.key === 'ArrowUp' && row > 0) {
        currentFocus.value.row--
    } else if (event.key === 'ArrowDown' && row < rows - 1) {
        currentFocus.value.row++
    } else if (event.key === 'ArrowLeft' && currentColumnIndex > 0) {
        currentFocus.value.column = visibleColumns[currentColumnIndex - 1]
    } else if (event.key === 'ArrowRight' && currentColumnIndex < visibleColumns.length - 1) {
        currentFocus.value.column = visibleColumns[currentColumnIndex + 1]
    }

    focusCell(currentFocus.value.row, currentFocus.value.column)
}

const focusCell = (row, column) => {
    const cell = findCell(row, column)
    if (cell) {
        cell.focus()
        cell.classList.add('active-cell')
        ensureVisible(cell)
    }
}

const removeActiveClass = (row, column) => {
    findCell(row, column)?.classList.remove('active-cell')
}

const ensureVisible = (inputElement) => {
    const grid = document.querySelector('.table__grid')
    if (!grid) return
    const containerRect = grid.getBoundingClientRect()
    const inputRect = inputElement.getBoundingClientRect()

    if (inputRect.top < containerRect.top + stickyTop) {
        grid.scrollTop -= containerRect.top + stickyTop - inputRect.top
    } else if (inputRect.bottom > containerRect.bottom - stickyBottom) {
        grid.scrollTop += inputRect.bottom - (containerRect.bottom - stickyBottom)
    }

    if (inputRect.left < containerRect.left + stickyLeft) {
        grid.scrollLeft -= containerRect.left + stickyLeft - inputRect.left
    } else if (inputRect.right > containerRect.right - stickyRight) {
        grid.scrollLeft += inputRect.right - (containerRect.right - stickyRight)
    }
}

const getCurrentTime = () => {
    return new Date().toLocaleTimeString('ru-RU', {
        hour: '2-digit',
        minute: '2-digit'
    })
}

const handleAttendanceChange = (index, isPresent) => {
    if (!attendanceValues.value[index]) return

    isDirty.value = true
    attendanceValues.value[index].status = isPresent ? 'present' : 'absent'
    if (isPresent) {
        attendanceValues.value[index].present = 1
        attendanceValues.value[index].absent = 0
    } else {
        attendanceValues.value[index].present = 0
        attendanceValues.value[index].absent = 1
    }
    attendanceValues.value[index].isChecked = isPresent
}

const handleUpdateItem = ({ index, field, value }) => {
    if (attendanceValues.value[index]) {
        const attendance = attendanceValues.value[index]

        if (field === 'selected_trainer') {
            const hadTrainer = hasTypingValue(attendance.selected_trainer)
            const hasVisibleTypingValues = hasTypingRecordValue(attendance)

            if (sameTrainer(attendance.selected_trainer, value)) {
                if (value && attendance.user_id) {
                    attendanceStore.fetchRecords(value, attendance.user_id)
                }
                return
            }

            isDirty.value = true

            if (hadTrainer) {
                syncActiveTypingRecord(attendance)
            }

            attendance.selected_trainer = value

            const existingRecord = getTypingRecordForTrainer(attendance, value)
            if (existingRecord) {
                applyTypingRecordToAttendance(attendance, existingRecord)
            } else if (value && !hadTrainer && hasVisibleTypingValues) {
                syncActiveTypingRecord(attendance)
            } else {
                applyTypingRecordToAttendance(attendance, null)
            }

            if (value && attendance.user_id) {
                attendanceStore.fetchRecords(value, attendance.user_id)
            }

            return
        }

        isDirty.value = true
        attendance[field] = value

        if (typingRecordFields.includes(field)) {
            syncActiveTypingRecord(attendance)
        }
    }
}

const submitAttendance = async () => {
    if (!selectedGroupId.value || !selectedDate.value) {
        errorModalStore.openErrorModal('Выберите группу и дату перед сохранением!')
        return
    }

    for (const attendance of attendanceValues.value) {
        if (!attendance) continue
        const hasRecord = hasTypingRecordValue(attendance)

        if (
            hasRecord &&
            (!attendance.selected_trainer || attendance.selected_trainer.toString().trim() === '')
        ) {
            const studentId = attendance.studentId || attendance.user_id
            const student = studentDirectoryStore.students.find((s) => s.id === studentId)
            const studentName = student ? `${student.first_name} ${student.last_name}` : 'ученика'

            toastStore.addToast({
                groupKey: 'attendance-error',
                message: `Укажите тренажер для ${studentName}!`,
                formatMessage: (count) => {
                    const extra = Math.max(0, count - 1)
                    const suffix = extra > 0 ? ` (+${extra})` : ''
                    return `Укажите тренажер для ${studentName}!${suffix}`
                },
                duration: 2500
            })
            return
        }
    }

    const formattedAttendance = attendanceValues.value
        .filter((att) => att && (att.student_id || att.user_id))
        .map((attendance) => ({
            student_id: attendance.student_id || attendance.user_id,
            status:
                attendance.status ||
                (attendance.present === 1
                    ? 'present'
                    : attendance.absent === 1
                      ? 'absent'
                      : 'present'),
            cyberon: Number(attendance.cyberon) || 0,
            penalty: Number(attendance.penalty) || 0,
            additional_cyberon: Number(attendance.additional_cyberon) || 0,
            penalty_count: Number(attendance.penalty_count) || 0,
            restorative: Number(attendance.restorative) ? 1 : 0,
            typing_records: buildTypingRecordsPayload(attendance)
        }))

    try {
        if (!currentLesson.value?.id) {
            errorModalStore.openErrorModal('Урок не выбран!')
            return
        }

        const savedLessonId = currentLesson.value.id
        const savedModuleId = currentLesson.value.group_module_id
        const result = await attendanceStore.saveLessonAttendance(
            savedLessonId,
            formattedAttendance
        )
        if (result && result.success !== false) {
            isDirty.value = false
            await refreshSelectedTrainerRecords()
            await Promise.all([
                groupModulesStore.loadGroupModules(selectedGroupId.value, true),
                lessonsStore.loadGroupLessons(selectedGroupId.value, true),
                savedModuleId ? lessonsStore.loadLessons(savedModuleId, true) : Promise.resolve([])
            ])
            const refreshedLesson = lessonsStore
                .getGroupLessons(selectedGroupId.value)
                .find((lesson) => Number(lesson.id) === Number(savedLessonId))
            if (refreshedLesson) {
                currentLesson.value = refreshedLesson
                lessonsStore.setCurrentLesson(refreshedLesson)
            }
            if (selectedModule.value) {
                const refreshedModule = groupModulesStore
                    .getModulesByGroup(selectedGroupId.value)
                    .find((module) => Number(module.id) === Number(selectedModule.value.id))
                if (refreshedModule) {
                    selectedModule.value = refreshedModule
                }
            }
            successModalStore.opensuccessModal(
                'Посещаемость сохранена',
                `Сохранено записей: ${formattedAttendance.length}`
            )
        } else if (result) {
            errorModalStore.openErrorModal(result.message || 'Ошибка при сохранении посещаемости.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка сохранения посещаемости.')
    }
}

const confirmSubmitAttendance = async () => {
    const rowsCount = attendanceValues.value.filter((att) => att && att.user_id).length
    if (rowsCount === 0) {
        errorModalStore.openErrorModal('Нет строк посещаемости для сохранения.')
        return
    }

    await confirmAction({
        title: 'Сохранить посещаемость?',
        variant: 'primary',
        confirmText: 'Сохранить',
        message: `Точно сохранить посещаемость? Будет отправлено строк: ${rowsCount}.`,
        action: async () => {
            await submitAttendance()
        }
    })
}

onMounted(async () => {
    window.addEventListener('keydown', handleKeyNavigation)
    isAttendanceLoading.value = true
    preloadActiveGroupSelection()

    const groupsRequest = withInitialLoadTimeout(groupsStore.loadGroups())
    const studentsRequest = withInitialLoadTimeout(studentDirectoryStore.loadStudents())
    const trainersRequest = withInitialLoadTimeout(attendanceStore.loadTrainers())
    const backgroundSelection = groupsRequest
        .then(() => {
            preloadActiveGroupSelection()
        })
        .catch(() => {})

    const initialRequests = await Promise.allSettled([
        groupsRequest,
        studentsRequest,
        trainersRequest,
        backgroundSelection
    ])

    isInitialLoad.value = false

    const [groupsResult, studentsResult] = initialRequests
    if (groupsResult.status === 'rejected') {
        isAttendanceLoading.value = false
        errorModalStore.openErrorModal(
            'Не удалось загрузить группы для посещаемости. Проверьте подключение и повторите попытку.'
        )
    } else {
        if (studentsResult.status === 'rejected') {
            errorModalStore.openErrorModal(
                'Не удалось загрузить учеников. Выберите группу повторно после восстановления подключения.'
            )
        }
        if (selectedGroupId.value && selectedDate.value) {
            await handleDateSelection()
        } else {
            await selectGroupByTime()
            if (!selectedGroupId.value || !selectedDate.value) {
                isAttendanceLoading.value = false
            }
        }
    }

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
            isInitializing = true
            const existingByUserId = new Map(
                attendanceValues.value
                    .filter(Boolean)
                    .map((attendance) => [attendance.user_id || attendance.studentId, attendance])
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
                    existing.typingRecords = Array.isArray(existing.typingRecords)
                        ? existing.typingRecords
                        : []
                    return existing
                }

                return createAttendanceRow(student)
            })
            nextTick(() => {
                isInitializing = false
                isDirty.value = false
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

const hasAnyTrainerSelected = computed(() => {
    return attendanceValues.value.some(
        (att) => att && att.selected_trainer && String(att.selected_trainer).trim() !== ''
    )
})

const columnVisibility = computed(() => {
    const hasTrainer = hasAnyTrainerSelected.value
    return [
        hasTrainer && modalStore.timeColumn,
        hasTrainer && modalStore.symbolColumn,
        hasTrainer && modalStore.speedColumn,
        hasTrainer && modalStore.accuracyColumn,
        hasTrainer && modalStore.wordColumn,
        modalStore.trainerColumn
    ]
})

const baseColumns = [
    [48, '48px'],
    [56, '56px'],
    [230, '1.25fr'],
    [160, '0.95fr'],
    [160, '0.8fr'],
    [170, '1fr'],
    [190, '1fr'],
    [140, '1fr'],
    [140, '1fr'],
    [160, '1fr'],
    [220, '1.1fr']
]

const visibleColumns = computed(() =>
    baseColumns.filter((_, index) => index < 5 || columnVisibility.value[index - 5])
)
const gridColumns = computed(() =>
    visibleColumns.value.map(([min, max]) => `minmax(${min}px, ${max})`).join(' ')
)
const tableMinWidth = computed(() => visibleColumns.value.reduce((sum, [width]) => sum + width, 0))

const showMobileDropdowns = ref(false)
const showModuleControl = ref(false)
const FLOATING_ACTIONS_VISIBILITY_EVENT = 'app-floating-actions:visibility'
const moduleControlLabel = computed(() => {
    if (showModuleControl.value) return 'Закрыть управление модулем'
    return selectedModule.value
        ? `Открыть модуль: ${selectedModule.value.name}`
        : 'Открыть управление модулем'
})
const groupSelectionActionLabel = computed(() =>
    showMobileDropdowns.value && selectionPanelMode.value === 'group'
        ? 'Скрыть выбор группы'
        : 'Поменять группу'
)

const dateSelectionActionLabel = computed(() =>
    showMobileDropdowns.value && selectionPanelMode.value === 'date'
        ? 'Скрыть выбор даты'
        : 'Поменять дату'
)

const toggleSelectionPanel = (mode = 'group') => {
    const isSameOpenPanel = showMobileDropdowns.value && selectionPanelMode.value === mode
    selectionPanelMode.value = mode
    showModuleControl.value = false
    closeTopDropdowns()
    showMobileDropdowns.value = !isSameOpenPanel
}

const closeFloatingDropdowns = () => {
    showMobileDropdowns.value = false
    showModuleControl.value = false
}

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
        if (newGroup && newDate) {
            showMobileDropdowns.value = false
            closeTopDropdowns()
        } else {
            showMobileDropdowns.value = false
        }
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

watch([showMobileDropdowns, showModuleControl], ([isDropdownsOpen, isModuleOpen]) => {
    if (typeof window !== 'undefined') {
        window.dispatchEvent(
            new CustomEvent('app-floating-actions:pin', {
                detail: { pinned: isDropdownsOpen || isModuleOpen }
            })
        )
    }
})

const moduleControlRef = ref(null)
const groupSelectionRef = ref(null)
const dateSelectionRef = ref(null)

const containsClickTarget = (containerRef, target) =>
    containerRef.value && target instanceof Node && containerRef.value.contains(target)

const handleClickOutsideModule = (event) => {
    if (
        showModuleControl.value &&
        moduleControlRef.value &&
        !moduleControlRef.value.contains(event.target)
    ) {
        showModuleControl.value = false
    }

    if (
        showMobileDropdowns.value &&
        !containsClickTarget(groupSelectionRef, event.target) &&
        !containsClickTarget(dateSelectionRef, event.target)
    ) {
        showMobileDropdowns.value = false
    }
}

const handleFloatingActionsVisibility = (event) => {
    if (event?.detail?.visible === false) {
        closeFloatingDropdowns()
    }
}

watch(selectedGroupId, () => {
    showModuleControl.value = false
    selectedModule.value = null
    attendanceSelection.clearSelection({ notify: false })
})

onMounted(() => {
    handleResize()
    window.addEventListener('resize', handleResize)
    window.addEventListener(FLOATING_ACTIONS_VISIBILITY_EVENT, handleFloatingActionsVisibility)
    document.addEventListener('click', handleClickOutsideModule)
})

onBeforeUnmount(() => {
    window.removeEventListener('resize', handleResize)
    window.removeEventListener(FLOATING_ACTIONS_VISIBILITY_EVENT, handleFloatingActionsVisibility)
    document.removeEventListener('click', handleClickOutsideModule)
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
</script>

<template>
    <div class="group f fdc g24 attendance__page h-100">
        <div class="scrollbar h-100">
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
                                            hint-u="Выбрать группу"
                                        >
                                            <span>{{ selectedGroupTopLabel }}</span>
                                            <AppIcon
                                                name="arrow-down"
                                                color="var(--white)"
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
                                    menu-class="attendance-top-dropdown__menu attendance-top-dropdown__menu--calendar"
                                    @click.capture="preventTopDateOpenWithoutGroup"
                                >
                                    <template #header="{ isOpen }">
                                        <AppButton
                                            class="dropdown__button attendance-top-dropdown__button f-s-16 w-100 h-45 f faic fjcsb"
                                            :class="{ active: isOpen, disabled: !selectedGroupId }"
                                            :disabled="!selectedGroupId"
                                            :hint-u="selectedGroupId ? 'Выбрать дату' : ''"
                                        >
                                            <span>{{ selectedDateTopLabel }}</span>
                                            <AppIcon
                                                name="arrow-down"
                                                color="var(--white)"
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
                                            v-model:view-mode="viewMode"
                                            :current-date="currentDate"
                                            :current-month-name="currentMonthName"
                                            :current-year="currentYear"
                                            :years-range-title="yearsRangeTitle"
                                            :localized-months="localizedMonths"
                                            :localized-days-of-week="localizedDaysOfWeek"
                                            :dates="dates"
                                            :years="years"
                                            :is-selected="isSelected"
                                            :is-today="isToday"
                                            :day-tooltip="true"
                                            @select-date="selectDate"
                                            @select-month="selectMonth"
                                            @select-year="selectYear"
                                            @previous="prevBtnAction"
                                            @next="nextBtnAction"
                                        />
                                    </div>
                                </AppDropdown>
                            </div>
                        </div>
                    </div>
                    <div
                        v-if="uiState === 'selecting' && (!selectedGroupId || !selectedDate)"
                        class="empty__message h-100 w-100 f faic fdc fjcc u__s"
                    >
                        <p>На текущий день, или время нет подходящих групп.</p>
                        <h3>Пожалуйста, выберите группу и дату!</h3>
                    </div>

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :to="floatingActionsTarget"
                    >
                        <div ref="moduleControlRef" class="module-opener-floating f faic g6">
                            <AppButton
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

                            <transition name="scale-0">
                                <AttendanceModuleControl
                                    v-if="showModuleControl"
                                    v-model="selectedModule"
                                    :selected-group-id="selectedGroupId"
                                    @change="handleModuleChange"
                                    class="absolute-module-control"
                                />
                            </transition>
                        </div>
                    </teleport>

                    <div
                        v-if="isAttendanceTableReady"
                        class="table__attendance f fdc g24 m__g__6 h-100"
                        id="tableAttendance"
                        :class="[
                            { width__auto: isMenuOpenRight },
                            { width__auto: isMenuOpenLeft },
                            { height__on__time: isHeadersControls },
                            { 'dropdowns-hidden': !showMobileDropdowns },
                            { scroll__dropdown: isMobile },
                            { scrollbar: isMobile },
                            { 'h-100dvh': isMobile }
                        ]"
                    >
                        <form
                            @submit.prevent="confirmSubmitAttendance"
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
                            :class="[
                                { scroll__dropdown: isMobile },
                                { scrollbar: isMobile },
                                { 'h-100dvh': isMobile }
                            ]"
                        >
                            <AttendanceDesktopTable
                                v-if="!isMobile"
                                :filtered-students="filteredStudents"
                                :attendance-values="attendanceValues"
                                :grid-columns="gridColumns"
                                :table-min-width="tableMinWidth"
                                @paste-error="errorModalStore.openErrorModal"
                                :has-any-trainer-selected="hasAnyTrainerSelected"
                                :selected-student-ids="selectedAttendanceIds"
                                :is-all-selected="attendanceSelection.isAllSelected.value"
                                @open-view-student="openViewStudent"
                                @open-edit-student="openEditStudent"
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
                                @open-view-student="openViewStudent"
                                @open-edit-student="openEditStudent"
                                @toggle-student-selection="toggleAttendanceStudentSelection"
                                @attendance-change="
                                    ({ index, isPresent }) =>
                                        handleAttendanceChange(index, isPresent)
                                "
                                @update:item="handleUpdateItem"
                            />
                        </form>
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
                            class="floating-action-btn f faic fjcc pointer"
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

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :to="floatingActionsTarget"
                    >
                        <div ref="groupSelectionRef" class="attendance-floating-select">
                            <AppButton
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

                            <transition name="scale-0">
                                <div
                                    v-if="showMobileDropdowns && selectionPanelMode === 'group'"
                                    class="attendance-floating-popover attendance-floating-popover--groups"
                                    @click.stop
                                >
                                    <div class="attendance-floating-popover__head f faic fjcsb g12">
                                        <span>Группы</span>
                                        <AppIcon
                                            v-if="selectedGroupId"
                                            name="reset-icon"
                                            color="var(--white)"
                                            hint-u="Сбросить выбранную группу"
                                            class="pointer"
                                            style="width: 18px; height: 18px"
                                            @click.stop="resetGroup"
                                        />
                                    </div>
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
                                                    studentDirectoryStore.groupStudentCounts[
                                                        group.id
                                                    ] || 0
                                                }}</span
                                            >
                                        </AppButton>
                                        <AppEmptyState
                                            v-if="groupsStore.groups.length === 0"
                                            title="Групп пока нет"
                                            class="attendance-floating-empty"
                                        />
                                    </div>
                                </div>
                            </transition>
                        </div>
                    </teleport>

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

                    <teleport
                        v-if="
                            isMounted &&
                            isFloatingActionsReady &&
                            !isAttendanceLoading &&
                            selectedGroupId
                        "
                        :to="floatingActionsTarget"
                    >
                        <div ref="dateSelectionRef" class="attendance-floating-select">
                            <AppButton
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

                            <transition name="scale-0">
                                <div
                                    v-if="showMobileDropdowns && selectionPanelMode === 'date'"
                                    class="attendance-floating-popover attendance-floating-popover--calendar date-picker-dropdown"
                                    @click.stop
                                >
                                    <div class="attendance-selected-date">
                                        {{ selectedDateLabel }}
                                    </div>
                                    <div class="attendance-floating-calendar-body">
                                        <CalendarPickerPanel
                                            v-model:view-mode="viewMode"
                                            :current-date="currentDate"
                                            :current-month-name="currentMonthName"
                                            :current-year="currentYear"
                                            :years-range-title="yearsRangeTitle"
                                            :localized-months="localizedMonths"
                                            :localized-days-of-week="localizedDaysOfWeek"
                                            :dates="dates"
                                            :years="years"
                                            :is-selected="isSelected"
                                            :is-today="isToday"
                                            :day-tooltip="true"
                                            @select-date="selectDate"
                                            @select-month="selectMonth"
                                            @select-year="selectYear"
                                            @previous="prevBtnAction"
                                            @next="nextBtnAction"
                                        />
                                    </div>
                                </div>
                            </transition>
                        </div>
                    </teleport>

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
<style>
.attendance__modile {
    display: none;
}

.full__screen .table__attendance__form {
    height: 100%;
}

.table__attendance__form {
    overflow: hidden;
    flex: 1 1 0;
    min-height: 0;
}

.table__attendance__form > .table__grid,
.table__attendance__form > .attendance__modile {
    flex: 1 1 0;
    min-height: 0;
}

.full__screen__attendance {
    justify-content: center;
}

.full__screen__on {
    padding: var(--padding-24);
}

.full__screen__on.btn {
    height: 55px !important;
}

.full__screen__on .dropdown__button {
    height: 55px !important;
}

.full__screen__on .dropdown__menu {
    top: 55px !important;
}

.mobile__group__dropdown .dropdown__open {
    border-radius: var(--border-radius-30) !important;
    box-shadow: none !important;
    overflow: hidden;
}

.attendance__modile .dropdown__menu__iteam .f.g12.faic {
    justify-content: space-between;
}

.attendance__modile .record {
    margin-left: auto;
    flex-shrink: 0;
    text-align: right;
}

.attendance-quick-actions {
    display: flex;
    align-items: center;
    gap: var(--gap-6);
    justify-content: flex-end;
    margin-left: 0;
    margin-right: 0;
    flex-shrink: 0;
}

.quick-btn {
    width: 30px;
    height: 30px;
    border-radius: var(--border-radius-50);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
    box-shadow: 0 0 0 2px var(--transparent) inset;
    background-color: var(--transparent);
}

.quick-btn-present {
    color: var(--status-success) !important;
    box-shadow: 0 0 0 2px var(--status-success) inset !important;
}

.quick-btn-present.active {
    background-color: var(--status-success) !important;
    color: var(--white) !important;
}

.quick-btn-absent {
    color: var(--status-danger) !important;
    box-shadow: 0 0 0 2px var(--status-danger) inset !important;
}

.quick-btn-absent.active {
    background-color: var(--status-danger) !important;
    color: var(--white) !important;
}

.mobile-selected-info-bar {
    background-color: var(--surface-primary);
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    border-radius: var(--border-radius-30);
    padding: 0 var(--padding-12) !important;
    margin: 0 !important;
    width: auto !important;
    gap: var(--gap-12) !important;
    flex-shrink: 0 !important;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-material),
        box-shadow var(--app-transition-speed) var(--motion-ease-material),
        border-radius var(--app-transition-speed) var(--motion-ease-material),
        opacity var(--app-transition-speed) var(--motion-ease-material),
        transform var(--app-transition-speed) var(--motion-ease-material);
}

.mobile-selected-info-bar > .f {
    min-width: 0;
}

.info-group-badge {
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color) !important;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-12);
    font-size: 14px;
    font-weight: 600;
    max-width: 120px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.info-date-badge {
    color: var(--blue__white) !important;
    font-size: 14px;
    font-weight: 600;
    max-width: 170px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.btn-edit-dropdowns {
    background: var(--transparent);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--padding-6);
}

.module-control-card {
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    padding: var(--padding-12) var(--padding-24);
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--gap-12);
    box-shadow: 0 4px 12px var(--main-color-mutted-1);
}

.module-section {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--gap-12);
    flex-grow: 1;
}

.section-label {
    color: var(--blue__white) !important;
    font-weight: 600;
    font-size: 16px;
    white-space: nowrap;
}

.module-dropdown-wrapper {
    position: relative;
    min-width: 250px;
    max-width: 100%;
}

.module-dropdown-btn {
    border-radius: var(--border-radius-30);
    padding: 0 var(--padding-12);
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background-color: var(--surface-primary);
    color: var(--blue__white);
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    cursor: pointer;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
    width: 100%;
}

.module-dropdown-btn:hover {
    box-shadow: 0 0 0 2px var(--main-color) inset;
    background-color: var(--surface-raised);
}

.module-dropdown-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    height: 44px;
    padding: 0 var(--padding-12);
    color: var(--blue__white) !important;
    font-size: 14px;
    background-color: var(--surface-raised);
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
    border-radius: var(--border-radius-30);
    box-shadow: 0 0 0 1px var(--transparent) inset;
}

.module-dropdown-item:hover,
.module-dropdown-item.active {
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color) !important;
    box-shadow: 0 0 0 2px var(--main-color-mutted-2) inset;
}

.module-dropdown-item.create-new {
    color: var(--interactive-color) !important;
    justify-content: center;
}

.module-dropdown-item.create-new:hover {
    background-color: var(--interactive-color);
    color: var(--white) !important;
}

.lesson-count-badge {
    font-size: 12px;
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color) !important;
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--border-radius-10);
    font-weight: 600;
}

.new-module-form {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--gap-12);
    flex-grow: 1;
    width: 100%;
}

.count-input-wrapper {
    display: flex;
    align-items: center;
    gap: var(--gap-6);
}

.lessons-label {
    color: var(--blue__white) !important;
    font-size: 14px;
    white-space: nowrap;
}

.lessons-count-input {
    width: 70px;
}

.form-actions {
    display: flex;
    gap: var(--gap-6);
}

.lesson-section {
    display: flex;
    align-items: center;
    gap: var(--gap-12);
}

.lesson-counter {
    display: flex;
    align-items: center;
    gap: var(--gap-6);
}

.lesson-btn {
    width: 32px;
    height: 32px;
    border-radius: var(--border-radius-50);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 700;
    color: var(--blue__white);
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    background-color: var(--surface-primary);
    cursor: pointer;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
}

.lesson-btn:hover:not(:disabled) {
    background-color: var(--interactive-color);
    color: var(--white) !important;
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.lesson-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.lesson-input {
    width: 60px;
    height: 32px;
    border-radius: 16px;
    background: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    font-size: 14px;
}

.total-lessons-label {
    color: var(--blue__white) !important;
    font-size: 14px;
    white-space: nowrap;
}

.absolute-module-control {
    position: absolute;
    bottom: 48px;
    top: auto;
    right: 0;
    left: auto;
    z-index: 1050;
    width: 450px;
    max-width: 94vw;
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    box-shadow: 0 -8px 32px var(--main-color-mutted-2);
    transform-origin: bottom right;
}

.module-opener-floating {
    position: relative;
}

.module-opener-btn {
    transition:
        background-color var(--motion-duration-moderate) var(--motion-ease-material),
        box-shadow var(--motion-duration-moderate) var(--motion-ease-material),
        color var(--motion-duration-moderate) var(--motion-ease-material),
        opacity var(--motion-duration-moderate) var(--motion-ease-material),
        transform var(--motion-duration-moderate) var(--motion-ease-material) !important;
    border-radius: var(--border-radius-30) !important;
    background: var(--main-color) !important;
    box-shadow: 0 0 8px 0 var(--black-mutted-4) !important;
    color: var(--white) !important;
}

.module-opener-btn.active {
    background: var(--red) !important;
    color: var(--white) !important;
    box-shadow: none !important;
}

.module-opener-btn.active svg {
    color: var(--white) !important;
}

.student-card-section {
    box-shadow: 0 0 0 1px var(--main-color);
    border-radius: 16px;
    overflow: hidden;
    padding: 0 var(--padding-6);
}

.student-card-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--padding-12) var(--padding-12);
    min-height: 44px;
    gap: var(--gap-6);
}

.student-card-col {
    padding: var(--padding-12) var(--padding-12);
}

.student-card-divider {
    height: 1px;
    background-color: var(--interactive-color);
    margin: 0 10px;
}

.student-card-label {
    color: var(--blue__white);
    font-size: 14px;
    flex-shrink: 0;
}

.student-card-value {
    color: var(--blue__white);
    font-size: 14px;
    text-align: right;
    word-break: break-word;
}

.student-card-empty {
    opacity: 0.4;
}

.student-card-phone {
    color: var(--text-on-accent) !important;
    font-weight: 500;
    text-decoration: none;
    background-color: var(--interactive-color);
    border-radius: 8px;
    padding: var(--padding-6) var(--padding-6);
}

.student-status-active {
    color: var(--status-success) !important;
    font-weight: 600;
}

.student-status-inactive {
    color: var(--status-danger) !important;
    font-weight: 600;
}

.student-btn-info {
    height: 46px;
    width: 100%;
    border-radius: var(--border-radius-30) !important;
    font-size: 14px;
    font-weight: 600;
    background-color: var(--surface-raised) !important;
    color: var(--interactive-color) !important;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    letter-spacing: 0.5px;
    transition:
        background-color var(--motion-duration-standard),
        color var(--motion-duration-standard);
    flex-shrink: 0;
    box-shadow: inset 0 0 0 1.5px var(--main-color) !important;
}

.student-btn-info:hover {
    background-color: var(--interactive-color) !important;
    color: var(--white) !important;
}

.student-btn-edit {
    height: 46px;
    border-radius: var(--border-radius-30) !important;
    font-size: 14px;
    font-weight: 600;
    background-color: var(--interactive-color) !important;
    color: var(--white) !important;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: opacity var(--motion-duration-standard);
}

.student-btn-edit:hover {
    opacity: 0.85;
}

.student-btn-delete {
    height: 46px;
    border-radius: var(--border-radius-30) !important;
    font-size: 14px;
    font-weight: 600;
    background-color: var(--red) !important;
    color: var(--white) !important;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: opacity var(--motion-duration-standard);
}

.student-btn-delete:hover {
    opacity: 0.85;
}

.attendance-loader {
    min-height: 220px;
    width: 100%;
    order: 2;
    color: var(--blue__white);
    font-size: 18px;
    font-weight: 600;
}

.attendance-selection-stage {
    width: 100%;
    flex-shrink: 0;
}

.attendance-top-selection {
    order: 1;
    position: relative;
    z-index: 120;
    width: 100%;
    padding-bottom: var(--padding-12);
}

.attendance-top-selection__row {
    width: 100%;
}

.attendance-top-dropdown {
    flex: 1 1 0;
    min-width: 0;
}

.attendance-top-dropdown__button {
    min-width: 0;
    padding-inline: 16px;
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    justify-items: stretch;
    column-gap: var(--gap-12);
    font-size: 16px;
    font-weight: 600;
    overflow: hidden;
}

.attendance-top-dropdown__button.disabled {
    opacity: 0.58;
    cursor: default;
}

.attendance-top-dropdown__button span {
    display: block;
    width: 100%;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.attendance-top-dropdown__button > .chevron-icon,
.attendance-top-dropdown__button > .f {
    justify-self: end;
    flex: 0 0 auto;
    width: 24px;
    height: 24px;
}

.attendance-top-dropdown .attendance-top-dropdown__menu {
    background: var(--main-color);
    color: var(--white);
    border-radius: 0 0 var(--border-radius-24) var(--border-radius-24);
    box-shadow: none;
    padding: var(--padding-12);
}

.attendance-top-dropdown .attendance-top-dropdown__menu--calendar {
    max-height: none !important;
    overflow: visible !important;
}

.attendance-top-dropdown__menu--calendar .attendance-floating-calendar-body {
    max-height: none;
    overflow: visible;
    padding-right: 0;
}

.attendance-top-dropdown__scroll {
    max-height: min(486px, 60dvh);
    overflow-y: auto;
    overflow-x: hidden;
    padding-right: var(--padding-6);
}

.attendance-top-dropdown__item {
    width: 100%;
    min-height: 44px;
    padding: var(--padding-6) var(--padding-12);
    color: var(--blue__white) !important;
    background: var(--surface-raised);
    border-radius: var(--border-radius-30);
    box-shadow: none;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.attendance-top-dropdown__item span:first-child {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.attendance-top-dropdown__meta {
    flex-shrink: 0;
    font-size: 13px;
    white-space: nowrap;
}

.attendance-floating-select {
    position: relative;
    pointer-events: auto;
}

.attendance-floating-popover {
    position: absolute;
    right: 0;
    bottom: 50px;
    z-index: 1100;
    width: min(430px, 94vw);
    padding: var(--padding-12);
    color: var(--white);
    background: var(--main-color);
    border-radius: var(--border-radius-30);
    box-shadow: 0 -8px 32px var(--main-color-mutted-2);
    transform-origin: bottom right;
}

.attendance-floating-popover--groups {
    width: min(360px, 94vw);
}

.attendance-floating-popover--calendar {
    width: min(520px, 94vw);
}

.attendance-floating-popover__head {
    min-height: 32px;
    color: var(--white);
    font-size: 17px;
    font-weight: 700;
}

.attendance-floating-group-list {
    max-height: min(340px, 48dvh);
    overflow-y: auto !important;
    overflow-x: hidden;
    padding-right: var(--padding-6);
}

.attendance-floating-group-option {
    width: 100%;
    min-height: 46px;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-30);
    color: var(--blue__white);
    background: var(--surface-raised);
    box-shadow: none;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.attendance-floating-group-option:hover {
    color: var(--interactive-color);
    background: var(--surface-hover);
    box-shadow: 0 0 0 2px var(--white) inset;
}

.attendance-floating-group-option.active {
    color: var(--white);
    background: var(--red);
    box-shadow: 0 0 0 2px var(--red) inset;
}

.attendance-floating-group-option span:first-child {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 700;
}

.attendance-floating-group-option span:last-child {
    flex-shrink: 0;
    font-size: 13px;
    opacity: 0.86;
    white-space: nowrap;
}

.attendance-floating-empty {
    min-height: 90px;
    color: var(--white);
    font-weight: 700;
}

.attendance-selected-date {
    margin-bottom: 8px;
    color: var(--white);
    font-size: 14px;
    font-weight: 600;
}

.attendance-floating-calendar-body {
    max-height: min(430px, 58dvh);
    overflow-y: auto;
    overflow-x: hidden;
    padding-right: var(--padding-6);
}

.attendance-floating-calendar-body .calendar-picker-panel {
    width: 100%;
}

.calendar-panel-nav {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-100);
    background: var(--surface-raised);
    cursor: pointer;
}

.floating-action-btn.active:not(.module-opener-btn) {
    background: var(--red) !important;
}

.attendance__page,
.attendance-page-header {
    --attendance-main-color: var(--interactive-color);
}

:root[data-theme='dark'] .attendance__page,
:root[data-theme='dark'] .attendance-page-header {
    --attendance-main-color: color-mix(in srgb, var(--main-color) 16%, var(--interactive-color));
}

.attendance__page .table__grid {
    display: block;
    flex: 1 1 0;
    width: 100%;
    min-width: 0;
    min-height: 0;
    max-height: none;
    overflow: auto;
    box-shadow: none !important;
}

.attendance__page .table__grid__row {
    width: 100%;
    min-width: var(--attendance-table-min-width, 100%);
    --attendance-row-background: var(--surface-primary);
}

.attendance__page .attendance-table-header {
    --attendance-row-background: var(--surface-primary);
}

.attendance__page .table__grid__row:not(.attendance-table-header):hover {
    --attendance-row-background: color-mix(
        in srgb,
        var(--attendance-main-color) 8%,
        var(--surface-primary)
    );
}

.attendance__page .table__grid__row.row-selected,
.attendance__page .table__grid__row.row-selected:hover {
    --attendance-row-background: color-mix(
        in srgb,
        var(--attendance-main-color) 10%,
        var(--surface-primary)
    );
}

.attendance__page .table__grid .table__grid__row .table__grid__cell {
    background-color: var(--attendance-row-background) !important;
    color: var(--text-primary) !important;
    box-shadow: -1px -1px 0 0 var(--border-color-card) inset !important;
}

.attendance__page .table__grid .table__grid__row .table__grid__cell:nth-last-child(1) {
    box-shadow: 0 -1px 0 0 var(--border-color-card) inset !important;
}

.attendance__page
    .table__grid
    .table__grid__row:nth-last-child(1):not(.attendance-table-header)
    .table__grid__cell {
    box-shadow: -1px 0 0 0 var(--border-color-card) inset !important;
}

.attendance__page
    .table__grid
    .table__grid__row:nth-last-child(1):not(.attendance-table-header)
    .table__grid__cell:nth-last-child(1) {
    box-shadow: none !important;
}

.attendance__page .table__grid .table__grid__row .table__grid__cell.highlight,
.attendance__page .attendance-table-header .table__grid__cell.highlight {
    background-color: color-mix(
        in srgb,
        var(--attendance-main-color) 14%,
        var(--surface-primary)
    ) !important;
}

.attendance__page .table__grid .table__grid__row:hover .table__grid__cell.highlight {
    background-color: color-mix(
        in srgb,
        var(--attendance-main-color) 20%,
        var(--surface-primary)
    ) !important;
}

.attendance__page .table__grid .table__grid__row .table__grid__cell:nth-child(2),
.attendance__page .attendance-table-header .table__grid__cell:nth-child(2) {
    justify-content: center !important;
    text-align: center !important;
    color: var(--attendance-main-color) !important;
    font-weight: 600;
}

.attendance__page .table__grid .table__grid__row.attendance-table-header .table__grid__cell,
.attendance__page
    .table__grid
    .table__grid__row.attendance-table-header
    .table__grid__cell:nth-child(2) {
    color: var(--text-secondary) !important;
    font-weight: 700;
}

.attendance__page .table__grid .table__grid__row .table__grid__cell.non__active {
    background-color: color-mix(
        in srgb,
        var(--status-danger-text) 10%,
        var(--surface-primary)
    ) !important;
}

.attendance__page .attendance-table-header {
    font-weight: 700;
}

.attendance__page .input,
.attendance__page .attendance-trainer-select .select-label,
.attendance__page .dropdown-student-name,
.attendance__page .dropdown__menu__iteam {
    color: var(--text-primary);
}

.attendance__page .input::placeholder {
    color: var(--text-secondary);
    opacity: 1;
}

.attendance__page .attendance-audit-caption {
    color: var(--attendance-main-color);
}

.attendance-value-cell,
.attendance-trainer-cell,
.attendance-typing-cell {
    padding: 0;
}

.attendance-typing-cell {
    flex-direction: column;
}

.attendance-value-cell .app-number-input,
.attendance-typing-cell .app-number-input {
    flex: 1 1 auto;
    align-self: stretch;
    min-width: 0;
    min-height: 0;
}

.attendance-value-cell .input,
.attendance-typing-cell .input,
.attendance-trainer-cell .attendance-trainer-select,
.attendance-trainer-cell .attendance-trainer-select .select-header {
    gap: var(--gap-6);
    width: 100%;
    height: 100%;
    min-width: 100%;
    min-height: 0;
    border-radius: 0;
    font-size: var(--font-size-14);
}

.attendance-value-cell .app-number-input,
.attendance-typing-cell .app-number-input {
    padding: 5px 8px;
}

.attendance-value-cell .input,
.attendance-typing-cell .input {
    height: var(--control-height-medium) !important;
    padding: 0 var(--padding-6) !important;
    border-radius: var(--border-radius-30) !important;
    background-color: var(--surface-control) !important;
    box-shadow: inset 0 0 0 1px var(--border-control) !important;
    color: var(--text-primary) !important;
    font-size: var(--font-size-14);
    text-overflow: ellipsis;
    text-align: center;
}

.attendance-value-cell .input::placeholder,
.attendance-typing-cell .input::placeholder {
    color: var(--text-secondary) !important;
    font-size: var(--font-size-13);
    opacity: 1;
}

.attendance-value-cell .input:focus,
.attendance-typing-cell .input:focus {
    box-shadow:
        inset 0 0 0 1px var(--attendance-main-color),
        0 0 0 3px var(--surface-selected) !important;
    outline: none !important;
}

.attendance-trainer-cell .attendance-trainer-select .select-header {
    color: var(--attendance-main-color);
    box-shadow: none;
}

.attendance-trainer-cell .attendance-trainer-select .select-header.active {
    box-shadow: inset 0 0 0 2px var(--attendance-main-color);
}

.attendance-trainer-cell .attendance-trainer-select .select-icon .icon {
    color: var(--attendance-main-color) !important;
}

.attendance-typing-column {
    line-height: 1.2;
}

.attendance-typing-cell .record {
    min-width: 0;
    max-width: 100%;
    overflow: hidden;
    padding: 0 0 var(--padding-6);
    color: var(--attendance-main-color);
    font-size: 11px;
    text-overflow: ellipsis;
}

.attendance-selection-check {
    color: var(--blue__white);
    font-size: 14px;
    line-height: 1;
    width: 30px;
    height: 30px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.attendance-selection-cell .attendance-selection-check {
    margin: 0 auto;
}

.attendance-selection-check .checkbox-container {
    width: 20px;
    height: 20px;
}

.attendance-selection-check .checkbox-container svg {
    width: 20px;
    height: 20px;
}

.attendance-selection-check--mobile {
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.mobile__group__dropdown .dropdown__button > .f:last-child {
    align-items: center;
    gap: var(--gap-6);
}

.mobile__group__dropdown .dropdown__button > .f:last-child .chevron-icon,
.mobile__group__dropdown .dropdown__button > .f:last-child > svg:last-child {
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
}

.attendance__modile .mobile-field-label {
    color: var(--interactive-color) !important;
    font-size: 13px;
    font-weight: 600;
}

.attendance__modile .record {
    color: var(--interactive-color);
}

.attendance__page .table__grid__row .table__grid__cell:nth-child(2) {
    left: 40px;
    justify-content: flex-end;
    text-align: right;
}

.attendance__page .table__grid__row .table__grid__cell:nth-child(3) {
    position: sticky;
    left: 90px;
    z-index: 3;
}

.scroll__dropdown {
    overflow-y: auto;
    border-radius: var(--border-radius-30);
}

.width__auto {
    width: auto;
}

hr {
    outline: none;
    height: 0.2px;
    background-color: var(--surface-raised);
}

.btn.selected {
    background-color: var(--red);
    gap: var(--gap-12);
    position: relative;
}

.student-name-cell {
    display: flex !important;
    align-items: center;
    justify-content: space-between;
    position: relative;
    padding-right: var(--padding-24) !important;
    overflow: hidden;
}

.student-name-text {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    flex-grow: 1;
}

.edit-student-btn {
    position: absolute;
    right: 8px;
    opacity: 0;
    width: 28px;
    height: 28px;
    display: flex;
    border-radius: var(--border-radius-100);
    align-items: center;
    justify-content: center;
    color: var(--attendance-main-color);
    background: var(--transparent);
    cursor: pointer;
}

.student-name-cell:hover .edit-student-btn,
.edit-student-btn:focus-visible {
    opacity: 1;
}

.edit-student-btn:hover {
    background: var(--surface-hover);
    color: var(--interactive-color);
}

@media all and (max-width: 1440px) {
    .scrollbar {
        border-radius: var(--border-radius-30);
    }
}

@media all and (max-width: 768px) {
    .attendance-top-selection__row {
        flex-direction: column;
        gap: var(--gap-6);
    }

    .attendance-top-dropdown {
        width: 100%;
    }

    .attendance-top-dropdown__item,
    .attendance-floating-group-option {
        align-items: center;
        flex-direction: row;
    }

    .attendance-top-dropdown__meta,
    .attendance-floating-group-option span:last-child {
        white-space: nowrap;
    }

    .attendance-floating-popover {
        right: -46px;
        width: 94vw;
        max-height: 75dvh;
    }

    .attendance-floating-popover--calendar .attendance-floating-calendar-body {
        max-height: min(430px, 58dvh);
        overflow-y: auto;
        padding-right: var(--padding-6);
    }
}

.attendance-status-option {
    min-height: var(--control-height-small);
    padding-inline: var(--padding-6);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    border-radius: var(--control-radius);
    background-color: var(--surface-control);
    color: var(--attendance-main-color);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}

.attendance-status-option--present:hover,
.attendance-status-option--present:has(input:checked) {
    box-shadow: inset 0 0 0 1px var(--attendance-main-color);
    background-color: color-mix(in srgb, var(--attendance-main-color) 10%, var(--surface-primary));
}

.attendance-status-option--absent:hover,
.attendance-status-option--absent:has(input:checked) {
    box-shadow: inset 0 0 0 1px var(--status-danger-text);
    background-color: var(--status-danger-soft-12);
}

.attendance-status-option:focus-within {
    box-shadow: var(--shadow-focus-ring);
}

.attendance__container {
    flex: 1 1 0 !important;
    min-height: 0 !important;
}

.table__attendance {
    height: 0 !important;
    flex: 1 1 0 !important;
    min-height: 0 !important;
    max-height: 100% !important;
    overflow-y: auto !important;
}

.attendance__modile {
    max-height: 100% !important;
}

@media all and (max-width: 1440px) {
    .module-opener-container {
        left: 68px;
        bottom: 24px;
    }
}

@media (max-width: 1040px) {
    .attendance__container.full__screen__attendance {
        gap: 0;
    }

    .full__screen__attendance .table__attendance {
        height: 100%;
        min-height: 0;
    }
}

@media (max-width: 768px) {
    .full__screen .table__attendance__form {
        padding: var(--padding-6);
    }

    .attendance__container.full__screen {
        gap: 0;
    }

    .full__screen__attendance .height__on__time .attendance__modile {
        max-height: 100% !important;
        min-height: 0;
    }

    .height__on__time .attendance__modile {
        max-height: 100% !important;
        min-height: 0;
    }

    .attendance__modile {
        display: flex;
        overflow: auto;
        border-radius: var(--border-radius-30);
        max-height: 100%;
        min-height: 0;
    }

    .table__grid {
        display: none;
    }

    .attendance__modile .dropdown__menu__cont {
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-30);
        color: var(--blue__white);
        padding: var(--padding-6);
    }

    .attendance__modile .dropdown__menu__iteam {
        padding: var(--padding-6);
        border-radius: var(--border-radius-0);
    }

    .select-header span {
        transition: color var(--app-transition-speed);
        color: var(--main-color-mutted-7);
    }

    .select-component:hover span {
        color: var(--interactive-color);
    }

    .dropdown__menu__iteam .select-component .select-header:hover,
    .dropdown__menu__iteam .select-component.active .select-header:hover {
        box-shadow: none !important;
    }

    .dropdown__menu__iteam .select-component.active,
    .dropdown__menu__iteam .select-component .select-header.active {
        box-shadow: 0 0 0 2px var(--main-color) inset !important;
    }

    .dropdown__menu__iteam .select-dropdown {
        max-height: 202px;
        border-radius: var(--border-radius-20);
        padding: var(--padding-6);
        gap: var(--gap-6);
    }

    .dropdown__menu__iteam .select-component {
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-30);
        color: var(--interactive-color);
        box-shadow: 0 0 0 2px var(--main-color) inset !important;
    }

    .dropdown__menu__iteam .input {
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-30);
        color: var(--blue__white);
        box-shadow: 0 0 0 2px var(--main-color) inset;
        font-size: 15px;
        padding: var(--padding-12);
        transition: all var(--app-transition-speed);
    }

    .dropdown__menu__iteam .input:focus,
    .dropdown__menu__iteam .input:hover {
        border-radius: var(--border-radius-30);
        box-shadow: 0 0 0 2px var(--blue__white) inset;
    }

    .dropdown__menu__iteam .input:focus::placeholder,
    .dropdown__menu__iteam .input:hover::placeholder {
        color: var(--blue__white);
    }

    .dropdown__menu__iteam .input::placeholder {
        color: var(--blue__white-mutted-7);
        transition: all var(--app-transition-speed);
    }

    .absolute-module-control {
        bottom: 48px;
        top: auto;
        left: 0;
        right: 0;
        width: auto;
        max-width: none;
    }

    .module-opener-container {
        bottom: 90px !important;
        left: 22px !important;
    }

    .module-control-card {
        flex-direction: column !important;
        align-items: stretch !important;
        padding: var(--padding-12) !important;
    }

    .module-section {
        flex-direction: column !important;
        align-items: stretch !important;
    }

    .module-dropdown-wrapper {
        min-width: 100% !important;
    }

    .new-module-form {
        flex-direction: column !important;
        align-items: stretch !important;
    }

    .count-input-wrapper {
        justify-content: space-between !important;
    }

    .lessons-count-input {
        width: 100px !important;
    }

    .form-actions {
        margin-top: 4px !important;
        justify-content: flex-end !important;
    }

    .lesson-section {
        box-shadow: inset 0 1px 0 var(--main-color-mutted-1) !important;
        padding-top: var(--padding-12) !important;
        justify-content: space-between !important;
    }
}
</style>
