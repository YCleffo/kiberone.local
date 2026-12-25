import { createStudentLoginLink, resetAccountPassword } from '@/app/services/accountApi.js'
import { isAbsentStatus, isPresentStatus } from '@/shared/lib/attendanceStatus.js'
import { ref, onMounted, computed, watch } from 'vue'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { StudentForm, ViewStudent } from '@/features/student/public/studentEditor.js'
import TempPasswordModal from '@/features/staff/components/TempPasswordModal.vue'
import LoginLinkModal from '@/features/staff/components/LoginLinkModal.vue'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useStudentBulkActions } from '@/features/staff/composables/useStudentBulkActions.js'
import {
    scrollDropdownIntoView,
    DEFAULT_MOBILE_DROPDOWN_HEIGHT
} from '@/shared/ui/navigation/lib/dropdownScroll.js'
import { useChatStore } from '@/features/chat/public/chat.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import { isAdminRole } from '@/shared/lib/roleLabels.js'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useStudentsDirectoryModel } from '@/features/staff/composables/useStudentsDirectoryModel.js'
import { useDirectoryPresence } from './useDirectoryPresence.js'
import { isEntityOnline } from '@/features/staff/lib/presenceUtils.js'

export function useStudentsDirectory() {
    const groupsStore = useGroupsStore()
    const studentDirectoryStore = useStudentDirectoryStore()
    const attendanceStore = useAttendanceStore()
    const chatStore = useChatStore()
    const errorModalStore = useErrorModalStore()
    const modalStore = useModalStore()
    const authStore = useAuthStore()
    const menuStore = useContextMenuStore()
    const studentSortOptions = [
        { key: 'name', label: 'Имя', icon: 'students' },
        { key: 'group', label: 'Группа', icon: 'group' },
        { key: 'birthdate', label: 'День рождения', icon: 'birthday' },
        { key: 'status', label: 'Статус', icon: 'check-circle' },
        { key: 'last_visit', label: 'Визит', icon: 'clock' },
        { key: 'contract', label: 'Договор', icon: 'files' }
    ]
    const canIssueTemporaryPassword = computed(
        () => authStore.account?.actor_type === 'staff' && isAdminRole(authStore.account?.role)
    )
    const canGenerateLoginLink = computed(
        () => authStore.account?.actor_type === 'staff' && authStore.account?.isSuperAdmin === true
    )
    const isStudentOnline = (student) => isEntityOnline(student, chatStore.usersLastVisit)
    const getStudentLastVisit = (student) => {
        const presence = chatStore.usersLastVisit?.[student.id]
        return presence ? presence.last_visit : student.last_visit
    }
    const mobileContainer = ref(null)

    const isFilterOpen = computed(() => modalStore.isFilterOpen)
    const filterActionLabel = computed(() =>
        isFilterOpen.value ? 'Закрыть фильтр' : 'Открыть фильтр'
    )
    const showMobileSelection = ref(false)
    const openStudentId = ref(null)
    const mobileSortOptions = studentSortOptions.map((option) => ({
        value: option.key,
        label: option.label
    }))
    const mobileCont = ref(null)
    const { isFloatingActionsReady, floatingPaginationTarget } =
        useFloatingActionsTarget()

    const toggleDropdownStudent = (studentId, event) => {
        openStudentId.value = openStudentId.value === studentId ? null : studentId

        if (event?.target) {
            const dropdownElement = event.target.closest('.mobile__group__dropdown')
            if (dropdownElement) {
                scrollDropdownIntoView(
                    dropdownElement,
                    mobileCont.value,
                    DEFAULT_MOBILE_DROPDOWN_HEIGHT
                )
            }
        }
    }

    const toggleFilter = () => {
        modalStore.toggleSetting('isFilterOpen')
    }

    const handleMobileSelectToggle = () => {
        if (!showMobileSelection.value) {
            showMobileSelection.value = true
        }
        toggleAllVisibleStudents()
    }

    const formattedDate = (birthdate) => {
        if (birthdate) {
            const date = new Date(birthdate)
            return date.toLocaleDateString('ru-RU', {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            })
        }
        return null
    }

    const combinedData = computed(() => {
        const attendanceSummary = attendanceStore.attendance.reduce((acc, record) => {
            const studentId = record.student_id || record.user_id
            if (!acc[studentId]) {
                acc[studentId] = {
                    present: 0,
                    absent: 0,
                    cyberon: 0,
                    additional_cyberon: 0,
                    penalty: 0,
                    penalty_count: 0,
                    restorative: 0
                }
            }
            const isPresent = isPresentStatus(record.status) || record.present === 1
            const isAbsent = isAbsentStatus(record.status) || record.absent === 1
            acc[studentId].present += isPresent ? 1 : 0
            acc[studentId].absent += isAbsent ? 1 : 0
            acc[studentId].cyberon += record.cyberon || 0
            acc[studentId].additional_cyberon += record.additional_cyberon || 0
            acc[studentId].penalty += record.penalty || 0
            acc[studentId].penalty_count += record.penalty_count || 0
            acc[studentId].restorative += record.restorative || 0

            return acc
        }, {})

        return studentDirectoryStore.students.map((student) => {
            const attendanceRecord = attendanceSummary[student.id] || {
                present: 0,
                absent: 0,
                cyberon: 0,
                additional_cyberon: 0,
                penalty: 0,
                penalty_count: 0,
                restorative: 0
            }

            return {
                ...student,
                ...attendanceRecord
            }
        })
    })

    const {
        searchQuery,
        sortColumn,
        sortDirections,
        filters,
        currentPage,
        groupFilterOptions,
        birthYearFilterOptions,
        birthdateFilterOptions,
        contractFilterOptions,
        statusFilterOptions,
        hasActiveFilters,
        filteredAndSortedData,
        paginatedData,
        paginatedDataMobile,
        isPaginationEnabled,
        totalPages,
        itemsPerPage,
        getStudentGroupId,
        getStudentGroupName,
        resetFilters,
        sortBy
    } = useStudentsDirectoryModel({
        combinedData,
        groupsStore,
        modalStore
    })

    useDirectoryPresence(computed(() => paginatedData.value.map((student) => Number(student.id))), chatStore)

    const canResetFilters = computed(() =>
        Boolean(searchQuery.value || sortColumn.value || hasActiveFilters.value)
    )
    const canResetOutsideEmptyState = computed(
        () => canResetFilters.value && filteredAndSortedData.value.length > 0
    )

    const openViewStudent = (student) => {
        if (!student) return
        studentDirectoryStore.setCurrentStudent(student)
        if (student) {
            modalStore.openModal(
                student.first_name + ' ' + student.last_name + ' | Просмотр',
                ViewStudent,
                { modalClass: 'modal-content--student-profile' }
            )
        } else {
            errorModalStore.openErrorModal('Невозможно отредактировать ученика. Ученик не найден.')
        }
    }

    const openChangeStudent = (student) => {
        studentDirectoryStore.setCurrentStudent(student)
        if (student) {
            modalStore.openModal(
                student.first_name + ' ' + student.last_name + ' | Редактирование',
                StudentForm,
                { mode: 'edit', student }
            )
        } else {
            errorModalStore.openErrorModal('Невозможно отредактировать ученика. Ученик не найден.')
        }
    }

    const { confirmAndDelete: deleteStudent } = useEntityDelete({
        deleteAction: (id) => studentDirectoryStore.removeStudent(id),
        message: (student) => {
            const fullName = `${student?.first_name || ''} ${student?.last_name || ''}`.trim()
            return 'Вы уверены, что хотите удалить ученика: ' + fullName + '?'
        },
        successTitle: 'Готово',
        successMessage: (student) =>
            `Ученик удалён: ${student?.first_name || ''} ${student?.last_name || ''}`.trim(),
        errorMessage: 'Не удалось удалить ученика.',
        closeModalOnSuccess: false
    })

    const confirmResetStudentPassword = async (student) => {
        if (!student) return
        const fullName =
            `${student.first_name || ''} ${student.last_name || ''}`.trim() || `ID: ${student.id}`
        await confirmAction({
            title: 'Выдать временный пароль?',
            variant: 'warning',
            confirmText: 'Выдать пароль',
            message: `Выдать временный пароль ученику ${fullName}? Все текущие сессии будут завершены, при входе ученик должен будет сменить временный пароль.`,
            action: async () => {
                await executeStudentPasswordReset(student)
            }
        })
    }

    const openStudentActionsMenu = (student, event) => {
        if (!student) return
        const items = [
            {
                label: 'Редактировать',
                icon: 'edit',
                action: () => openChangeStudent(student)
            }
        ]
        if (canGenerateLoginLink.value) {
            items.push({
                label: 'Ссылка входа',
                icon: 'link',
                action: () => generateStudentLoginLink(student)
            })
        }
        if (canIssueTemporaryPassword.value) {
            items.push({
                label: 'Выдать временный пароль',
                icon: 'reset-icon',
                action: () => confirmResetStudentPassword(student)
            })
        }
        items.push({
            label: 'Удалить',
            icon: 'trash',
            danger: true,
            action: () => deleteStudent(student)
        })
        event?.preventDefault?.()
        event?.stopPropagation?.()
        const fullName = `${student.first_name || ''} ${student.last_name || ''}`.trim()
        menuStore.showMenu(normalizeContextMenuEvent(event), items, student, fullName)
    }

    const openStudentRowMenu = (student, rowIndex, event) => {
        if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
        openStudentActionsMenu(student, event)
    }

    const executeStudentPasswordReset = async (student) => {
        const fullName =
            `${student?.first_name || ''} ${student?.last_name || ''}`.trim() ||
            `ID: ${student?.id}`
        try {
            const response = await resetAccountPassword({
                id: student.id,
                actor_type: 'student'
            })
            const responseData = response.data || {}
            const payload =
                responseData.data && typeof responseData.data === 'object'
                    ? responseData.data
                    : responseData
            if (responseData.success) {
                const tempPassword = payload.tempPassword || responseData.tempPassword
                if (!tempPassword) {
                    errorModalStore.openErrorModal('Не удалось сбросить пароль.')
                    return
                }
                const login =
                    payload.login ||
                    payload.email ||
                    responseData.login ||
                    responseData.email ||
                    student.email ||
                    ''
                const placeholderEmail = Boolean(
                    payload.placeholderEmail ??
                    responseData.placeholderEmail ??
                    isPlaceholderEmail(login)
                )
                modalStore.openModal('Временный пароль', TempPasswordModal, {
                    studentName: fullName,
                    login,
                    tempPassword,
                    emailed: Boolean(payload.emailed ?? responseData.emailed),
                    mustChangePassword: Boolean(
                        payload.mustChangePassword ?? responseData.mustChangePassword ?? true
                    ),
                    placeholderEmail,
                    message: payload.message || responseData.message || ''
                })
                return
            }
            errorModalStore.openErrorModal(
                responseData?.error?.message ||
                    responseData?.message ||
                    'Не удалось сбросить пароль.'
            )
        } catch (error) {
            errorModalStore.openErrorModal(
                error?._normalizedMessage ||
                    error?.response?.data?.error?.message ||
                    error?.response?.data?.message ||
                    'Ошибка при сбросе пароля.'
            )
        }
    }

    const generateStudentLoginLink = async (student) => {
        if (!student || !canGenerateLoginLink.value) return
        const fullName =
            `${student.first_name || ''} ${student.last_name || ''}`.trim() || `ID: ${student.id}`
        try {
            const response = await createStudentLoginLink(
                { student_id: student.id },
                { suppressErrorModal: true }
            )
            const responseData = response.data || {}
            const payload =
                responseData.data && typeof responseData.data === 'object'
                    ? responseData.data
                    : responseData
            if (responseData.success && payload.url) {
                modalStore.openModal('Ссылка для входа', LoginLinkModal, {
                    studentName: fullName,
                    url: payload.url,
                    expiresAt: payload.expires_at || ''
                })
                return
            }
            errorModalStore.openErrorModal(
                responseData?.error?.message ||
                    responseData?.message ||
                    'Не удалось создать ссылку для входа.'
            )
        } catch (error) {
            errorModalStore.openErrorModal(
                error?._normalizedMessage ||
                    error?.response?.data?.error?.message ||
                    error?.response?.data?.message ||
                    'Не удалось создать ссылку для входа.'
            )
        }
    }

    const openAddStutentForm = () => {
        studentDirectoryStore.setCurrentStudent(null)
        modalStore.openModal('Добавление ученика', StudentForm, { mode: 'create' })
    }

    const columnWidths = ref([
        '52px',
        '48px',
        '220px',
        '150px',
        '170px',
        '140px',
        '170px',
        '110px',
        '320px',
        '220px',
        '64px'
    ])

    const studentColumns = [
        { key: 'selection', label: '', width: '52px', align: 'center' },
        { key: 'index', label: '№', width: '48px', align: 'center' },
        { key: 'name', label: 'Фамилия Имя', width: '220px', sortable: true },
        { key: 'group', label: 'Группа', width: '150px', sortable: true },
        { key: 'birthdate', label: 'День Рождения', width: '170px', sortable: true },
        { key: 'status', label: 'Статус', width: '140px', sortable: true },
        { key: 'last_visit', label: 'Последний визит', width: '170px', sortable: true },
        { key: 'contract', label: 'Договор', width: '110px', sortable: true },
        { key: 'parents', label: 'ФИО Родителя', width: '320px' },
        { key: 'phone', label: 'Номер телефона', width: '220px' },
        { key: 'actions', label: '', width: '64px', align: 'center' }
    ]

    const onStudentHeaderClick = (column) => {
        if (column?.sortable) sortBy(column.key)
    }

    const studentRowClass = (student) => ({
        'row-selected': studentSelection.isSelected(student)
    })

    watch(
        [
            searchQuery,
            sortColumn,
            () => filters.value.groupId,
            () => filters.value.birthYear,
            () => filters.value.birthdateMode,
            () => filters.value.contractMode,
            () => filters.value.status
        ],
        () => {
            currentPage.value = 1
            studentSelection.clearSelection({ notify: false })
            resetBulkControls()
        }
    )

    const studentSelection = useSelectionSet(paginatedData)
    const {
        selectedStudentCount,
        isBulkTargetSelection,
        bulkMenuOptions,
        bulkMenuLabel,
        bulkMenuValue,
        canApplyBulkAction,
        resetBulkControls,
        applyBulkAction
    } = useStudentBulkActions({
        selection: studentSelection
    })

    const toggleStudentSelection = (student) => {
        studentSelection.toggleSelect(student)
    }

    const toggleAllVisibleStudents = () => {
        studentSelection.toggleSelectAll(paginatedData.value)
    }

    const gridColumns = computed(() => {
        return columnWidths.value.join(' ')
    })

    const parsePhoneNumbers = (phoneString) => {
        if (!phoneString) return []
        return String(phoneString)
            .split(/[\s,]+/)
            .map((p) => p.replace(/[^\d+]/g, ''))
            .filter((p) => p.length > 0)
    }

    onMounted(async () => {
        await Promise.allSettled([
            groupsStore.loadGroups(),
            attendanceStore.loadAttendance(),
            studentDirectoryStore.loadStudents()
        ])
    })

    return {
        studentDirectoryStore,
        modalStore,
        studentSortOptions,
        canIssueTemporaryPassword,
        canGenerateLoginLink,
        isStudentOnline,
        getStudentLastVisit,
        mobileContainer,
        isFilterOpen,
        filterActionLabel,
        showMobileSelection,
        openStudentId,
        mobileSortOptions,
        mobileCont,
        isFloatingActionsReady,
        floatingPaginationTarget,
        toggleDropdownStudent,
        toggleFilter,
        handleMobileSelectToggle,
        formattedDate,
        searchQuery,
        sortColumn,
        sortDirections,
        filters,
        currentPage,
        groupFilterOptions,
        birthYearFilterOptions,
        birthdateFilterOptions,
        contractFilterOptions,
        statusFilterOptions,
        filteredAndSortedData,
        paginatedData,
        paginatedDataMobile,
        isPaginationEnabled,
        totalPages,
        itemsPerPage,
        getStudentGroupId,
        getStudentGroupName,
        resetFilters,
        sortBy,
        canResetFilters,
        canResetOutsideEmptyState,
        openViewStudent,
        openChangeStudent,
        deleteStudent,
        confirmResetStudentPassword,
        openStudentActionsMenu,
        openStudentRowMenu,
        generateStudentLoginLink,
        openAddStutentForm,
        studentColumns,
        onStudentHeaderClick,
        studentRowClass,
        studentSelection,
        selectedStudentCount,
        isBulkTargetSelection,
        bulkMenuOptions,
        bulkMenuLabel,
        bulkMenuValue,
        canApplyBulkAction,
        resetBulkControls,
        applyBulkAction,
        toggleStudentSelection,
        toggleAllVisibleStudents,
        gridColumns,
        parsePhoneNumbers
    }
}
