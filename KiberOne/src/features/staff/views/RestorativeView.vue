<script setup>
import { ref, onMounted, computed, onBeforeUnmount, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import StaffDirectoryTable from '@/features/staff/components/directory/StaffDirectoryTable.vue'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import { usePagedData } from '@/shared/lib/composables/usePagination.js'
import { scrollDropdownIntoView } from '@/shared/ui/navigation/lib/dropdownScroll.js'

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
const successModalStore = useSuccessModalStore()
const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)

const mergedAttendance = computed(() => {
    if (!attendanceStore.attendance || !Array.isArray(attendanceStore.attendance)) {
        return []
    }

    return attendanceStore.attendance
        .filter((record) => record && record.status === 'absent' && !record.restorative)
        .map((record) => {
            const student =
                studentDirectoryStore.students.find((s) => Number(s.id) === Number(record.student_id)) || {}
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

const columnHeaders = ref([
    { label: '№', key: null },
    { label: 'Фамилия Имя', key: 'name' },
    { label: 'Группа', key: 'group' },
    { label: 'Дата', key: 'date' },
    { label: 'Восстановительное', key: null }
])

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
        Object.entries(attendanceValues.value).filter(([, record]) => !savedIds.has(Number(record.id)))
    )
    successModalStore.opensuccessModal('Восстановительные сохранены', `Сохранено: ${savedIds.size}`)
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
    } finally {
        isRestorativeLoading.value = false
    }
})
</script>
<template>
    <StaffDirectoryShell class="group attendance__page h-100">
        <div class="scroll h-100">
            <div class="max__height__scroll__container h-100 f fdc g24">
                <div class="f fdc g24 h-100 m__g__6 m_t_6 attendance__container">
                    <div class="table__attendance f fdc g24 m__g__6 h-100" :class="[
                        { width__auto: isMenuOpenRight },
                        { width__auto: isMenuOpenLeft },
                        { height__on__time: isHeadersControls },
                        { full__screen: modalStore.isFullScreen === true }
                    ]">
                        <AppLoading v-if="isRestorativeLoading" text="Загрузка восстановительных"
                            class="attendance-loader fdc" />
                        <StaffDirectoryToolbar v-else-if="mergedAttendance.length > 0" v-model="searchQuery"
                            input-id="restorative-search" aria-label="Поиск восстановительных занятий"
                            placeholder="Поиск по фамилии, имени или группе" class="mobile__vertical__gap__540" />
                        <form v-if="!isRestorativeLoading && mergedAttendance.length > 0"
                            @submit.prevent="confirmSubmitRestorative" class="f fdc g24 table__attendance__form">
                            <StaffDirectoryTable class="table__grid max__height__scroll scroll" ref="tableGrid">
                                <div class="table__grid__row">
                                    <div class="table__grid__cell f g6 sortable" :class="[{ pointer: header.key }]"
                                        v-for="(header, index) in columnHeaders" :key="'header-' + index"
                                        @click="sortByColumn(header.key)">
                                        {{ header.label }}
                                        <transition name="scale-0">
                                            <span v-if="sortColumn === header.key">
                                                {{ sortDirection === 'asc' ? '▲' : '▼' }}
                                            </span>
                                        </transition>
                                    </div>
                                </div>
                                <div class="table__grid__row" v-for="(student, index) in paginatedData"
                                    :key="student.id">
                                    <div class="table__grid__cell" :class="[
                                        { non__active: student.studentStatus === 'Неактивный' },
                                        { non__active: !student.studentStatus }
                                    ]">
                                        {{
                                            isPaginationEnabled
                                                ? (currentPage - 1) * itemsPerPage + index + 1
                                                : index + 1
                                        }}
                                    </div>
                                    <div class="table__grid__cell" :class="[
                                        { non__active: student.studentStatus === 'Неактивный' },
                                        { non__active: !student.studentStatus }
                                    ]">
                                        {{ student.first_name + ' ' + student.last_name }}
                                    </div>
                                    <div class="table__grid__cell">
                                        {{ getGroupName(student.groupId) }}
                                    </div>
                                    <div class="table__grid__cell">
                                        {{ formattedDate(student.lessonDate) }}
                                    </div>
                                    <div class="table__grid__cell">
                                        <div class="f g12 w-100 checkbox__check">
                                            <AppCheckbox v-if="
                                                attendanceValues[
                                                student.student_id +
                                                '_' +
                                                student.lesson_id
                                                ]
                                            " :id="`restorative-desktop-${student.student_id}-${student.lesson_id}`"
                                                class="restorative-checkbox if-center" :model-value="attendanceValues[
                                                    student.student_id +
                                                    '_' +
                                                    student.lesson_id
                                                ].restorative === '1'
                                                    " aria-label="Отметить восстановительное занятие"
                                                stroke-color="var(--main-color)" @update:model-value="
                                                    (value) =>
                                                    (attendanceValues[
                                                        student.student_id +
                                                        '_' +
                                                        student.lesson_id
                                                    ].restorative = value ? '1' : '0')
                                                " />
                                        </div>
                                    </div>
                                </div>
                            </StaffDirectoryTable>
                            <StaffDirectoryMobileList class="attendance__modile scroll" ref="mobileCont">
                                <div class="mobile__group__dropdown" v-for="(student, index) in paginatedData"
                                    :key="student.id">
                                    <div :class="[
                                        'dropdown',
                                        openStudentId === student.id
                                            ? 'dropdown__open'
                                            : 'dropdown__close'
                                    ]">
                                        <span @click="toggleDropdownStudent(student.id, $event)"
                                            class="dropdown__button w-100 h-44 f faic fjcsb">
                                            <div class="f fjcsb g12">
                                                <span>{{
                                                    isPaginationEnabled
                                                        ? (currentPage - 1) * itemsPerPage +
                                                        index +
                                                        1
                                                        : index + 1
                                                }}.
                                                    {{
                                                        student.first_name + ' ' + student.last_name
                                                    }}</span>
                                                <span>
                                                    {{ getGroupName(student.groupId) }}
                                                </span>
                                            </div>
                                            <AppIcon name="arrow-down" color="var(--blue__white)" />
                                        </span>
                                        <div v-if="openStudentId === student.id" class="dropdown__menu f fdc g6 scroll">
                                            <hr />
                                            <div class="f fdc fjcsb faic dropdown__menu__cont">
                                                <div class="f fdc fjcsb faics dropdown__menu__iteam w-100 g12">
                                                    <span>Восстановительное</span>
                                                    <AppButton variant="primary" size="sm">
                                                        {{ formattedDate(student.lessonDate) }}
                                                    </AppButton>
                                                </div>
                                                <div class="f fdc fjcsb faics dropdown__menu__iteam w-100 g12">
                                                    <span>Восстановительное</span>
                                                    <div class="f g12 w-100 checkbox__check">
                                                        <div class="w-100">
                                                            <AppCheckbox v-if="
                                                                attendanceValues[
                                                                student.student_id +
                                                                '_' +
                                                                student.lesson_id
                                                                ]
                                                            " :id="`restorative-mobile-${student.student_id}-${student.lesson_id}`"
                                                                class="restorative-checkbox if-center" :model-value="attendanceValues[
                                                                    student.student_id +
                                                                    '_' +
                                                                    student.lesson_id
                                                                ].restorative === '1'
                                                                    " aria-label="Отметить восстановительное занятие"
                                                                stroke-color="var(--main-color)" @update:model-value="
                                                                    (value) =>
                                                                    (attendanceValues[
                                                                        student.student_id +
                                                                        '_' +
                                                                        student.lesson_id
                                                                    ].restorative = value
                                                                            ? '1'
                                                                            : '0')
                                                                " />
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </StaffDirectoryMobileList>

                            <AppPagination v-model:current-page="currentPage" :total-pages="totalPages" />
                            <div class="f g12 faic fjcc">
                                <div class="f g12 faic fjcc fw w-100">
                                    <AppButton v-if="sortColumn || searchQuery" variant="danger"
                                        class="f-s-16 h-80 f-g-1" @click="resetFilters">
                                        Сбросить
                                    </AppButton>
                                    <AppButton variant="primary" class="f-s-16 h-80 f-g-1 sticky__bottom"
                                        @click="setAllRestorativeYes">
                                        Проставить всем "Да"
                                    </AppButton>
                                </div>
                                <AppButton type="submit" variant="primary"
                                    class="f-g-1 f-s-16 w-100 h-100 sticky__bottom">
                                    Сохранить
                                </AppButton>
                            </div>
                        </form>
                        <AppEmptyState v-else-if="!isRestorativeLoading" icon="calendar"
                            title="Восстановительных занятий нет!" class="empty__message h-100 w-100 u__s" />
                    </div>
                </div>
            </div>
        </div>
    </StaffDirectoryShell>
</template>
<style scoped>
.table__attendance.height__on__time {
    height: 100%;
    min-height: 0;
}

.scroll {
    border-radius: var(--border-radius-0);
}

.table__attendance {
    height: 100%;
    min-height: 0;
    min-width: 0;
    width: 100%;
}

.table__grid__row:nth-child(1) .table__grid__cell:nth-child(1) span,
.table__grid__row:nth-child(1) .table__grid__cell:nth-last-child(1) span {
    display: none;
}

.table__grid__row {
    grid-template-columns:
        minmax(44px, 56px) minmax(220px, 1.4fr) minmax(150px, 0.8fr) minmax(170px, 0.85fr) minmax(180px, 0.85fr);
    min-width: 100%;
}

.table__grid {
    width: 100%;
    overflow: auto;
}

.restorative-checkbox {
    width: 100%;
    justify-content: center;
}

.restorative-checkbox :deep(.checkbox-container) {
    width: 20px;
    height: 20px;
}

.restorative-checkbox :deep(.checkbox-container svg) {
    width: 20px;
    height: 20px;
}


.scroll__dropdown {
    overflow-y: auto;
    border-radius: var(--border-radius-30);
}

.width__auto {
    width: auto;
}

.group {
    color: var(--blue__white);
}

.dropdown__button {
    padding: 0 var(--padding-24);
}

.mobile__group__dropdown {
    display: none;
}

.dropdown__open .dropdown__button {
    box-shadow: none;
}

@media all and (max-width: 1440px) {
    .table__attendance.height__on__time {
        height: 100%;
        min-height: 0;
    }

    .table__attendance {
        height: 100%;
        min-height: 0;
    }
}

@media all and (max-width: 768px) {
    .scroll {
        overflow-y: auto;
        border-radius: var(--border-radius-30);
    }

    .table__attendance {
        height: 100%;
        min-height: 0;
    }

    .attendance__modile {
        max-height: 100%;
    }

    .max__height__scroll__container {
        height: 100%;
        min-height: 0;
    }

    .full__screen .height__on__time.attendance__modile {
        max-height: 100% !important;
        min-height: 0;
    }

    .table__attendance.height__on__time {
        height: 100%;
        min-height: 0;
    }

    .height__on__time .attendance__modile {
        max-height: 100% !important;
        min-height: 0;
    }

    .full__screen.height__on__time .attendance__modile {
        max-height: 100% !important;
        min-height: 0;
    }
}
</style>
