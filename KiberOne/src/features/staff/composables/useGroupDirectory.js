import { isAbsentStatus, isPresentStatus } from '@/shared/lib/attendanceStatus.js'
import GroupForm from '@/features/staff/forms/GroupForm.vue'
import { StudentForm } from '@/features/student/public/studentEditor.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import {
    useStudentBulkActions,
    DEFAULT_BULK_ACTION_OPTIONS
} from '@/features/staff/composables/useStudentBulkActions.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { isAdminRole } from '@/shared/lib/roleLabels.js'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
    normalizeGroupSearch,
    compareGroupDirectoryValues
} from '@/features/staff/lib/groupDirectoryUtils.js'

export function useGroupDirectory() {
    const route = useRoute()
    const router = useRouter()
    const errorModalStore = useErrorModalStore()
    const groupsStore = useGroupsStore()
    const studentDirectoryStore = useStudentDirectoryStore()
    const modulesStore = useModulesStore()
    const attendanceStore = useAttendanceStore()
    const modalStore = useModalStore()
    const authStore = useAuthStore()
    const canManageGroups = computed(() => isAdminRole(authStore.account?.role))

    const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
    const isMenuOpenLeft = computed(() => modalStore.isMenuOpenLeft)
    const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)
    const { isFloatingActionsReady, floatingActionsTarget, floatingPaginationTarget } =
        useFloatingActionsTarget()

    const initialQueryGroupId = Number(route.query.group)
    const isGroupPickerOpen = ref(false)
    const groupSearchQuery = ref('')
    const groupSortKey = ref('')
    const groupSortDirection = ref('asc')
    const studentSearchQuery = ref('')
    const studentSortKey = ref('')
    const studentSortDirection = ref('asc')

    const toggleSortState = (keyRef, directionRef, key) => {
        if (keyRef.value === key) {
            directionRef.value = directionRef.value === 'asc' ? 'desc' : 'asc'
            return
        }
        keyRef.value = key
        directionRef.value = 'asc'
    }
    const toggleGroupSort = (key) => toggleSortState(groupSortKey, groupSortDirection, key)
    const toggleStudentSort = (key) => {
        toggleSortState(studentSortKey, studentSortDirection, key)
        currentPage.value = 1
    }

    const groupColumns = [
        { key: 'name', label: 'Группа', width: 'minmax(155px, 240px)', sortable: true },
        { key: 'day', label: 'День', width: 'minmax(86px, 0.75fr)', sortable: true },
        { key: 'time', label: 'Время', width: 'minmax(86px, 0.75fr)', sortable: true },
        { key: 'students', label: 'Ученики', width: 'minmax(90px, 0.85fr)', align: 'center', sortable: true },
        { key: 'modules', label: 'Модули', width: 'minmax(85px, 0.8fr)', align: 'center', sortable: true },
        { key: 'actions', label: 'Действия', width: '120px', align: 'center' }
    ]

    const groupStudentColumns = [
        { key: 'selection', label: '', width: '52px', align: 'center' },
        { key: 'name', label: 'Ученик', width: 'minmax(200px, 1.4fr)', sortable: true },
        { key: 'birthdate', label: 'ДР', width: '160px', sortable: true },
        { key: 'present', label: 'Был', width: '74px', align: 'center', sortable: true },
        { key: 'absent', label: 'Не был', width: '84px', align: 'center', sortable: true },
        { key: 'cyberon', label: 'Кибероны', width: '104px', align: 'center', sortable: true },
        { key: 'status', label: 'Статус', width: '130px', sortable: true },
        { key: 'actions', label: 'Действия', width: '90px', align: 'center' }
    ]

    const onGroupHeaderClick = (column) => {
        if (column?.sortable) toggleGroupSort(column.key)
    }

    const onGroupStudentHeaderClick = (column) => {
        if (column?.sortable) toggleStudentSort(column.key)
    }

    const groupTableEmptyTitle = computed(() =>
        groupSearchQuery.value ? 'Группы не найдены' : 'Список групп пока пуст'
    )
    const groupTableEmptyDescription = computed(() =>
        groupSearchQuery.value
            ? 'Попробуйте изменить поисковый запрос'
            : canManageGroups.value
              ? 'Создайте первую группу для распределения учеников'
              : 'За вами пока не закреплено групп'
    )
    const compareSortValues = (left, right, direction) => {
        if (typeof left === 'number' && typeof right === 'number') {
            const comparison = left - right
            return direction === 'desc' ? -comparison : comparison
        }
        return compareGroupDirectoryValues(left, right, direction)
    }
    const selectedGroupId = ref(
        Number.isFinite(initialQueryGroupId) && initialQueryGroupId > 0 ? initialQueryGroupId : null
    )
    const currentPage = ref(1)
    const itemsPerPage = computed(() => modalStore.itemsPerPage || 100)

    const dayPriority = {
        пн: 1,
        вт: 2,
        ср: 3,
        чт: 4,
        пт: 5,
        сб: 6,
        вс: 7
    }

    const normalizeQuery = (value) => normalizeGroupSearch(value).replace(/ё/g, 'е')

    const sortedGroups = computed(() => {
        return [...groupsStore.groups].sort((a, b) => {
            const dayA = dayPriority[normalizeQuery(a.day)] || 99
            const dayB = dayPriority[normalizeQuery(b.day)] || 99
            if (dayA !== dayB) return dayA - dayB
            return String(a.time || '').localeCompare(String(b.time || ''))
        })
    })

    const filteredGroups = computed(() => {
        const query = normalizeQuery(groupSearchQuery.value)
        const base = query
            ? sortedGroups.value.filter((group) => {
                  const text =
                      `${group.name || ''} ${group.day || ''} ${group.time || ''}`.toLowerCase()
                  return text.includes(query)
              })
            : [...sortedGroups.value]
        if (!groupSortKey.value) return base
        const getGroupSortValue = (group, key) => {
            switch (key) {
                case 'name':
                    return group.name || ''
                case 'day':
                    return dayPriority[normalizeQuery(group.day)] || 99
                case 'time':
                    return group.time || ''
                case 'students':
                    return groupStudentCount(group)
                case 'modules':
                    return Number(group.module_count ?? 0)
                default:
                    return ''
            }
        }
        return base.sort((a, b) =>
            compareSortValues(
                getGroupSortValue(a, groupSortKey.value),
                getGroupSortValue(b, groupSortKey.value),
                groupSortDirection.value
            )
        )
    })

    const selectedGroup = computed(
        () =>
            groupsStore.groups.find(
                (group) => Number(group.id) === Number(selectedGroupId.value)
            ) || null
    )

    const selectedGroupMeta = computed(() => {
        const group = selectedGroup.value
        if (!group) return ''
        const name = String(group.name || '')
        const day = String(group.day || '')
        const time = String(group.time || '')
        const schedule = [day, time].filter(Boolean).join(' · ')
        const count = selectedGroupStudents.value.length
        const countLabel = `${count} учеников`
        if (schedule && !name.includes(day) && !name.includes(time)) {
            return `${schedule} · ${countLabel}`
        }
        return countLabel
    })

    function groupStudentCount(group) {
        return Number(
            group.student_count ?? studentDirectoryStore.groupStudentCounts?.[group.id] ?? 0
        )
    }

    const selectGroupFromPicker = (group) => {
        isGroupPickerOpen.value = false
        selectGroup(group)
    }

    const openAddGroupFromPicker = () => {
        isGroupPickerOpen.value = false
        openAddGroupForm()
    }

    const selectedGroupStudents = computed(() => {
        if (!selectedGroup.value) return []
        return studentDirectoryStore.students.filter(
            (student) =>
                Number(student.current_membership?.group_id) === Number(selectedGroup.value.id)
        )
    })

    const attendanceSummaryByStudent = computed(() => {
        return attendanceStore.attendance.reduce((acc, record) => {
            if (!record) return acc

            const key = Number(record.student_id || record.user_id)
            if (!acc[key]) {
                acc[key] = {
                    present: 0,
                    absent: 0,
                    cyberon: 0,
                    penalty: 0,
                    penalty_count: 0,
                    restorative: 0
                }
            }

            const isPresent = isPresentStatus(record.status) || Number(record.present) === 1
            const isAbsent = isAbsentStatus(record.status) || Number(record.absent) === 1
            acc[key].present += isPresent ? 1 : 0
            acc[key].absent += isAbsent ? 1 : 0
            acc[key].cyberon += Number(record.cyberon || 0)
            acc[key].penalty += Number(record.penalty || 0)
            acc[key].penalty_count += Number(record.penalty_count || 0)
            acc[key].restorative += Number(record.restorative || 0)
            return acc
        }, {})
    })

    const visibleStudents = computed(() => {
        const query = normalizeQuery(studentSearchQuery.value)

        const list = selectedGroupStudents.value
            .map((student) => ({
                ...student,
                ...(attendanceSummaryByStudent.value[Number(student.id)] || {
                    present: 0,
                    absent: 0,
                    cyberon: 0,
                    penalty: 0,
                    penalty_count: 0,
                    restorative: 0
                })
            }))
            .filter((student) => {
                if (!query) return true
                const text = [
                    student.first_name,
                    student.last_name,
                    student.email,
                    student.full_name_of_parents,
                    student.phone_number
                ]
                    .join(' ')
                    .toLowerCase()
                return text.includes(query)
            })

        if (!studentSortKey.value) return list
        const getStudentSortValue = (student, key) => {
            switch (key) {
                case 'name':
                    return getStudentName(student)
                case 'birthdate': {
                    if (!student.birthdate) return 0
                    const time = new Date(student.birthdate).getTime()
                    return Number.isNaN(time) ? 0 : time
                }
                case 'present':
                    return Number(student.present || 0)
                case 'absent':
                    return Number(student.absent || 0)
                case 'cyberon':
                    return Number(student.cyberon || 0)
                case 'status':
                    return student.status || ''
                default:
                    return ''
            }
        }
        return list.sort((a, b) =>
            compareSortValues(
                getStudentSortValue(a, studentSortKey.value),
                getStudentSortValue(b, studentSortKey.value),
                studentSortDirection.value
            )
        )
    })

    const totalPages = computed(() =>
        Math.max(1, Math.ceil(visibleStudents.value.length / itemsPerPage.value))
    )
    const isPaginationEnabled = computed(() => visibleStudents.value.length > itemsPerPage.value)
    const paginatedStudents = computed(() => {
        if (!isPaginationEnabled.value) return visibleStudents.value
        const start = (currentPage.value - 1) * itemsPerPage.value
        return visibleStudents.value.slice(start, start + itemsPerPage.value)
    })

    const studentSelection = useSelectionSet(paginatedStudents)
    const groupRowClass = (group) => ({
        active: Number(selectedGroupId.value) === Number(group.id)
    })
    const groupStudentRowClass = (student) => ({
        selected: studentSelection.isSelected(student)
    })
    const {
        bulkAction,
        bulkTargetGroupId,
        selectedStudentCount,
        bulkActionOptions,
        bulkGroupOptions,
        shouldShowBulkGroupPicker,
        canApplyBulkAction,
        resetBulkControls,
        applyBulkAction
    } = useStudentBulkActions({
        selection: studentSelection,
        excludeGroupId: selectedGroupId,
        actionOptions: DEFAULT_BULK_ACTION_OPTIONS
    })

    const groupStats = computed(() => {
        const selectedModules = selectedGroup.value?.module_count ?? 0
        return [
            { label: 'Группы', value: groupsStore.groups.length },
            { label: 'Ученики', value: studentDirectoryStore.groupAllStudentCounts },
            { label: 'Модули', value: modulesStore.modules.length },
            selectedGroup.value ? {
                label: 'В группе',
                value: selectedGroupStudents.value.length,
                hint: selectedModules ? `Модулей: ${selectedModules}` : 'Модулей нет'
            } : {
                label: 'Ученики без группы',
                value: studentDirectoryStore.students.filter((student) => !student.current_membership?.group_id).length
            }
        ]
    })

    const formattedDate = (birthdate) => {
        if (!birthdate) return 'Отсутствует'
        const date = new Date(birthdate)
        if (Number.isNaN(date.getTime())) return 'Отсутствует'
        return date.toLocaleDateString('ru-RU', {
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        })
    }

    const getStudentName = (student) => {
        return (
            `${student?.first_name || ''} ${student?.last_name || ''}`.trim() ||
            student?.email ||
            `ID ${student?.id}`
        )
    }

    const applyGroupSelection = (groupId) => {
        selectedGroupId.value = groupId || null
        studentSearchQuery.value = ''
        resetBulkControls()
        studentSelection.clearSelection({ notify: false })
    }

    const removeGroupQuery = () => {
        if (!route.query.group) return
        const query = { ...route.query }
        delete query.group
        router.replace({ name: 'group', query })
    }

    const selectGroup = (group) => {
        const groupId = group?.id || null
        applyGroupSelection(groupId)
        if (String(route.query.group || '') === String(groupId || '')) return
        const query = { ...route.query }
        if (groupId) {
            query.group = String(groupId)
        } else {
            delete query.group
        }
        router.push({ name: 'group', query })
    }

    const closeGroup = () => {
        const back = typeof window !== 'undefined' ? window.history.state?.back : null
        if (route.query.group && typeof back === 'string' && back.includes('/group')) {
            router.back()
            return
        }
        const query = { ...route.query }
        delete query.group
        router.replace({ name: 'group', query })
        applyGroupSelection(null)
    }

    watch(
        () => route.query.group,
        (value) => {
            const groupId = Number(value)
            if (Number.isFinite(groupId) && groupId > 0) {
                if (Number(selectedGroupId.value) !== groupId) applyGroupSelection(groupId)
            } else if (!value && selectedGroupId.value) {
                applyGroupSelection(null)
            }
        },
        { immediate: true }
    )

    const openAddGroupForm = () => {
        modalStore.openModal('Добавление группы', GroupForm)
    }

    const openEditGroupForm = (group) => {
        modalStore.openModal(`Группа ${group.name} | Редактирование`, GroupForm, { group })
    }

    const openChangeStudent = (student) => {
        studentDirectoryStore.setCurrentStudent(student)
        if (student) {
            modalStore.openModal(`${getStudentName(student)} | Редактирование`, StudentForm, {
                mode: 'edit',
                student
            })
        } else {
            errorModalStore.openErrorModal('Невозможно отредактировать ученика. Ученик не найден.')
        }
    }

    const { confirmAndDelete: removeGroup } = useEntityDelete({
        deleteAction: (id) => groupsStore.removeGroup(id),
        message: (group) =>
            `Удалить группу «${group?.name || group?.id}»? Можно удалить только группу без учеников и учебной истории.`,
        successTitle: 'Готово',
        successMessage: (group) => `Группа удалена: ${group.name}`,
        errorMessage: 'Ошибка удаления группы.',
        closeModalOnSuccess: false,
        onSuccess: (_result, group) => {
            if (Number(selectedGroupId.value) === Number(group?.id)) {
                applyGroupSelection(null)
                removeGroupQuery()
            }
        }
    })

    const toggleStudentSelection = (student) => {
        studentSelection.toggleSelect(student)
    }

    const toggleAllVisibleStudents = () => {
        studentSelection.toggleSelectAll(paginatedStudents.value)
    }

    watch([studentSearchQuery, selectedGroupId], () => {
        currentPage.value = 1
        studentSelection.clearSelection({ notify: false })
        resetBulkControls()
    })

    watch(
        sortedGroups,
        (groups) => {
            if (!groups.length) return
            if (
                selectedGroupId.value &&
                !groups.some((group) => Number(group.id) === Number(selectedGroupId.value))
            ) {
                applyGroupSelection(null)
                removeGroupQuery()
            }
        },
        { immediate: true }
    )

    onMounted(async () => {
        await Promise.all([
            groupsStore.loadGroups(true),
            studentDirectoryStore.loadStudents(true),
            attendanceStore.loadAttendance(true),
            modulesStore.loadModules(true)
        ])
    })

    return {
        modalStore,
        canManageGroups,
        isMenuOpenRight,
        isMenuOpenLeft,
        isHeadersControls,
        isFloatingActionsReady,
        floatingActionsTarget,
        floatingPaginationTarget,
        isGroupPickerOpen,
        groupSearchQuery,
        groupSortKey,
        groupSortDirection,
        studentSearchQuery,
        studentSortKey,
        studentSortDirection,
        groupColumns,
        groupStudentColumns,
        onGroupHeaderClick,
        onGroupStudentHeaderClick,
        groupTableEmptyTitle,
        groupTableEmptyDescription,
        selectedGroupId,
        currentPage,
        sortedGroups,
        filteredGroups,
        selectedGroup,
        selectedGroupMeta,
        groupStudentCount,
        selectGroupFromPicker,
        openAddGroupFromPicker,
        totalPages,
        paginatedStudents,
        studentSelection,
        groupRowClass,
        groupStudentRowClass,
        bulkAction,
        bulkTargetGroupId,
        selectedStudentCount,
        bulkActionOptions,
        bulkGroupOptions,
        shouldShowBulkGroupPicker,
        canApplyBulkAction,
        applyBulkAction,
        groupStats,
        formattedDate,
        getStudentName,
        selectGroup,
        closeGroup,
        openEditGroupForm,
        openChangeStudent,
        removeGroup,
        toggleStudentSelection,
        toggleAllVisibleStudents
    }
}
