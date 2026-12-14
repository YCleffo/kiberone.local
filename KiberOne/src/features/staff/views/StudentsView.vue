<script setup>
import { ref, onMounted, computed, onBeforeUnmount, watch } from 'vue'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import StaffDirectoryTable from '@/features/staff/components/directory/StaffDirectoryTable.vue'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'
import StudentForm from '@/features/student/forms/StudentForm.vue'
import ViewStudent from '@/features/student/components/ViewStudent.vue'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useStudentBulkActions } from '@/features/staff/composables/useStudentBulkActions.js'
import AppActionSelect from '@/shared/ui/forms/choices/AppActionSelect.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import ShowPasswordModal from '@/features/auth/components/ShowPasswordModal.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import {
    scrollDropdownIntoView,
    DEFAULT_MOBILE_DROPDOWN_HEIGHT
} from '@/shared/ui/navigation/lib/dropdownScroll.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { formatLastVisit } from '@/shared/lib/dateHelpers.js'

const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()
const attendanceStore = useAttendanceStore()
const chatStore = useChatStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const successModalStore = useSuccessModalStore()
modalStore.loadStateFromLocalStorage()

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
    const socketPresence =
        chatStore.usersLastVisit?.[student.id] || chatStore.usersLastVisit?.[String(student.id)]
    if (socketPresence && Object.prototype.hasOwnProperty.call(socketPresence, 'is_online')) {
        if (!socketPresence.is_online) return false
        const last_visit = socketPresence.last_visit
        return !last_visit || isFreshPresence(last_visit)
    }

    const hasOnlineFlag = Boolean(Number(student?.is_online ?? 0))
    const last_visit = student?.last_visit || student?.last_seen_at || student?.updated_at
    return hasOnlineFlag && isFreshPresence(last_visit)
}

const videoContainer = ref(null)
const mobileContainer = ref(null)

const isFilterOpen = computed(() => modalStore.isFilterOpen)
const filterActionLabel = computed(() => (isFilterOpen.value ? 'Закрыть фильтр' : 'Открыть фильтр'))
const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const isMenuOpenLeft = computed(() => modalStore.isMenuOpenLeft)
const sortDirections = ref({})
const openStudentId = ref(null)
const searchQuery = ref('')
const sortColumn = ref(null)
const sortDirection = ref('asc')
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
    sortDirection.value = 'asc'
}

const getGroupName = (group_id) => {
    const group = groupsStore.groups.find((g) => Number(g.id) === Number(group_id))
    return group ? group.name : 'Отсутствует'
}

const getStudentGroupId = (student) => student?.current_membership?.group_id ?? null
const getStudentGroupName = (student) => student?.current_membership?.group_name || getGroupName(getStudentGroupId(student))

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
        message: `Сбросить пароль ученика ${fullName}? Все текущие сессии будут завершены, при входе ученик должен будет сменить временный пароль.`,
        action: async () => {
            await executeStudentPasswordReset(student)
        }
    })
}

const executeStudentPasswordReset = async (student) => {
    try {
        const response = await api.post(apiConfig.resetAccountPassword, {
            id: student.id,
            actor_type: 'student'
        })
        if (response.data && response.data.success) {
            const tempPassword = response.data.data?.tempPassword || response.data.tempPassword
            successModalStore.opensuccessModal(
                'Пароль сброшен',
                'Новый временный пароль сгенерирован.'
            )
            modalStore.openModal('Новый пароль', ShowPasswordModal, {
                generatedPassword: tempPassword
            })
            return
        }
        errorModalStore.openErrorModal(
            response.data?.error?.message || response.data?.message || 'Не удалось сбросить пароль.'
        )
    } catch (error) {
        errorModalStore.openErrorModal(
            error?._normalizedMessage ||
                error?.response?.data?.error?.message ||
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

const columnHeaders = ref([
    { label: '', key: null, selection: true },
    { label: '№', key: null },
    { label: 'Фамилия Имя', key: 'name' },
    { label: 'Группа', key: 'group' },
    { label: 'День Рождения', key: 'birthdate' },
    { label: 'Статус', key: 'status' },
    { label: 'Последний визит', key: 'last_visit' },
    { label: 'Договор', key: 'contract' },
    { label: 'ФИО Родителя', key: null },
    { label: 'Номер телефона', key: null },
    { label: 'Редактирование', key: null }
])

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
    '190px'
])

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

            if (valA < valB) return sortDirection.value === 'asc' ? -1 : 1
            if (valA > valB) return sortDirection.value === 'asc' ? 1 : -1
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

const sortByColumn = (columnKey) => {
    if (!columnKey) return

    if (sortColumn.value === columnKey) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortColumn.value = columnKey
        sortDirection.value = 'asc'
    }
}

const sortBy = (column) => {
    if (!column) return
    if (sortColumn.value === column) {
        sortDirections.value[column] = sortDirections.value[column] === 'asc' ? 'desc' : 'asc'
    } else {
        sortColumn.value = column
        sortDirections.value[column] = 'asc'
    }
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
        >
            <template #actions>
                <AppButton
                    v-if="!searchQuery && !sortColumn"
                    variant="primary"
                    class="h-44 w-100"
                    @click="openAddStutentForm"
                >
                    Добавить ученика
                </AppButton>
                <AppButton
                    v-if="sortColumn || searchQuery"
                    variant="danger"
                    class="h-44 w-100"
                    @click="resetFilters"
                >
                    Сбросить
                </AppButton>
            </template>
        </StaffDirectoryToolbar>
        <div v-if="filteredAndSortedData.length > 0" class="students-bulk-toolbar f faic fjcsb g12">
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
                <AppButton
                    v-if="selectedStudentCount > 0"
                    variant="secondary"
                    class="h-44 px-24"
                    @click="clearSelectedStudents"
                >
                    Снять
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
                variant="danger"
                class="h-44 px-24"
                @click="resetFilters"
            >
                Сбросить фильтры
            </AppButton>
            <AppButton v-else variant="primary" class="h-44 px-24" @click="openAddStutentForm">
                Добавить ученика
            </AppButton>
        </AppEmptyState>
        <StaffDirectoryTable
            v-else
            ref="videoContainer"
            class="table__stock scroll"
            :class="[{ width__auto: isMenuOpenRight }, { width__auto: isMenuOpenLeft }]"
            :style="{ '--grid-columns': gridColumns }"
        >
            <div class="table__stock__row" :style="{ gridTemplateColumns: gridColumns }">
                <div
                    class="table__stock__cell f g6 sortable"
                    :class="[{ pointer: header.key }]"
                    v-for="(header, index) in columnHeaders"
                    :key="'header-' + index"
                    @click="sortByColumn(header.key)"
                >
                    <AppCheckbox
                        v-if="header.selection"
                        :model-value="studentSelection.isAllSelected.value"
                        id="students-table-select-all"
                        class="student-selection-check"
                        :disabled="paginatedData.length === 0"
                        aria-label="Выбрать всех учеников на странице"
                        stroke-color="var(--main-color)"
                        @update:model-value="toggleAllVisibleStudents"
                        @click.stop
                    />
                    <template v-else>
                        {{ header.label }}
                        <transition name="scale-0">
                            <span v-if="sortColumn === header.key">
                                {{ sortDirection === 'asc' ? '▲' : '▼' }}
                            </span>
                        </transition>
                    </template>
                </div>
            </div>
            <div
                class="table__stock__row"
                v-for="(student, index) in paginatedData"
                :key="student.id"
                :class="{ 'row-selected': studentSelection.isSelected(student) }"
            >
                <div class="table__stock__cell student-selection-cell">
                    <AppCheckbox
                        :model-value="studentSelection.isSelected(student)"
                        :id="`student-row-${student.id}`"
                        class="student-selection-check"
                        :aria-label="`Выбрать ученика ${student.first_name} ${student.last_name}`"
                        stroke-color="var(--main-color)"
                        @update:model-value="toggleStudentSelection(student)"
                        @click.stop
                    />
                </div>
                <div class="table__stock__cell pointer" @click="openViewStudent(student)">
                    {{
                        isPaginationEnabled
                            ? (currentPage - 1) * itemsPerPage + index + 1
                            : index + 1
                    }}
                </div>
                <div class="table__stock__cell pointer" @click="openViewStudent(student)">
                    {{ student.first_name + ' ' + student.last_name }}
                </div>
                <div class="table__stock__cell" :class="[{ non__active: !getStudentGroupId(student) }]">
                    {{ getStudentGroupName(student) }}
                </div>
                <div
                    class="table__stock__cell"
                    :class="[{ non__active: !student.birthdate }]"
                >
                    {{
                        formattedDate(student.birthdate)
                            ? formattedDate(student.birthdate)
                            : 'Отсутствует'
                    }}
                </div>
                <div
                    class="table__stock__cell"
                    :class="[
                        { non__active: student.status === 'Неактивный' },
                        { non__active: !student.status }
                    ]"
                >
                    {{ student.status ? student.status : 'Отсутствует' }}
                </div>
                <div
                    class="table__stock__cell student-last-visit-cell"
                    :class="[{ non__active: !student.last_visit && !isStudentOnline(student) }]"
                >
                    <AppBadge
                        v-if="isStudentOnline(student)"
                        variant="success"
                        dot
                        class="student-online-badge f faic g6"
                    >
                        В сети
                    </AppBadge>
                    <span v-else class="student-last-visit-text">
                        {{ formatLastVisit(student.last_visit, false, 'Никогда') }}
                    </span>
                </div>
                <div
                    class="table__stock__cell"
                    :class="[
                        { non__active: student.contract === 'Нет' },
                        { non__active: !student.contract }
                    ]"
                >
                    {{ student.contract ? student.contract : 'Нет' }}
                </div>
                <div class="table__stock__cell">{{ student.full_name_of_parents }}</div>
                <div class="table__stock__cell">{{ student.phone_number }}</div>
                <div class="table__stock__cell f faic g12">
                    <span class="pointer" @click="openChangeStudent(student)"> Редактировать </span>
                    <span class="pointer" @click="confirmResetStudentPassword(student)">
                        Пароль
                    </span>
                    <span class="pointer text-red" @click="deleteStudent(student)"> Удалить </span>
                </div>
            </div>
        </StaffDirectoryTable>
        <StaffDirectoryMobileList ref="mobileContainer">
            <div class="filtered__mobile f fdc g6">
                <div class="f g12 fjcsb faic mobile__vertical__gap__540 w-100">
                    <AppSearchBar
                        id="students-mobile-search"
                        v-model="searchQuery"
                        placeholder="Поиск по имени или фамилии"
                        aria-label="Поиск учеников"
                    />
                    <div class="f g6 w-100">
                        <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                            <AppButton
                                variant="primary"
                                class="h-44 w-100 btn__pin__right d__none__up__1040"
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
                                variant="primary"
                                class="h-44 w-100 btn__pin__right bot-222 d__none__up__1040"
                                title="Сбросить фильтры"
                                aria-label="Сбросить фильтры"
                                hint-u="Сбросить фильтры"
                                @click="resetFilters"
                            >
                                <span>Сбросить</span>
                                <AppIcon name="restorative" color="var(--white)" />
                            </AppButton>
                        </teleport>
                    </div>
                </div>
                <div class="f fdc g12 mob__filter">
                    <teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
                        <AppButton
                            @click="toggleFilter"
                            class="f g12 btn__pin__right bot-122 d__none__up__1040"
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
                    <div class="f g6 fw" v-if="isFilterOpen">
                        <AppButton variant="primary" class="h-44 f-g-1" @click="sortBy('name')">
                            Имя
                            {{
                                sortColumn === 'name'
                                    ? sortDirections['name'] === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : ''
                            }}
                        </AppButton>
                        <AppButton variant="primary" class="h-44 f-g-1" @click="sortBy('group')">
                            Группа
                            {{
                                sortColumn === 'group'
                                    ? sortDirections['group'] === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : ''
                            }}
                        </AppButton>
                        <AppButton
                            variant="primary"
                            class="h-44 f-g-1"
                            @click="sortBy('birthdate')"
                        >
                            День рождение
                            {{
                                sortColumn === 'birthdate'
                                    ? sortDirections['birthdate'] === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : ''
                            }}
                        </AppButton>
                        <AppButton variant="primary" class="h-44 f-g-1" @click="sortBy('status')">
                            Статус
                            {{
                                sortColumn === 'status'
                                    ? sortDirections['status'] === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : ''
                            }}
                        </AppButton>
                        <AppButton
                            variant="primary"
                            class="h-44 f-g-1"
                            @click="sortBy('last_visit')"
                        >
                            Визит
                            {{
                                sortColumn === 'last_visit'
                                    ? sortDirections['last_visit'] === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : ''
                            }}
                        </AppButton>
                        <AppButton variant="primary" class="h-44 f-g-1" @click="sortBy('contract')">
                            Договор
                            {{
                                sortColumn === 'contract'
                                    ? sortDirections['contract'] === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : ''
                            }}
                        </AppButton>
                    </div>
                </div>
            </div>
            <div
                class="scroll__dropdown w-100 f fdc g6 d__none__up__1040 students__view scroll"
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
                            <div class="f fjcsb">
                                <span
                                    >{{
                                        isPaginationEnabled
                                            ? (currentPage - 1) * itemsPerPage + index + 1
                                            : index + 1
                                    }}. {{ student.first_name + ' ' + student.last_name }}</span
                                >
                                <span>{{ getStudentGroupName(student) }}</span>
                            </div>
                            <AppIcon name="arrow-down" color="var(--blue__white)" />
                        </AppButton>
                        <div v-if="openStudentId === student.id" class="dropdown__menu f fdc g6 scroll">
                            
                            <div class="student-card-section">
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
                                    class="student-btn-edit f-g-1"
                                    @click="confirmResetStudentPassword(student)"
                                >
                                    Пароль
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
    background-color: color-mix(in srgb, var(--interactive-color) 16%, var(--surface-primary)) !important;
    color: var(--interactive-color);
}

.students-page .table__stock__row.row-selected {
    background-color: var(--main-color-mutted-1);
}

.students-page .table__stock__row.row-selected .table__stock__cell {
    background-color: var(--main-color-mutted-1);
    box-shadow: -1px -1px 0 0 var(--main-color-mutted-3) inset;
}

@media all and (max-width: 768px) {
    .students-bulk-toolbar,
    .students-bulk-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .students-bulk-select,
    .students-bulk-actions .btn {
        width: 100%;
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

