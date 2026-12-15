<script setup>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { onMounted, onBeforeUnmount, computed } from 'vue'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useChatConnectivityStore } from '@/features/chat/stores/modules/connectivityStore'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import ProfileViewBase from '@/features/profile/components/ProfileViewBase.vue'
import ActiveSessionsPanel from '@/features/profile/components/ActiveSessionsPanel.vue'
import ProfileGroupMembersModal from '@/features/profile/components/ProfileGroupMembersModal.vue'
import { useRouter } from 'vue-router'
import { useProfileSessions } from '@/features/profile/composables/useProfileSessions.js'
import { useUserProfileState } from '@/features/profile/composables/useUserProfileState.js'
import { getRoleLabel } from '@/features/auth/lib/roleLabels.js'

const router = useRouter()
const groupsStore = useGroupsStore()
const userStore = useUserStore()
const connectivityStore = useChatConnectivityStore()
const modalStore = useModalStore()
const successModalStore = useSuccessModalStore()
const { activeSessionsCount, handleProfileKeyDown, loadSessionsCount } =
    useProfileSessions('сотрудника')

const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)
const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)

modalStore.loadStateFromLocalStorage()

const {
    error,
    selectedField,
    inlineEditField,
    inlineEditValue,
    first_name,
    last_name,
    avatars,
    email,
    role,
    userGroups,
    lastVisit,
    isOnline,
    formattedDateRu,
    openFieldEditor,
    startInlineEdit,
    cancelInlineEdit
} = useUserProfileState({ userStore, modalStore })

const translatedRole = computed(() => getRoleLabel(role.value, ''))

let isSaving = false
const saveInlineEdit = async (field) => {
    if (isSaving) return
    isSaving = true
    const value = inlineEditValue.value.trim()
    if (!value) {
        cancelInlineEdit()
        isSaving = false
        return
    }
    const originalValue = field === 'first_name' ? first_name.value : last_name.value
    if (value === originalValue) {
        cancelInlineEdit()
        isSaving = false
        return
    }
    try {
        await userStore.updateUser(field, value)
    } catch (err) {
        schoolConsole.error('Не удалось сохранить поле профиля', err)
    } finally {
        cancelInlineEdit()
        isSaving = false
    }
}

const handleEditField = (field, value) => {
    let initialVal = value
    if (field === 'groups') {
        initialVal = userStore.user?.admin_groups?.map((g) => g.group_id) || []
    }

    openFieldEditor(field, initialVal, {
        sendCodeRequest: sendCode,
        onClose: endChange,
        onSendCode: sendCode,
        onSave: updateField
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

const endChange = () => {
    modalStore.closeModal()
}

const forceEndChange = () => {
    modalStore.resetBeforeClose()
    modalStore.closeModal()
}

const sendCode = async (newEmailValue) => {
    await userStore.sendConfirmCode(newEmailValue)
    if (modalStore.params) {
        modalStore.params.btnVisible = true
        modalStore.params.step = userStore.step
    }
}

const updateField = async (payload) => {
    try {
        if (payload.field === 'birthdate') {
            await userStore.updateUser(payload.field, payload.value)
        } else if (payload.field === 'password') {
            await userStore.updatePassword(payload.oldPassword, payload.newPassword)
            forceEndChange()
            await userStore.logout({ silent: false })
            router.push({ name: 'login' })
            return
        } else if (payload.field === 'avatar') {
            await userStore.updateAvatar(payload.avatar)
        } else if (payload.field === 'email') {
            await userStore.updateEmail(payload.newEmail, payload.confirmCode)
        } else {
            await userStore.updateUser(payload.field, payload.value)
        }
        error.value = null
        forceEndChange()
        successModalStore.opensuccessModal('Успех', 'Данные успешно обновлены')
    } catch {
        error.value = 'Ошибка при обновлении данных'
    }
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

const handleLogout = () => {
    userStore.logout()
    modalStore.closeSetting('isMobileHeadMenuOpen')
    modalStore.closeSetting('isMenuOpenRight')
    router.push({ name: 'login' })
}
</script>

<template>
    <ProfileViewBase
        v-model:inline-edit-value="inlineEditValue"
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
        :selected-field="selectedField"
        :inline-edit-field="inlineEditField"
        :is-headers-controls="isHeadersControls"
        :is-menu-open-right="isMenuOpenRight"
        show-name-fields
        show-birthdate
        show-groups
        logout-class="logout-tile"
        @edit-field="handleEditField"
        @start-inline-edit="startInlineEdit"
        @save-inline-edit="saveInlineEdit"
        @cancel-inline-edit="cancelInlineEdit"
        @open-group="openGroup"
        @logout="handleLogout"
    >
        <template #sessions>
            <ActiveSessionsPanel />
        </template>
    </ProfileViewBase>
</template>
