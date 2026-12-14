<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppQrCode from '@/shared/ui/system/AppQrCode.vue'
import { isPlaceholderEmail } from '@/shared/lib/email.js'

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
const copiedField = ref('')
let copiedTimer = null

const isPlaceholder = computed(
    () => props.placeholderEmail || isPlaceholderEmail(props.login)
)
const loginLabel = computed(() => props.login || 'Не указан')
const credentialsText = computed(
    () => `Логин: ${loginLabel.value}\nПароль: ${props.tempPassword}`
)
const showDeliveryWarning = computed(() => isPlaceholder.value || !props.emailed)

const copyText = async (text, field) => {
    if (!text) return
    try {
        if (navigator?.clipboard?.writeText) {
            await navigator.clipboard.writeText(text)
        } else {
            const textarea = document.createElement('textarea')
            textarea.value = text
            textarea.setAttribute('readonly', '')
            textarea.style.position = 'fixed'
            textarea.style.opacity = '0'
            document.body.appendChild(textarea)
            textarea.select()
            document.execCommand('copy')
            document.body.removeChild(textarea)
        }
        copiedField.value = field
        if (copiedTimer) clearTimeout(copiedTimer)
        copiedTimer = setTimeout(() => {
            copiedField.value = ''
            copiedTimer = null
        }, 2000)
    } catch {
        copiedField.value = ''
    }
}

const close = () => {
    modalStore.closeModal()
}

onBeforeUnmount(() => {
    if (copiedTimer) clearTimeout(copiedTimer)
})
</script>

<template>
    <div class="f fdc g24 form__container temp-password-modal text-left">
        <p class="desc-text">
            {{ studentName ? `Временный пароль для ученика ${studentName}:` : 'Временный пароль выдан:' }}
        </p>

        <div class="temp-password-modal__credentials f fdc g12">
            <div class="temp-password-modal__row f fdc g6">
                <span class="temp-password-modal__label">Логин (email)</span>
                <div class="f faic fjcsb g12 fwrap">
                    <span class="temp-password-modal__value">{{ loginLabel }}</span>
                    <AppBadge v-if="isPlaceholder" variant="warning" size="sm">
                        Email-заглушка
                    </AppBadge>
                </div>
            </div>

            <div class="temp-password-modal__row f fdc g6">
                <span class="temp-password-modal__label">Временный пароль</span>
                <div class="f faic fjcsb g12 fwrap">
                    <code class="temp-password-modal__password">{{ tempPassword }}</code>
                    <AppButton
                        type="button"
                        variant="primary"
                        class="h-44 px-12 f faic g6"
                        :aria-label="
                            copiedField === 'password'
                                ? 'Пароль скопирован'
                                : 'Скопировать временный пароль'
                        "
                        @click="copyText(tempPassword, 'password')"
                    >
                        <AppIcon name="edit" size="18" color="var(--white)" />
                        <span>{{ copiedField === 'password' ? 'Скопировано' : 'Копировать' }}</span>
                    </AppButton>
                </div>
            </div>
        </div>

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

        <div class="temp-password-modal__qr f fdc faic g12">
            <div class="temp-password-modal__qr-frame f faic fjcc">
                <AppQrCode
                    :value="credentialsText"
                    label="QR-код с логином и временным паролем"
                />
            </div>
            <span class="temp-password-modal__qr-caption">
                Отсканируйте QR-код, чтобы передать данные для входа
            </span>
            <AppButton
                type="button"
                variant="secondary"
                class="h-44"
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
        </div>

        <p class="temp-password-modal__notice">
            * Этот пароль больше не будет показан. Убедитесь, что вы сохранили или передали его
            ученику.
        </p>

        <AppFormActions submit-text="Закрыть" submit-type="button" @submit="close" />
    </div>
</template>

<style scoped>
.temp-password-modal__credentials {
    width: 100%;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.temp-password-modal__label {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    font-weight: 600;
}

.temp-password-modal__value {
    color: var(--text-primary);
    font-size: var(--font-size-15);
    font-weight: 600;
    overflow-wrap: anywhere;
    user-select: all;
}

.temp-password-modal__password {
    color: var(--text-primary);
    font-size: var(--font-size-20);
    font-weight: 700;
    letter-spacing: 0.04em;
    overflow-wrap: anywhere;
    user-select: all;
}

.temp-password-modal__warning {
    width: 100%;
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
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

.temp-password-modal__qr {
    width: 100%;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--surface-subtle);
}

.temp-password-modal__qr-frame {
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
    background: var(--white);
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.temp-password-modal__qr-caption {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    text-align: center;
}
</style>
