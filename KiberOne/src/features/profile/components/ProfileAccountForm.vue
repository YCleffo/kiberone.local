<script setup>
import { computed, nextTick, ref } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useUserStore } from '@/features/student/public/user.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import ProfileEditorCore from './ProfileEditorCore.vue'

const props = defineProps({ onSave: Function })
const authStore = useAuthStore()
const userStore = useUserStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()

const account = computed(() => authStore.account || {})
const hasBirthdate = computed(() => account.value.actor_type !== 'parent')
const nameMaxLength = computed(() => (account.value.actor_type === 'parent' ? 100 : 50))
const firstName = ref(account.value.first_name || '')
const lastName = ref(account.value.last_name || '')
const birthdate = ref(String(account.value.birthdate || '').slice(0, 10))
const avatar = ref(null)
const avatarEditor = ref(null)
const emailEditor = ref(null)
const passwordEditor = ref(null)
const emailStep = ref(1)
const emailDetails = ref(null)
const passwordDetails = ref(null)
const saving = ref(false)
const personalDirty = computed(
    () =>
        firstName.value.trim() !== (account.value.first_name || '') ||
        lastName.value.trim() !== (account.value.last_name || '') ||
        (hasBirthdate.value &&
            birthdate.value !== String(account.value.birthdate || '').slice(0, 10)) ||
        Boolean(avatar.value)
)
const dirty = computed(
    () => personalDirty.value || emailEditor.value?.isDirty || passwordEditor.value?.isDirty
)
useFormSafety(dirty, () => !saving.value)

const saveProfile = async () => {
    if (saving.value) return
    if (!firstName.value.trim() || !lastName.value.trim()) {
        errorModalStore.openErrorModal('Укажите имя и фамилию.')
        return
    }
    const email = emailEditor.value?.getPayload()
    const password = passwordEditor.value?.getPayload()
    const emailChanged =
        emailEditor.value?.isDirty &&
        email?.newEmail?.trim().toLowerCase() !==
            String(account.value.email || '')
                .trim()
                .toLowerCase()
    const passwordChanged = passwordEditor.value?.isDirty
    if (emailChanged && (emailStep.value !== 2 || !/^\d{6}$/.test(email?.confirmCode || ''))) {
        emailDetails.value.open = true
        errorModalStore.openErrorModal('Подтвердите новый адрес электронной почты кодом из письма.')
        return
    }
    if (passwordChanged && !passwordEditor.value.validatePasswords()) {
        passwordDetails.value.open = true
        return
    }
    saving.value = true
    try {
        if (personalDirty.value) {
            const fields = { first_name: firstName.value.trim(), last_name: lastName.value.trim() }
            if (hasBirthdate.value) fields.birthdate = birthdate.value || null
            await userStore.updateOwnProfile(fields, avatar.value)
            await nextTick()
            avatarEditor.value?.resetFields()
            avatar.value = null
            await props.onSave?.()
        }
        if (emailChanged) {
            await userStore.updateOwnEmail(email.newEmail.trim(), email.confirmCode)
            await nextTick()
            restartEmail()
        }
        if (passwordChanged) {
            await userStore.updateOwnPassword(password.oldPassword, password.newPassword)
            modalStore.closeModal({ skipGuard: true })
            await userStore.logout({ silent: false })
            return
        }
        modalStore.closeModal({ skipGuard: true })
    } catch {
        // The account store displays the server error.
    } finally {
        saving.value = false
    }
}

const sendCode = async (email) => {
    await userStore.sendOwnEmailCode(email)
    emailStep.value = 2
}
const restartEmail = () => {
    emailStep.value = 1
    emailEditor.value?.resetFields()
}
</script>

<template>
    <AppForm class="profile-account-form" @submit="saveProfile">
        <fieldset :disabled="saving" class="profile-account-details">
            <div class="profile-name-fields">
                <AppInput
                    id="profile-first-name"
                    v-model="firstName"
                    name="first_name"
                    label="Имя"
                    autocomplete="given-name"
                    required
                    :maxlength="nameMaxLength"
                />
                <AppInput
                    id="profile-last-name"
                    v-model="lastName"
                    name="last_name"
                    label="Фамилия"
                    autocomplete="family-name"
                    required
                    :maxlength="nameMaxLength"
                />
                <AppInput
                    v-if="hasBirthdate"
                    id="profile-birthdate"
                    v-model="birthdate"
                    name="birthdate"
                    label="Дата рождения"
                    type="date"
                    autocomplete="bday"
                />
            </div>
            <ProfileEditorCore
                ref="avatarEditor"
                v-model:avatar="avatar"
                selected-field="avatar"
                :initial-value="account.avatar || ''"
                embedded
                :guard-modal-close="false"
            />
            <details ref="emailDetails" class="profile-security-section">
                <summary>Электронная почта</summary>
                <div class="profile-security-content">
                    <ProfileEditorCore
                        ref="emailEditor"
                        selected-field="email"
                        :initial-value="account.email || ''"
                        :step="emailStep"
                        embedded
                        :send-code-request="sendCode"
                        :guard-modal-close="false"
                    />
                    <AppButton v-if="emailStep === 2" variant="secondary" @click="restartEmail"
                        >Изменить адрес</AppButton
                    >
                </div>
            </details>
            <details ref="passwordDetails" class="profile-security-section">
                <summary>Пароль</summary>
                <div class="profile-security-content">
                    <p>После смены пароля потребуется войти снова.</p>
                    <ProfileEditorCore
                        ref="passwordEditor"
                        selected-field="password"
                        embedded
                        :guard-modal-close="false"
                    />
                </div>
            </details>
            <AppButton type="submit" variant="primary" :loading="saving" class="w-100 h-44"
                >Сохранить профиль</AppButton
            >
        </fieldset>
    </AppForm>
</template>

<style scoped>
.profile-account-form {
    display: flex;
    flex-direction: column;
    gap: var(--gap-12);
    max-width: 860px;
    width: 100%;
    margin: 0 auto;
}
.profile-account-details {
    display: flex;
    flex-direction: column;
    min-width: 0;
    gap: var(--gap-12);
    border: 0;
    padding: 0;
    margin: 0;
}
.profile-name-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--gap-12);
}
.profile-security-section {
    border-radius: var(--ui-radius);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}
.profile-security-section summary {
    cursor: pointer;
    padding: var(--padding-16);
    font-weight: 600;
}
.profile-security-content {
    padding: 0 var(--padding-16) var(--padding-16);
    display: flex;
    flex-direction: column;
    gap: var(--gap-12);
}
.profile-security-content p {
    font-size: var(--font-size-13);
    color: var(--text-secondary);
    margin: 0;
}
@media (max-width: 768px) {
    .profile-name-fields {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
