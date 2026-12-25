<script setup>
import { computed } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import CredentialsModalBody from '@/shared/ui/feedback/dialogs/CredentialsModalBody.vue'
import CredentialCopyRow from '@/shared/ui/feedback/dialogs/CredentialCopyRow.vue'
import { isPlaceholderEmail } from '@/shared/lib/email.js'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'

const props = defineProps({
    studentName: {
        type: String,
        default: ''
    },
    login: {
        type: String,
        default: ''
    },
    tempPassword: {
        type: String,
        required: true
    },
    emailed: {
        type: Boolean,
        default: false
    },
    mustChangePassword: {
        type: Boolean,
        default: true
    },
    placeholderEmail: {
        type: Boolean,
        default: false
    },
    message: {
        type: String,
        default: ''
    }
})

const modalStore = useModalStore()
const { feedback: copiedField, copy: copyText } = useCopyToClipboard()

const isPlaceholder = computed(() => props.placeholderEmail || isPlaceholderEmail(props.login))
const loginLabel = computed(() => props.login || 'Не указан')
const credentialsText = computed(() => `Логин: ${loginLabel.value}\nПароль: ${props.tempPassword}`)
const showDeliveryWarning = computed(() => isPlaceholder.value || !props.emailed)

const close = () => {
    modalStore.closeModal()
}
</script>

<template>
    <CredentialsModalBody
        :qr-value="credentialsText"
        qr-label="QR-код с логином и временным паролем"
        qr-caption="Отсканируйте QR-код, чтобы передать данные для входа"
        @close="close"
    >
        <template #description>
            <p class="desc-text">
                {{
                    studentName
                        ? `Временный пароль для ученика ${studentName}:`
                        : 'Временный пароль выдан:'
                }}
            </p>
        </template>
        <CredentialCopyRow label="Логин (email)" :value="loginLabel">
            <AppBadge v-if="isPlaceholder" variant="warning" size="sm">Email-заглушка</AppBadge>
        </CredentialCopyRow>
        <CredentialCopyRow
            label="Временный пароль"
            :value="tempPassword"
            secret
            copy-label="Скопировать временный пароль"
            copied-label="Пароль скопирован"
            :copied="copiedField === 'password'"
            @copy="copyText(tempPassword, 'password')"
        />
        <template #warning>
            <div
                v-if="showDeliveryWarning"
                class="temp-password-modal__warning f fdc g6"
                role="alert"
            >
                <strong v-if="isPlaceholder">Email-заглушка</strong>
                <span>Письмо не отправлено — передайте пароль лично.</span>
            </div>
            <p v-else-if="message" class="temp-password-modal__notice">{{ message }}</p>
            <p v-if="mustChangePassword" class="temp-password-modal__notice">
                При первом входе ученик должен будет сменить временный пароль.
            </p>
        </template>
        <template #qr-actions>
            <AppButton
                type="button"
                variant="secondary"
                size="md"
                :aria-label="
                    copiedField === 'all'
                        ? 'Логин и пароль скопированы'
                        : 'Скопировать логин и пароль'
                "
                @click="copyText(credentialsText, 'all')"
            >
                {{
                    copiedField === 'all'
                        ? 'Логин и пароль скопированы'
                        : 'Скопировать логин и пароль'
                }}
            </AppButton>
        </template>
        <template #notice>
            <p class="temp-password-modal__notice">
                * Этот пароль больше не будет показан. Убедитесь, что вы сохранили или передали его
                ученику.
            </p>
        </template>
    </CredentialsModalBody>
</template>

<style scoped>
.temp-password-modal__warning {
    width: 100%;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--status-warning-soft);
    color: var(--status-warning-text);
    font-size: var(--font-size-14);
    line-height: 1.4;
}
.temp-password-modal__notice {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    line-height: 1.4;
    margin: 0;
}
</style>
