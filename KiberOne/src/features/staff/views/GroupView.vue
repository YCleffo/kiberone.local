<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import AppActionSelect from '@/shared/ui/forms/choices/AppActionSelect.vue'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import GroupForm from '@/features/staff/forms/GroupForm.vue'
import StudentForm from '@/features/student/forms/StudentForm.vue'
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
import { isAdminRole } from '@/features/auth/lib/roleLabels.js'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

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
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()

const initialQueryGroupId = Number(route.query.group)
const groupSearchQuery = ref('')
const studentSearchQuery = ref('')
const groupSortKey = ref('')
const groupSortDirection = ref('asc')
const studentSortKey = ref('')
const studentSortDirection = ref('asc')
const sortCollator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })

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
const compareSortValues = (left, right, direction) => {
    const factor = direction === 'desc' ? -1 : 1
    if (typeof left === 'number' && typeof right === 'number') return (left - right) * factor
    return sortCollator.compare(String(left ?? ''), String(right ?? '')) * factor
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

const normalizeQuery = (value) =>
    String(value || '')
        .toLowerCase()
        .replace(/ё/g, 'е')
        .trim()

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
                return Number(studentDirectoryStore.groupStudentCounts[group.id] || 0)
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

const selectedGroup = computed(() => {
    return (
        groupsStore.groups.find((group) => Number(group.id) === Number(selectedGroupId.value)) ||
        null
    )
})

const selectedGroupStudents = computed(() => {
    if (!selectedGroup.value) return []
    return studentDirectoryStore.students.filter(
        (student) => Number(student.current_membership?.group_id) === Number(selectedGroup.value.id)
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

        const isPresent = record.status === 'present' || Number(record.present) === 1
        const isAbsent = record.status === 'absent' || Number(record.absent) === 1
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
const {
    bulkAction,
    bulkTargetGroupId,
    selectedStudentCount,
    bulkActionOptions,
    bulkGroupOptions,
    shouldShowBulkGroupPicker,
    canApplyBulkAction,
    resetBulkControls,
    clearSelectedStudents,
    applyBulkAction
} = useStudentBulkActions({
    selection: studentSelection,
    excludeGroupId: selectedGroupId,
    actionOptions: DEFAULT_BULK_ACTION_OPTIONS
})

const groupStats = computed(() => {
    const selectedModules = selectedGroup.value ? (selectedGroup.value.module_count ?? 0) : 0
    return [
        { label: 'Группы', value: groupsStore.groups.length },
        { label: 'Ученики', value: studentDirectoryStore.groupAllStudentCounts },
        { label: 'Модули', value: modulesStore.modules.length },
        {
            label: 'В группе',
            value: selectedGroupStudents.value.length,
            hint: selectedModules ? `Модулей: ${selectedModules}` : 'Модулей нет'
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
</script>

<template>
    <StaffDirectoryShell
        class="group groups-page"
        :class="{ full__screen: modalStore.isFullScreen === true }"
    >
        <Teleport
            v-if="isFloatingActionsReady && canManageGroups && !selectedGroupId"
            :to="floatingActionsTarget"
        >
            <AppButton
                class="floating-action-btn add-group-btn"
                @click="openAddGroupForm"
                aria-label="Добавить группу"
                hint-u="Добавить группу"
            >
                <AppIcon name="user-add" size="24" color="var(--white)" />
            </AppButton>
        </Teleport>

        <Teleport
            v-if="isFloatingActionsReady && selectedGroupId && paginatedStudents.length > 0"
            :to="floatingActionsTarget"
        >
            <AppButton
                class="floating-action-btn d__none__up__1040 f faic fjcc pointer"
                :class="{
                    'floating-action-btn--success':
                        selectedStudentCount > 0 && studentSelection.isAllSelected.value
                }"
                :aria-label="
                    studentSelection.isAllSelected.value ? 'Снять выделение' : 'Выбрать всех'
                "
                :hint-u="studentSelection.isAllSelected.value ? 'Снять выделение' : 'Выбрать всех'"
                @click="toggleAllVisibleStudents"
            >
                <AppIcon
                    :name="studentSelection.isAllSelected.value ? 'reset-icon' : 'check-double'"
                    size="24"
                    color="var(--white)"
                />
            </AppButton>
        </Teleport>

        <div
            class="groups-content f fdc g24 h-100"
            :class="[
                { width__auto: isMenuOpenRight },
                { width__auto: isMenuOpenLeft },
                { height__on__time: isHeadersControls },
                { full__screen: modalStore.isFullScreen }
            ]"
        >
            <AppStatSummaryGrid :items="groupStats" class="groups-stats" />

            <div class="groups-workspace" :class="{ 'is-detail-open': selectedGroup }">
                <section v-if="!selectedGroup" class="groups-directory-panel f fdc g12">
                    <StaffDirectoryToolbar
                        v-model="groupSearchQuery"
                        input-id="groups-search"
                        aria-label="Поиск групп"
                        placeholder="Поиск группы..."
                        class="admin-toolbar"
                    />

                    <AppCard
                        variant="panel"
                        padding="sm"
                        scrollable
                        class="groups-list-panel max__height__scroll scrollbar"
                        :empty="filteredGroups.length === 0"
                        empty-icon="search"
                        :empty-title="
                            groupSearchQuery ? 'Группы не найдены' : 'Список групп пока пуст'
                        "
                        :empty-description="
                            groupSearchQuery
                                ? 'Попробуйте изменить поисковый запрос'
                                : canManageGroups
                                  ? 'Создайте первую группу для распределения учеников'
                                  : 'За вами пока не закреплено групп'
                        "
                    >
                        <div class="groups-list-header">
                            <span
                                class="sort-th"
                                :class="{ 'is-active': groupSortKey === 'name' }"
                                @click="toggleGroupSort('name')"
                            >
                                Группа
                                <small class="sort-mark">{{
                                    groupSortKey === 'name'
                                        ? groupSortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}</small>
                            </span>
                            <span
                                class="sort-th"
                                :class="{ 'is-active': groupSortKey === 'day' }"
                                @click="toggleGroupSort('day')"
                            >
                                День
                                <small class="sort-mark">{{
                                    groupSortKey === 'day'
                                        ? groupSortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}</small>
                            </span>
                            <span
                                class="sort-th"
                                :class="{ 'is-active': groupSortKey === 'time' }"
                                @click="toggleGroupSort('time')"
                            >
                                Время
                                <small class="sort-mark">{{
                                    groupSortKey === 'time'
                                        ? groupSortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}</small>
                            </span>
                            <span
                                class="sort-th"
                                :class="{ 'is-active': groupSortKey === 'students' }"
                                @click="toggleGroupSort('students')"
                            >
                                Ученики
                                <small class="sort-mark">{{
                                    groupSortKey === 'students'
                                        ? groupSortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}</small>
                            </span>
                            <span
                                class="sort-th"
                                :class="{ 'is-active': groupSortKey === 'modules' }"
                                @click="toggleGroupSort('modules')"
                            >
                                Модули
                                <small class="sort-mark">{{
                                    groupSortKey === 'modules'
                                        ? groupSortDirection === 'asc'
                                            ? '▲'
                                            : '▼'
                                        : '↕'
                                }}</small>
                            </span>
                            <span>Действия</span>
                        </div>

                        <div
                            v-for="group in filteredGroups"
                            :key="group.id"
                            class="group-row-card"
                            :class="{ active: Number(selectedGroupId) === Number(group.id) }"
                            role="button"
                            tabindex="0"
                            @click="selectGroup(group)"
                            @keydown.enter.self="selectGroup(group)"
                            @keydown.space.self.prevent="selectGroup(group)"
                        >
                            <span class="group-row-main f fdc g4">
                                <strong>{{ group.name }}</strong>
                                <small>ID: {{ group.id }}</small>
                            </span>
                            <span class="group-row-meta f faic g12">
                                <span>{{ group.day || '-' }}</span>
                                <span>{{ group.time || '-' }}</span>
                                <span>{{
                                    studentDirectoryStore.groupStudentCounts[group.id] || 0
                                }}</span>
                                <span>{{ group.module_count ?? 0 }}</span>
                            </span>
                            <span class="group-row-actions f faic fjcc g6">
                                <AppButton
                                    class="action-btn open-btn f faic fjcc"
                                    title="Открыть"
                                    @click.stop="selectGroup(group)"
                                >
                                    <AppIcon name="eye" size="18" color="var(--white)" />
                                </AppButton>
                                <AppButton
                                    v-if="canManageGroups"
                                    class="action-btn edit-btn f faic fjcc"
                                    title="Редактировать"
                                    @click.stop="openEditGroupForm(group)"
                                >
                                    <AppIcon name="edit" size="18" color="var(--white)" />
                                </AppButton>
                                <AppButton
                                    v-if="canManageGroups"
                                    class="action-btn reset-btn f faic fjcc"
                                    title="Удалить"
                                    @click.stop="removeGroup(group)"
                                >
                                    <AppIcon name="trash" size="18" color="var(--white)" />
                                </AppButton>
                            </span>
                        </div>
                    </AppCard>
                </section>

                <section v-else class="groups-students-panel f fdc g12">
                    <div class="selected-group-heading f fjcsb faic g12">
                        <div class="selected-group-title f faic g12 min-w-0">
                            <AppButton
                                class="btn-back-group f faic fjcc pointer"
                                title="Назад к группам"
                                @click="closeGroup"
                            >
                                <AppIcon name="arrow-down" size="22" color="currentColor" />
                            </AppButton>
                            <div class="f fdc g4 min-w-0">
                                <strong class="text-truncate">{{ selectedGroup.name }}</strong>
                                <span class="selected-group-schedule"
                                    >{{ selectedGroup.day || '-' }} ·
                                    {{ selectedGroup.time || '-' }}</span
                                >
                                <span class="selected-group-count"
                                    >{{ selectedGroupStudents.length }} учеников</span
                                >
                            </div>
                        </div>
                        <div class="selected-group-actions f faic g6">
                            <AppBadge variant="default" class="group-badge"
                                >{{ selectedGroupStudents.length }} учеников
                            </AppBadge>
                            <AppButton
                                v-if="canManageGroups"
                                class="action-btn edit-btn f faic fjcc"
                                title="Редактировать группу"
                                @click="openEditGroupForm(selectedGroup)"
                            >
                                <AppIcon name="edit" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                v-if="canManageGroups"
                                class="action-btn reset-btn f faic fjcc"
                                title="Удалить группу"
                                @click="removeGroup(selectedGroup)"
                            >
                                <AppIcon name="trash" size="18" color="var(--white)" />
                            </AppButton>
                        </div>
                    </div>

                    <StaffDirectoryToolbar
                        v-model="studentSearchQuery"
                        input-id="group-students-search"
                        aria-label="Поиск учеников группы"
                        placeholder="Поиск ученика..."
                        class="admin-toolbar"
                    />

                    <div
                        class="group-bulk-toolbar f faic fjcsb g12"
                        :class="{ 'is-mobile-active': selectedStudentCount > 0 }"
                    >
                        <label class="bulk-check f faic g6 pointer" @click.stop>
                            <AppCheckbox
                                :model-value="studentSelection.isAllSelected.value"
                                id="group-students-select-all"
                                :disabled="paginatedStudents.length === 0"
                                aria-label="Выбрать всех учеников группы"
                                stroke-color="var(--main-color)"
                                @update:model-value="toggleAllVisibleStudents"
                            />
                            <strong>{{
                                selectedStudentCount
                                    ? `Выбрано: ${selectedStudentCount}`
                                    : 'Выбрать всех'
                            }}</strong>
                        </label>

                        <div class="group-bulk-actions f faic g6">
                            <AppActionSelect
                                v-model="bulkAction"
                                :options="bulkActionOptions"
                                user-id="group-bulk-action"
                                label="Сначала выберите действие"
                                class="group-bulk-select"
                            />
                            <AppActionSelect
                                v-if="shouldShowBulkGroupPicker"
                                v-model="bulkTargetGroupId"
                                :options="bulkGroupOptions"
                                user-id="group-bulk-group"
                                label="Выберите группу"
                                class="group-bulk-select"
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

                    <div class="students-list-panel max__height__scroll scrollbar">
                        <div
                            v-if="paginatedStudents.length > 0"
                            class="group-students-list f fdc g12"
                        >
                            <div class="group-students-header">
                                <span />
                                <span
                                    class="sort-th"
                                    :class="{ 'is-active': studentSortKey === 'name' }"
                                    @click="toggleStudentSort('name')"
                                >
                                    Ученик
                                    <small class="sort-mark">{{
                                        studentSortKey === 'name'
                                            ? studentSortDirection === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}</small>
                                </span>
                                <span
                                    class="sort-th"
                                    :class="{ 'is-active': studentSortKey === 'birthdate' }"
                                    @click="toggleStudentSort('birthdate')"
                                >
                                    ДР
                                    <small class="sort-mark">{{
                                        studentSortKey === 'birthdate'
                                            ? studentSortDirection === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}</small>
                                </span>
                                <span
                                    class="sort-th"
                                    :class="{ 'is-active': studentSortKey === 'present' }"
                                    @click="toggleStudentSort('present')"
                                >
                                    Был
                                    <small class="sort-mark">{{
                                        studentSortKey === 'present'
                                            ? studentSortDirection === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}</small>
                                </span>
                                <span
                                    class="sort-th"
                                    :class="{ 'is-active': studentSortKey === 'absent' }"
                                    @click="toggleStudentSort('absent')"
                                >
                                    Не был
                                    <small class="sort-mark">{{
                                        studentSortKey === 'absent'
                                            ? studentSortDirection === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}</small>
                                </span>
                                <span
                                    class="sort-th"
                                    :class="{ 'is-active': studentSortKey === 'cyberon' }"
                                    @click="toggleStudentSort('cyberon')"
                                >
                                    Кибероны
                                    <small class="sort-mark">{{
                                        studentSortKey === 'cyberon'
                                            ? studentSortDirection === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}</small>
                                </span>
                                <span
                                    class="sort-th"
                                    :class="{ 'is-active': studentSortKey === 'status' }"
                                    @click="toggleStudentSort('status')"
                                >
                                    Статус
                                    <small class="sort-mark">{{
                                        studentSortKey === 'status'
                                            ? studentSortDirection === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}</small>
                                </span>
                                <span>Действия</span>
                            </div>

                            <div
                                v-for="student in paginatedStudents"
                                :key="student.id"
                                class="student-row-card"
                                :class="{ selected: studentSelection.isSelected(student) }"
                            >
                                <label
                                    class="student-select-cell bulk-check f faic fjcc pointer"
                                    @click.stop
                                >
                                    <AppCheckbox
                                        :model-value="studentSelection.isSelected(student)"
                                        :id="`group-student-${student.id}`"
                                        :aria-label="`Выбрать ученика ${getStudentName(student)}`"
                                        stroke-color="var(--main-color)"
                                        @update:model-value="toggleStudentSelection(student)"
                                    />
                                </label>
                                <span class="student-row-main f fdc min-w-0">
                                    <strong class="text-truncate">{{
                                        getStudentName(student)
                                    }}</strong>
                                    <small>ID: {{ student.id }}</small>
                                </span>
                                <span class="student-row-meta f faic g12">
                                    <span>{{ formattedDate(student.birthdate) }}</span>
                                    <span>{{ student.present }}</span>
                                    <span>{{ student.absent }}</span>
                                    <span>{{ student.cyberon }}</span>
                                    <span>{{ student.status || 'Нет' }}</span>
                                </span>
                                <span class="student-row-actions f faic fjcc">
                                    <AppButton
                                        class="action-btn edit-btn f faic fjcc"
                                        title="Редактировать"
                                        @click="openChangeStudent(student)"
                                    >
                                        <AppIcon name="edit" size="18" color="var(--white)" />
                                    </AppButton>
                                </span>
                            </div>
                        </div>

                        <AppEmptyState
                            v-else
                            icon="group"
                            title="В этой группе пока нет учеников"
                            description="Добавьте учеников или отредактируйте состав группы"
                            class="admin-state"
                        />
                    </div>

                    <AppPagination v-model:current-page="currentPage" :total-pages="totalPages" />
                </section>
            </div>
        </div>
    </StaffDirectoryShell>
</template>
<style scoped>
.groups-page {
    color: var(--blue__white);
    height: 100%;
}

.groups-content {
    height: 100%;
    min-height: 0;
}

.groups-content.height__on__time {
    height: 100%;
    min-height: 0;
}

.groups-workspace {
    min-height: 0;
    height: 100%;
}

.groups-directory-panel,
.groups-students-panel {
    min-height: 0;
    height: 100%;
}

.sort-th {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    min-width: 0;
    cursor: pointer;
    user-select: none;
    transition: color var(--app-transition-speed) var(--motion-ease-standard);
}

.sort-th:hover,
.sort-th.is-active {
    color: var(--blue__white);
}

.sort-mark {
    flex: 0 0 auto;
    font-size: 8px;
    line-height: 1;
    opacity: 0.45;
}

.sort-th.is-active .sort-mark {
    opacity: 1;
}

.admin-toolbar,
.selected-group-heading,
.groups-list-panel,
.students-list-panel {
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.admin-toolbar {
    padding: var(--padding-12);
}

.selected-group-heading {
    min-height: 68px;
    padding: var(--padding-12) var(--padding-12);
}

.selected-group-title {
    flex: 1 1 auto;
}

.selected-group-heading strong {
    font-size: 18px;
}

.selected-group-heading span:not(.group-badge) {
    font-size: 13px;
    opacity: 0.7;
}

.search-input-container {
    min-width: 0;
}

.search-input-container svg {
    margin-right: 6px;
}

.groups-list-panel,
.students-list-panel {
    min-height: 0;
    height: 100%;
    padding: var(--padding-12);
}

.groups-list-header,
.group-row-card {
    display: grid;
    grid-template-columns: minmax(260px, 1fr) 110px 110px 110px 110px 140px;
    gap: var(--gap-12);
    align-items: center;
}

.group-students-header,
.student-row-card {
    display: grid;
    grid-template-columns:
        40px minmax(180px, 1.4fr) minmax(150px, 1fr) 64px 74px 84px minmax(90px, 0.7fr)
        62px;
    gap: var(--gap-12);
    align-items: center;
}

.group-row-meta,
.student-row-meta {
    display: contents;
}

.group-row-card,
.student-row-card {
    width: 100%;
    min-height: 70px;
    margin-bottom: 10px;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--transparent__gray);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
    text-align: left;
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.group-row-card {
    cursor: pointer;
}

.group-row-card.active {
    background-color: var(--interactive-color);
    color: var(--white);
    box-shadow: 0 0 0 1px var(--main-color) inset;
}

.student-row-card.selected {
    background-color: var(--main-color-mutted-1);
    box-shadow: 0 0 0 2px var(--main-color-mutted-3) inset;
}

.group-bulk-toolbar {
    flex-shrink: 0;
    padding: var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.bulk-check {
    flex: 0 0 auto;
    color: var(--blue__white);
    font-size: 14px;
    line-height: 1;
}

.bulk-check input {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

.bulk-check span {
    width: 22px;
    height: 22px;
    flex: 0 0 22px;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
    background-color: var(--surface-primary);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.bulk-check input:checked + span {
    background-color: var(--interactive-color);
}

.bulk-check input:checked + span::after {
    width: 10px;
    height: 6px;
    display: block;
    content: '';
    transform: rotate(-45deg) translateY(-1px);
    box-shadow:
        inset 2px 0 0 var(--white),
        inset 0 -2px 0 var(--white);
}

.bulk-check input:disabled + span {
    opacity: 0.45;
}

.group-bulk-actions {
    flex-wrap: wrap;
    justify-content: flex-end;
}

.group-students-header > span:nth-child(4),
.group-students-header > span:nth-child(5),
.group-students-header > span:nth-child(6),
.student-row-card > span:nth-child(4),
.student-row-card > span:nth-child(5),
.student-row-card > span:nth-child(6) {
    text-align: right;
}

.student-select-cell {
    width: 100%;
}

.btn-back-group {
    flex: 0 0 auto;
    width: 42px;
    height: 42px;
    border-radius: var(--border-radius-30);
    background-color: var(--transparent__gray);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        color var(--motion-duration-standard) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.btn-back-group svg {
    transform: rotate(90deg);
}

.btn-back-group:hover {
    background-color: var(--interactive-color);
    color: var(--white);
}

.selected-group-actions {
    flex: 0 0 auto;
}

.group-row-main,
.student-row-card > span:first-child {
    min-width: 0;
}

.group-row-main strong,
.student-row-card strong {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.group-row-main small,
.student-row-card small {
    opacity: 0.62;
}

.group-badge {
    background-color: var(--interactive-color);
    color: var(--white);
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-20);
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.group-row-card.active .group-badge {
    background-color: var(--surface-raised);
    color: var(--interactive-color);
}

.admin-state {
    min-height: 220px;
    height: 100%;
    color: var(--blue__white);
    opacity: 0.82;
    text-align: center;
}

.pagination-container {
    flex-shrink: 0;
}

@media all and (max-width: 1240px) {
    .groups-workspace {
        overflow-y: auto;
        padding-bottom: var(--padding-24);
    }

    .groups-list-panel,
    .students-list-panel {
        max-height: none;
        overflow: visible;
    }
}

@media all and (max-width: 768px) {
    .groups-content {
        height: 100%;
        min-height: 0;
    }

    .groups-content.height__on__time {
        height: 100%;
        min-height: 0;
    }

    .admin-summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .groups-stats {
        display: none !important;
    }

    .admin-toolbar {
        flex-direction: column;
        align-items: stretch;
    }

    .groups-add-inline {
        width: 100%;
    }

    .groups-list-header,
    .group-students-header {
        display: none;
    }

    .groups-content {
        gap: var(--gap-6) !important;
    }

    .groups-workspace {
        padding-bottom: 84px;
    }

    .admin-toolbar,
    .groups-list-panel,
    .students-list-panel,
    .selected-group-heading,
    .group-bulk-toolbar {
        border-radius: 0;
        padding: 0;
        background-color: var(--transparent);
        box-shadow: none;
    }

    .admin-toolbar {
        gap: var(--gap-6);
    }

    .groups-add-inline {
        height: 40px !important;
        font-size: 14px;
        border-radius: var(--border-radius-12) !important;
    }

    .selected-group-heading {
        min-height: 0;
        padding: 0;
        background-color: var(--transparent);
        border-radius: 0;
        box-shadow: none;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: var(--gap-6);
    }

    .selected-group-title {
        flex: 1 1 auto;
        min-width: 0;
        gap: var(--gap-6);
    }

    .selected-group-heading strong {
        font-size: 14px;
    }

    .selected-group-schedule,
    .selected-group-actions .group-badge {
        display: none;
    }

    .selected-group-count {
        display: block;
        font-size: 11px;
        opacity: 0.8;
    }

    .selected-group-actions {
        gap: 4px;
    }

    .group-row-card,
    .student-row-card {
        display: flex;
        align-items: center;
        gap: 8px;
        width: 100%;
        min-height: 0;
        margin-bottom: 4px;
        padding: 5px 4px;
        border-radius: 0;
        background-color: var(--transparent);
        box-shadow: none;
        font-size: 14px;
        line-height: 1.15;
    }

    .group-row-card.active {
        background-color: var(--interactive-color);
        color: var(--white);
        border-radius: var(--border-radius-12);
    }

    .group-row-card {
        padding: 5px 8px;
        margin-bottom: 4px;
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-12);
        box-shadow: inset 0 0 0 2px var(--blue__white-mutted-2);
    }

    .group-row-card.active {
        background-color: var(--interactive-color);
        color: var(--white);
        box-shadow: inset 0 0 0 2px var(--main-color);
    }

    .group-row-card.active .group-row-meta {
        color: var(--white);
    }

    .student-row-card {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 5px 8px;
        margin-bottom: 4px;
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-12);
        box-shadow: inset 0 0 0 2px var(--blue__white-mutted-2);
    }

    .student-row-card.selected {
        background-color: var(--main-color-mutted-1);
        box-shadow: inset 0 0 0 2px var(--main-color-mutted-3);
    }

    .student-row-main {
        max-width: none;
        flex: 1 1 auto;
    }

    .student-row-meta {
        display: none !important;
    }

    .student-row-card {
        justify-content: space-between;
    }

    .student-row-actions {
        margin-left: auto;
    }

    .group-row-main,
    .student-row-main {
        flex: 0 1 auto;
        min-width: 0;
        max-width: 45%;
        flex-direction: row !important;
        align-items: center;
        gap: 4px;
    }

    .group-row-main strong,
    .student-row-main strong {
        font-size: 14px;
    }

    .group-row-main small,
    .student-row-main small {
        display: none;
    }

    .group-row-meta,
    .student-row-meta {
        display: flex;
        flex: 1 1 auto;
        justify-content: flex-end;
        flex-wrap: nowrap;
        overflow: hidden;
        white-space: nowrap;
        gap: 6px;
        font-size: 12px;
        opacity: 0.85;
    }

    .group-row-meta > span:nth-child(1),
    .group-row-meta > span:nth-child(2),
    .student-row-meta > span:nth-child(1) {
        display: none;
    }

    .group-row-meta > span:nth-child(3)::after {
        content: ' уч.';
    }

    .group-row-meta > span:nth-child(4)::after {
        content: ' мод.';
    }

    .student-row-meta {
        flex: 1 1 auto;
        justify-content: flex-start;
        flex-wrap: wrap;
        white-space: normal;
        overflow: visible;
        gap: 2px 8px;
        font-size: 11px;
    }

    .student-row-meta > span:nth-child(2)::before {
        content: 'Был: ';
    }

    .student-row-meta > span:nth-child(3)::before {
        content: 'Не был: ';
    }

    .student-row-meta > span:nth-child(4)::before {
        content: 'Кибероны: ';
    }

    .student-row-meta > span:nth-child(5)::before {
        content: 'Статус: ';
    }

    .group-row-actions,
    .student-row-actions {
        flex: 0 0 auto;
        gap: 4px;
        grid-area: auto;
        justify-self: auto;
    }

    .group-students-list {
        gap: 0;
    }

    .student-select-cell {
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
        grid-area: auto;
        justify-content: center;
        display: inline-flex;
        align-items: center;
    }

    .student-select-cell :deep(.checkbox-wrapper) {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        margin: 0;
    }

    .student-select-cell :deep(.checkbox-container),
    .student-select-cell :deep(.checkbox-container svg) {
        width: 16px;
        height: 16px;
    }

    .group-row-actions .action-btn,
    .student-row-actions .action-btn,
    .selected-group-actions .action-btn,
    .btn-back-group {
        width: 34px !important;
        height: 34px !important;
        min-width: 34px !important;
        padding: 0 !important;
        border-radius: var(--border-radius-50) !important;
    }

    .group-row-actions .action-btn svg,
    .student-row-actions .action-btn svg {
        width: 18px;
        height: 18px;
    }

    .group-bulk-toolbar {
        display: none;
        align-items: stretch;
        flex-direction: column;
        gap: var(--gap-6);
    }

    .group-bulk-toolbar.is-mobile-active {
        display: flex;
    }

    .group-bulk-toolbar .bulk-check {
        display: none;
    }

    .group-bulk-actions {
        align-items: center;
        flex-direction: row;
        flex-wrap: wrap;
        justify-content: flex-start;
        gap: var(--gap-6);
    }

    .group-bulk-select {
        flex: 1 1 160px;
        width: auto;
        min-width: 0;
    }

    .group-bulk-actions .btn {
        flex: 0 0 auto;
        width: auto;
        height: 36px !important;
        padding: 0 var(--padding-10) !important;
        font-size: 12px;
    }

    .selected-group-heading,
    .selected-group-actions {
        flex-wrap: wrap;
    }

    .selected-group-actions {
        justify-content: flex-end;
    }
}
</style>
