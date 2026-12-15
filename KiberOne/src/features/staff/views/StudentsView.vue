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
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useStudentBulkActions } from '@/features/staff/composables/useStudentBulkActions.js'
import AppActionSelect from '@/shared/ui/forms/choices/AppActionSelect.vue'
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

const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()
const chatStore = useChatStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const authStore = useAuthStore()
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
const openStudentId = ref(null)
const searchQuery = ref('')
const sortColumn = ref(null)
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

const resetFilters = () => {
    searchQuery.value = ''
    sortColumn.value = null
    sortDirections.value = {}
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

const openViewStudent = (student) => {
    if (!student) return
    studentDirectoryStore.setCurrentStudent(student)
    if (student) {
        modalStore.openModal(
            student.first_name + ' ' + student.last_name + ' | Просмотр',
            ViewStudent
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

const openAddStutentForm = (student) => {
    studentDirectoryStore.setCurrentStudent(student)
    if (student) {
        modalStore.openModal('Добавление ученика', StudentForm, { mode: 'create' })
    } else {
        errorModalStore.openErrorModal('Невозможно добавить ученика.')
    }
}

const columnWidths = ref([
    '36px',
    '48px',
    '220px',
    '150px',
    '170px',
    '140px',
    '170px',
    '110px',
    '320px',
    '220px',
    '340px'
])

const studentColumns = [
    { key: 'selection', label: '', width: '36px', align: 'center' },
    { key: 'index', label: '№', width: '48px', align: 'center' },
    { key: 'name', label: 'Фамилия Имя', width: '220px', sortable: true },
    { key: 'group', label: 'Группа', width: '150px', sortable: true },
    { key: 'birthdate', label: 'День Рождения', width: '170px', sortable: true },
    { key: 'status', label: 'Статус', width: '140px', sortable: true },
    { key: 'last_visit', label: 'Последний визит', width: '170px', sortable: true },
    { key: 'contract', label: 'Договор', width: '110px', sortable: true },
    { key: 'parents', label: 'ФИО Родителя', width: '320px' },
    { key: 'phone', label: 'Номер телефона', width: '220px' },
    { key: 'actions', label: 'Редактирование', width: '340px' }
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

const filteredAndSortedDataMobile = computed(() => {
    let data = [...combinedData.value]

    if (searchQuery.value) {
        const query = searchQuery.value.toLowerCase()
        data = data.filter((student) => {
            const fullName = `${student.first_name} ${student.last_name}`.toLowerCase()
            return fullName.includes(query)
        })
    }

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
                    valA = a.birthdate ? new Date(a.birthdate) : new Date(0)
                    valB = b.birthdate ? new Date(b.birthdate) : new Date(0)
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

const currentPage = ref(1)
const itemsPerPage = computed(() => modalStore.itemsPerPage || 100)
const isPaginationEnabled = computed(() => filteredAndSortedData.value.length > itemsPerPage.value)

const totalPages = computed(() => {
    return Math.ceil(filteredAndSortedData.value.length / itemsPerPage.value)
})

watch([searchQuery, sortColumn], () => {
    currentPage.value = 1
    studentSelection.clearSelection({ notify: false })
    resetBulkControls()
})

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
    clearSelectedStudents,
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
            class="mobile__vertical__gap__540 d__none__1040"
        />
        <div v-if="isFilterOpen" class="students-filter-panel f fdc g8">
            <span class="students-filter-panel__title f faic g6">
                <AppIcon name="filter" size="16" />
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
        <div
            v-if="filteredAndSortedData.length > 0"
            class="students-bulk-toolbar f faic fjcsb g12"
            :class="{ 'is-mobile-active': selectedStudentCount > 0 }"
        >
            <div class="student-selection-check f faic g6 pointer" @click.stop>
                <AppCheckbox
                    :model-value="studentSelection.isAllSelected.value"
                    id="students-bulk-select-all"
                    :disabled="paginatedData.length === 0"
                    aria-label="Выбрать всех учеников на странице"
                    stroke-color="var(--main-color)"
                    @update:model-value="toggleAllVisibleStudents"
                />
                <strong>{{
                    selectedStudentCount ? `Выбрано: ${selectedStudentCount}` : 'Выбрать всех'
                }}</strong>
            </div>

            <div class="students-bulk-actions f faic g6">
                <AppActionSelect
                    v-model="bulkMenuValue"
                    :options="bulkMenuOptions"
                    user-id="students-bulk-action"
                    :label="bulkMenuLabel"
                    :show-back="isBulkTargetSelection"
                    back-label="Назад"
                    class="students-bulk-select"
                    @back="resetBulkControls"
                />
                <AppButton
                    variant="primary"
                    class="h-44 px-24"
                    :disabled="!canApplyBulkAction"
                    @click="applyBulkAction"
                >
                    Применить
                </AppButton>
            </div>
        </div>
        <AppEmptyState
            v-if="filteredAndSortedData.length === 0"
            icon="search"
            :title="searchQuery || sortColumn ? 'Ученики не найдены' : 'Список учеников пока пуст'"
            :description="
                searchQuery || sortColumn
                    ? 'Попробуйте изменить параметры поиска или сбросить фильтры'
                    : 'Добавьте первого ученика в систему'
            "
            class="table__no-data"
        >
            <AppButton
                v-if="searchQuery || sortColumn"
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
                <span class="student-index pointer" @click="openViewStudent(paginatedData[index])">
                    {{
                        isPaginationEnabled
                            ? (currentPage - 1) * itemsPerPage + index + 1
                            : index + 1
                    }}
                </span>
            </template>

            <template #cell-name="{ row }">
                <div class="student-name-cell f fdc g6">
                    <button type="button" class="student-name-link" @click="openViewStudent(row)">
                        {{ row.first_name + ' ' + row.last_name }}
                    </button>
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
                <div class="student-row-actions f faic g12">
                    <button
                        type="button"
                        class="student-action-link"
                        @click="openChangeStudent(row)"
                    >
                        Редактировать
                    </button>
                    <button
                        v-if="canIssueTemporaryPassword"
                        type="button"
                        class="student-action-link"
                        @click="confirmResetStudentPassword(row)"
                    >
                        Выдать временный пароль
                    </button>
                    <button
                        type="button"
                        class="student-action-link is-danger"
                        @click="deleteStudent(row)"
                    >
                        Удалить
                    </button>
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
                    <teleport
                        v-if="isFloatingActionsReady && filteredAndSortedData.length > 0"
                        :to="floatingActionsTarget"
                    >
                        <AppButton
                            class="floating-action-btn d__none__up__1040 f faic fjcc pointer"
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
                            @click="toggleAllVisibleStudents"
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
                    </teleport>
                    <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                        <AppButton
                            variant="primary"
                            class="h-44 w-100 btn__pin__right"
                            title="Добавить ученика"
                            aria-label="Добавить ученика"
                            hint-u="Добавить ученика"
                            @click="openAddStutentForm"
                        >
                            <span>Добавить ученика</span>
                            <AppIcon name="user-add" color="var(--white)" />
                        </AppButton>
                    </teleport>
                    <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                        <AppButton
                            v-if="sortColumn || searchQuery"
                            variant="danger"
                            class="h-44 w-100 btn__pin__right bot-222"
                            title="Сбросить фильтры"
                            aria-label="Сбросить фильтры"
                            hint-u="Сбросить фильтры"
                            @click="resetFilters"
                        >
                            <span>Сбросить</span>
                            <AppIcon name="reset-icon" color="var(--white)" />
                        </AppButton>
                    </teleport>
                </div>
                <div class="f fdc g12 mob__filter">
                    <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                        <AppButton
                            @click="toggleFilter"
                            class="f g12 btn__pin__right bot-122"
                            :title="filterActionLabel"
                            :aria-label="filterActionLabel"
                            :hint-u="filterActionLabel"
                            :variant="isFilterOpen ? 'danger' : 'primary'"
                        >
                            <AppIcon
                                :name="isFilterOpen ? 'filter-open' : 'filter'"
                                color="var(--white)"
                            />
                            <span>
                                {{ isFilterOpen ? 'Закрыть фильтр' : 'Открыть фильтр' }}
                            </span>
                        </AppButton>
                    </teleport>
                    <div class="f g6 fw students-filter-panel__grid" v-if="isFilterOpen">
                        <AppButton
                            v-for="opt in studentSortOptions"
                            :key="opt.key"
                            :variant="sortColumn === opt.key ? 'primary' : 'outline'"
                            class="students-sort-btn f faic fjcc g6 f-g-1"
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

                            <AppButton class="student-btn-info" @click="openViewStudent(student)">
                                Информация
                            </AppButton>
                            <div class="f g6 w-100">
                                <AppButton
                                    class="student-btn-edit f-g-1"
                                    @click="openChangeStudent(student)"
                                >
                                    Изменить
                                </AppButton>
                                <AppButton
                                    v-if="canIssueTemporaryPassword"
                                    class="student-btn-edit f-g-1"
                                    @click="confirmResetStudentPassword(student)"
                                >
                                    Выдать временный пароль
                                </AppButton>
                                <AppButton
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

@media all and (max-width: 1040px) {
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
.student-action-link,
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

.student-name-link:hover,
.student-action-link:hover,
.student-index:hover {
    text-decoration: underline;
}

.student-action-link.is-danger {
    color: var(--status-danger-text);
}

.student-row-actions {
    flex-wrap: wrap;
    white-space: normal;
    row-gap: 6px;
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

.group .table__stock__row:hover .table__stock__cell:nth-last-child(1) {
    opacity: 1;
}

.group .table__stock__row:nth-child(1) .table__stock__cell:nth-last-child(1) {
    display: none;
}

.group .table__stock__row .table__stock__cell:nth-last-child(1) {
    text-align: left;
    position: sticky;
    right: 0;
    background: var(--main-color);
    color: var(--white);
    opacity: 0;
    box-shadow: 0 -1px 0 0 var(--main-color);
}

.group .table__stock__row .table__stock__cell:nth-last-child(2),
.group .table__stock__row .table__stock__cell:nth-last-child(3) {
    text-align: left;
}

.group .scroll__dropdown {
    overflow-y: auto;
    border-radius: var(--border-radius-30);
}

.group .width__auto {
    width: auto;
}

.group .mobile__group__dropdown {
    display: none;
}

.group .text-red {
    color: var(--red);
}

.students-filter-panel {
    flex-shrink: 0;
    padding: 10px 12px;
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.students-filter-panel__title {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    color: var(--blue__white-mutted-6);
}

.students-filter-panel__grid {
    gap: 6px;
}

.students-sort-btn {
    flex: 1 1 140px;
    min-height: 38px !important;
    height: auto !important;
    padding: 6px 10px !important;
    border-radius: 20px !important;
    font-size: 10px !important;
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

@media all and (max-width: 1040px) {
    .students-filter-panel {
        display: none !important;
    }
}

.students-bulk-toolbar {
    flex-shrink: 0;
    padding: var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.students-bulk-actions {
    flex-wrap: wrap;
    justify-content: flex-end;
}

.students-bulk-select,
.group-bulk-select {
    min-width: 220px;
    flex: 0 1 260px;
}

.students-bulk-select .select-header,
.group-bulk-select :deep(.select-header),
.group-bulk-select .select-header {
    background-color: var(--transparent__gray);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.action-btn {
    width: 38px;
    height: 38px;
    border-radius: var(--border-radius-30);
    cursor: pointer;
    transition:
        filter var(--motion-duration-standard) var(--motion-ease-standard),
        background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.action-btn:hover {
    filter: brightness(1.05);
}

.edit-btn {
    background-color: var(--interactive-color);
}

.edit-btn:hover {
    background-color: var(--blue__white);
}

.open-btn {
    background-color: var(--main-color-site);
}

.reset-btn {
    background-color: var(--red);
}

.reset-btn:hover {
    filter: brightness(1.08);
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
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
}

.admin-user-row:hover,
.group-row-card:hover,
.student-row-card:hover {
    background-color: var(--main-color-mutted-1);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.student-selection-cell {
    padding: 0 !important;
}

.student-selection-check {
    width: 30px;
    height: 30px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--blue__white);
    font-size: 14px;
    line-height: 1;
}

.student-selection-cell .student-selection-check {
    margin: 0 auto;
}

.students-bulk-toolbar .student-selection-check {
    width: auto;
}

.student-selection-check .checkbox-container {
    width: 18px;
    height: 18px;
}

.student-selection-check .checkbox-container svg {
    width: 18px;
    height: 18px;
}

.students-page .table__stock__row .table__stock__cell:nth-child(2) {
    left: 36px;
    justify-content: center;
    text-align: center;
    font-weight: 600;
    color: var(--interactive-color);
}

.students-page .table__stock__row .table__stock__cell:nth-child(3) {
    position: sticky;
    left: 84px;
    z-index: 3;
    text-align: left;
    background-color: var(--surface-primary);
    box-shadow: -1px -1px 0 0 var(--main-color) inset;
    font-weight: bold;
}

.students-page .table__stock__row:hover:not(:first-of-type) .table__stock__cell:nth-child(3) {
    background-color: color-mix(
        in srgb,
        var(--interactive-color) 16%,
        var(--surface-primary)
    ) !important;
    color: var(--interactive-color);
}

.students-page .table__stock__row.row-selected {
    background-color: var(--main-color-mutted-1);
}

.students-page .table__stock__row.row-selected .table__stock__cell {
    background-color: var(--main-color-mutted-1);
    box-shadow: -1px -1px 0 0 var(--main-color-mutted-3) inset;
}

@media all and (max-width: 1040px) {
    .students-bulk-toolbar {
        display: none;
    }

    .students-bulk-toolbar.is-mobile-active {
        display: flex;
        padding: 0;
        background: var(--transparent);
        box-shadow: none;
        border-radius: 0;
    }

    .students-bulk-toolbar .student-selection-check {
        display: none;
    }
}

@media all and (max-width: 768px) {
    .students-bulk-toolbar {
        align-items: stretch;
        flex-direction: column;
        gap: var(--gap-6);
        padding: var(--padding-6) var(--padding-12);
    }

    .students-bulk-actions {
        align-items: center;
        flex-direction: row;
        flex-wrap: wrap;
        justify-content: flex-start;
        gap: var(--gap-6);
    }

    .students-bulk-select,
    .group-bulk-select {
        flex: 1 1 180px;
        min-width: 0;
        width: auto;
    }

    .students-bulk-select .select-header,
    .group-bulk-select .select-header {
        height: 40px !important;
        min-height: 40px !important;
        padding: 0 var(--padding-12) !important;
        font-size: 13px;
    }

    .students-bulk-actions .btn {
        flex: 0 0 auto;
        width: auto;
        height: 40px !important;
        padding: 0 var(--padding-12) !important;
        font-size: 13px;
    }

    .students-bulk-toolbar .student-selection-check {
        height: 24px;
    }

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
        border-radius: var(--border-radius-30);
    }

    .group.full__screen {
        height: 100dvh !important;
    }

    .group .dropdown__menu__iteam:nth-last-child(2) {
        box-shadow: none;
    }

    .group .dropdown__menu__iteam {
        border-radius: var(--border-radius-0);
        box-shadow: 0 1px 0 0 var(--white__gray);
    }
}

.student-online-badge {
    display: inline-flex;
    align-items: center;
    color: var(--green);
    font-weight: 600;
    font-size: 13px;
}

.student-last-visit-text {
    font-size: 13px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.online-indicator-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: var(--green);
    box-shadow: 0 0 8px var(--green);
    flex-shrink: 0;
}
</style>
