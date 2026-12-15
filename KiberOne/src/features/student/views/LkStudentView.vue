<script setup>
import { onMounted, onBeforeUnmount, computed } from 'vue'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import ProfileViewBase from '@/features/profile/components/ProfileViewBase.vue'
import ActiveSessionsPanel from '@/features/profile/components/ActiveSessionsPanel.vue'
import { useRouter } from 'vue-router'
import { useProfileSessions } from '@/features/profile/composables/useProfileSessions.js'
import { useUserProfileState } from '@/features/profile/composables/useUserProfileState.js'

const router = useRouter()
const userStore = useUserStore()
const modalStore = useModalStore()
const successModalStore = useSuccessModalStore()
const { activeSessionsCount, handleProfileKeyDown, loadSessionsCount } =
    useProfileSessions('ученика')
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
    lastVisit,
    isOnline,
    formattedDateRu,
    openFieldEditor,
    startInlineEdit,
    cancelInlineEdit
} = useUserProfileState({ userStore, modalStore })

const selectFieldToEdit = (field, value) => {
    openFieldEditor(field, value, {
        sendCodeRequest: sendCode,
        onClose: endChange,
        onSendCode: sendCode,
        onSave: updateField
    })
}

let isSavingInline = false
const saveInlineEdit = async (field) => {
    if (isSavingInline) return
    const value = inlineEditValue.value.trim()
    const originalValue = field === 'first_name' ? first_name.value : last_name.value
    if (!value || value === originalValue) {
        cancelInlineEdit()
        return
    }

    isSavingInline = true
    try {
        await userStore.updateStudent(field, value)
    } finally {
        cancelInlineEdit()
        isSavingInline = false
    }
}

const endChange = () => {
    modalStore.closeModal()
}

const forceEndChange = () => {
    modalStore.resetBeforeClose()
    modalStore.closeModal()
}

const sendCode = async (newEmailValue) => {
    await userStore.sendConfirmCodeUser(newEmailValue)
    if (modalStore.params) {
        modalStore.params.btnVisible = true
        modalStore.params.step = userStore.step
    }
}

const updateField = async (payload) => {
    try {
        if (payload.field === 'password') {
            await userStore.updateStudentPassword(payload.oldPassword, payload.newPassword)
            forceEndChange()
            await userStore.logout({ silent: false })
            router.push({ name: 'login' })
            return
        } else if (payload.field === 'avatar') {
            await userStore.updateStudentAvatar(payload.avatar)
        } else if (payload.field === 'email') {
            await userStore.updateStudentEmail(payload.newEmail, payload.confirmCode)
        } else {
            await userStore.updateStudent(payload.field, payload.value)
        }
        forceEndChange()
        successModalStore.opensuccessModal('Успех', 'Данные успешно обновлены')
    } catch {
        error.value = 'Ошибка при обновлении данных'
    }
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
        role-label="Ученик"
        :active-sessions-count="activeSessionsCount"
        :selected-field="selectedField"
        :last-visit="lastVisit"
        :is-online="isOnline"
        :inline-edit-field="inlineEditField"
        show-name-fields
        show-birthdate
        :is-headers-controls="isHeadersControls"
        :is-menu-open-right="isMenuOpenRight"
        user-info-class="student"
        avatar-hover-class="avatar__hover__user"
        @edit-field="selectFieldToEdit"
        @start-inline-edit="startInlineEdit"
        @save-inline-edit="saveInlineEdit"
        @cancel-inline-edit="cancelInlineEdit"
        @logout="handleLogout"
    >
        <template #sessions>
            <ActiveSessionsPanel />
        </template>
    </ProfileViewBase>
</template>
