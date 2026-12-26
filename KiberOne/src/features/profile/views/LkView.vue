<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { onMounted, onBeforeUnmount, computed } from 'vue'
import { useUserStore } from '@/features/student/public/user.js'
import { useChatConnectivityStore } from '@/features/chat/public/connectivity.js'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import ProfileViewBase from '@/features/profile/components/ProfileViewBase.vue'
import ProfileAccountForm from '@/features/profile/components/ProfileAccountForm.vue'
import ActiveSessionsPanel from '@/features/profile/components/ActiveSessionsPanel.vue'
import ProfileGroupMembersModal from '@/features/profile/components/ProfileGroupMembersModal.vue'
import { useProfileSessions } from '@/features/profile/composables/useProfileSessions.js'
import { useUserProfileState } from '@/features/profile/composables/useUserProfileState.js'
import { getRoleLabel } from '@/shared/lib/roleLabels.js'

const groupsStore = useGroupsStore()
const userStore = useUserStore()
const connectivityStore = useChatConnectivityStore()
const modalStore = useModalStore()
const { activeSessionsCount, handleProfileKeyDown, loadSessionsCount } =
    useProfileSessions('сотрудника')

const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)

const {
    first_name,
    last_name,
    avatars,
    email,
    role,
    userGroups,
    lastVisit,
    isOnline,
    formattedDateRu
} = useUserProfileState({ userStore, modalStore })

const translatedRole = computed(() => getRoleLabel(role.value, ''))

const handleEditField = () => {
    modalStore.openModal('Редактирование профиля', ProfileAccountForm, {
        modalClass: 'profile-modal'
    })
}

const openGroup = (group) => {
    const title = group?.group_name || group?.name || 'Мои группы'
    modalStore.openModal(title, ProfileGroupMembersModal, {
        group,
        groups: userGroups.value,
        modalClass: 'profile-modal profile-group-modal'
    })
}

onMounted(async () => {
    userStore.restoreSession()
    await userStore.refreshCurrentUser()
    if (userStore.user?.id) {
        await userStore.fetchAdminGroups(userStore.user.id)
    }
    await groupsStore.loadGroups()
    await loadSessionsCount()
    document.addEventListener('keydown', handleProfileKeyDown)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleProfileKeyDown)
})

const handleLogout = () => userStore.logout()

usePageActions({
    id: 'profile-edit',
    label: 'Редактировать профиль',
    icon: 'edit',
    action: handleEditField
})
</script>

<template>
    <ProfileViewBase
        :first-name="first_name"
        :last-name="last_name"
        :avatar="avatars"
        :email="email"
        :formatted-birthdate="formattedDateRu"
        :role-label="translatedRole"
        :user-groups="userGroups"
        :active-sessions-count="activeSessionsCount"
        :last-visit="lastVisit"
        :is-online="isOnline || connectivityStore.isOnline"
        :is-headers-controls="isHeadersControls"
        show-birthdate
        show-groups
        logout-class="logout-tile"
        @edit-field="handleEditField"
        @open-group="openGroup"
        @logout="handleLogout"
    >
        <template #sessions>
            <ActiveSessionsPanel />
        </template>
    </ProfileViewBase>
</template>
