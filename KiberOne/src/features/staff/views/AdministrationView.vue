<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import StaffForm from '@/features/staff/forms/StaffForm.vue'
import ShowPasswordModal from '@/features/auth/components/ShowPasswordModal.vue'
import ActivityLogView from '@/features/staff/views/ActivityLogView.vue'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { formatLastVisit } from '@/shared/lib/dateHelpers.js'
import { getRoleLabel, isAdminRole, roleMapToDb } from '@/features/auth/lib/roleLabels.js'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'

const groupsStore = useGroupsStore()
const modalStore = useModalStore()
const chatStore = useChatStore()
const userStore = useUserStore()
const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const { getAvatarUrl } = useAvatarUrl()
const menuStore = useContextMenuStore()
const router = useRouter()
const route = useRoute()

const activeAdminTab = ref(route?.query?.tab === 'activity' ? 'activity' : 'staff')

const staffColumns = [
    { key: 'staff', label: 'Сотрудник', width: 'minmax(220px, 1.6fr)', sortable: true },
    { key: 'email', label: 'Эл. почта / логин', width: 'minmax(220px, 1.3fr)', sortable: true },
    { key: 'role', label: 'Роль', width: 'minmax(140px, 0.75fr)', sortable: true },
    { key: 'groups', label: 'Группы', width: 'minmax(190px, 1.15fr)', sortable: true },
    { key: 'last_visit', label: 'Последний визит', width: 'minmax(170px, 0.85fr)', sortable: true },
    { key: 'actions', label: '', width: '64px', align: 'center' }
]

const staffTableColumns = staffColumns.map((column) => column.width).join(' ')
const staffList = ref([])
const studentList = ref([])
const isLoading = ref(false)
const searchQuery = ref('')
const activeRoleFilter = ref('all')
const staffSortKey = ref('')
const staffSortDirection = ref('asc')
const failedAvatarIds = ref(new Set())
let presenceRefreshInterval = null
const ONLINE_PRESENCE_TTL_MS = 2 * 60 * 1000

const roleFilterOptions = [
    { value: 'all', label: 'Все' },
    { value: 'admin', label: 'Администраторы' },
    { value: 'tutor', label: 'Тьюторы' },
    { value: 'assistant', label: 'Помощники' }
]

const onAdminTabChange = (val) => {
    activeAdminTab.value = val
    if (router && route) {
        const nextTab = val === 'staff' ? undefined : val
        if ((route.query.tab || undefined) === nextTab) return
        router.push({ query: { ...route.query, tab: nextTab } })
    }
}

watch(
    () => route?.query?.tab,
    (tab) => {
        activeAdminTab.value = tab === 'activity' ? 'activity' : 'staff'
    }
)

const getUserFullName = (user) => {
    const fullName = `${user?.first_name || ''} ${user?.last_name || ''}`.trim()
    return fullName || user?.email || `ID: ${user?.id}`
}

const getInitials = (user) => {
    const first = String(user?.first_name || '')
        .trim()
        .charAt(0)
    const last = String(user?.last_name || '')
        .trim()
        .charAt(0)
    const email = String(user?.email || '')
        .trim()
        .charAt(0)
    return `${first}${last}`.trim().toUpperCase() || email.toUpperCase() || '?'
}

const avatarKey = (type, user) => `${type}:${user?.id}:${user?.avatar || ''}`
const hasAvatar = (type, user) =>
    Boolean(user?.avatar) && !failedAvatarIds.value.has(avatarKey(type, user))
const markAvatarFailed = (type, user) => {
    failedAvatarIds.value = new Set([...failedAvatarIds.value, avatarKey(type, user)])
}

const extractListPayload = (payload, keys = []) => {
    if (Array.isArray(payload)) return payload
    for (const key of keys) {
        if (Array.isArray(payload?.[key])) return payload[key]
        if (Array.isArray(payload?.data?.[key])) return payload.data[key]
    }
    if (Array.isArray(payload?.data)) return payload.data
    if (Array.isArray(payload?.data?.data)) return payload.data.data
    return []
}

const normalizeUserGroups = (groups = []) => {
    if (!Array.isArray(groups)) return []
    return groups
        .map((group) => {
            const id = Number(group?.id ?? group?.group_id)
            if (!id) return null
            const sourceGroup = groupsStore.groups.find((item) => Number(item.id) === id)
            return {
                id,
                group_id: id,
                name: group?.name || group?.group_name || sourceGroup?.name || `Группа ${id}`
            }
        })
        .filter(Boolean)
}

const getUserGroups = (user) => normalizeUserGroups(user?.groups || user?.admin_groups || [])

const loadStaff = async () => {
    isLoading.value = true
    try {
        const [staffResult, adminGroupsResult] = await Promise.allSettled([
            api.get(apiConfig.staffList),
            api.post(apiConfig.adminGroups, {})
        ])
        if (staffResult.status === 'rejected') throw staffResult.reason

        const staffResponse = staffResult.value
        if (staffResponse.data && staffResponse.data.success) {
            const staff = extractListPayload(staffResponse.data, ['staff', 'users'])
            const links =
                adminGroupsResult.status === 'fulfilled'
                    ? extractListPayload(adminGroupsResult.value.data, ['groups'])
                    : []
            const linksByAdminId = links.reduce((acc, link) => {
                const adminId = Number(link?.admin_id ?? link?.id)
                const group = normalizeUserGroups([link])[0]
                if (!adminId || !group) return acc
                if (!acc[adminId]) acc[adminId] = []
                acc[adminId].push(group)
                return acc
            }, {})
            staffList.value = staff.map((user) => {
                const directGroups = normalizeUserGroups(user.groups || user.admin_groups || [])
                return {
                    ...user,
                    groups:
                        directGroups.length > 0
                            ? directGroups
                            : linksByAdminId[Number(user.id)] || []
                }
            })
        }
    } catch (error) {
        schoolConsole.error('Не удалось загрузить список сотрудников', error)
        errorModalStore.openErrorModal('Не удалось загрузить список сотрудников.')
    } finally {
        isLoading.value = false
    }
}

const extractStudents = (data) => {
    if (Array.isArray(data?.data)) return data.data
    if (Array.isArray(data?.data?.students)) return data.data.students
    if (Array.isArray(data?.students)) return data.students
    if (Array.isArray(data?.data?.data)) return data.data.data
    return []
}

const loadStudentsPresence = async () => {
    try {
        const response = await api.get(apiConfig.users, { params: { limit: 10000 } })
        studentList.value = extractStudents(response.data)
    } catch (error) {
        void error
    }
}

const parsePresenceTime = (value) => {
    if (!value) return 0
    const numericValue = Number(value)
    if (Number.isFinite(numericValue)) {
        return numericValue > 1000000000000 ? numericValue : numericValue * 1000
    }
    const parsed = new Date(value).getTime()
    return Number.isNaN(parsed) ? 0 : parsed
}

const isFreshPresence = (value) => {
    const lastSeenAt = parsePresenceTime(value)
    return lastSeenAt > 0 && Date.now() - lastSeenAt <= ONLINE_PRESENCE_TTL_MS
}

const isStudentOnline = (student) => {
    const presence =
        chatStore.usersLastVisit?.[student.id] || chatStore.usersLastVisit?.[String(student.id)]
    if (presence && Object.prototype.hasOwnProperty.call(presence, 'is_online')) {
        if (!presence.is_online) return false
        return !presence.last_visit || isFreshPresence(presence.last_visit)
    }
    const lastVisit = student?.last_visit || student?.last_seen_at || student?.updated_at
    return Boolean(Number(student?.is_online ?? 0)) && isFreshPresence(lastVisit)
}

const isStaffOnline = (user) => {
    if (!user?.id) return false
    const presence =
        chatStore.usersLastVisit?.[user.id] || chatStore.usersLastVisit?.[String(user.id)]
    if (presence && Object.prototype.hasOwnProperty.call(presence, 'is_online')) {
        if (!presence.is_online) return false
        return !presence.last_visit || isFreshPresence(presence.last_visit)
    }
    const lastVisit = user?.last_visit || user?.last_seen_at || user?.updated_at
    return Boolean(Number(user?.online ?? user?.is_online ?? 0)) && isFreshPresence(lastVisit)
}

const getStaffLastVisit = (user) => {
    const presence =
        chatStore.usersLastVisit?.[user.id] || chatStore.usersLastVisit?.[String(user.id)]
    return presence?.last_visit || user?.last_visit || null
}

const formatStaffLastVisit = (user) =>
    isStaffOnline(user) ? 'В сети' : formatLastVisit(getStaffLastVisit(user), false, 'Никогда')

const onlineStudents = computed(() => studentList.value.filter(isStudentOnline))

const getRoleCount = (role) => {
    if (role === 'all') return staffList.value.length
    if (role === 'admin') {
        return staffList.value.filter((user) => isAdminRole(user.role) || user.isSuperAdmin).length
    }
    return staffList.value.filter((user) => roleMapToDb(user.role) === role).length
}

const staffStats = computed(() => {
    const withGroups = staffList.value.filter((user) => getUserGroups(user).length > 0).length
    return [
        { label: 'Сотрудники', value: staffList.value.length },
        { label: 'Ученики', value: studentList.value.length },
        { label: 'Онлайн', value: onlineStudents.value.length },
        { label: 'С группами', value: withGroups }
    ]
})

const filteredStaff = computed(() => {
    const query = searchQuery.value.toLowerCase().trim()
    return staffList.value.filter((user) => {
        const roleKey = roleMapToDb(user.role)
        const roleMatches =
            activeRoleFilter.value === 'all' ||
            roleKey === activeRoleFilter.value ||
            (activeRoleFilter.value === 'admin' && (isAdminRole(user.role) || user.isSuperAdmin))
        if (!roleMatches) return false
        if (!query) return true
        const fullName = getUserFullName(user).toLowerCase()
        const email = (user.email || '').toLowerCase()
        const role = getRoleLabel(user.role).toLowerCase()
        const groups = getUserGroups(user)
            .map((group) => group.name)
            .join(' ')
            .toLowerCase()
        return (
            fullName.includes(query) ||
            email.includes(query) ||
            role.includes(query) ||
            groups.includes(query)
        )
    })
})

const getStaffSortValue = (user, key) => {
    switch (key) {
        case 'staff':
            return getUserFullName(user)
        case 'email':
            return user.email || ''
        case 'role':
            return user.isSuperAdmin ? 'Суперадмин' : getRoleLabel(user.role)
        case 'groups':
            return getUserGroups(user)
                .map((group) => group.name)
                .join(', ')
        case 'last_visit': {
            if (isStaffOnline(user)) return Number.MAX_SAFE_INTEGER
            const raw = getStaffLastVisit(user)
            if (!raw) return 0
            const time = new Date(String(raw).replace(' ', 'T')).getTime()
            return Number.isNaN(time) ? 0 : time
        }
        default:
            return ''
    }
}

const sortedFilteredStaff = computed(() => {
    const users = [...filteredStaff.value]
    if (!staffSortKey.value) return users
    const direction = staffSortDirection.value === 'desc' ? -1 : 1
    const collator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })
    return users.sort((a, b) => {
        const left = getStaffSortValue(a, staffSortKey.value)
        const right = getStaffSortValue(b, staffSortKey.value)
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction
        }
        return collator.compare(String(left ?? ''), String(right ?? '')) * direction
    })
})

const onStaffHeaderClick = (column) => {
    if (!column?.sortable) return
    if (staffSortKey.value === column.key) {
        staffSortDirection.value = staffSortDirection.value === 'asc' ? 'desc' : 'asc'
        return
    }
    staffSortKey.value = column.key
    staffSortDirection.value = 'asc'
}

const currentUserIsSuperAdmin = computed(() => {
    if (userStore.user?.isSuperAdmin) return true
    return staffList.value.some(
        (user) => Number(user.id) === Number(userStore.user?.id) && user.isSuperAdmin
    )
})

const canManageStaff = (user) =>
    (currentUserIsSuperAdmin.value || isAdminRole(userStore.user?.role)) && !user?.isSuperAdmin
const canDeleteStaff = (user) =>
    canManageStaff(user) && Number(user?.id) !== Number(userStore.user?.id)
const canCreateStaff = computed(() =>
    Boolean(currentUserIsSuperAdmin.value || isAdminRole(userStore.user?.role))
)

const openStaffProfile = (user) => {
    if (!user?.id) return
    router.push({ name: 'staff-profile', params: { staffId: user.id } })
}

const openEditModal = (user) => {
    if (!canManageStaff(user)) {
        errorModalStore.openErrorModal('СуперАдмина может менять только суперадмин.')
        return
    }
    modalStore.openModal('Редактирование сотрудника', StaffForm, { user, onSave: loadStaff })
}

const openCreateStaffModal = () => {
    if (!canCreateStaff.value) return
    modalStore.openModal('Добавить сотрудника', StaffForm, { mode: 'create', onSave: loadStaff })
}

const confirmDeleteStaff = async (user) => {
    if (!canDeleteStaff(user)) {
        errorModalStore.openErrorModal('Недостаточно прав для удаления этого сотрудника.')
        return
    }
    await confirmAction({
        message: `Вы действительно хотите удалить сотрудника ${getUserFullName(user)}? Это действие нельзя будет отменить.`,
        action: async () => {
            await executeDeleteStaff(user)
        }
    })
}

const executeDeleteStaff = async (user) => {
    try {
        const response = await api.delete(apiConfig.deleteStaff, {
            params: { id: user.id }
        })
        if (response.data?.success) {
            successModalStore.opensuccessModal('Сотрудник удалён', 'Сотрудник успешно удалён.')
            await loadStaff()
        } else {
            errorModalStore.openErrorModal(
                response.data?.message || 'Не удалось удалить сотрудника.'
            )
        }
    } catch (error) {
        schoolConsole.error('Ошибка при удалении сотрудника', error)
        errorModalStore.openErrorModal(
            error.response?.data?.message || 'Ошибка при удалении сотрудника.'
        )
    }
}

const executeResetStaffPassword = async (user) => {
    try {
        const response = await api.post(apiConfig.resetStaffPassword, { id: user.id })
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
            responseData?.error?.message || responseData?.message || 'Не удалось сбросить пароль.'
        )
    } catch (error) {
        schoolConsole.error('Ошибка при сбросе пароля', error)
        errorModalStore.openErrorModal(
            error?._normalizedMessage ||
                error?.response?.data?.error?.message ||
                error?.response?.data?.message ||
                'Ошибка при сбросе пароля.'
        )
    }
}

const openStaffActionsMenu = (user, event) => {
    if (!user) return
    const items = []
    if (canManageStaff(user)) {
        items.push({
            label: 'Редактировать',
            icon: 'edit',
            action: () => openEditModal(user)
        })
        items.push({
            label: 'Выдать временный пароль',
            icon: 'reset-icon',
            action: () => confirmResetPassword(user)
        })
    }
    if (canDeleteStaff(user)) {
        items.push({
            label: 'Удалить',
            icon: 'trash',
            danger: true,
            action: () => confirmDeleteStaff(user)
        })
    }
    if (items.length === 0) return
    event?.preventDefault?.()
    menuStore.showMenu(normalizeContextMenuEvent(event), items, user)
}

const openStaffRowMenu = (user, rowIndex, event) => {
    if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
    openStaffActionsMenu(user, event)
}

const confirmResetPassword = async (user) => {
    if (!user) return
    if (!canManageStaff(user)) {
        errorModalStore.openErrorModal('Недостаточно прав для сброса пароля этого сотрудника.')
        return
    }
    const fullName = getUserFullName(user)
    await confirmAction({
        message: `Вы действительно хотите сбросить пароль для сотрудника ${fullName}? Все его текущие авторизованные сессии будут немедленно принудительно завершены.`,
        action: async () => {
            await executeResetStaffPassword(user)
        }
    })
}

const resetFilters = () => {
    searchQuery.value = ''
    activeRoleFilter.value = 'all'
}

onMounted(async () => {
    await groupsStore.loadGroups()
    await Promise.all([loadStaff(), loadStudentsPresence()])
    presenceRefreshInterval = setInterval(() => {
        loadStudentsPresence()
    }, 30000)
})

onBeforeUnmount(() => {
    if (presenceRefreshInterval) {
        clearInterval(presenceRefreshInterval)
        presenceRefreshInterval = null
    }
})
</script>

<template>
    <div
        class="admin-page f fdc g12"
        :class="[
            { width__auto: modalStore.isMenuOpenRight },
            { width__auto: modalStore.isMenuOpenLeft },
            { height__on__time: modalStore.resolvedHeadersControls },
            { full__screen: modalStore.isFullScreen }
        ]"
    >
        <header class="admin-top f faic fjcsb g12 fw-w">
            <div class="admin-top__left f faic g12 fw-w min-w-0">
                <fieldset class="admin-radio-switch f faic g4">
                    <legend class="admin-radio-switch__legend">Раздел администрирования</legend>
                    <label
                        class="admin-radio-option f faic g6 pointer"
                        :class="{ 'is-active': activeAdminTab === 'staff' }"
                    >
                        <input
                            id="admin-section-staff"
                            class="admin-radio-input"
                            type="radio"
                            name="admin-section"
                            value="staff"
                            :checked="activeAdminTab === 'staff'"
                            @change="onAdminTabChange('staff')"
                        />
                        <span class="admin-radio-mark" aria-hidden="true"></span>
                        <AppIcon name="students" size="15" />
                        <span class="admin-radio-option__label">Сотрудники</span>
                    </label>
                    <label
                        class="admin-radio-option f faic g6 pointer"
                        :class="{ 'is-active': activeAdminTab === 'activity' }"
                    >
                        <input
                            id="admin-section-activity"
                            class="admin-radio-input"
                            type="radio"
                            name="admin-section"
                            value="activity"
                            :checked="activeAdminTab === 'activity'"
                            @change="onAdminTabChange('activity')"
                        />
                        <span class="admin-radio-mark" aria-hidden="true"></span>
                        <AppIcon name="list" size="15" />
                        <span class="admin-radio-option__label">Журнал активности</span>
                    </label>
                </fieldset>
                <div
                    v-if="activeAdminTab === 'staff'"
                    class="admin-summary f faic g6 fw-w"
                    aria-label="Сводка по администрации"
                >
                    <div
                        v-for="stat in staffStats"
                        :key="stat.label"
                        class="admin-summary__item f faic g6"
                    >
                        <span class="admin-summary__label">{{ stat.label }}</span>
                        <strong class="admin-summary__value">{{ stat.value }}</strong>
                    </div>
                </div>
            </div>

            <nav
                class="admin-quick-links f faic g6 fw-w"
                aria-label="Дополнительные разделы администрирования"
            >
                <AppButton
                    to="/administration/reports"
                    variant="secondary"
                    class="h-44 px-24 f faic g6"
                >
                    <AppIcon name="module" size="18" />
                    <span>Отчёты</span>
                </AppButton>
                <AppButton
                    to="/administration/bulk"
                    variant="secondary"
                    class="h-44 px-24 f faic g6"
                >
                    <AppIcon name="students" size="18" />
                    <span>Массовые операции</span>
                </AppButton>
                <AppButton
                    to="/administration/parents"
                    variant="secondary"
                    class="h-44 px-24 f faic g6"
                >
                    <AppIcon name="group" size="18" />
                    <span>Родители</span>
                </AppButton>
            </nav>
        </header>

        <template v-if="activeAdminTab === 'staff'">
            <section class="admin-toolbar f faic g12 fw w-100">
                <div class="admin-search min-w-0">
                    <AppSearchBar
                        id="administration-users-search"
                        v-model="searchQuery"
                        aria-label="Поиск сотрудников администрации"
                        placeholder="Поиск по имени, почте, роли или группе..."
                    />
                </div>
                <div class="admin-filters f faic g6 fw">
                    <AppButton
                        v-for="option in roleFilterOptions"
                        :key="option.value"
                        :variant="activeRoleFilter === option.value ? 'primary' : 'secondary'"
                        size="sm"
                        class="admin-filter-btn"
                        :class="{ 'is-active': activeRoleFilter === option.value }"
                        @click="activeRoleFilter = option.value"
                    >
                        <span>{{ option.label }}</span>
                        <strong>{{ getRoleCount(option.value) }}</strong>
                    </AppButton>
                </div>
                <AppButton
                    v-if="canCreateStaff"
                    type="button"
                    variant="primary"
                    class="h-44 px-24 f faic g6 admin-create-btn"
                    title="Добавить сотрудника"
                    aria-label="Добавить сотрудника"
                    @click="openCreateStaffModal"
                >
                    <AppIcon name="user-add" size="18" color="var(--white)" />
                    <span>Добавить сотрудника</span>
                </AppButton>
            </section>

            <div class="admin-table-wrap">
                <AppDataTable
                    class="admin-table scrollbar"
                    :columns="staffColumns"
                    :rows="sortedFilteredStaff"
                    :columns-template="staffTableColumns"
                    row-key="id"
                    :loading="isLoading"
                    loading-text="Загрузка сотрудников..."
                    :empty="!isLoading && filteredStaff.length === 0"
                    empty-title="Сотрудники не найдены"
                    empty-description="Попробуйте изменить параметры поиска или сбросить фильтры"
                    @header-click="onStaffHeaderClick"
                    @row-click="openStaffRowMenu"
                    @row-contextmenu="openStaffActionsMenu"
                >
                    <template #header="{ column }">
                        <span>{{ column.label }}</span>
                        <span
                            v-if="column.sortable && staffSortKey === column.key"
                            class="admin-sort-mark"
                        >
                            {{ staffSortDirection === 'asc' ? '▲' : '▼' }}
                        </span>
                    </template>
                    <template #cell-staff="{ row }">
                        <AppAvatar
                            :src="hasAvatar('staff', row) ? getAvatarUrl(row.avatar) : ''"
                            :name="getUserFullName(row)"
                            :initials="getInitials(row)"
                            @error="markAvatarFailed('staff', row)"
                        />
                        <div class="admin-staff-main f fdc">
                            <button
                                type="button"
                                class="admin-profile-link"
                                @click="openStaffProfile(row)"
                            >
                                {{ getUserFullName(row) }}
                            </button>
                            <span class="admin-staff-id">ID: {{ row.id }}</span>
                        </div>
                    </template>
                    <template #cell-email="{ row }">
                        <span class="admin-email text-truncate">{{
                            row.email || 'Эл. почта не указана'
                        }}</span>
                    </template>
                    <template #cell-role="{ row }">
                        <AppBadge
                            :variant="
                                row.isSuperAdmin
                                    ? 'primary'
                                    : roleMapToDb(row.role) === 'admin'
                                      ? 'danger'
                                      : roleMapToDb(row.role) === 'tutor'
                                        ? 'primary'
                                        : 'default'
                            "
                        >
                            {{ row.isSuperAdmin ? 'Суперадмин' : getRoleLabel(row.role) }}
                        </AppBadge>
                    </template>
                    <template #cell-groups="{ row }">
                        <div class="admin-groups f fw g6">
                            <template v-if="getUserGroups(row).length > 0">
                                <AppBadge v-for="group in getUserGroups(row)" :key="group.id">
                                    {{ group.name }}
                                </AppBadge>
                            </template>
                            <span v-else class="admin-muted">Групп нет</span>
                        </div>
                    </template>
                    <template #cell-last_visit="{ row }">
                        <AppBadge v-if="isStaffOnline(row)" variant="success" dot>В сети</AppBadge>
                        <span v-else class="admin-muted">{{ formatStaffLastVisit(row) }}</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="admin-actions f faic fjcc">
                            <AppButton
                                v-if="canManageStaff(row)"
                                type="button"
                                variant="secondary"
                                icon-only
                                class="row-actions-btn"
                                title="Действия"
                                aria-label="Действия"
                                hint-u="Действия"
                                @click.stop="openStaffActionsMenu(row, $event)"
                                @contextmenu.stop.prevent="openStaffActionsMenu(row, $event)"
                            >
                                <AppIcon name="dots-horizontal" size="20" />
                            </AppButton>
                            <span
                                v-else
                                class="admin-muted"
                                title="Защищённый сотрудник"
                            >
                                —
                            </span>
                        </div>
                    </template>
                    <template v-if="searchQuery || activeRoleFilter !== 'all'" #empty>
                        <strong>Сотрудники не найдены</strong>
                        <span>Попробуйте изменить параметры поиска</span>
                        <AppButton variant="primary" class="h-44 px-24" @click="resetFilters">
                            Сбросить фильтры
                        </AppButton>
                    </template>
                </AppDataTable>
            </div>

            <div class="admin-mobile-list scrollbar f fdc g12">
                <article
                    v-for="user in sortedFilteredStaff"
                    :key="'mob-' + user.id"
                    class="admin-mobile-card f fdc g12"
                >
                    <div class="f faic fjcsb g12">
                        <div class="f faic g12 min-w-0">
                            <AppAvatar
                                size="sm"
                                :src="hasAvatar('staff', user) ? getAvatarUrl(user.avatar) : ''"
                                :name="getUserFullName(user)"
                                :initials="getInitials(user)"
                                @error="markAvatarFailed('staff', user)"
                            />
                            <div class="f fdc min-w-0">
                                <button
                                    type="button"
                                    class="admin-profile-link"
                                    @click="openStaffProfile(user)"
                                >
                                    {{ getUserFullName(user) }}
                                </button>
                                <span class="admin-muted text-truncate">{{
                                    user.email || 'Эл. почта не указана'
                                }}</span>
                            </div>
                        </div>
                        <AppBadge
                            :variant="
                                user.isSuperAdmin
                                    ? 'primary'
                                    : roleMapToDb(user.role) === 'admin'
                                      ? 'danger'
                                      : roleMapToDb(user.role) === 'tutor'
                                        ? 'primary'
                                        : 'default'
                            "
                        >
                            {{ user.isSuperAdmin ? 'Суперадмин' : getRoleLabel(user.role) }}
                        </AppBadge>
                    </div>
                    <div class="f fdc g6">
                        <span class="admin-label">Группы</span>
                        <div class="f fw g6">
                            <template v-if="getUserGroups(user).length > 0">
                                <AppBadge v-for="group in getUserGroups(user)" :key="group.id">
                                    {{ group.name }}
                                </AppBadge>
                            </template>
                            <span v-else class="admin-muted">Групп нет</span>
                        </div>
                    </div>
                    <div class="f faic fjcsb g6">
                        <span class="admin-label">Последний визит</span>
                        <AppBadge v-if="isStaffOnline(user)" variant="success" dot>В сети</AppBadge>
                        <span v-else class="admin-muted">{{ formatStaffLastVisit(user) }}</span>
                    </div>
                    <div class="f faic g8 fw admin-mobile-actions">
                        <template v-if="canManageStaff(user)">
                            <AppButton
                                type="button"
                                variant="primary"
                                icon-only
                                class="admin-mobile-icon-btn"
                                title="Редактировать"
                                aria-label="Редактировать"
                                hint-u="Редактировать"
                                @click="openEditModal(user)"
                            >
                                <AppIcon name="edit" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="secondary"
                                icon-only
                                class="admin-mobile-icon-btn"
                                title="Выдать временный пароль"
                                aria-label="Выдать временный пароль"
                                hint-u="Выдать временный пароль"
                                @click="confirmResetPassword(user)"
                            >
                                <AppIcon
                                    name="reset-icon"
                                    size="18"
                                    color="var(--interactive-color)"
                                />
                            </AppButton>
                            <AppButton
                                v-if="canDeleteStaff(user)"
                                type="button"
                                variant="danger"
                                icon-only
                                class="admin-mobile-icon-btn"
                                title="Удалить"
                                aria-label="Удалить"
                                hint-u="Удалить"
                                @click="confirmDeleteStaff(user)"
                            >
                                <AppIcon name="trash" size="18" color="var(--white)" />
                            </AppButton>
                        </template>
                        <span v-else class="admin-muted w-100">Защищён</span>
                    </div>
                </article>
            </div>
        </template>

        <div v-else-if="activeAdminTab === 'activity'" class="admin-activity scrollbar">
            <ActivityLogView />
        </div>
    </div>
</template>

<style scoped>
.admin-radio-switch {
    position: relative;
    margin: 0;
    padding: 4px;
    border: none;
    border-radius: 999px;
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    min-width: 0;
}

.admin-radio-switch__legend {
    position: absolute;
    width: 1px;
    height: 1px;
    margin: -1px;
    padding: 0;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
    border: 0;
}

.admin-radio-option {
    position: relative;
    min-height: 36px;
    padding: 0 var(--padding-12);
    border-radius: 999px;
    color: var(--blue__white);
    font-size: var(--font-size-11);
    font-weight: 700;
    letter-spacing: 0.2px;
    line-height: 1.15;
    text-transform: uppercase;
    white-space: nowrap;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.admin-radio-option:hover {
    background-color: var(--main-color-mutted-1);
}

.admin-radio-option.is-active {
    background-color: var(--interactive-color);
    color: var(--white);
    box-shadow: 0 0 0 1px var(--interactive-color);
}

.admin-radio-input {
    position: absolute;
    width: 1px;
    height: 1px;
    margin: -1px;
    opacity: 0;
    pointer-events: none;
}

.admin-radio-mark {
    width: 14px;
    height: 14px;
    flex: 0 0 14px;
    border-radius: var(--border-radius-50);
    box-shadow: inset 0 0 0 2px currentColor;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.admin-radio-mark::after {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: var(--border-radius-50);
    background-color: currentColor;
    transform: scale(0);
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
}

.admin-radio-option.is-active .admin-radio-mark::after {
    transform: scale(1);
}

.admin-radio-option svg {
    flex: 0 0 auto;
}

.admin-page {
    color: var(--interactive-color);
    height: 100%;
    min-height: 0;
}

.admin-top {
    flex-shrink: 0;
}

.admin-top__left {
    min-width: 0;
}

.admin-summary {
    min-width: 0;
}

.admin-summary__item {
    height: 30px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    background: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    white-space: nowrap;
}

.admin-summary__label {
    font-size: var(--font-size-12);
    color: var(--interactive-color);
}

.admin-summary__value {
    font-size: var(--font-size-13);
    font-weight: 700;
    color: var(--interactive-color);
}

.admin-quick-links {
    flex-shrink: 0;
}

.admin-mobile-card {
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.admin-toolbar {
    flex-shrink: 0;
}

.admin-search {
    flex: 1 1 280px;
}

.admin-filters {
    flex: 0 1 auto;
}

.admin-filters .admin-filter-btn {
    padding: 0 var(--padding-12);
}

.admin-filter-btn strong {
    min-width: 24px;
    height: 24px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-30);
    background: var(--surface-selected);
    color: var(--interactive-color);
    font-size: var(--font-size-12);
}

.admin-filter-btn.is-active strong {
    background: var(--surface-primary);
    color: var(--interactive-color);
}

.admin-table-wrap {
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.admin-table {
    flex: 1 1 auto;
    width: 100%;
    min-height: 0;
    max-height: 100%;
    color: var(--interactive-color);
}

.admin-table :deep(.app-data-table__row) {
    min-width: 1056px;
    color: var(--interactive-color);
}

.admin-table :deep(.app-data-table__row--head) {
    color: var(--interactive-color);
}

.admin-table :deep(.app-data-table__row:not(.app-data-table__row--head)) {
    background: var(--surface-primary);
}

.admin-activity {
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.admin-staff-main {
    min-width: 0;
    align-items: flex-start;
}

.admin-profile-link {
    all: unset;
    cursor: pointer;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--interactive-color);
    font-size: var(--font-size-15);
    font-weight: 700;
    line-height: 1.25;
}

.admin-profile-link:hover,
.admin-profile-link:focus-visible {
    text-decoration: underline;
}

.admin-staff-id {
    font-size: var(--font-size-12);
    color: var(--interactive-color);
}

.admin-email {
    color: var(--interactive-color);
}

.admin-muted {
    color: var(--interactive-color);
    font-size: var(--font-size-13);
}

.admin-groups {
    max-height: 58px;
    overflow: hidden;
}

.admin-actions {
    width: 100%;
}

.admin-mobile-actions .admin-mobile-icon-btn {
    --icon-button-size: 36px;
}

.admin-mobile-actions {
    width: 100%;
}

.admin-mobile-list {
    display: none;
}

.admin-mobile-card {
    padding: var(--padding-12);
}

.admin-label {
    font-size: var(--font-size-12);
    font-weight: 600;
    color: var(--interactive-color);
}

.admin-sort-mark {
    flex: 0 0 auto;
    font-size: 9px;
    line-height: 1;
    color: var(--interactive-color);
}

@media (max-width: 768px) {
    .admin-radio-switch {
        width: 100%;
        border-radius: var(--border-radius-20);
        flex-wrap: wrap;
    }

    .admin-radio-option {
        flex: 1 1 140px;
        justify-content: center;
        min-height: 34px;
        padding: 0 var(--padding-10);
        font-size: var(--font-size-10);
    }
}

@media (max-width: 1040px) {
    .admin-table-wrap {
        display: none;
    }

    .admin-mobile-list {
        display: flex;
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        padding-bottom: var(--padding-24);
    }
}
</style>
