<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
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

const staffColumns = [
    { key: 'staff', label: 'Сотрудник', width: 'minmax(220px, 1.5fr)' },
    { key: 'email', label: 'Эл. почта / логин', width: 'minmax(200px, 1.2fr)' },
    { key: 'role', label: 'Роль', width: 'minmax(130px, 0.7fr)' },
    { key: 'groups', label: 'Группы', width: 'minmax(160px, 1fr)' },
    { key: 'last_visit', label: 'Последний визит', width: 'minmax(170px, 0.9fr)' },
    { key: 'actions', label: 'Действия', width: '120px', align: 'center' }
]

const staffTableColumns = staffColumns.map((column) => column.width).join(' ')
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

const onAdminTabChange = (val) => {
    activeAdminTab.value = val
    if (router && route) {
        router.replace({ query: { ...route.query, tab: val === 'staff' ? undefined : val } })
    }
}

const getUserFullName = (user) => {
    const fullName = `${user?.first_name || ''} ${user?.last_name || ''}`.trim()
    return fullName || user?.email || `ID: ${user?.id}`
}

const getInitials = (user) => {
    const first = String(user?.first_name || '').trim().charAt(0)
    const last = String(user?.last_name || '').trim().charAt(0)
    const email = String(user?.email || '').trim().charAt(0)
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
                    groups: directGroups.length > 0 ? directGroups : linksByAdminId[Number(user.id)] || []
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
    const presence = chatStore.usersLastVisit?.[user.id] || chatStore.usersLastVisit?.[String(user.id)]
    if (presence && Object.prototype.hasOwnProperty.call(presence, 'is_online')) {
        if (!presence.is_online) return false
        return !presence.last_visit || isFreshPresence(presence.last_visit)
    }
    const lastVisit = user?.last_visit || user?.last_seen_at || user?.updated_at
    return Boolean(Number(user?.online ?? user?.is_online ?? 0)) && isFreshPresence(lastVisit)
}

const getStaffLastVisit = (user) => {
    const presence = chatStore.usersLastVisit?.[user.id] || chatStore.usersLastVisit?.[String(user.id)]
    return presence?.last_visit || user?.last_visit || null
}

const formatStaffLastVisit = (user) =>
    isStaffOnline(user) ? 'В сети' : formatLastVisit(getStaffLastVisit(user), false, 'Никогда')

const onlineStudents = computed(() => studentList.value.filter(isStudentOnline))
const visibleOnlineStudents = computed(() => onlineStudents.value.slice(0, 8))
const hiddenOnlineStudentsCount = computed(() =>
    Math.max(0, onlineStudents.value.length - visibleOnlineStudents.value.length)
)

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
        const groups = getUserGroups(user).map((group) => group.name).join(' ').toLowerCase()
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

const canManageStaff = (user) =>
    (currentUserIsSuperAdmin.value || isAdminRole(userStore.user?.role)) && !user?.isSuperAdmin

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

const confirmResetPassword = async (user) => {
    if (!canManageStaff(user)) {
        errorModalStore.openErrorModal('СуперАдмину может выдать временный пароль только суперадмин.')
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
            successModalStore.opensuccessModal('Пароль сброшен', 'Новый временный пароль сгенерирован.')
            modalStore.openModal('Новый пароль', ShowPasswordModal, { generatedPassword: tempPassword })
        } else {
            errorModalStore.openErrorModal('Не удалось сбросить пароль.')
        }
    } catch (error) {
        schoolConsole.error('Ошибка при сбросе пароля', error)
        errorModalStore.openErrorModal('Ошибка при сбросе пароля.')
    }
}

const resetFilters = () => {
    searchQuery.value = ''
    activeRoleFilter.value = 'all'
}

onMounted(async () => {
    await groupsStore.loadGroups()
    await Promise.all([loadStaff(), loadStudentsPresence()])
    presenceRefreshInterval = setInterval(() => { loadStudentsPresence() }, 30000)
})

onBeforeUnmount(() => {
    if (presenceRefreshInterval) {
        clearInterval(presenceRefreshInterval)
        presenceRefreshInterval = null
    }
})
</script>

<template>
    <div class="admin-page f fdc g24">
        <div class="scroll h-100">
            <div class="max__height__scroll__container h-100 f fdc g24">
                <div class="f fdc g24 h-100 m__g__6 m_t_6 admin-content" :class="[
                    { width__auto: modalStore.isMenuOpenRight },
                    { width__auto: modalStore.isMenuOpenLeft },
                    { height__on__time: modalStore.resolvedHeadersControls },
                    { full__screen: modalStore.isFullScreen }
                ]">
                    <AppTabs :model-value="activeAdminTab" :items="adminTabs" class="admin-tabs"
                        @update:model-value="onAdminTabChange" />

                    <template v-if="activeAdminTab === 'staff'">
                        <AppStatSummaryGrid :items="staffStats" />

                        <section class="admin-online f fjcsb faic g12">
                            <div class="f fdc g4">
                                <strong>Ученики онлайн</strong>
                                <span>{{ onlineStudents.length }} из {{ studentList.length }} сейчас в сети</span>
                            </div>
                            <div class="admin-online__strip f faic g6">
                                <template v-if="visibleOnlineStudents.length > 0">
                                    <div v-for="student in visibleOnlineStudents" :key="student.id"
                                        class="admin-online__chip f faic g6">
                                        <AppAvatar size="sm" :src="hasAvatar('student', student) ? student.avatar : ''"
                                            :name="getUserFullName(student)"
                                            :initials="getInitials(student)"
                                            @error="markAvatarFailed('student', student)" />
                                        <span>{{ getUserFullName(student) }}</span>
                                    </div>
                                    <span v-if="hiddenOnlineStudentsCount > 0" class="admin-online__more">
                                        +{{ hiddenOnlineStudentsCount }}
                                    </span>
                                </template>
                                <span v-else class="admin-online__empty">Сейчас никого нет онлайн</span>
                            </div>
                        </section>

                        <section class="admin-toolbar f fdc g12 w-100">
                            <AppSearchBar id="administration-users-search" v-model="searchQuery"
                                aria-label="Поиск сотрудников администрации"
                                placeholder="Поиск по имени, почте, роли или группе..." />
                            <div class="admin-filters f faic g6 fw">
                                <AppButton v-for="option in roleFilterOptions" :key="option.value"
                                    variant="secondary" class="admin-filter-btn"
                                    :class="{ 'is-active': activeRoleFilter === option.value }"
                                    @click="activeRoleFilter = option.value">
                                    <span>{{ option.label }}</span>
                                    <strong>{{ getRoleCount(option.value) }}</strong>
                                </AppButton>
                            </div>
                        </section>

                        <AppDataTable class="admin-table" :columns="staffColumns" :rows="filteredStaff"
                            :columns-template="staffTableColumns" row-key="id" :loading="isLoading"
                            loading-text="Загружаем сотрудников..."
                            :empty="!isLoading && filteredStaff.length === 0"
                            empty-title="Сотрудники не найдены"
                            empty-description="Попробуйте изменить параметры поиска или сбросить фильтры">
                            <template #cell-staff="{ row }">
                                <AppAvatar :src="hasAvatar('staff', row) ? getAvatarUrl(row.avatar) : ''"
                                    :name="getUserFullName(row)" :initials="getInitials(row)"
                                    @error="markAvatarFailed('staff', row)" />
                                <div class="admin-staff-main f fdc">
                                    <button type="button" class="admin-profile-link"
                                        @click="openStaffProfile(row)">
                                        {{ getUserFullName(row) }}
                                    </button>
                                    <span class="admin-staff-id">ID: {{ row.id }}</span>
                                </div>
                            </template>
                            <template #cell-email="{ row }">
                                <span class="admin-email text-truncate">{{ row.email || 'Эл. почта не указана' }}</span>
                            </template>
                            <template #cell-role="{ row }">
                                <AppBadge :variant="row.isSuperAdmin ? 'primary' : roleMapToDb(row.role) === 'admin' ? 'danger' : roleMapToDb(row.role) === 'tutor' ? 'primary' : 'default'">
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
                                <div class="admin-actions f faic fjcc g6">
                                    <template v-if="canManageStaff(row)">
                                        <AppButton variant="secondary" class="admin-icon-btn" title="Редактировать"
                                            aria-label="Редактировать" @click.stop="openEditModal(row)">
                                            <AppIcon name="edit" size="16" color="var(--interactive-color)" />
                                        </AppButton>
                                        <AppButton variant="secondary" class="admin-icon-btn" title="Сбросить пароль"
                                            aria-label="Сбросить пароль" @click.stop="confirmResetPassword(row)">
                                            <AppIcon name="settings" size="16" color="var(--interactive-color)" />
                                        </AppButton>
                                    </template>
                                    <span v-else class="admin-muted">Защищён</span>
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

                        <div class="admin-mobile-list f fdc g12">
                            <article v-for="user in filteredStaff" :key="'mob-' + user.id" class="admin-mobile-card f fdc g12">
                                <div class="f faic fjcsb g12">
                                    <div class="f faic g12 min-w-0">
                                        <AppAvatar size="sm" :src="hasAvatar('staff', user) ? getAvatarUrl(user.avatar) : ''"
                                            :name="getUserFullName(user)" :initials="getInitials(user)"
                                            @error="markAvatarFailed('staff', user)" />
                                        <div class="f fdc min-w-0">
                                            <button type="button" class="admin-profile-link"
                                                @click="openStaffProfile(user)">
                                                {{ getUserFullName(user) }}
                                            </button>
                                            <span class="admin-muted text-truncate">{{ user.email || 'Эл. почта не указана' }}</span>
                                        </div>
                                    </div>
                                    <AppBadge :variant="user.isSuperAdmin ? 'primary' : roleMapToDb(user.role) === 'admin' ? 'danger' : roleMapToDb(user.role) === 'tutor' ? 'primary' : 'default'">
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
                                <div class="f g12">
                                    <template v-if="canManageStaff(user)">
                                        <AppButton variant="primary" class="w-100 h-44 f faic fjcc g6"
                                            @click="openEditModal(user)">
                                            <AppIcon name="edit" size="16" color="var(--white)" />
                                            <span>Изменить</span>
                                        </AppButton>
                                        <AppButton variant="danger" class="w-100 h-44 f faic fjcc g6"
                                            @click="confirmResetPassword(user)">
                                            <AppIcon name="settings" size="16" color="var(--white)" />
                                            <span>Пароль</span>
                                        </AppButton>
                                    </template>
                                    <span v-else class="admin-muted w-100">Защищён</span>
                                </div>
                            </article>
                        </div>
                    </template>

                    <ActivityLogView v-else-if="activeAdminTab === 'activity'" />
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.admin-page {
    color: var(--text-primary);
    height: 100%;
}

.admin-content {
    height: 100%;
    min-height: 0;
}

.admin-online,
.admin-toolbar,
.admin-mobile-card {
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.admin-online {
    min-height: 76px;
    padding: var(--padding-12) var(--padding-16);
}

.admin-online strong {
    font-size: var(--font-size-16);
    color: var(--interactive-color);
}

.admin-online > div:first-child span,
.admin-online__empty {
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.admin-online__strip {
    min-width: 0;
    overflow-x: auto;
    justify-content: flex-end;
}

.admin-online__chip {
    flex-shrink: 0;
    max-width: 210px;
    height: 42px;
    padding: var(--padding-6) var(--padding-12) var(--padding-6) var(--padding-6);
    border-radius: var(--border-radius-30);
    background: var(--surface-selected);
    color: var(--interactive-color);
    font-size: var(--font-size-13);
    font-weight: 600;
}

.admin-online__chip > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.admin-online__more {
    flex-shrink: 0;
    height: 34px;
    min-width: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-30);
    background: var(--surface-selected);
    color: var(--interactive-color);
    padding: 0 var(--padding-12);
    font-weight: 700;
}

.admin-toolbar {
    padding: var(--padding-12);
}

.admin-filter-btn {
    height: 40px;
    padding: 0 var(--padding-12);
    gap: var(--gap-6);
    border-radius: var(--border-radius-30);
    background: var(--surface-control);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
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

.admin-filter-btn.is-active {
    background: var(--interactive-color);
    color: var(--text-on-accent);
    box-shadow: none;
}

.admin-filter-btn.is-active strong {
    background: var(--surface-primary);
    color: var(--interactive-color);
}

.admin-table {
    max-height: 100%;
    min-height: 240px;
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
    color: var(--text-secondary);
}

.admin-email {
    color: var(--interactive-color);
}

.admin-muted {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
}

.admin-groups {
    max-height: 58px;
    overflow: hidden;
}

.admin-actions {
    width: 100%;
}

.admin-icon-btn {
    width: 36px;
    height: 36px;
    min-height: 36px;
    padding: 0;
    border-radius: var(--border-radius-30);
    background: var(--surface-control);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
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
    color: var(--text-secondary);
}

@media all and (max-width: 1040px) {
    .admin-table {
        display: none;
    }

    .admin-mobile-list {
        display: flex;
        overflow-y: auto;
        padding-bottom: var(--padding-24);
    }
}
</style>
