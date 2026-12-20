import {
    deleteStaff,
    fetchUsers,
    fetchAdminGroups,
    fetchStaffList,
    resetStaffPassword
} from '@/features/staff/services/staffApi.js'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { isEntityOnline } from '@/features/staff/lib/presenceUtils.js'
import StaffForm from '@/features/staff/forms/StaffForm.vue'
import { ShowPasswordModal } from '@/features/auth/public/credentials.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useChatStore } from '@/features/chat/public/chat.js'
import { useUserStore } from '@/features/student/public/user.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useAvatarUrl } from '@/shared/lib/composables/useAvatarUrl.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { formatLastVisit } from '@/shared/lib/dateHelpers.js'
import { getRoleLabel, isAdminRole, roleMapToDb } from '@/shared/lib/roleLabels.js'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'

export function useAdministrationDirectory() {
    const groupsStore = useGroupsStore()
    const modalStore = useModalStore()
    const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()
    const chatStore = useChatStore()
    const userStore = useUserStore()
    const toastStore = useToastStore()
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
        {
            key: 'last_visit',
            label: 'Последний визит',
            width: 'minmax(170px, 0.85fr)',
            sortable: true
        },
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
    const adminSectionTabs = [
        { value: 'staff', label: 'Сотрудники', icon: 'students' },
        { value: 'activity', label: 'Журнал активности', icon: 'list' }
    ]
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
                fetchStaffList(),
                fetchAdminGroups({})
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
            const response = await fetchUsers({ params: { limit: 10000 } })
            studentList.value = extractStudents(response.data)
        } catch (error) {
            void error
        }
    }

    const isStudentOnline = (student) => isEntityOnline(student, chatStore.usersLastVisit)

    const isStaffOnline = (user) => isEntityOnline(user, chatStore.usersLastVisit)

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
            return staffList.value.filter((user) => isAdminRole(user.role) || user.isSuperAdmin)
                .length
        }
        return staffList.value.filter((user) => roleMapToDb(user.role) === role).length
    }

    const roleFilterTabs = computed(() =>
        roleFilterOptions.map((option) => ({
            ...option,
            badge: getRoleCount(option.value)
        }))
    )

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
                (activeRoleFilter.value === 'admin' &&
                    (isAdminRole(user.role) || user.isSuperAdmin))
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
        Boolean(user) &&
        (currentUserIsSuperAdmin.value ||
            (isAdminRole(userStore.user?.role) && !user?.isSuperAdmin))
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
        modalStore.openModal('Добавить сотрудника', StaffForm, {
            mode: 'create',
            onSave: loadStaff
        })
    }

    const confirmDeleteStaff = async (user) => {
        if (!canDeleteStaff(user)) {
            errorModalStore.openErrorModal('Недостаточно прав для удаления этого сотрудника.')
            return
        }
        await confirmAction({
            title: 'Удалить сотрудника?',
            variant: 'danger',
            confirmText: 'Удалить',
            message: `Вы действительно хотите удалить сотрудника ${getUserFullName(user)}? Это действие нельзя будет отменить.`,
            action: async () => {
                await executeDeleteStaff(user)
            }
        })
    }

    const executeDeleteStaff = async (user) => {
        try {
            const response = await deleteStaff({
                params: { id: user.id }
            })
            if (response.data?.success) {
                toastStore.addToast({ message: 'Сотрудник удалён' })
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
            const response = await resetStaffPassword({ id: user.id })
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
                toastStore.addToast({ message: 'Пароль сброшен' })
                modalStore.openModal('Новый пароль', ShowPasswordModal, {
                    generatedPassword: tempPassword
                })
                return
            }
            errorModalStore.openErrorModal(
                responseData?.error?.message ||
                    responseData?.message ||
                    'Не удалось сбросить пароль.'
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
        menuStore.showMenu(normalizeContextMenuEvent(event), items, user, getUserFullName(user))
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
            title: 'Сбросить пароль сотрудника?',
            variant: 'warning',
            confirmText: 'Сбросить пароль',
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

    return {
        modalStore,
        isFloatingActionsReady,
        floatingActionsTarget,
        getAvatarUrl,
        activeAdminTab,
        staffColumns,
        staffTableColumns,
        isLoading,
        searchQuery,
        activeRoleFilter,
        staffSortKey,
        staffSortDirection,
        adminSectionTabs,
        onAdminTabChange,
        getUserFullName,
        getInitials,
        hasAvatar,
        markAvatarFailed,
        getUserGroups,
        isStaffOnline,
        formatStaffLastVisit,
        roleFilterTabs,
        staffStats,
        filteredStaff,
        sortedFilteredStaff,
        onStaffHeaderClick,
        canManageStaff,
        canDeleteStaff,
        canCreateStaff,
        openStaffProfile,
        openEditModal,
        openCreateStaffModal,
        confirmDeleteStaff,
        openStaffActionsMenu,
        openStaffRowMenu,
        confirmResetPassword,
        resetFilters
    }
}
