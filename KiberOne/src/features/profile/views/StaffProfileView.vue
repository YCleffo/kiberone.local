<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { fetchStaffProfile } from '@/features/staff/public/staffProfile.js'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { unwrapApiData, getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import ProfileViewBase from '@/features/profile/components/ProfileViewBase.vue'
import ProfileAccountForm from '@/features/profile/components/ProfileAccountForm.vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import ProfileGroupMembersModal from '@/features/profile/components/ProfileGroupMembersModal.vue'
import { StaffForm } from '@/features/staff/public/staffEditor.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getRoleLabel } from '@/shared/lib/roleLabels.js'

const route = useRoute()
const authStore = useAuthStore()
const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const errorModalStore = useErrorModalStore()

const profile = ref(null)
const permissions = ref({ can_edit: false, can_manage_groups: false })
const isLoading = ref(true)

const staffId = computed(() => Number(route.params.staffId || 0))
const formattedBirthdate = computed(() => {
    if (!profile.value?.birthdate) return ''
    const date = new Date(profile.value.birthdate)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' })
})

const loadProfile = async () => {
    if (!staffId.value) return
    isLoading.value = true
    try {
        const response = await fetchStaffProfile(staffId.value)
        const payload = unwrapApiData(response)
        profile.value = payload.profile || null
        permissions.value = payload.permissions || { can_edit: false, can_manage_groups: false }
        if (!profile.value) throw new Error('Профиль сотрудника не найден')
    } catch (error) {
        profile.value = null
        errorModalStore.openErrorModal(
            getApiErrorMessage(error, 'Не удалось загрузить профиль сотрудника.')
        )
    } finally {
        isLoading.value = false
    }
}

const openEdit = () => {
    if (!permissions.value.can_edit || !profile.value) return
    if (Number(authStore.account?.id) === staffId.value) {
        modalStore.openModal('Редактирование профиля', ProfileAccountForm, { modalClass: 'profile-modal', onSave: loadProfile })
        return
    }
    modalStore.openModal('Редактирование сотрудника', StaffForm, {
        user: profile.value,
        onSave: loadProfile
    })
}

const openGroup = (group) => {
    const title = group?.group_name || group?.name || 'Группы сотрудника'
    modalStore.openModal(title, ProfileGroupMembersModal, {
        group,
        groups: profile.value?.groups || [],
        modalClass: 'profile-modal profile-group-modal'
    })
}

onMounted(async () => {
    await groupsStore.loadGroups()
    await loadProfile()
})

watch(staffId, loadProfile)

usePageActions({
    id: 'staff-profile-edit',
    label: 'Редактировать профиль',
    icon: 'edit',
    get hidden() {
        return !profile.value || !permissions.value.can_edit
    },
    action: openEdit
})
</script>

<template>
    <AppLoading v-if="isLoading" text="Загружаем профиль..." class="profile-page-state h-100" />

    <div v-else-if="!profile" class="profile-page-state f fdc faic fjcc g12 h-100">
        <AppIcon name="lk" size="48" color="var(--interactive-color)" />
        <strong>Профиль сотрудника недоступен</strong>
    </div>

    <ProfileViewBase
        v-else
        :first-name="profile.first_name"
        :last-name="profile.last_name"
        :avatar="profile.avatar"
        :email="profile.email"
        :formatted-birthdate="formattedBirthdate"
        :role-label="getRoleLabel(profile.role, 'Сотрудник')"
        :user-groups="profile.groups || []"
        :last-visit="profile.last_visit"
        :is-online="Boolean(profile.online)"
        :can-edit="Boolean(permissions.can_edit)"
        :can-edit-groups="Boolean(permissions.can_manage_groups)"
        :show-sessions="false"
        :show-logout="false"
        show-birthdate
        show-groups
        @edit-field="openEdit"
        @open-group="openGroup"
    />
</template>
<style scoped>
.profile-page-state {
    color: var(--interactive-color);
}
</style>
