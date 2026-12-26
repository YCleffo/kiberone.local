<script setup>
import { resetStaffPassword, updateStaffGroups, updateStaff, createStaff } from '@/features/staff/services/staffApi.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { ref, computed, onMounted } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { ShowPasswordModal } from '@/features/auth/public/credentials.js'
import { useUserStore } from '@/features/student/public/user.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { roleMapToDb } from '@/shared/lib/roleLabels.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import { ProfileEditorCore } from '@/features/profile/public/profileView.js'
import { withProfileAvatar } from '@/shared/lib/http/profilePayload.js'

const props = defineProps({
    mode: {
        type: String,
        default: 'edit',
        validator: (value) => ['create', 'edit'].includes(value)
    },
    user: {
        type: Object,
        default: () => ({})
    },
    onSave: {
        type: Function,
        default: null
    }
})

const isCreateMode = computed(() => props.mode === 'create')

const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const toastStore = useToastStore()
const errorModalStore = useErrorModalStore()
const userStore = useUserStore()

const first_name = ref(props.user?.first_name || '')
const last_name = ref(props.user?.last_name || '')
const email = ref(props.user?.email || '')
const password = ref('')
const birthdate = ref(String(props.user?.birthdate || '').slice(0, 10))
const avatarFile = ref(null)

const currentUser = computed(() => userStore.user || userStore.getUser?.())
const isTargetSuperAdmin = computed(
    () => props.user?.isSuperAdmin === true || roleMapToDb(props.user?.role) === 'superadmin'
)
const currentUserIsSuperAdmin = computed(() => {
    const user = currentUser.value
    return user?.isSuperAdmin === true || roleMapToDb(user?.role) === 'superadmin'
})
const currentUserIsAdmin = computed(
    () => currentUserIsSuperAdmin.value || roleMapToDb(currentUser.value?.role) === 'admin'
)
const isSelf = computed(() => Number(currentUser.value?.id) === Number(props.user?.id))
const canEditRole = computed(
    () => isCreateMode.value || (!isSelf.value && !isTargetSuperAdmin.value && currentUserIsAdmin.value)
)
const canEditGroups = computed(
    () => isCreateMode.value || (!isTargetSuperAdmin.value && currentUserIsAdmin.value)
)
const canResetPassword = computed(
    () => !isCreateMode.value && !isTargetSuperAdmin.value && currentUserIsAdmin.value
)

const role = ref(
    isTargetSuperAdmin.value ? 'superadmin' : roleMapToDb(props.user?.role || 'assistant')
)

const baseRoleOptions = [
    { value: 'admin', label: 'Администратор' },
    { value: 'tutor', label: 'Тьютор' },
    { value: 'assistant', label: 'Помощник' }
]

const roleOptions = computed(() => {
    if (isCreateMode.value) {
        return currentUserIsSuperAdmin.value
            ? [{ value: 'superadmin', label: 'Суперадмин' }, ...baseRoleOptions]
            : baseRoleOptions
    }
    return isTargetSuperAdmin.value
        ? [{ value: 'superadmin', label: 'Суперадмин' }, ...baseRoleOptions]
        : baseRoleOptions
})

// Groups: normalize to numbers for reliable comparison
const originalGroupIds = (props.user?.groups || props.user?.admin_groups || []).map((g) =>
    Number(g.id ?? g.group_id)
)
const originalRole = isTargetSuperAdmin.value
    ? 'superadmin'
    : roleMapToDb(props.user?.role || 'assistant')

const selectedGroups = ref([...originalGroupIds])

const getGroupId = (group) => Number(group?.id ?? group?.group_id)
const isGroupSelected = (group) => {
    const id = getGroupId(group)
    return id > 0 && selectedGroups.value.some((value) => Number(value) === id)
}
const toggleGroup = (group) => {
    if (!canEditGroups.value) return
    const id = getGroupId(group)
    if (!id) return
    const index = selectedGroups.value.findIndex((value) => Number(value) === id)
    if (index >= 0) {
        selectedGroups.value = selectedGroups.value.filter((value) => Number(value) !== id)
    } else {
        selectedGroups.value = [...selectedGroups.value, id]
    }
}
const clearSelectedGroups = () => {
    if (!canEditGroups.value) return
    selectedGroups.value = []
}

const snapshotForm = () => ({
    first_name: first_name.value,
    last_name: last_name.value,
    email: email.value,
    password: password.value,
    birthdate: birthdate.value,
    avatar: avatarFile.value ? avatarFile.value.name : null,
    role: canEditRole.value ? role.value : originalRole,
    groups: [...selectedGroups.value].map(Number).sort((a, b) => a - b)
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm)
useFormSafety(isDirty)

const { isLoading: isSubmitting, execute: executeSaveChanges } = useAsyncAction(
    async () => {
        if (isCreateMode.value) {
            const trimmedFirstName = first_name.value.trim()
            const trimmedLastName = last_name.value.trim()
            const trimmedEmail = email.value.trim()
            if (!trimmedFirstName || !trimmedLastName) {
                errorModalStore.openErrorModal('Укажите имя и фамилию сотрудника.')
                return
            }
            if (!trimmedEmail) {
                errorModalStore.openErrorModal('Укажите email сотрудника.')
                return
            }
            if (password.value && password.value.length < 8) {
                errorModalStore.openErrorModal('Пароль должен быть не короче 8 символов.')
                return
            }

            const createPayload = {
                first_name: trimmedFirstName,
                last_name: trimmedLastName,
                email: trimmedEmail,
                role: role.value,
                birthdate: birthdate.value || null,
                group_ids: [...selectedGroups.value].map(Number),
                groups: [...selectedGroups.value].map(Number)
            }
            if (password.value) {
                createPayload.password = password.value
            }

            const createRes = await createStaff(withProfileAvatar(createPayload, avatarFile.value))
            const responseData = createRes?.data || {}
            const responsePayload =
                responseData.data && typeof responseData.data === 'object'
                    ? responseData.data
                    : responseData
            if (!responseData.success) {
                errorModalStore.openErrorModal(
                    responseData?.error?.message ||
                        responseData?.message ||
                        'Не удалось создать сотрудника.'
                )
                return
            }

            const tempPassword = responsePayload?.tempPassword || responseData.tempPassword || ''
            resetDirty()
            modalStore.resetBeforeClose()
            modalStore.closeModal()
            toastStore.addToast({ message: 'Сотрудник создан' })
            if (props.onSave) {
                await props.onSave()
            }
            if (tempPassword) {
                modalStore.openModal('Новый пароль', ShowPasswordModal, {
                    generatedPassword: tempPassword
                })
            }
            return
        }

        const detailsPayload = {
            id: props.user?.id,
            first_name: first_name.value,
            last_name: last_name.value,
            birthdate: birthdate.value || null
        }

        if (canEditRole.value) {
            detailsPayload.role = role.value
        }

        const updateRes = await updateStaff(withProfileAvatar(detailsPayload, avatarFile.value))
        if (!updateRes.data.success) {
            const msg = updateRes.data?.message || 'Ошибка обновления профиля'
            errorModalStore.openErrorModal(msg)
            return
        }

        const currentGroupIds = (props.user?.groups || props.user?.admin_groups || []).map((g) =>
            Number(g.id ?? g.group_id)
        )
        const groupsChanged =
            JSON.stringify([...currentGroupIds].sort()) !==
            JSON.stringify([...selectedGroups.value].sort())

        if (groupsChanged && canEditGroups.value) {
            const groupsPayload = {
                id: props.user?.id,
                groups: selectedGroups.value
            }
            const groupsRes = await updateStaffGroups(groupsPayload)
            if (!groupsRes.data.success) {
                const msg = groupsRes.data?.message || 'Ошибка обновления групп'
                errorModalStore.openErrorModal(msg)
                return
            }
        }

        resetDirty()
        toastStore.addToast({ message: 'Успешно сохранено' })
        if (props.onSave) {
            await props.onSave()
        }
        modalStore.closeModal()
    },
    {
        onError: (error) => {
            schoolConsole.error('Не удалось сохранить данные сотрудника', error)
            const errMsg =
                error.response?.data?.message || 'Произошла ошибка при сохранении изменений.'
            errorModalStore.openErrorModal(errMsg)
        }
    }
)

const saveChanges = async () => {
    if (!isCreateMode.value && !isDirty.value) {
        modalStore.closeModal()
        return
    }
    if (isSubmitting.value) return
    await executeSaveChanges()
}

const isResettingPassword = ref(false)
const executePasswordReset = async () => {
    if (isResettingPassword.value) return
    isResettingPassword.value = true
    try {
        const response = await resetStaffPassword({ id: props.user?.id })
        if (response.data?.success) {
            const tempPassword = response.data.tempPassword
            toastStore.addToast({ message: 'Пароль сброшен' })
            modalStore.openModal('Новый пароль', ShowPasswordModal, {
                generatedPassword: tempPassword
            })
        } else {
            errorModalStore.openErrorModal(response.data?.message || 'Не удалось сбросить пароль.')
        }
    } catch (error) {
        schoolConsole.error('Ошибка при сбросе пароля', error)
        errorModalStore.openErrorModal(getApiErrorMessage(error, 'Ошибка при сбросе пароля.'))
    } finally {
        isResettingPassword.value = false
    }
}

const confirmResetPassword = async () => {
    if (!canResetPassword.value) return
    const fullName =
        `${props.user?.first_name || ''} ${props.user?.last_name || ''}`.trim() ||
        props.user?.email ||
        `ID: ${props.user?.id}`
    await confirmAction({
        title: 'Сбросить пароль сотрудника?',
        variant: 'warning',
        confirmText: 'Сбросить пароль',
        message: `Вы действительно хотите сбросить пароль для сотрудника ${fullName}? Все его текущие авторизованные сессии будут немедленно принудительно завершены.`,
        action: async () => {
            await executePasswordReset()
        }
    })
}

onMounted(async () => {
    try {
        await groupsStore.loadGroups()
    } catch (error) {
        schoolConsole.error('Не удалось загрузить список групп', error)
        errorModalStore.openErrorModal(
            getApiErrorMessage(error, 'Не удалось загрузить список групп.')
        )
    }
})
</script>

<template>
    <AppForm
        @submit="saveChanges"
        class="f fdc g24 form__container change-staff-form blue-white-text"
    >
        <ProfileEditorCore v-model:avatar="avatarFile" selected-field="avatar" :initial-value="user?.avatar || ''" embedded :guard-modal-close="false" />
        <div class="form f g12 falis w-100 mobile__vertical__gap">
            <AppInput
                id="csf-first_name"
                v-model="first_name"
                name="staff_first_name"
                label="Имя"
                placeholder="Имя"
                autocomplete="given-name"
                aria-label="Имя сотрудника"
            />
            <AppInput
                id="csf-last_name"
                v-model="last_name"
                name="staff_last_name"
                label="Фамилия"
                placeholder="Фамилия"
                autocomplete="family-name"
                aria-label="Фамилия сотрудника"
            />
        </div>
        <AppInput id="csf-birthdate" v-model="birthdate" name="staff_birthdate" label="Дата рождения" type="date" autocomplete="bday" />

        <template v-if="isCreateMode">
            <AppInput
                id="csf-email"
                v-model="email"
                name="staff_email"
                type="email"
                label="Эл. почта"
                placeholder="email@example.com"
                autocomplete="email"
                :required="true"
                aria-label="Эл. почта сотрудника"
            />
            <AppInput
                id="csf-password"
                v-model="password"
                name="staff_password"
                type="password"
                label="Пароль (необязательно)"
                autocomplete="new-password"
                hint="Если оставить пустым, будет сгенерирован временный пароль."
                aria-label="Пароль сотрудника"
            />
        </template>

        <AppSelect
            id="staff-role"
            v-model="role"
            label="Роль"
            placeholder="Выберите роль"
            :options="roleOptions"
            :disabled="!canEditRole"
            :searchable="false"
        />

        <div class="f fdc g6">
            <div class="f faic fjcsb g12 w-100 staff-groups-head">
                <span class="staff-groups-title"
                    >Доступные группы ({{ selectedGroups.length }})</span
                >
                <AppButton
                    v-if="canEditGroups && selectedGroups.length > 0"
                    type="button"
                    variant="danger"
                    icon-only
                    aria-label="Сбросить выбранные группы"
                    hint-u="Сбросить выбранные группы"
                    @click="clearSelectedGroups"
                >
                    <AppIcon name="reset-icon" size="18" color="var(--white)" />
                </AppButton>
            </div>
            <div class="scrollbar users__grid group-students-grid staff-groups-grid">
                <AppButton
                    v-for="(group, index) in groupsStore.groups"
                    :key="getGroupId(group) || index"
                    class="f faic g6 fjcsb users__grid__item group-student-item pointer w-100"
                    :class="{ selected: isGroupSelected(group), disabled: !canEditGroups }"
                    type="button"
                    :aria-pressed="isGroupSelected(group)"
                    :disabled="!canEditGroups"
                    @click="toggleGroup(group)"
                >
                    <span class="group-student-name f faic g6">
                        <span>{{ index + 1 }}.</span>
                        <span>{{ group.name }}</span>
                    </span>
                    <AppIcon
                        v-if="isGroupSelected(group)"
                        name="check"
                        size="18"
                        color="var(--white)"
                    />
                </AppButton>
                <div v-if="groupsStore.groups.length === 0" class="group-students-empty">
                    Группы не найдены
                </div>
            </div>
        </div>

        <AppButton
            v-if="canResetPassword"
            type="button"
            variant="secondary"
            size="md"
            class="w-100 f faic fjcc g8"
            :loading="isResettingPassword"
            @click="confirmResetPassword"
        >
            <AppIcon v-if="!isResettingPassword" name="reset-icon" size="18" />
            <span>Сбросить пароль</span>
        </AppButton>

        <AppFormActions
            :loading="isSubmitting"
            :submit-text="isCreateMode ? 'Создать' : 'Сохранить'"
            height="44"
        />
    </AppForm>
</template>
<style scoped>
.change-staff-form {
    text-align: left;
}

.staff-groups-title {
    color: var(--text-primary);
    font-size: var(--font-size-15);
    font-weight: 600;
}

.group-students-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--gap-6);
    align-items: start;
    align-content: start;
    height: auto;
    flex: 1 1 auto;
    min-height: 80px;
    max-height: calc(44dvh / var(--ui-scale, 1));
    overflow-y: auto;
    padding-right: var(--padding-2);
    border-radius: 0;
}

.group-student-item {
    height: 40px;
    min-height: 40px;
    padding: var(--padding-6) var(--padding-12) !important;
    border-radius: var(--ui-radius) !important;
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: var(--shadow-outline-surface);
    font-size: var(--font-size-13);
    text-align: left;
}

.group-student-item.selected {
    background-color: var(--surface-selected);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.group-student-item.selected::after {
    display: none !important;
}

.group-student-item.disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.group-student-name {
    min-width: 0;
    overflow: hidden;
}

.group-student-name > span:last-child {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.group-students-empty {
    grid-column: 1 / -1;
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    text-align: center;
    padding: var(--padding-12);
}

@container page (max-width: 1040px) {
    .group-students-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        max-height: calc(38dvh / var(--ui-scale, 1));
        gap: var(--gap-4);
    }

    .group-student-item {
        height: 36px;
        min-height: 36px;
        padding: var(--padding-4) var(--padding-6) !important;
        font-size: var(--font-size-12);
    }

    .staff-groups-title {
        font-size: var(--font-size-14);
    }
}

@container page (max-width: 420px) {
    .group-students-grid {
        grid-template-columns: 1fr;
    }
}
</style>
