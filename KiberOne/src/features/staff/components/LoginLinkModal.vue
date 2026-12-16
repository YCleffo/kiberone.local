<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppQrCode from '@/shared/ui/system/AppQrCode.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'

const props = defineProps({
    studentName: {
        type: String,
        default: ''
    },
    url: {
        type: String,
        required: true
    },
    expiresAt: {
        type: String,
        default: ''
    }
})

const modalStore = useModalStore()
const copied = ref(false)
let copiedTimer = null

const copyTextFallback = () => {
    const textarea = document.createElement('textarea')
    textarea.value = props.url
    textarea.setAttribute('readonly', '')
    textarea.style.position = 'fixed'
    textarea.style.top = '0'
    textarea.style.left = '0'
    textarea.style.opacity = '0'
    document.body.appendChild(textarea)
    textarea.focus()
    textarea.select()
    textarea.setSelectionRange(0, props.url.length)
    try {
        return document.execCommand('copy')
    } catch {
        return false
    } finally {
        document.body.removeChild(textarea)
    }
}

const copyLink = async () => {
    if (!props.url) return
    let success = false
    if (navigator?.clipboard?.writeText) {
        success = await navigator.clipboard.writeText(props.url).then(
            () => true,
            () => false
        )
    }
    if (!success) {
        success = copyTextFallback()
    }
    copied.value = success
    if (!success) return
    if (copiedTimer) clearTimeout(copiedTimer)
    copiedTimer = setTimeout(() => {
        copied.value = false
        copiedTimer = null
    }, 2000)
}

const close = () => {
    modalStore.closeModal()
}

onBeforeUnmount(() => {
    if (copiedTimer) clearTimeout(copiedTimer)
})
</script>

<template>
    <div class="f fdc g24 form__container login-link-modal text-left">
        <div class="login-link-modal__box f fdc g8">
            <span class="login-link-modal__label">Одноразовая ссылка</span>
            <div class="f faic fjcsb g12 fwrap">
                <code class="login-link-modal__value">{{ url }}</code>
                <AppButton
                    type="button"
                    variant="primary"
                    class="h-44 px-12 f faic g6"
                    :aria-label="copied ? 'Ссылка скопирована' : 'Скопировать ссылку'"
                    @click="copyLink"
                >
                    <AppIcon name="link" size="18" color="var(--white)" />
                    <span>{{ copied ? 'Скопировано' : 'Копировать' }}</span>
                </AppButton>
            </div>
        </div>

        <div class="login-link-modal__qr f fdc faic g12">
            <div class="login-link-modal__qr-frame f faic fjcc">
                <AppQrCode :value="url" label="QR-код ссылки для входа ученика" />
            </div>
        </div>

        <AppFormActions submit-text="Закрыть" submit-type="button" submit-variant="primary" @submit="close" />
    </div>
</template>

<style scoped>
.login-link-modal__box {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.login-link-modal__label {
    font-size: 12px;
    font-weight: 600;
    color: var(--text-secondary);
}

.login-link-modal__value {
    display: block;
    max-width: 100%;
    min-width: 0;
    font-size: 12px;
    line-height: 1.45;
    white-space: normal;
    word-break: break-all;
    color: var(--text-primary);
}

.login-link-modal__qr-frame {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}
</style>
