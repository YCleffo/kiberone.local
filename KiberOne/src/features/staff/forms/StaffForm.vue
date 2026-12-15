<script setup>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { ref, computed, onMounted } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { roleMapToDb } from '@/features/auth/lib/roleLabels.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'

const props = defineProps({
    user: {
        type: Object,
        default: () => ({})
    },
    onSave: {
        type: Function,
        default: null
    }
})

const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const userStore = useUserStore()

const first_name = ref(props.user?.first_name || '')
const last_name = ref(props.user?.last_name || '')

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
    () => !isSelf.value && !isTargetSuperAdmin.value && currentUserIsAdmin.value
)
const canEditGroups = computed(() => !isTargetSuperAdmin.value && currentUserIsAdmin.value)

const role = ref(
    isTargetSuperAdmin.value ? 'superadmin' : roleMapToDb(props.user?.role || 'assistant')
)

const baseRoleOptions = [
    { value: 'admin', label: 'Администратор' },
    { value: 'tutor', label: 'Тьютор' },
    { value: 'assistant', label: 'Помощник' }
]

const roleOptions = computed(() =>
    isTargetSuperAdmin.value
        ? [{ value: 'superadmin', label: 'Суперадмин' }, ...baseRoleOptions]
        : baseRoleOptions
)

// Groups: normalize to numbers for reliable comparison
const originalGroupIds = (props.user?.groups || props.user?.admin_groups || []).map((g) =>
    Number(g.id ?? g.group_id)
)
const originalRole = isTargetSuperAdmin.value
    ? 'superadmin'
    : roleMapToDb(props.user?.role || 'assistant')

const selectedGroups = ref([...originalGroupIds])

const snapshotForm = () => ({
    first_name: first_name.value,
    last_name: last_name.value,
    role: canEditRole.value ? role.value : originalRole,
    groups: [...selectedGroups.value].map(Number).sort((a, b) => a - b)
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm)
useFormSafety(isDirty)

const { isLoading: isSubmitting, execute: executeSaveChanges } = useAsyncAction(
    async () => {
        const detailsPayload = {
            id: props.user?.id,
            first_name: first_name.value,
            last_name: last_name.value,
            birthdate: props.user?.birthdate
        }

        if (canEditRole.value) {
            detailsPayload.role = role.value
        }

        const updateRes = await api.post(apiConfig.updateStaff, detailsPayload)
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
            const groupsRes = await api.post(apiConfig.updateUserGroups, groupsPayload)
            if (!groupsRes.data.success) {
                const msg = groupsRes.data?.message || 'Ошибка обновления групп'
                errorModalStore.openErrorModal(msg)
                return
            }
        }

        resetDirty()
        successModalStore.opensuccessModal('Успешно сохранено', 'Данные сотрудника обновлены.')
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
    if (!isDirty.value) {
        modalStore.closeModal()
        return
    }
    if (isSubmitting.value) return
    await executeSaveChanges()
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
    <form
        @submit.prevent="saveChanges"
        class="f fdc g24 form__container change-staff-form"
        style="color: var(--blue__white)"
    >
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
            <span>Доступные группы</span>
            <div class="groups-list f fdc g6 scrollbar">
                <AppCheckboxGroup
                    v-model="selectedGroups"
                    :items="groupsStore.groups"
                    :disabled="!canEditGroups"
                    item-class="group-row"
                    empty-title="Группы не найдены"
                />
            </div>
        </div>

        <AppFormActions
            :loading="isSubmitting"
            cancel-text="Отмена"
            submit-text="Сохранить"
            height="44"
            @cancel="modalStore.closeModal"
        />
    </form>
</template>
<style scoped>
.change-staff-form {
    text-align: left;
}

.groups-list {
    max-height: 240px;
    overflow-y: auto;
    border-radius: var(--border-radius-24);
}

.group-row {
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-10);
    transition: all var(--motion-duration-moderate) var(--motion-ease-standard);
    background-color: var(--transparent__gray);
}

.group-row:hover {
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.group-row.disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.group-row.active {
    background-color: var(--interactive-color);
    color: var(--white);
    box-shadow:
        inset 0 0 0 1px var(--main-color),
        0 0 0 2px var(--main-color) inset;
}

.checkbox-col {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.groups-empty {
    color: var(--blue__white);
    opacity: 0.6;
    text-align: center;
    padding: var(--padding-12) var(--padding-6);
    font-size: 14px;
}

.checkBoxActive.active path {
    stroke: var(--white);
}
</style>
