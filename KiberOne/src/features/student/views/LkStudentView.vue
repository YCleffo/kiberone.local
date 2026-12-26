<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { onMounted, onBeforeUnmount, computed } from 'vue'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import {
    ProfileViewBase,
    ProfileAccountForm,
    useUserProfileState
} from '@/features/profile/public/profileView.js'
import { ActiveSessionsPanel, useProfileSessions } from '@/features/profile/public/sessions.js'

const userStore = useUserStore()
const modalStore = useModalStore()
const { activeSessionsCount, handleProfileKeyDown, loadSessionsCount } =
    useProfileSessions('ученика')
const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)

const { first_name, last_name, avatars, email, lastVisit, isOnline, formattedDateRu } =
    useUserProfileState({ userStore, modalStore })

const selectFieldToEdit = () => {
    modalStore.openModal('Редактирование профиля', ProfileAccountForm, {
        modalClass: 'profile-modal'
    })
}

onMounted(async () => {
    userStore.restoreSession()
    await userStore.getUser()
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
    action: selectFieldToEdit
})
</script>

<template>
    <ProfileViewBase
        :first-name="first_name"
        :last-name="last_name"
        :avatar="avatars"
        :email="email"
        :formatted-birthdate="formattedDateRu"
        role-label="Ученик"
        :active-sessions-count="activeSessionsCount"
        :last-visit="lastVisit"
        :is-online="isOnline"
        show-birthdate
        :is-headers-controls="isHeadersControls"
        @edit-field="selectFieldToEdit"
        @logout="handleLogout"
    >
        <template #sessions>
            <ActiveSessionsPanel />
        </template>
    </ProfileViewBase>
</template>
