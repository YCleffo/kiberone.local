<script setup>
import '@/features/staff/styles/attendance.css'
import '@/features/staff/styles/staff-layout.css'
import { ATTENDANCE_STATUS } from '@/shared/lib/attendanceStatus.js'
import { ref, onMounted, computed, onBeforeUnmount, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import { usePagedData } from '@/shared/lib/composables/usePagination.js'
import { scrollDropdownIntoView } from '@/shared/ui/navigation/lib/dropdownScroll.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import AppMobileListItem from '@/shared/ui/navigation/lists/AppMobileListItem.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const attendanceValues = ref({})
const sortColumn = ref(null)
const sortDirection = ref('asc')
const searchQuery = ref('')
const isRestorativeLoading = ref(true)
const groupsStore = useGroupsStore()
const attendanceStore = useAttendanceStore()
const studentDirectoryStore = useStudentDirectoryStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const toastStore = useToastStore()
const { isFloatingActionsReady, floatingActionsTarget, floatingPaginationTarget } =
    useFloatingActionsTarget()
const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)

const mergedAttendance = computed(() => {
    if (!attendanceStore.attendance || !Array.isArray(attendanceStore.attendance)) {
        return []
    }

    return attendanceStore.attendance
        .filter((record) => record && record.status === ATTENDANCE_STATUS.ABSENT && !record.restorative)
        .map((record) => {
            const student =
                studentDirectoryStore.students.find(
                    (s) => Number(s.id) === Number(record.student_id)
                ) || {}
            const groupId = record.group_id ?? student.current_membership?.group_id ?? null

            return {
                id: record.id || null,
                student_id: record.student_id || null,
                lesson_id: record.lesson_id || null,
                first_name: student.first_name || 'Неизвестно',
                last_name: student.last_name || '',
                groupId,
                cyberon: record.cyberon || 0,
                restorative: record.restorative || 0,
                lessonDate: record.date || record.lesson_starts_at || record.starts_at || '',
                studentStatus: student.status || 'Неактивный'
            }
        })
})

const filteredAndSortedData = computed(() => {
    let data = [...mergedAttendance.value]

    if (searchQuery.value.trim()) {
        const query = searchQuery.value.toLowerCase().trim()
        data = data.filter((record) => {
            const fullName = `${record.first_name} ${record.last_name}`.toLowerCase()
            const groupName = getGroupName(record.groupId).toLowerCase()
            return fullName.includes(query) || groupName.includes(query)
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
                    valA = getGroupName(a.groupId)
                    valB = getGroupName(b.groupId)
                    break
                case 'date':
                    valA = new Date(a.lessonDate)
                    valB = new Date(b.lessonDate)
                    break
            }

            if (valA < valB) return sortDirection.value === 'asc' ? -1 : 1
            if (valA > valB) return sortDirection.value === 'asc' ? 1 : -1
            return 0
        })
    }

    return data
})

const itemsPerPage = computed(() => modalStore.itemsPerPage || 100)
const { currentPage, isPaginationEnabled, totalPages, paginatedData } = usePagedData(
    filteredAndSortedData,
    { itemsPerPage }
)

watch([searchQuery, sortColumn], () => {
    currentPage.value = 1
})

const restorativeKey = (row) => `${row.student_id}_${row.lesson_id}`

const isAllRestorativeSelected = computed(() => {
    if (paginatedData.value.length === 0) return false
    return paginatedData.value.every(
        (row) => attendanceValues.value[restorativeKey(row)]?.restorative === '1'
    )
})

const toggleAllRestorative = (checked) => {
    for (const row of paginatedData.value) {
        const record = attendanceValues.value[restorativeKey(row)]
        if (record) record.restorative = checked ? '1' : '0'
    }
}

const resetFilters = () => {
    sortColumn.value = null
    sortDirection.value = 'asc'
    searchQuery.value = ''
}

const sortByColumn = (columnKey) => {
    if (!columnKey) return

    if (sortColumn.value === columnKey) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortColumn.value = columnKey
        sortDirection.value = 'asc'
    }
    currentPage.value = 1
}

const getGroupName = (groupId) => {
    if (!groupId) return 'Отсутствует'
    const group = groupsStore.groups.find((g) => Number(g.id) === Number(groupId))
    return group ? group.name : 'Отсутствует'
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

modalStore.loadStateFromLocalStorage()

const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const isMenuOpenLeft = computed(() => modalStore.isMenuOpenLeft)

const restorativeColumns = [
    { key: 'restorative', label: '', width: '52px', align: 'center' },
    { key: 'index', label: '№', width: 'minmax(44px, 56px)', align: 'center' },
    { key: 'name', label: 'Фамилия Имя', width: 'minmax(220px, 1.4fr)', sortable: true },
    { key: 'group', label: 'Группа', width: 'minmax(150px, 0.8fr)', sortable: true },
    { key: 'date', label: 'Дата', width: 'minmax(170px, 0.85fr)', sortable: true }
]

const restorativeColumnsTemplate = restorativeColumns.map((column) => column.width).join(' ')

const { isDirty: isRestorativeDirty, resetDirty: resetRestorativeDirty } = useDirtySnapshot(
    () => attendanceValues.value,
    { initialValue: {} }
)
useFormSafety(isRestorativeDirty, null, { guardModalClose: false })

const submitRestorative = async () => {
    const formattedAttendance = Object.entries(attendanceValues.value)
        .filter(([, att]) => att.restorative === '1')
        .map(([, att]) => ({
            attendance_id: att.id,
            restorative: 1
        }))

    if (formattedAttendance.length === 0) {
        return
    }

    const result = await attendanceStore.submitRestorative(formattedAttendance)
    if (!result.success) {
        errorModalStore.openErrorModal(result.message)
        return
    }

    const savedIds = new Set(result.savedIds)
    attendanceValues.value = Object.fromEntries(
        Object.entries(attendanceValues.value).filter(
            ([, record]) => !savedIds.has(Number(record.id))
        )
    )
    resetRestorativeDirty(attendanceValues.value)
    toastStore.addToast({
        message: `Восстановительные сохранены. Сохранено: ${savedIds.size}`
    })
}

const confirmSubmitRestorative = async () => {
    const count = Object.values(attendanceValues.value).filter(
        (att) => att.restorative === '1'
    ).length
    if (count === 0) {
        return
    }

    await confirmAction({
        title: 'Сохранить восстановительные занятия?',
        variant: 'primary',
        confirmText: 'Сохранить',
        message: `Точно сохранить восстановительные занятия? Строк: ${count}.`,
        action: async () => {
            await submitRestorative()
        }
    })
}

const DROPDOWN_HEIGHT = 240
const dropdownStates = ref({})
const openStudentId = ref(null)
const mobileCont = ref(null)
const toggleDropdownStudent = (studentId, event) => {
    openStudentId.value = openStudentId.value === studentId ? null : studentId

    if (event?.target) {
        const dropdownElement = event.target.closest('.mobile__group__dropdown')
        if (dropdownElement) {
            scrollDropdownIntoView(dropdownElement, mobileCont.value, DROPDOWN_HEIGHT)
        }
    }
}

const setAllRestorativeYes = async () => {
    const hasYes = Object.values(attendanceValues.value).some((a) => a.restorative === '1')

    const target = hasYes ? '0' : '1'
    const label = hasYes ? 'снять восстановительное у всех строк' : 'проставить всем "Да"'
    await confirmAction({
        variant: 'primary',
        message: `Точно ${label}?`,
        action: () => {
            for (const key in attendanceValues.value) {
                attendanceValues.value[key].restorative = target
            }
        }
    })
}

const closeDropdown = (event) => {
    if (!document.body.contains(event.target)) return
    Object.keys(dropdownStates.value).forEach((dropdownName) => {
        const dropdownElement = document.querySelector(
            `.dropdown__absolute[data-dropdown="${dropdownName}"]`
        )
        if (dropdownElement && !dropdownElement.contains(event.target)) {
            dropdownStates.value[dropdownName] = false
        }
    })
}

onMounted(async () => {
    document.addEventListener('click', closeDropdown)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', closeDropdown)
})

onMounted(async () => {
    isRestorativeLoading.value = true
    try {
        await groupsStore.loadGroups()
        await attendanceStore.loadAttendance()
        await studentDirectoryStore.loadStudents()

        attendanceValues.value = Object.fromEntries(
            mergedAttendance.value.map((student) => [
                student.student_id + '_' + student.lesson_id,
                {
                    id: student.id,
                    restorative: student.restorative || '0'
                }
            ])
        )
        resetRestorativeDirty(attendanceValues.value)
    } finally {
        isRestorativeLoading.value = false
    }
})
</script>
<template>
    <StaffDirectoryShell class="group attendance__page h-100">
        <div class="scrollbar h-100">
            <div class="max__height__scroll__container h-100 f fdc g24">
                <div class="f fdc g24 h-100 m__g__6 m_t_6 attendance__container">
                    <div
                        class="table__attendance f fdc g24 m__g__6 h-100"
                        :class="[
                            { width__auto: isMenuOpenRight },
                            { width__auto: isMenuOpenLeft },
                            { height__on__time: isHeadersControls },
                            { full__screen: modalStore.isFullScreen === true }
                        ]"
                    >
                        <AppLoading
                            v-if="isRestorativeLoading"
                            text="Загрузка восстановительных"
                            class="attendance-loader fdc"
                        />
                        <StaffDirectoryToolbar
                            v-else-if="mergedAttendance.length > 0"
                            v-model="searchQuery"
                            input-id="restorative-search"
                            aria-label="Поиск восстановительных занятий"
                            placeholder="Поиск по фамилии, имени или группе"
                            class="mobile__vertical__gap__540"
                        />
                        <AppForm
                            v-if="!isRestorativeLoading && mergedAttendance.length > 0"
                            @submit="confirmSubmitRestorative"
                            class="f fdc g24 table__attendance__form"
                        >
                            <AppDataTable
                                class="restorative-table"
                                :columns="restorativeColumns"
                                :rows="paginatedData"
                                :columns-template="restorativeColumnsTemplate"
                                row-key="id"
                                @header-click="sortByColumn($event.sortable ? $event.key : null)"
                            >
                                <template #header="{ column }">
                                    <AppCheckbox
                                        v-if="column.key === 'restorative'"
                                        id="restorative-select-all"
                                        class="restorative-checkbox if-center"
                                        :model-value="isAllRestorativeSelected"
                                        :disabled="paginatedData.length === 0"
                                        aria-label="Отметить все восстановительные занятия"
                                        @update:model-value="toggleAllRestorative"
                                        @click.stop
                                    />
                                    <template v-else>
                                        <span>{{ column.label }}</span>
                                        <span
                                            v-if="sortColumn === column.key"
                                            class="app-data-table__sort-mark"
                                        >
                                            {{ sortDirection === 'asc' ? '▲' : '▼' }}
                                        </span>
                                    </template>
                                </template>
                                <template #cell-index="{ index }">
                                    {{
                                        isPaginationEnabled
                                            ? (currentPage - 1) * itemsPerPage + index + 1
                                            : index + 1
                                    }}
                                </template>
                                <template #cell-name="{ row }">
                                    <span
                                        :class="{
                                            'is-muted':
                                                row.studentStatus === 'Неактивный' ||
                                                !row.studentStatus
                                        }"
                                    >
                                        {{ row.first_name + ' ' + row.last_name }}
                                    </span>
                                </template>
                                <template #cell-group="{ row }">{{
                                    getGroupName(row.groupId)
                                }}</template>
                                <template #cell-date="{ row }">{{
                                    formattedDate(row.lessonDate)
                                }}</template>
                                <template #cell-restorative="{ row }">
                                    <div class="f g12 w-100 checkbox__check fjcc">
                                        <AppCheckbox
                                            v-if="
                                                attendanceValues[
                                                    row.student_id + '_' + row.lesson_id
                                                ]
                                            "
                                            :id="`restorative-desktop-${row.student_id}-${row.lesson_id}`"
                                            class="restorative-checkbox if-center"
                                            :model-value="
                                                attendanceValues[
                                                    row.student_id + '_' + row.lesson_id
                                                ].restorative === '1'
                                            "
                                            aria-label="Отметить восстановительное занятие"
                                            stroke-color="var(--interactive-color)"
                                            @update:model-value="
                                                (value) =>
                                                    (attendanceValues[
                                                        row.student_id + '_' + row.lesson_id
                                                    ].restorative = value ? '1' : '0')
                                            "
                                        />
                                    </div>
                                </template>
                            </AppDataTable>
                            <StaffDirectoryMobileList
                                class="attendance__mobile scrollbar"
                                ref="mobileCont"
                            >
                                <AppMobileListItem
                                    v-for="student in paginatedData"
                                    :key="student.id"
                                    :title="`${student.first_name} ${student.last_name}`"
                                    :is-open="openStudentId === student.id"
                                    @toggle="toggleDropdownStudent(student.id, $event)"
                                >
                                    <template #header-actions>
                                        <AppCheckbox
                                            v-if="
                                                attendanceValues[
                                                    student.student_id + '_' + student.lesson_id
                                                ]
                                            "
                                            :id="`restorative-mobile-${student.student_id}-${student.lesson_id}`"
                                            class="restorative-checkbox if-center attendance-selection-check attendance-selection-check--mobile"
                                            :model-value="
                                                attendanceValues[
                                                    student.student_id + '_' + student.lesson_id
                                                ].restorative === '1'
                                            "
                                            aria-label="Отметить восстановительное занятие"
                                            stroke-color="var(--interactive-color)"
                                            @update:model-value="
                                                (value) =>
                                                    (attendanceValues[
                                                        student.student_id + '_' + student.lesson_id
                                                    ].restorative = value ? '1' : '0')
                                            "
                                            @click.stop
                                        />
                                    </template>
                                    <div class="f fdc g12 w-100">
                                        <div class="f fdc g6 w-100">
                                            <span class="mobile-field-label">Группа</span>
                                            <span>{{ getGroupName(student.groupId) }}</span>
                                        </div>
                                        <div class="f fdc g6 w-100">
                                            <span class="mobile-field-label">Дата</span>
                                            <strong>{{ formattedDate(student.lessonDate) }}</strong>
                                        </div>
                                    </div>
                                </AppMobileListItem>
                            </StaffDirectoryMobileList>

                        </AppForm>
                        <AppEmptyState
                            v-else-if="!isRestorativeLoading"
                            icon="calendar"
                            title="Восстановительных занятий нет!"
                            class="empty__message h-100 w-100 u__s"
                        />
                    </div>
                </div>
            </div>
        </div>

        <teleport
            v-if="isFloatingActionsReady && !isRestorativeLoading && mergedAttendance.length > 0"
            :to="floatingActionsTarget"
        >
            <AppButton
                v-if="sortColumn || searchQuery"
                class="floating-action-btn floating-action-btn--danger f faic fjcc pointer"
                aria-label="Сбросить фильтры"
                hint-u="Сбросить фильтры"
                @click="resetFilters"
            >
                <AppIcon name="reset-icon" size="24" color="var(--white)" />
            </AppButton>
            <AppButton
                class="floating-action-btn f faic fjcc pointer"
                aria-label='Проставить всем "Да"'
                hint-u='Проставить всем "Да"'
                @click="setAllRestorativeYes"
            >
                <AppIcon name="check-double" size="24" color="var(--white)" />
            </AppButton>
            <AppButton
                class="floating-action-btn floating-action-btn--success f faic fjcc pointer"
                aria-label="Сохранить"
                hint-u="Сохранить"
                @click="confirmSubmitRestorative"
            >
                <AppIcon name="check" size="24" color="var(--white)" />
            </AppButton>
        </teleport>
        <teleport
            v-if="isFloatingActionsReady && totalPages > 1"
            :to="floatingPaginationTarget"
        >
            <AppPagination
                v-model:current-page="currentPage"
                :total-pages="totalPages"
                floating
            />
        </teleport>
    </StaffDirectoryShell>
</template>
<style scoped>
.table__attendance {
    height: 100%;
    min-height: 0;
    min-width: 0;
    width: 100%;
}
.restorative-table {
    min-height: 240px;
    max-height: 100%;
}
.restorative-table .is-muted {
    color: var(--text-secondary);
}
.restorative-checkbox {
    width: 100%;
    justify-content: center;
}
.group {
    color: var(--text-primary);
}

@media (max-width: 1040px) {
    .restorative-table {
        display: none !important;
    }

    .attendance__mobile .mobile-field-label {
        color: var(--interactive-color) !important;
        font-size: var(--font-size-13);
        font-weight: 600;
    }
}
</style>
