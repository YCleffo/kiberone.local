import { computed } from 'vue'

export function useAttendanceFilters({
    groupsStore,
    studentDirectoryStore,
    groupModulesStore,
    attendanceSortKey,
    attendanceSortDirection,
    isAttendanceLoading,
    isInitialLoad,
    isAttendanceTableReady,
    selectedDate,
    selectedGroupId
}) {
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

    const filteredStudents = computed(() => {
        if (!selectedGroupId.value) return []
        const students = studentDirectoryStore.students.filter(
            (student) =>
                Number(student.current_membership?.group_id ?? student.group_id) ===
                Number(selectedGroupId.value)
        )
        if (attendanceSortKey.value === 'name') {
            const direction = attendanceSortDirection.value === 'desc' ? -1 : 1
            return [...students].sort((a, b) => {
                const nameA = `${a.first_name || ''} ${a.last_name || ''}`.trim()
                const nameB = `${b.first_name || ''} ${b.last_name || ''}`.trim()
                return nameA.localeCompare(nameB, 'ru', { sensitivity: 'base' }) * direction
            })
        }
        return students
    })

    return {
        selectedGroup,
        moduleCount,
        selectedGroupTopLabel,
        showTopSelection,
        uiState,
        selectedDateLabel,
        selectedDateTopLabel,
        filteredStudents
    }
}
