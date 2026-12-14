<script setup>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import AdminUserRow from '@/features/staff/components/AdminUserRow.vue'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import StaffForm from '@/features/staff/forms/StaffForm.vue'
import ShowPasswordModal from '@/features/auth/components/ShowPasswordModal.vue'
import ActivityLogView from '@/features/staff/views/ActivityLogView.vue'
import { getRoleLabel, isAdminRole, roleMapToDb } from '@/features/auth/lib/roleLabels.js'
import { useRouter, useRoute } from 'vue-router'

const groupsStore = useGroupsStore()
const modalStore = useModalStore()
const chatStore = useChatStore()
const userStore = useUserStore()
const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const { getAvatarUrl } = useAvatarUrl()
const router = useRouter()
const route = useRoute()

const activeAdminTab = ref(route?.query?.tab === 'activity' ? 'activity' : 'staff')
const adminTabs = [
    { value: 'staff', label: 'Сотрудники' },
    { value: 'activity', label: 'Журнал активности' }
]

const onAdminTabChange = (val) => {
    activeAdminTab.value = val
    if (router && route) {
        router.replace({ query: { ...route.query, tab: val === 'staff' ? undefined : val } })
    }
}

const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)
const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
const isMenuOpenLeft = computed(() => modalStore.isMenuOpenLeft)

const staffList = ref([])
const studentList = ref([])
const isLoading = ref(false)
const searchQuery = ref('')
const activeRoleFilter = ref('all')
const failedAvatarIds = ref(new Set())
let presenceRefreshInterval = null
const ONLINE_PRESENCE_TTL_MS = 2 * 60 * 1000

const roleFilterOptions = [
    { value: 'all', label: 'Все' },
    { value: 'admin', label: 'Администраторы' },
    { value: 'tutor', label: 'Тьюторы' },
    { value: 'assistant', label: 'Помощники' }
]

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

const hasAvatar = (type, user) => {
    return Boolean(user?.avatar) && !failedAvatarIds.value.has(avatarKey(type, user))
}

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
            const id = Number(group?.id ?? group?.group_id ?? group?.group_id)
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

const getRoleCount = (role) => {
    if (role === 'all') return staffList.value.length
    if (role === 'admin')
        return staffList.value.filter((user) => isAdminRole(user.role) || user.isSuperAdmin).length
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

const loadStaff = async () => {
    isLoading.value = true
    try {
        const [staffResult, adminGroupsResult] = await Promise.allSettled([
            api.get(apiConfig.staffList),
            api.post(apiConfig.adminGroups, {})
        ])

        if (staffResult.status === 'rejected') {
            throw staffResult.reason
        }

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
        const response = await api.get(apiConfig.users, {
            params: {
                limit: 10000
            }
        })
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

const isStaffOnline = (user) => {
    if (!user?.id) return false
    const socketPresence =
        chatStore.usersLastVisit?.[user.id] || chatStore.usersLastVisit?.[String(user.id)]
    if (socketPresence && Object.prototype.hasOwnProperty.call(socketPresence, 'is_online')) {
        if (!socketPresence.is_online) return false
        const last_visit = socketPresence.last_visit
        return !last_visit || isFreshPresence(last_visit)
    }

    const hasOnlineFlag = Boolean(Number(user?.online ?? user?.is_online ?? 0))
    const last_visit = user?.last_visit || user?.last_seen_at || user?.updated_at
    return hasOnlineFlag && isFreshPresence(last_visit)
}

const getStaffLastVisit = (user) => {
    const socketPresence =
        chatStore.usersLastVisit?.[user.id] || chatStore.usersLastVisit?.[String(user.id)]
    return socketPresence?.last_visit || user?.last_visit || null
}

const onlineStudents = computed(() => studentList.value.filter(isStudentOnline))
const visibleOnlineStudents = computed(() => onlineStudents.value.slice(0, 8))
const hiddenOnlineStudentsCount = computed(() =>
    Math.max(0, onlineStudents.value.length - visibleOnlineStudents.value.length)
)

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

const currentUserIsSuperAdmin = computed(() => {
    if (userStore.user?.isSuperAdmin) return true
    return staffList.value.some(
        (user) => Number(user.id) === Number(userStore.user?.id) && user.isSuperAdmin
    )
})

const canManageStaff = (user) => {
    return (
        (currentUserIsSuperAdmin.value || isAdminRole(userStore.user?.role)) && !user?.isSuperAdmin
    )
}

const openStaffProfile = (user) => {
    if (!user?.id) return
    router.push({ name: 'staff-profile', params: { staffId: user.id } })
}

const openEditModal = (user) => {
    if (!canManageStaff(user)) {
        errorModalStore.openErrorModal('Суперадмина может менять только суперадмин.')
        return
    }
    modalStore.openModal('Редактирование сотрудника', StaffForm, { user, onSave: loadStaff })
}

const confirmResetPassword = async (user) => {
    if (!canManageStaff(user)) {
        errorModalStore.openErrorModal(
            'Суперадмину может выдать временный пароль только суперадмин.'
        )
        return
    }
    await confirmAction({
        message: `Вы действительно хотите сбросить пароль для сотрудника ${getUserFullName(user)}? Все его текущие авторизованные сессии будут немедленно принудительно завершены.`,
        action: async () => {
            await executePasswordReset(user)
        }
    })
}

const executePasswordReset = async (user) => {
    try {
        const response = await api.post(apiConfig.resetAccountPassword, {
            id: user.id,
            actor_type: 'staff'
        })
        if (response.data && response.data.success) {
            const tempPassword = response.data.tempPassword
            successModalStore.opensuccessModal(
                'Пароль сброшен',
                'Новый временный пароль сгенерирован.'
            )
            modalStore.openModal('Новый пароль', ShowPasswordModal, {
                generatedPassword: tempPassword
            })
        } else {
            errorModalStore.openErrorModal('Не удалось сбросить пароль.')
        }
    } catch (error) {
        schoolConsole.error('Ошибка при сбросе пароля', error)
        errorModalStore.openErrorModal('Ошибка при сбросе пароля.')
    }
}
</script>

<template>
    <div class="admin-page f fdc g24">
        <div class="scroll h-100">
            <div class="max__height__scroll__container h-100 f fdc g24">
                <div class="f fdc g24 h-100 m__g__6 m_t_6 content-wrapper" :class="[
                    { width__auto: isMenuOpenRight },
                    { width__auto: isMenuOpenLeft },
                    { height__on__time: isHeadersControls },
                    { full__screen: modalStore.isFullScreen }
                ]">
                    <div class="admin-navigation-tabs f faic g12 w-100">
                        <AppTabs
                            :model-value="activeAdminTab"
                            :items="adminTabs"
                            class="admin-tabs"
                            @update:model-value="onAdminTabChange"
                        />
                    </div>

                    <template v-if="activeAdminTab === 'staff'">
                        <AppStatSummaryGrid :items="staffStats" />

                        <div class="online-panel f fjcsb faic g12">
                            <div class="f fdc g4">
                                <strong>Ученики онлайн</strong>
                                <span>{{ onlineStudents.length }} из {{ studentList.length }} сейчас в
                                    сети</span>
                            </div>
                            <div class="online-users-strip f faic g6">
                                <template v-if="visibleOnlineStudents.length > 0">
                                    <div v-for="student in visibleOnlineStudents" :key="student.id"
                                        class="online-user-chip f faic g6">
                                        <AppAvatar
                                            :src="hasAvatar('student', student) ? student.avatar : ''"
                                            :name="getUserFullName(student)"
                                            wrap-class="online-avatar f faic fjcc"
                                            @error="markAvatarFailed('student', student)"
                                        />
                                        <span>{{ getUserFullName(student) }}</span>
                                    </div>
                                    <span v-if="hiddenOnlineStudentsCount > 0" class="online-more">
                                        +{{ hiddenOnlineStudentsCount }}
                                    </span>
                                </template>
                                <span v-else class="online-empty">Сейчас никого нет онлайн</span>
                            </div>
                        </div>

                        <div class="admin-toolbar f g12 fjcsb faic w-100">
                            <AppSearchBar
                                id="administration-users-search"
                                v-model="searchQuery"
                                aria-label="Поиск сотрудников администрации"
                                placeholder="Поиск по имени, почте, роли или группе..."
                            />
                            <div class="role-filter f faic g6">
                                <AppButton v-for="option in roleFilterOptions" :key="option.value"
                                    class="role-filter-btn if faic g6"
                                    :class="{ active: activeRoleFilter === option.value }"
                                    @click="activeRoleFilter = option.value">
                                    <span>{{ option.label }}</span>
                                    <strong class="if-center">{{ getRoleCount(option.value) }}</strong>
                                </AppButton>
                            </div>
                        </div>

                        <AppCard
                            variant="panel"
                            padding="sm"
                            scrollable
                            class="admin-panel max__height__scroll scroll"
                            :loading="isLoading"
                            loading-text="Загружаем сотрудников..."
                            :empty="filteredStaff.length === 0"
                            empty-icon="search"
                            empty-title="Сотрудники не найдены"
                            empty-description="Попробуйте изменить параметры поиска или сбросить фильтры"
                        >
                            <div class="admin-results f fdc g12">
                                <div class="admin-list-header">
                                    <span>Сотрудник</span>
                                    <span>Эл. почта / логин</span>
                                    <span>Роль</span>
                                    <span>Группы</span>
                                    <span>Последний визит</span>
                                    <span>Действия</span>
                                </div>

                                <AdminUserRow v-for="user in filteredStaff" :key="user.id" mode="desktop" :user="user"
                                    :groups="getUserGroups(user)" :can-manage="canManageStaff(user)"
                                    :has-avatar="hasAvatar('staff', user)" :avatar-url="getAvatarUrl(user.avatar)"
                                    :initials="getInitials(user)" :full-name="getUserFullName(user)"
                                    :role-label="user.isSuperAdmin ? 'Суперадмин' : getRoleLabel(user.role)"
                                    :role-db-class="user.isSuperAdmin ? 'superadmin' : roleMapToDb(user.role)"
                                    :is-online="isStaffOnline(user)" :last-visit="getStaffLastVisit(user)"
                                    @open-profile="openStaffProfile" @edit="openEditModal"
                                    @reset-password="confirmResetPassword"
                                    @avatar-error="markAvatarFailed('staff', $event)" />

                                <div class="mobile-list f fdc g12">
                                    <AdminUserRow v-for="user in filteredStaff" :key="'mob-' + user.id" mode="mobile"
                                        :user="user" :groups="getUserGroups(user)" :can-manage="canManageStaff(user)"
                                        :has-avatar="hasAvatar('staff', user)" :avatar-url="getAvatarUrl(user.avatar)"
                                        :initials="getInitials(user)" :full-name="getUserFullName(user)"
                                        :role-label="user.isSuperAdmin ? 'Суперадмин' : getRoleLabel(user.role)"
                                        :role-db-class="user.isSuperAdmin ? 'superadmin' : roleMapToDb(user.role)"
                                        :is-online="isStaffOnline(user)" :last-visit="getStaffLastVisit(user)"
                                        @open-profile="openStaffProfile" @edit="openEditModal"
                                        @reset-password="confirmResetPassword"
                                        @avatar-error="markAvatarFailed('staff', $event)" />
                                </div>
                            </div>

                            <template #empty-actions>
                                <AppButton v-if="searchQuery || activeRoleFilter !== 'all'" variant="primary"
                                    class="h-44 px-24" @click="
                                        searchQuery = '';
                                    activeRoleFilter = 'all';
                                    ">
                                    Сбросить фильтры
                                </AppButton>
                            </template>
                        </AppCard>
                    </template>

                    <template v-else-if="activeAdminTab === 'activity'">
                        <ActivityLogView />
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
<style scoped>
.admin-page {
    color: var(--blue__white);
    height: 100%;
}

.content-wrapper {
    height: 100%;
    min-height: 0;
}

.content-wrapper.height__on__time {
    height: 100%;
    min-height: 0;
}

.filter-bar {
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    padding: var(--padding-12) var(--padding-12);
    box-shadow: 0 1px 0 0 var(--blue__white) inset;
}

.search-input-container svg {
    flex-shrink: 0;
    margin-right: 6px;
}

.table-container {
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    padding: var(--padding-12);
    box-shadow: 0 1px 0 0 var(--blue__white) inset;
    height: 100%;
    overflow-y: auto;
}

.table__grid {
    width: 100%;
}

.table__grid__row {
    display: grid;
    grid-template-columns: 2.5fr 2fr 1.5fr 3fr 1.2fr;
    gap: var(--gap-12);
    align-items: center;
    padding: var(--padding-12) var(--padding-12);
}

.table__grid__row.head-row {
    font-weight: 700;
    color: var(--blue__white);
    opacity: 0.9;
}

.table__grid__row.data-row {
    transition: background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.table__grid__row.data-row:hover {
    background-color: var(--text-secondary);
}

.table__grid__cell {
    min-width: 0;
}

.user-avatar-wrap {
    width: 38px;
    height: 38px;
    border-radius: var(--border-radius-50);
    overflow: hidden;
    background-color: var(--interactive-color);
    flex-shrink: 0;
    box-shadow: 0 0 0 2px var(--white) inset;
}

.user-avatar-wrap.small {
    width: 28px;
    height: 28px;
}

.user-avatar {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.user-avatar-fallback {
    color: var(--white);
}

.user-name-text {
    font-weight: 600;
    font-size: 15px;
    color: var(--white);
}

.user-id-text {
    font-size: 11px;
    opacity: 0.6;
}

.role-badge {
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-20);
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    display: inline-block;
}

.role-badge.admin {
    background-color: var(--status-danger-light-soft);
    color: var(--status-danger-text);
}

.role-badge.superadmin {
    background-color: var(--interactive-color);
    color: var(--white);
}

.role-badge.tutor {
    background-color: var(--accent-cyan-mutted-15);
    color: var(--interactive-color);
}

.role-badge.assistant {
    background-color: var(--status-success-lime-soft);
    color: var(--status-success-text);
}

.group-badges-list {
    max-height: 58px;
    overflow-y: auto;
    padding-right: var(--padding-6);
}

.group-badge {
    background-color: var(--interactive-color);
    color: var(--white);
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--border-radius-12);
    font-size: 12px;
    max-width: 100%;
    line-height: 1.2;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.no-groups-text {
    font-size: 12px;
    color: var(--blue__white);
    opacity: 0.55;
}

.protected-staff-note {
    min-height: 38px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    color: var(--blue__white);
    background-color: var(--main-color-mutted-1);
    font-size: 12px;
}

.no-data-msg {
    padding: var(--padding-24);
    text-align: center;
    font-size: 16px;
    opacity: 0.6;
}

.custom-overlay-modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: var(--overlay-backdrop);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(8px);
    }

    z-index: 999999;
}

.modal-card-content {
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    padding: var(--padding-24);
    width: 450px;
    max-width: 90vw;
    max-height: 90vh;
    overflow-y: auto;
    animation: scaleIn var(--app-transition-speed) var(--motion-ease-emphasized);
    color: var(--blue__white);
    box-shadow:
        0 0 0 1px var(--blue__white-mutted-2) inset,
        0 20px 50px var(--black-mutted-2);
}

.modal-card-content.confirmation-dialog {
    width: 400px;
}

.modal-card-content.password-display-dialog {
    width: 420px;
}

.modal-close-btn {
    background: var(--transparent);
    cursor: pointer;
    padding: var(--padding-6);
    border-radius: var(--border-radius-50);
    transition: background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.modal-close-btn:hover {
    background-color: var(--text-secondary);
}

.input-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--blue__white);
    opacity: 0.8;
}

.select-input {
    padding: 0 var(--padding-12);
    background-color: var(--transparent__gray);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.select-input option {
    background-color: var(--interactive-color);
    color: var(--white);
}

.groups-checkbox-grid {
    max-height: 160px;
    overflow-y: auto;
    border-radius: var(--border-radius-30);
    background-color: var(--transparent__gray);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
    padding: var(--padding-12);
}

.group-checkbox-item {
    padding: var(--padding-6) var(--padding-12);
    transition: background-color var(--motion-duration-standard) var(--motion-ease-standard);
    border-radius: var(--border-radius-30);
    color: var(--blue__white);
}

.checkbox-visual {
    width: 20px;
    height: 20px;
    border-radius: 4px;
    box-shadow: 0 0 0 2px var(--blue__white);
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        border-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.group-checkbox-item.active .checkbox-visual {
    background-color: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--white);
}

.confirm-text {
    font-size: 15px;
    line-height: 1.5;
}

.confirm-warn-text {
    font-size: 13px;
    color: var(--status-danger-text);
    margin-top: 10px;
}

.desc-text {
    font-size: 14px;
    opacity: 0.9;
}

.warn-text {
    font-size: 12px;
    color: var(--status-warning-text);
    line-height: 1.4;
}

.mobile-list {
    display: none;
}

@media all and (max-width: 1040px) {
    .table-container {
        display: none;
    }

    .mobile-list {
        display: flex;
        overflow-y: auto;
        padding-bottom: var(--padding-24);
    }

    .mobile-card {
        background-color: var(--surface-primary);
        border-radius: var(--border-radius-30);
        padding: var(--padding-12);
        box-shadow: 0 1px 0 0 var(--blue__white) inset;
    }

    .divider {
        margin: 0;
    }

    .label-heading {
        font-size: 12px;
        opacity: 0.6;
    }

    .user-email-text {
        font-size: 13px;
        opacity: 0.7;
    }
}

@media all and (max-width: 768px) {
    .content-wrapper {
        height: 100%;
        min-height: 0;
    }

    .content-wrapper.height__on__time {
        height: 100%;
        min-height: 0;
    }

    .max__height__scroll__container {
        height: 100%;
        min-height: 0;
    }
}

.online-panel {
    min-height: 76px;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.online-panel strong {
    font-size: 16px;
}

.online-panel>div:first-child span,
.online-empty {
    font-size: 13px;
    opacity: 0.68;
}

.online-users-strip {
    min-width: 0;
    overflow-x: auto;
    justify-content: flex-end;
}

.online-user-chip {
    flex-shrink: 0;
    max-width: 190px;
    height: 42px;
    padding: var(--padding-6) var(--padding-12) var(--padding-6) var(--padding-6);
    border-radius: var(--border-radius-30);
    background-color: var(--interactive-color);
    color: var(--white);
}

.online-user-chip>span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 13px;
    font-weight: 600;
}

.online-avatar {
    width: 34px;
    height: 34px;
    border-radius: var(--border-radius-30);
    overflow: hidden;
    background-color: var(--surface-raised);
    color: var(--interactive-color);
    font-size: 12px;
    font-weight: 700;
    box-shadow: 0 0 0 2px var(--white) inset;
}

.online-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.online-more {
    flex-shrink: 0;
    height: 34px;
    min-width: 34px;
    border-radius: var(--border-radius-30);
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white);
    padding: 0 var(--padding-12);
}

.admin-toolbar {
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-30);
    padding: var(--padding-12);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.role-filter {
    flex-shrink: 0;
}

.role-filter-btn {
    align-items: center;
    gap: var(--gap-6);
    height: 44px;
    border-radius: var(--border-radius-30);
    padding: 0 var(--padding-12);
    background-color: var(--transparent__gray);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
    cursor: pointer;
    white-space: nowrap;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
}

.role-filter-btn strong {
    min-width: 24px;
    height: 24px;
    border-radius: var(--border-radius-30);
    background-color: var(--main-color-mutted-1);
    font-size: 12px;
}

.role-filter-btn:hover,
.role-filter-btn.active {
    background-color: var(--interactive-color);
    color: var(--white);
    box-shadow: 0 0 0 1px var(--main-color) inset;
}

.role-filter-btn:hover strong,
.role-filter-btn.active strong {
    background-color: var(--surface-raised);
    color: var(--interactive-color);
}

.admin-panel {
    height: 100%;
    padding: var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.admin-results {
    min-height: 100%;
}

.admin-list-header,
.admin-user-row {
    display: grid;
    grid-template-columns: minmax(210px, 1.3fr) minmax(160px, 1fr) minmax(110px, 0.6fr) minmax(180px,
            1.2fr) minmax(150px, 0.95fr) 106px;
    gap: var(--gap-12);
    align-items: center;
}

.admin-user-row {
    min-height: 74px;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--transparent__gray);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.admin-user-main {
    min-width: 0;
}

.admin-email-cell {
    font-size: 15px;
}

.min-w-0 {
    min-width: 0;
}

.admin-user-row .user-name-text,
.mobile-card .user-name-text {
    color: var(--blue__white);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.user-id-text,
.user-email-text,
.label-heading {
    color: var(--blue__white);
    opacity: 0.65;
}

.avatar-initials {
    width: 100%;
    height: 100%;
    color: var(--white);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0;
}

.admin-last-visit-cell {
    font-size: 14px;
    color: var(--blue__white);
    min-width: 0;
}

.online-dot-badge {
    color: var(--status-success);
    font-weight: 600;
    font-size: 13px;
}

.online-indicator-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: var(--status-success);
    box-shadow: 0 0 8px var(--status-success);
    flex-shrink: 0;
}

.last-visit-text {
    font-size: 13px;
    color: var(--blue__white);
    opacity: 0.9;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.last-visit-text.text-muted {
    opacity: 0.45;
}

.admin-mobile-last-visit {
    padding: var(--padding-6) var(--padding-12);
    border-radius: 12px;
    background-color: var(--text-secondary);
    box-shadow: inset 0 0 0 1px var(--white-mutted-06);
}

.admin-state {
    min-height: 260px;
    color: var(--blue__white);
    text-align: center;
}

.admin-state span {
    font-size: 16px;
    font-weight: 600;
}

.mobile-card {
    background-color: var(--transparent__gray);
    color: var(--blue__white);
    border-radius: var(--border-radius-30);
    padding: var(--padding-12);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.modal-header-row h3 {
    font-size: 20px;
}

.group-checkbox-item:hover,
.group-checkbox-item.active {
    background-color: var(--interactive-color);
    color: var(--white);
}

.group-checkbox-item.active .checkbox-visual :deep(path) {
    stroke: var(--interactive-color);
}

@media all and (max-width: 1380px) {
    .admin-toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .role-filter {
        overflow-x: auto;
        padding-bottom: var(--padding-6);
    }
}

@media all and (max-width: 1040px) {
    .admin-summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .online-panel {
        align-items: stretch;
        flex-direction: column;
    }

    .online-users-strip {
        justify-content: flex-start;
    }

    .admin-list-header,
    .admin-user-row {
        display: none;
    }
}

@media all and (max-width: 768px) {
    .admin-page {
        gap: var(--gap-12);
    }

    .role-filter-btn {
        height: 40px;
        padding: 0 var(--padding-12);
    }

    .admin-panel {
        padding: var(--padding-12);
    }

    .mobile-card .role-badge {
        flex-shrink: 0;
    }
}

.admin-profile-link {
    max-width: 100%;
    padding: 0;
    background: var(--transparent);
    color: var(--blue__white);
    font: inherit;
    text-align: left;
}

.admin-profile-link:hover {
    color: var(--interactive-color);
}
</style>
