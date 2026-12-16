<script setup>
import { ref, onMounted, computed, onBeforeUnmount, watch } from 'vue'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'
import StudentForm from '@/features/student/forms/StudentForm.vue'
import ViewStudent from '@/features/student/components/ViewStudent.vue'
import TempPasswordModal from '@/features/staff/components/TempPasswordModal.vue'
import LoginLinkModal from '@/features/staff/components/LoginLinkModal.vue'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useStudentBulkActions } from '@/features/staff/composables/useStudentBulkActions.js'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import {
    scrollDropdownIntoView,
    DEFAULT_MOBILE_DROPDOWN_HEIGHT
} from '@/shared/ui/navigation/lib/dropdownScroll.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { formatLastVisit } from '@/shared/lib/dateHelpers.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import { isAdminRole } from '@/features/auth/lib/roleLabels.js'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()
const chatStore = useChatStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const authStore = useAuthStore()
const menuStore = useContextMenuStore()
modalStore.loadStateFromLocalStorage()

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

const ONLINE_PRESENCE_TTL_MS = 2 * 60 * 1000

const parsePresenceTime = (value) => {
    if (!value) return 0
    const numericValue = Number(value)
    if (Number.isFinite(numericValue) && numericValue > 0) {
        return numericValue > 1000000000000 ? numericValue : numericValue * 1000
    }
    const parsed = new Date(String(value).replace(' ', 'T')).getTime()
    return Number.isNaN(parsed) ? 0 : parsed
}

const isFreshPresence = (value) => {
    const lastSeenAt = parsePresenceTime(value)
    return lastSeenAt > 0 && Date.now() - lastSeenAt <= ONLINE_PRESENCE_TTL_MS
}

const isStudentOnline = (student) => {
    if (!student?.id) return false
    const presence =
        chatStore.usersLastVisit?.[student.id] || chatStore.usersLastVisit?.[String(student.id)]
    if (presence && Object.prototype.hasOwnProperty.call(presence, 'is_online')) {
        if (!presence.is_online) return false
        const last_visit = presence.last_visit
        return !last_visit || isFreshPresence(last_visit)
    }

    const hasOnlineFlag = Boolean(Number(student?.is_online ?? 0))
    const last_visit = student?.last_visit || student?.last_seen_at || student?.updated_at
    return hasOnlineFlag && isFreshPresence(last_visit)
}

const mobileContainer = ref(null)

const isFilterOpen = computed(() => modalStore.isFilterOpen)
const filterActionLabel = computed(() => (isFilterOpen.value ? 'Закрыть фильтр' : 'Открыть фильтр'))
const sortDirections = ref({})
const showMobileSelection = ref(false)
const openStudentId = ref(null)
const mobileSortOptions = studentSortOptions.map((option) => ({
    value: option.key,
    label: option.label
}))
const searchQuery = ref('')
const sortColumn = ref(null)
const filters = ref({
    groupId: '',
    birthYear: '',
    birthdateMode: 'all',
    contractMode: 'all',
    status: 'all'
})
const isOpen = ref(false)
const mobileCont = ref(null)
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()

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

const closeDropdown = (event) => {
    if (!event.target.closest('.dropdown')) {
        isOpen.value = false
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

const resetFilters = () => {
    searchQuery.value = ''
    sortColumn.value = null
    sortDirections.value = {}
    filters.value = {
        groupId: '',
        birthYear: '',
        birthdateMode: 'all',
        contractMode: 'all',
        status: 'all'
    }
}

const getGroupName = (group_id) => {
    const group = groupsStore.groups.find((g) => Number(g.id) === Number(group_id))
    return group ? group.name : 'Отсутствует'
}

const getStudentGroupId = (student) => student?.current_membership?.group_id ?? null
const getStudentGroupName = (student) =>
    student?.current_membership?.group_name || getGroupName(getStudentGroupId(student))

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
        const isPresent = record.status === 'present' || record.present === 1
        const isAbsent = record.status === 'absent' || record.absent === 1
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

const getStudentBirthYear = (student) => {
    if (!student?.birthdate) return ''
    const date = new Date(student.birthdate)
    return Number.isNaN(date.getTime()) ? '' : String(date.getFullYear())
}

const studentHasContract = (student) => {
    const value = String(student?.contract ?? '')
        .trim()
        .toLowerCase()
    if (!value) return false
    return !['нет', 'no', '0', 'false', 'отсутствует'].includes(value)
}

const getStudentStatusLabel = (student) => String(student?.status ?? '').trim() || 'Отсутствует'

const groupFilterOptions = computed(() => [
    { value: '', label: 'Все группы' },
    { value: 'none', label: 'Без группы' },
    ...groupsStore.groups.map((group) => ({ value: String(group.id), label: group.name }))
])

const birthYearFilterOptions = computed(() => {
    const years = new Set()
    combinedData.value.forEach((student) => {
        const year = getStudentBirthYear(student)
        if (year) years.add(year)
    })
    return [
        { value: '', label: 'Любой год' },
        ...[...years].sort((a, b) => Number(b) - Number(a)).map((year) => ({
            value: year,
            label: year
        }))
    ]
})

const birthdateFilterOptions = [
    { value: 'all', label: 'Все' },
    { value: 'has', label: 'С датой рождения' },
    { value: 'missing', label: 'Без даты рождения' }
]

const contractFilterOptions = [
    { value: 'all', label: 'Любой договор' },
    { value: 'yes', label: 'Договор есть' },
    { value: 'no', label: 'Договора нет' }
]

const statusFilterOptions = computed(() => {
    const values = [...new Set(combinedData.value.map(getStudentStatusLabel))].sort((a, b) =>
        a.localeCompare(b, 'ru')
    )
    return [
        { value: 'all', label: 'Любой статус' },
        ...values.map((value) => ({ value, label: value }))
    ]
})

const hasActiveFilters = computed(() => {
    const current = filters.value
    return Boolean(
        current.groupId ||
            current.birthYear ||
            current.birthdateMode !== 'all' ||
            current.contractMode !== 'all' ||
            current.status !== 'all'
    )
})

const matchesStudentFilters = (student) => {
    const current = filters.value
    if (current.groupId === 'none') {
        if (student?.current_membership?.group_id) return false
    } else if (current.groupId) {
        if (String(getStudentGroupId(student) ?? '') !== String(current.groupId)) return false
    }
    if (current.birthdateMode === 'has' && !student?.birthdate) return false
    if (current.birthdateMode === 'missing' && student?.birthdate) return false
    if (current.birthYear && getStudentBirthYear(student) !== String(current.birthYear)) return false
    if (current.contractMode === 'yes' && !studentHasContract(student)) return false
    if (current.contractMode === 'no' && studentHasContract(student)) return false
    if (current.status !== 'all' && getStudentStatusLabel(student) !== current.status) return false
    return true
}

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
    successTitle: 'Удален ученик!',
    successMessage: (student) => `${student?.first_name || ''} ${student?.last_name || ''}`.trim(),
    errorMessage: 'Не удалось удалить ученика.',
    closeModalOnSuccess: false
})

const confirmResetStudentPassword = async (student) => {
    if (!student) return
    const fullName =
        `${student.first_name || ''} ${student.last_name || ''}`.trim() || `ID: ${student.id}`
    await confirmAction({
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
    menuStore.showMenu(normalizeContextMenuEvent(event), items, student)
}

const openStudentRowMenu = (student, rowIndex, event) => {
    if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
    openStudentActionsMenu(student, event)
}

const executeStudentPasswordReset = async (student) => {
    const fullName =
        `${student?.first_name || ''} ${student?.last_name || ''}`.trim() || `ID: ${student?.id}`
    try {
        const response = await api.post(apiConfig.resetAccountPassword, {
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
            responseData?.error?.message || responseData?.message || 'Не удалось сбросить пароль.'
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
        const response = await api.post(
            apiConfig.studentLoginLink,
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

const filteredAndSortedData = computed(() => {
    let data = [...combinedData.value]

    if (searchQuery.value) {
        const query = searchQuery.value.toLowerCase()
        data = data.filter((student) => {
            const fullName = `${student.first_name} ${student.last_name}`.toLowerCase()
            return fullName.includes(query)
        })
    }

    data = data.filter(matchesStudentFilters)

    if (sortColumn.value) {
        const direction = sortDirections.value[sortColumn.value] || 'asc'

        data.sort((a, b) => {
            let valA, valB

            switch (sortColumn.value) {
                case 'name':
                    valA = `${a.first_name} ${a.last_name}`
                    valB = `${b.first_name} ${b.last_name}`
                    break
                case 'group':
                    valA = getStudentGroupName(a)
                    valB = getStudentGroupName(b)
                    break
                case 'birthdate':
                    valA = a.birthdate ? new Date(a.birthdate).getTime() : 0
                    valB = b.birthdate ? new Date(b.birthdate).getTime() : 0
                    break
                case 'status':
                    valA = a.status ? 'Активный' : 'Неактивный'
                    valB = b.status ? 'Активный' : 'Неактивный'
                    break
                case 'last_visit':
                    valA = a.last_visit
                        ? new Date(String(a.last_visit).replace(' ', 'T')).getTime()
                        : 0
                    valB = b.last_visit
                        ? new Date(String(b.last_visit).replace(' ', 'T')).getTime()
                        : 0
                    break
                case 'contract':
                    valA = a.contract ? 'Да' : 'Нет'
                    valB = b.contract ? 'Да' : 'Нет'
                    break
            }

            if (valA < valB) return direction === 'asc' ? -1 : 1
            if (valA > valB) return direction === 'asc' ? 1 : -1
            return 0
        })
    }

    return data
})

const filteredAndSortedDataMobile = computed(() => filteredAndSortedData.value)

const currentPage = ref(1)
const itemsPerPage = computed(() => modalStore.itemsPerPage || 100)
const isPaginationEnabled = computed(() => filteredAndSortedData.value.length > itemsPerPage.value)

const totalPages = computed(() => {
    return Math.ceil(filteredAndSortedData.value.length / itemsPerPage.value)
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

const paginatedData = computed(() => {
    if (!isPaginationEnabled.value) return filteredAndSortedData.value
    const start = (currentPage.value - 1) * itemsPerPage.value
    const end = start + itemsPerPage.value
    return filteredAndSortedData.value.slice(start, end)
})

const paginatedDataMobile = computed(() => {
    if (!isPaginationEnabled.value) return filteredAndSortedDataMobile.value
    const start = (currentPage.value - 1) * itemsPerPage.value
    const end = start + itemsPerPage.value
    return filteredAndSortedDataMobile.value.slice(start, end)
})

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

const sortBy = (column) => {
    if (!column) return
    if (sortColumn.value === column) {
        sortDirections.value[column] = sortDirections.value[column] === 'asc' ? 'desc' : 'asc'
    } else {
        sortColumn.value = column
        sortDirections.value[column] = 'asc'
    }
    currentPage.value = 1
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
    document.addEventListener('click', closeDropdown)

    await Promise.allSettled([
        groupsStore.loadGroups(),
        attendanceStore.loadAttendance(),
        studentDirectoryStore.loadStudents()
    ])
})

onBeforeUnmount(() => {
    document.removeEventListener('click', closeDropdown)
})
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
            class="mobile__vertical__gap__540 d__none__1040 students-desktop-toolbar"
        >
            <template #actions>
                <AppButton
                    type="button"
                    :variant="isFilterOpen ? 'primary' : 'secondary'"
                    class="students-open-filters-btn f faic fjcc g6"
                    @click="toggleFilter"
                >
                    <AppIcon name="filter" size="16" />
                    <span>Фильтры</span>
                </AppButton>
            </template>
        </StaffDirectoryToolbar>
        <div v-if="isFilterOpen" class="students-filter-panel f fdc g8">
            <div class="f faic fjcsb g8 w-100">
                <span class="students-filter-panel__title f faic g6">
                    <AppIcon name="filter" size="16" />
                    Фильтры
                </span>
                <AppButton
                    v-if="hasActiveFilters || sortColumn || searchQuery"
                    type="button"
                    variant="secondary"
                    size="sm"
                    @click="resetFilters"
                >
                    Сбросить
                </AppButton>
            </div>
            <div class="students-filter-panel__filters f g6 fw-w">
                <AppSelect
                    v-model="filters.groupId"
                    :options="groupFilterOptions"
                    placeholder="Все группы"
                    compact
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.birthYear"
                    :options="birthYearFilterOptions"
                    placeholder="Год рождения"
                    compact
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.birthdateMode"
                    :options="birthdateFilterOptions"
                    placeholder="День рождения"
                    compact
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.contractMode"
                    :options="contractFilterOptions"
                    placeholder="Договор"
                    compact
                    :searchable="false"
                    class="students-filter-select"
                />
                <AppSelect
                    v-model="filters.status"
                    :options="statusFilterOptions"
                    placeholder="Статус"
                    compact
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
            v-if="filteredAndSortedData.length === 0"
            icon="search"
            :title="
                searchQuery || sortColumn || hasActiveFilters
                    ? 'Ученики не найдены'
                    : 'Список учеников пока пуст'
            "
            :description="
                searchQuery || sortColumn || hasActiveFilters
                    ? 'Попробуйте изменить параметры поиска или сбросить фильтры'
                    : 'Добавьте первого ученика в систему'
            "
            class="table__no-data"
        >
            <AppButton
                v-if="searchQuery || sortColumn || hasActiveFilters"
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
                    stroke-color="var(--interactive-color)"
                    @update:model-value="toggleAllVisibleStudents"
                    @click.stop
                />
                <template v-else>
                    <span>{{ column.label }}</span>
                    <span v-if="sortColumn === column.key" class="student-sort-mark">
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
                    stroke-color="var(--interactive-color)"
                    @update:model-value="toggleStudentSelection(row)"
                    @click.stop
                />
            </template>

            <template #cell-index="{ index }">
                <span class="student-index pointer" @click.stop="openViewStudent(paginatedData[index])">
                    {{
                        isPaginationEnabled
                            ? (currentPage - 1) * itemsPerPage + index + 1
                            : index + 1
                    }}
                </span>
            </template>

            <template #cell-name="{ row }">
                <div class="student-name-cell f fdc g6">
                    <AppButton type="button" class="student-name-link" @click="openViewStudent(row)">
                        {{ row.first_name + ' ' + row.last_name }}
                    </AppButton>
                    <AppBadge
                        v-if="isPlaceholderEmail(row.email)"
                        variant="warning"
                        size="sm"
                        class="student-placeholder-badge"
                        :title="`Email-заглушка: ${row.email}`"
                    >
                        Email-заглушка
                    </AppBadge>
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
                        hint-u="Действия"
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
                                @back="resetBulkControls" :searchable="false" />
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
                            v-if="sortColumn || searchQuery || hasActiveFilters"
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
                                compact
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.birthYear"
                                :options="birthYearFilterOptions"
                                placeholder="Год рождения"
                                compact
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.birthdateMode"
                                :options="birthdateFilterOptions"
                                placeholder="День рождения"
                                compact
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.contractMode"
                                :options="contractFilterOptions"
                                placeholder="Договор"
                                compact
                                :searchable="false"
                                class="students-filter-select"
                            />
                            <AppSelect
                                v-model="filters.status"
                                :options="statusFilterOptions"
                                placeholder="Статус"
                                compact
                                :searchable="false"
                                class="students-filter-select"
                            />
                        </div>
                        <div class="f faic g6 w-100">
                            <AppSelect
                                :model-value="sortColumn || ''"
                                :options="mobileSortOptions"
                                placeholder="Сортировка"
                                compact
                                class="f-g-1 min-w-0"
                                @update:model-value="sortBy"
                                :searchable="false"
                            />
                            <AppButton
                                v-if="sortColumn || searchQuery || hasActiveFilters"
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
                <div
                    class="mobile__group__dropdown"
                    v-for="(student, index) in paginatedDataMobile"
                    :key="student.id"
                >
                    <div
                        :class="[
                            'dropdown',
                            openStudentId === student.id ? 'dropdown__open' : 'dropdown__close'
                        ]"
                    >
                        <AppButton
                            @click="toggleDropdownStudent(student.id, $event)"
                            class="dropdown__button w-100 h-44 g6 f faic fjcsb"
                        >
                            <AppCheckbox
                                v-if="showMobileSelection"
                                :model-value="studentSelection.isSelected(student)"
                                :id="`student-mobile-${student.id}`"
                                class="student-selection-check"
                                :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                                stroke-color="var(--main-color)"
                                @update:model-value="toggleStudentSelection(student)"
                                @click.stop
                            />
                            <div class="f fjcsb faic g6 fwrap">
                                <span
                                    >{{
                                        isPaginationEnabled
                                            ? (currentPage - 1) * itemsPerPage + index + 1
                                            : index + 1
                                    }}. {{ student.first_name + ' ' + student.last_name }}</span
                                >
                                <AppBadge
                                    v-if="isPlaceholderEmail(student.email)"
                                    variant="warning"
                                    size="sm"
                                    class="student-placeholder-badge"
                                >
                                    Email-заглушка
                                </AppBadge>
                                <span>{{ getStudentGroupName(student) }}</span>
                            </div>
                            <AppIcon name="arrow-down" color="var(--blue__white)" />
                        </AppButton>
                        <div
                            v-if="openStudentId === student.id"
                            class="dropdown__menu f fdc g6 scrollbar"
                        >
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
                                    <span class="student-card-value">{{
                                        student.contract || 'Нет'
                                    }}</span>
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
                                            {{
                                                formatLastVisit(
                                                    student.last_visit,
                                                    false,
                                                    'Никогда'
                                                )
                                            }}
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
                                <div
                                    class="student-card-col f fdc falis"
                                    v-if="student.phone_number"
                                >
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
                        </div>
                    </div>
                </div>
            </div>
        </StaffDirectoryMobileList>

        <AppPagination v-model:current-page="currentPage" :total-pages="totalPages" />
    </StaffDirectoryShell>
</template>
<style>
.students-table {
    min-height: 240px;
    max-height: 100%;
}

@media (max-width: 1040px) {
    .students-table {
        display: none !important;
    }
}

.students-table .app-data-table__cell {
    color: var(--interactive-color);
}

.students-table .app-data-table__cell.is-align-center {
    justify-content: center;
}

.students-table .is-muted {
    color: var(--text-secondary);
}

.student-name-link,
.student-index {
    all: unset;
    cursor: pointer;
    color: var(--interactive-color);
    font: inherit;
}

.student-name-cell {
    min-width: 0;
    align-items: flex-start;
}

.student-name-link {
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
}

.student-placeholder-badge {
    max-width: 100%;
    white-space: nowrap;
}


.student-index:hover {
    text-decoration: underline;
}

.student-row-actions {
    white-space: nowrap;
}

.students-desktop-toolbar .staff-directory-toolbar__actions {
    width: auto;
    flex: 0 0 auto;
    justify-content: flex-end;
}

.students-create-btn {
    white-space: nowrap;
}

.student-sort-mark {
    font-size: var(--font-size-11);
}

.group {
    color: var(--blue__white);
}

.group .dropdown__button {
    position: static;
    padding: 0 var(--padding-24);
}

.group .dropdown__open .dropdown__button {
    box-shadow: none;
}

.group .scroll__dropdown {
    overflow-y: auto;
    border-radius: var(--ui-radius);
}

.group .width__auto {
    width: auto;
}

.group .mobile__group__dropdown {
    display: none;
}

.students__view .mobile__group__dropdown .dropdown__button {
    box-shadow: none;
}

.students-mobile-filter-panel {
    min-width: 0;
}

.students-mobile-filter-grid {
    min-width: 0;
}

.students-filter-select {
    flex: 1 1 160px;
    min-width: 0;
}

.students-mobile-filter-grid .students-filter-select {
    flex: 1 1 140px;
}

.students-open-filters-btn {
    white-space: nowrap;
}

.students-filter-panel {
    flex-shrink: 0;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.students-filter-panel__title {
    font-size: var(--font-size-10);
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    color: var(--blue__white-mutted-6);
}

.students-filter-panel__grid {
    gap: var(--gap-6);
}

.students-sort-btn {
    flex: 1 1 140px;
    min-height: 38px !important;
    height: auto !important;
    padding: var(--padding-6) var(--padding-10) !important;
    border-radius: var(--ui-radius) !important;
    font-size: var(--font-size-10) !important;
    line-height: 1.15;
    white-space: normal;
    gap: 5px;
}

.students-sort-btn__dir {
    flex: 0 0 auto;
    opacity: 0.45;
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
}

.students-sort-btn__dir--active {
    opacity: 1;
}

@media (max-width: 1040px) {
    .students-filter-panel {
        display: none !important;
    }
}

.admin-list-header,
.groups-list-header,
.group-students-header {
    position: sticky;
    top: -12px;
    z-index: 2;
    padding: var(--padding-12) var(--padding-12);
    background-color: var(--surface-primary);
    color: var(--blue__white);
    font-size: var(--font-size-12);
    font-weight: 700;
    text-transform: uppercase;
}

.admin-user-row:hover,
.group-row-card:hover,
.student-row-card:hover {
    background-color: var(--main-color-mutted-1);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.student-selection-check {
    width: 24px;
    height: 24px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--blue__white);
    font-size: var(--font-size-14);
    line-height: 1;
    margin: 0 auto;
}

.student-selection-check .checkbox-container {
    width: 18px;
    height: 18px;
}

.student-selection-check .checkbox-container svg {
    width: 18px;
    height: 18px;
}

@media (max-width: 768px) {
    .students-page .dropdown__button {
        justify-content: flex-start;
    }

    .students-page .dropdown__button > .f {
        flex: 1 1 auto;
        min-width: 0;
    }

    .group .page__title {
        gap: 0 !important;

        flex-direction: column-reverse;
    }

    .group .max__height__scroll {
        height: 100%;
        min-height: 0;
        border-radius: var(--ui-radius);
    }

    .group.full__screen {
        height: calc(100dvh / var(--ui-scale, 1)) !important;
    }

    .group .dropdown__menu__iteam:nth-last-child(2) {
        box-shadow: none;
    }

    .group .dropdown__menu__iteam {
        border-radius: 0;
        box-shadow: 0 1px 0 0 var(--white__gray);
    }
}

.student-online-badge {
    display: inline-flex;
    align-items: center;
    color: var(--green);
    font-weight: 600;
    font-size: var(--font-size-13);
}

.student-last-visit-text {
    font-size: var(--font-size-13);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.online-indicator-dot {
    width: 8px;
    height: 8px;
    border-radius: 100%;
    background-color: var(--green);
    box-shadow: 0 0 8px var(--green);
    flex-shrink: 0;
}

.student-card-section {
    box-shadow: 0 0 0 1px var(--main-color);
    border-radius: var(--ui-radius);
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
    font-size: var(--font-size-14);
    flex-shrink: 0;
}

.student-card-value {
    color: var(--blue__white);
    font-size: var(--font-size-14);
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
    border-radius: var(--ui-radius);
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

.student-btn-info,
.student-btn-edit,
.student-btn-delete {
    height: 46px;
    letter-spacing: 0.5px !important;
    text-transform: none !important;
    transition: opacity var(--motion-duration-standard);
}

.student-btn-info {
    flex-shrink: 0;
}


</style>
