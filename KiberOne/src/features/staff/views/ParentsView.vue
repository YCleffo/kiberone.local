<script setup>
import { computed, onMounted, ref } from 'vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import StaffDirectoryShell from '@/features/staff/components/directory/StaffDirectoryShell.vue'
import StaffDirectoryToolbar from '@/features/staff/components/directory/StaffDirectoryToolbar.vue'
import StaffDirectoryMobileList from '@/features/staff/components/directory/StaffDirectoryMobileList.vue'
import ParentForm from '@/features/staff/forms/ParentForm.vue'
import { useParentsStore } from '@/features/staff/stores/parentsStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useFloatingActionsTarget } from '@/shared/lib/composables/useFloatingActionsTarget.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import {
    useContextMenuStore,
    normalizeContextMenuEvent,
    isInteractiveRowClick
} from '@/shared/ui/navigation/stores/contextMenuStore.js'

const modalStore = useModalStore()
const { isFloatingActionsReady, floatingActionsTarget } = useFloatingActionsTarget()
const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const parentsStore = useParentsStore()
const menuStore = useContextMenuStore()

const activeTab = ref('parents')
const searchQuery = ref('')
const statusFilter = ref('all')

const tabItems = [
    { value: 'parents', label: 'Родители' },
    { value: 'invites', label: 'Приглашения' }
]

const statusFilterOptions = [
    { value: 'all', label: 'Все статусы' },
    { value: 'pending', label: 'Ожидает' },
    { value: 'active', label: 'Активный' },
    { value: 'blocked', label: 'Заблокирован' },
    { value: 'rejected', label: 'Отклонён' }
]

const statusLabels = {
    pending: 'Ожидает',
    active: 'Активный',
    blocked: 'Заблокирован',
    rejected: 'Отклонён'
}

const statusVariants = {
    pending: 'warning',
    active: 'success',
    blocked: 'danger',
    rejected: 'secondary'
}

const inviteStatusLabels = {
    active: 'Активно',
    used: 'Использовано',
    expired: 'Истекло',
    revoked: 'Отозвано'
}

const inviteStatusVariants = {
    active: 'success',
    used: 'secondary',
    expired: 'warning',
    revoked: 'danger'
}

const parentColumns = [
    { key: 'full_name', label: 'ФИО', width: 'minmax(220px, 1.4fr)' },
    { key: 'email', label: 'Email', width: 'minmax(200px, 1.2fr)' },
    { key: 'phone', label: 'Телефон', width: 'minmax(160px, 0.9fr)' },
    { key: 'status', label: 'Статус', width: 'minmax(140px, 0.7fr)' },
    { key: 'children', label: 'Дети', width: 'minmax(220px, 1.3fr)' },
    { key: 'actions', label: '', width: '64px', align: 'center' }
]

const parentTableColumns = parentColumns.map((column) => column.width).join(' ')

const inviteColumns = [
    { key: 'student', label: 'Ученик', width: 'minmax(200px, 1.2fr)' },
    { key: 'created_by', label: 'Создал', width: 'minmax(180px, 1fr)' },
    { key: 'code', label: 'Код', width: 'minmax(150px, 0.8fr)' },
    { key: 'status', label: 'Статус', width: 'minmax(150px, 0.7fr)' },
    { key: 'expires_at', label: 'Истекает', width: 'minmax(180px, 0.9fr)' },
    { key: 'actions', label: '', width: '64px', align: 'center' }
]

const inviteTableColumns = inviteColumns.map((column) => column.width).join(' ')

const parents = computed(() => parentsStore.parents)
const parentInvites = computed(() => parentsStore.parentInvites)
const isLoading = computed(() => parentsStore.isLoading)

const filteredParents = computed(() => {
    const query = searchQuery.value.trim().toLowerCase()
    return parents.value.filter((parent) => {
        if (statusFilter.value !== 'all' && parent.status !== statusFilter.value) {
            return false
        }
        if (!query) return true
        return [
            parent.first_name,
            parent.last_name,
            parent.full_name,
            parent.email,
            parent.phone
        ].some((value) => String(value || '').toLowerCase().includes(query))
    })
})

const getParentName = (parent) => {
    const fullName =
        parent?.full_name ||
        `${parent?.first_name || ''} ${parent?.last_name || ''}`.trim()
    return fullName || parent?.email || `ID: ${parent?.id}`
}

const getChildrenNames = (parent) => {
    const children = Array.isArray(parent?.children) ? parent.children : []
    if (children.length === 0) return '—'
    return children
        .map((child) => {
            const name =
                child?.full_name ||
                `${child?.first_name || ''} ${child?.last_name || ''}`.trim()
            return name || `ID: ${child?.student_id ?? child?.id}`
        })
        .join(', ')
}

const getInviteStatus = (invite) => {
    if (invite?.status) return invite.status
    if (invite?.used_by || invite?.used_at || invite?.consumed_at) return 'used'
    if (invite?.revoked_at) return 'revoked'
    if (invite?.expires_at) {
        const time = new Date(String(invite.expires_at).replace(' ', 'T')).getTime()
        if (Number.isFinite(time) && time < Date.now()) return 'expired'
    }
    return 'active'
}

const getInviteStudentName = (invite) =>
    invite?.student_name || invite?.student?.full_name || invite?.student?.name || '—'

const getInviteCreatorName = (invite) =>
    invite?.created_by_name ||
    invite?.created_by_staff?.full_name ||
    (invite?.created_by ? `ID: ${invite.created_by}` : '—')

const formatDateTime = (value) => {
    if (!value) return '—'
    const date = new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return String(value)
    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
}

const reloadParents = async ({ silent = false } = {}) => {
    const result = await parentsStore.loadParents({ limit: 200 })
    if (!result?.success && !silent) {
        errorModalStore.openErrorModal(result?.message || 'Не удалось загрузить родителей.')
    }
}

const reloadInvites = async ({ silent = false } = {}) => {
    const result = await parentsStore.loadParentInvites({ limit: 200 })
    if (!result?.success && !silent) {
        errorModalStore.openErrorModal(result?.message || 'Не удалось загрузить приглашения.')
    }
}

const reloadAll = async ({ silent = false } = {}) => {
    const [parentsResult, invitesResult] = await Promise.all([
        parentsStore.loadParents({ limit: 200 }),
        parentsStore.loadParentInvites({ limit: 200 })
    ])
    if (silent) return
    if (!parentsResult?.success) {
        errorModalStore.openErrorModal(
            parentsResult?.message || 'Не удалось загрузить родителей.'
        )
        return
    }
    if (!invitesResult?.success) {
        errorModalStore.openErrorModal(
            invitesResult?.message || 'Не удалось загрузить приглашения.'
        )
    }
}

const refreshActiveTab = async () => {
    if (activeTab.value === 'invites') {
        await reloadInvites()
    } else {
        await reloadParents()
    }
}

const handleTabChange = (tab) => {
    activeTab.value = tab
    refreshActiveTab()
}

const resetFilters = () => {
    searchQuery.value = ''
    statusFilter.value = 'all'
}

const openCreateModal = () => {
    modalStore.openModal('Добавить родителя', ParentForm, {
        mode: 'create',
        onSave: async () => {
            await reloadParents({ silent: true })
        }
    })
}

const openEditModal = (parent) => {
    modalStore.openModal('Редактирование родителя', ParentForm, {
        mode: 'edit',
        parent,
        onSave: async () => {
            await reloadParents({ silent: true })
        }
    })
}

const changeParentStatus = async (parent, status) => {
    const result = await parentsStore.updateParentStatus(parent.id, status)
    if (!result?.success) {
        errorModalStore.openErrorModal(
            result?.message || 'Не удалось обновить статус родителя.'
        )
        return
    }
    successModalStore.opensuccessModal(
        'Статус обновлён',
        `Статус родителя ${getParentName(parent)}: ${statusLabels[status] || status}.`
    )
}

const confirmDeleteParent = async (parent) => {
    await confirmAction({
        title: 'Удалить родителя?',
        message: `Родитель ${getParentName(parent)} будет удалён. Связи с учениками также будут удалены.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const result = await parentsStore.deleteParent(parent.id)
            if (!result?.success) {
                errorModalStore.openErrorModal(
                    result?.message || 'Не удалось удалить родителя.'
                )
                return false
            }
            successModalStore.opensuccessModal('Родитель удалён', 'Родитель успешно удалён.')
            return true
        }
    })
}

const confirmRevokeInvite = async (invite) => {
    await confirmAction({
        title: 'Отозвать приглашение?',
        message: `Приглашение для ученика ${getInviteStudentName(invite)} будет отозвано.`,
        variant: 'danger',
        confirmText: 'Отозвать',
        action: async () => {
            const result = await parentsStore.revokeParentInvite(invite.id)
            if (!result?.success) {
                errorModalStore.openErrorModal(
                    result?.message || 'Не удалось отозвать приглашение.'
                )
                return false
            }
            successModalStore.opensuccessModal(
                'Приглашение отозвано',
                'Приглашение успешно отозвано.'
            )
            await reloadInvites({ silent: true })
            return true
        }
    })
}

const confirmDeleteInvite = async (invite) => {
    await confirmAction({
        title: 'Удалить приглашение?',
        message: `Приглашение для ученика ${getInviteStudentName(invite)} будет удалено.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const result = await parentsStore.deleteParentInvite(invite.id)
            if (!result?.success) {
                errorModalStore.openErrorModal(
                    result?.message || 'Не удалось удалить приглашение.'
                )
                return false
            }
            successModalStore.opensuccessModal(
                'Приглашение удалено',
                'Приглашение успешно удалено.'
            )
            await reloadInvites({ silent: true })
            return true
        }
    })
}

const getParentActions = (parent) => {
    const items = []
    if (parent.status === 'pending') {
        items.push({
            label: 'Одобрить',
            icon: 'check',
            action: () => changeParentStatus(parent, 'active')
        })
        items.push({
            label: 'Отклонить',
            icon: 'close',
            danger: true,
            action: () => changeParentStatus(parent, 'rejected')
        })
    } else if (parent.status === 'active') {
        items.push({
            label: 'Заблокировать',
            icon: 'close-cross',
            danger: true,
            action: () => changeParentStatus(parent, 'blocked')
        })
    } else {
        items.push({
            label: 'Активировать',
            icon: 'check',
            action: () => changeParentStatus(parent, 'active')
        })
    }
    items.push({
        label: 'Редактировать',
        icon: 'edit',
        action: () => openEditModal(parent)
    })
    items.push({
        label: 'Удалить',
        icon: 'trash',
        danger: true,
        action: () => confirmDeleteParent(parent)
    })
    return items
}

const openParentActionsMenu = (parent, event) => {
    if (!parent) return
    event?.preventDefault?.()
    menuStore.showMenu(
        normalizeContextMenuEvent(event),
        getParentActions(parent),
        parent
    )
}

const getInviteActions = (invite) => [
    {
        label: 'Отозвать',
        icon: 'close-cross',
        disabled: getInviteStatus(invite) !== 'active',
        action: () => confirmRevokeInvite(invite)
    },
    {
        label: 'Удалить',
        icon: 'trash',
        danger: true,
        action: () => confirmDeleteInvite(invite)
    }
]

const openInviteActionsMenu = (invite, event) => {
    if (!invite) return
    event?.preventDefault?.()
    menuStore.showMenu(
        normalizeContextMenuEvent(event),
        getInviteActions(invite),
        invite
    )
}

const openParentRowMenu = (parent, rowIndex, event) => {
    if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
    openParentActionsMenu(parent, event)
}

const openInviteRowMenu = (invite, rowIndex, event) => {
    if (!event || menuStore.isVisible || isInteractiveRowClick(event)) return
    openInviteActionsMenu(invite, event)
}

onMounted(async () => {
    await reloadAll()
})
</script>

<template>
    <StaffDirectoryShell
        class="group parents-page"
        :class="{ full__screen: modalStore.isFullScreen === true }"
    >
        <div class="parents-tabs-row f faic fjcsb g12 fw-w w-100">
            <AppTabs
                :model-value="activeTab"
                :items="tabItems"
                aria-label="Разделы родителей"
                @update:model-value="handleTabChange"
            />
        </div>

        <template v-if="activeTab === 'parents'">
            <StaffDirectoryToolbar
                v-model="searchQuery"
                input-id="parents-search"
                placeholder="Поиск по ФИО, email или телефону"
                aria-label="Поиск родителей"
                class="parents-toolbar d__none__1040"
            >
                <template #actions>
                    <div class="parents-filter">
                        <AppSelect
                            id="parents-status-filter"
                            v-model="statusFilter"
                            :options="statusFilterOptions"
                            placeholder="Все статусы"
                            :searchable="false"
                            aria-label="Фильтр по статусу"
                        />
                    </div>
                    <AppButton
                        type="button"
                        variant="secondary"
                        icon-only
                        title="Обновить список"
                        aria-label="Обновить список"
                        hint-u="Обновить список"
                        @click="reloadParents()"
                    >
                        <AppIcon name="reset-icon" size="18" />
                    </AppButton>
                </template>
            </StaffDirectoryToolbar>

            <AppEmptyState
                v-if="!isLoading && filteredParents.length === 0"
                icon="search"
                :title="
                    searchQuery || statusFilter !== 'all'
                        ? 'Родители не найдены'
                        : 'Родителей пока нет'
                "
                :description="
                    searchQuery || statusFilter !== 'all'
                        ? 'Попробуйте изменить параметры поиска или сбросить фильтры'
                        : 'Добавьте первого родителя в систему'
                "
                class="table__no-data"
            >
                <AppButton
                    v-if="searchQuery || statusFilter !== 'all'"
                    variant="outline"
                    class="h-40 px-16 f-s-11"
                    @click="resetFilters"
                >
                    Сбросить фильтры
                </AppButton>
            </AppEmptyState>
            <AppDataTable
                v-else
                class="parents-table"
                :columns="parentColumns"
                :rows="filteredParents"
                :columns-template="parentTableColumns"
                row-key="id"
                :loading="isLoading"
                loading-text="Загрузка родителей..."
                :empty="!isLoading && filteredParents.length === 0"
                empty-title="Родители не найдены"
                empty-description="Попробуйте изменить параметры поиска или фильтр статуса"
                @row-click="openParentRowMenu"
                @row-contextmenu="openParentActionsMenu"
            >
                <template #cell-full_name="{ row }">
                    <span class="parents-cell-strong">{{ getParentName(row) }}</span>
                </template>
                <template #cell-email="{ row }">
                    <span>{{ row.email || '—' }}</span>
                </template>
                <template #cell-phone="{ row }">
                    <span>{{ row.phone || '—' }}</span>
                </template>
                <template #cell-status="{ row }">
                    <AppBadge :variant="statusVariants[row.status] || 'default'">
                        {{ statusLabels[row.status] || row.status || '—' }}
                    </AppBadge>
                </template>
                <template #cell-children="{ row }">
                    <span>{{ getChildrenNames(row) }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <div class="f faic fjcc parents-actions">
                        <AppButton
                            type="button"
                            variant="secondary"
                            icon-only
                            class="row-actions-btn"
                            title="Действия"
                            aria-label="Действия"
                            hint-u="Действия"
                            @click.stop="openParentActionsMenu(row, $event)"
                            @contextmenu.stop.prevent="openParentActionsMenu(row, $event)"
                        >
                            <AppIcon name="dots-horizontal" size="20" />
                        </AppButton>
                    </div>
                </template>
            </AppDataTable>

            <StaffDirectoryMobileList>
                <div class="filtered__mobile f fdc g6 w-100">
                    <div class="f g12 fjcsb faic w-100">
                        <AppSearchBar
                            id="parents-mobile-search"
                            v-model="searchQuery"
                            placeholder="Поиск по ФИО, email или телефону"
                            aria-label="Поиск родителей"
                        />
                    </div>
                    <div class="f faic g6 fw w-100">
                        <div class="parents-filter f-g-1 min-w-0">
                            <AppSelect
                                id="parents-mobile-status-filter"
                                v-model="statusFilter"
                                :options="statusFilterOptions"
                                placeholder="Все статусы"
                                :searchable="false"
                                aria-label="Фильтр по статусу"
                            />
                        </div>
                        <AppButton
                            type="button"
                            variant="secondary"
                            icon-only
                            title="Обновить список"
                            aria-label="Обновить список"
                            hint-u="Обновить список"
                            @click="reloadParents()"
                        >
                            <AppIcon name="reset-icon" size="18" />
                        </AppButton>
                    </div>
                </div>
                <div v-if="isLoading" class="parents-mobile-state">Загрузка родителей...</div>
                <div v-else-if="filteredParents.length === 0" class="parents-mobile-state">
                    Родители не найдены
                </div>
                <template v-else>
                    <article
                        v-for="parent in filteredParents"
                        :key="'mob-parent-' + parent.id"
                        class="parents-mobile-card f fdc g12"
                    >
                        <div class="f faic fjcsb g12 fw-w">
                            <strong>{{ getParentName(parent) }}</strong>
                            <AppBadge :variant="statusVariants[parent.status] || 'default'">
                                {{ statusLabels[parent.status] || parent.status || '—' }}
                            </AppBadge>
                        </div>
                        <div class="f fdc g6 f-s-13">
                            <span><strong>Email:</strong> {{ parent.email || '—' }}</span>
                            <span><strong>Телефон:</strong> {{ parent.phone || '—' }}</span>
                            <span><strong>Дети:</strong> {{ getChildrenNames(parent) }}</span>
                        </div>
                        <div class="f faic g6 fw parents-actions">
                            <AppButton
                                v-if="parent.status === 'pending'"
                                type="button"
                                variant="primary"
                                icon-only
                                title="Одобрить родителя"
                                aria-label="Одобрить родителя"
                                hint-u="Одобрить родителя"
                                @click="changeParentStatus(parent, 'active')"
                            >
                                <AppIcon name="check" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                v-if="parent.status === 'pending'"
                                type="button"
                                variant="danger"
                                icon-only
                                title="Отклонить родителя"
                                aria-label="Отклонить родителя"
                                hint-u="Отклонить родителя"
                                @click="changeParentStatus(parent, 'rejected')"
                            >
                                <AppIcon name="close" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                v-if="parent.status === 'active'"
                                type="button"
                                variant="danger"
                                icon-only
                                title="Заблокировать родителя"
                                aria-label="Заблокировать родителя"
                                hint-u="Заблокировать родителя"
                                @click="changeParentStatus(parent, 'blocked')"
                            >
                                <AppIcon name="close-cross" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                v-if="parent.status === 'blocked' || parent.status === 'rejected'"
                                type="button"
                                variant="primary"
                                icon-only
                                title="Активировать родителя"
                                aria-label="Активировать родителя"
                                hint-u="Активировать родителя"
                                @click="changeParentStatus(parent, 'active')"
                            >
                                <AppIcon name="check" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="secondary"
                                icon-only
                                title="Редактировать родителя"
                                aria-label="Редактировать родителя"
                                hint-u="Редактировать родителя"
                                @click="openEditModal(parent)"
                            >
                                <AppIcon name="edit" size="18" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="danger"
                                icon-only
                                title="Удалить родителя"
                                aria-label="Удалить родителя"
                                hint-u="Удалить родителя"
                                @click="confirmDeleteParent(parent)"
                            >
                                <AppIcon name="trash" size="18" color="var(--white)" />
                            </AppButton>
                        </div>
                    </article>
                </template>
            </StaffDirectoryMobileList>
        </template>

        <template v-else>
            <div class="parents-invites-toolbar f faic fjcsb g12 fw-w w-100">
                <div class="f fdc g4">
                    <strong class="parents-section-title">Приглашения родителей</strong>
                    <span class="parents-section-subtitle">Всего: {{ parentInvites.length }}</span>
                </div>
                <AppButton
                    type="button"
                    variant="secondary"
                    icon-only
                    title="Обновить приглашения"
                    aria-label="Обновить приглашения"
                    hint-u="Обновить приглашения"
                    @click="reloadInvites()"
                >
                    <AppIcon name="reset-icon" size="18" />
                </AppButton>
            </div>

            <AppEmptyState
                v-if="!isLoading && parentInvites.length === 0"
                icon="search"
                title="Приглашений пока нет"
                description="Приглашения родителей будут отображаться здесь"
                class="table__no-data"
            />
            <AppDataTable
                v-else
                class="parents-table"
                :columns="inviteColumns"
                :rows="parentInvites"
                :columns-template="inviteTableColumns"
                row-key="id"
                :loading="isLoading"
                loading-text="Загрузка приглашений..."
                :empty="!isLoading && parentInvites.length === 0"
                empty-title="Приглашений пока нет"
                empty-description="Приглашения родителей будут отображаться здесь"
                @row-click="openInviteRowMenu"
                @row-contextmenu="openInviteActionsMenu"
            >
                <template #cell-student="{ row }">
                    <span>{{ getInviteStudentName(row) }}</span>
                </template>
                <template #cell-created_by="{ row }">
                    <span>{{ getInviteCreatorName(row) }}</span>
                </template>
                <template #cell-code="{ row }">
                    <span>{{ row.code || '—' }}</span>
                </template>
                <template #cell-status="{ row }">
                    <AppBadge
                        :variant="inviteStatusVariants[getInviteStatus(row)] || 'default'"
                    >
                        {{ inviteStatusLabels[getInviteStatus(row)] || getInviteStatus(row) }}
                    </AppBadge>
                </template>
                <template #cell-expires_at="{ row }">
                    <span>{{ formatDateTime(row.expires_at) }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <div class="f faic fjcc parents-actions">
                        <AppButton
                            type="button"
                            variant="secondary"
                            icon-only
                            class="row-actions-btn"
                            title="Действия"
                            aria-label="Действия"
                            hint-u="Действия"
                            @click.stop="openInviteActionsMenu(row, $event)"
                            @contextmenu.stop.prevent="openInviteActionsMenu(row, $event)"
                        >
                            <AppIcon name="dots-horizontal" size="20" />
                        </AppButton>
                    </div>
                </template>
            </AppDataTable>

            <StaffDirectoryMobileList>
                <div v-if="isLoading" class="parents-mobile-state">Загрузка приглашений...</div>
                <div v-else-if="parentInvites.length === 0" class="parents-mobile-state">
                    Приглашений пока нет
                </div>
                <template v-else>
                    <article
                        v-for="invite in parentInvites"
                        :key="'mob-invite-' + invite.id"
                        class="parents-mobile-card f fdc g12"
                    >
                        <div class="f faic fjcsb g12 fw-w">
                            <strong>{{ getInviteStudentName(invite) }}</strong>
                            <AppBadge
                                :variant="
                                    inviteStatusVariants[getInviteStatus(invite)] || 'default'
                                "
                            >
                                {{
                                    inviteStatusLabels[getInviteStatus(invite)] ||
                                    getInviteStatus(invite)
                                }}
                            </AppBadge>
                        </div>
                        <div class="f fdc g6 f-s-13">
                            <span><strong>Создал:</strong> {{ getInviteCreatorName(invite) }}</span>
                            <span><strong>Код:</strong> {{ invite.code || '—' }}</span>
                            <span><strong>Истекает:</strong> {{ formatDateTime(invite.expires_at) }}</span>
                        </div>
                        <div class="f faic g6 fw parents-actions">
                            <AppButton
                                type="button"
                                variant="secondary"
                                icon-only
                                title="Отозвать приглашение"
                                aria-label="Отозвать приглашение"
                                hint-u="Отозвать приглашение"
                                :disabled="getInviteStatus(invite) !== 'active'"
                                @click="confirmRevokeInvite(invite)"
                            >
                                <AppIcon name="close-cross" size="18" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="danger"
                                icon-only
                                title="Удалить приглашение"
                                aria-label="Удалить приглашение"
                                hint-u="Удалить приглашение"
                                @click="confirmDeleteInvite(invite)"
                            >
                                <AppIcon name="trash" size="18" color="var(--white)" />
                            </AppButton>
                        </div>
                    </article>
                </template>
            </StaffDirectoryMobileList>
        </template>

        <Teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
            <AppButton
                v-if="activeTab === 'parents'"
                class="floating-action-btn floating-action-btn--success f faic fjcc pointer"
                title="Добавить родителя"
                aria-label="Добавить родителя"
                hint-u="Добавить родителя"
                @click="openCreateModal"
            >
                <AppIcon name="user-add" size="24" color="var(--white)" />
            </AppButton>
        </Teleport>
    </StaffDirectoryShell>
</template>

<style scoped>
.parents-page {
    min-height: 0;
}

.parents-tabs-row {
    flex-shrink: 0;
}

.parents-add-btn {
    white-space: nowrap;
}

.parents-toolbar {
    flex-shrink: 0;
}

.parents-toolbar :deep(.staff-directory-toolbar__actions) {
    width: auto;
    flex: 0 0 auto;
    justify-content: flex-end;
}

.parents-filter {
    min-width: 220px;
    max-width: 300px;
}

.parents-invites-toolbar {
    flex-shrink: 0;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.parents-section-title {
    color: var(--blue__white);
    font-size: var(--font-size-14);
    font-weight: 700;
}

.parents-section-subtitle {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
}

.parents-cell-strong {
    font-weight: 600;
}

.parents-table {
    min-height: 240px;
    max-height: 100%;
}

.parents-table :deep(.app-data-table__cell) {
    color: var(--interactive-color);
}

.parents-mobile-card {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    color: var(--interactive-color);
}

.parents-mobile-card:last-child {
    box-shadow: none;
}

.parents-mobile-state {
    padding: var(--padding-12);
    color: var(--text-muted);
}

.parents-actions {
    flex-wrap: wrap;
}

@media (max-width: 1040px) {
    .parents-table {
        display: none !important;
    }

    .parents-filter {
        min-width: 0;
        max-width: none;
        width: 100%;
    }
}
</style>
