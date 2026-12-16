<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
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

const expiresLabel = computed(() => {
    if (!props.expiresAt) return ''
    const raw = String(props.expiresAt).includes('T')
        ? String(props.expiresAt)
        : String(props.expiresAt).replace(' ', 'T')
    const date = new Date(raw)
    if (Number.isNaN(date.getTime())) return props.expiresAt
    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
})

const copyLink = async () => {
    if (!props.url) return
    try {
        if (navigator?.clipboard?.writeText) {
            await navigator.clipboard.writeText(props.url)
        } else {
            const textarea = document.createElement('textarea')
            textarea.value = props.url
            textarea.setAttribute('readonly', '')
            textarea.style.position = 'fixed'
            textarea.style.opacity = '0'
            document.body.appendChild(textarea)
            textarea.select()
            document.execCommand('copy')
            document.body.removeChild(textarea)
        }
        copied.value = true
        if (copiedTimer) clearTimeout(copiedTimer)
        copiedTimer = setTimeout(() => {
            copied.value = false
            copiedTimer = null
        }, 2000)
    } catch {
        copied.value = false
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
    <div class="f fdc g24 form__container login-link-modal text-left">
        <p class="desc-text">
            {{
                studentName
                    ? `Ссылка для входа ученика ${studentName}:`
                    : 'Ссылка для входа ученика:'
            }}
        </p>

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

        <p v-if="expiresLabel" class="login-link-modal__notice">
            Действует до {{ expiresLabel }}. После первого открытия ссылка перестанет работать.
        </p>

        <p class="login-link-modal__notice">
            * Ученик сразу войдёт в дневник со всеми правами ученика на 14 дней. Не пересылайте
            ссылку посторонним.
        </p>

        <div class="login-link-modal__qr f fdc faic g12">
            <div class="login-link-modal__qr-frame f faic fjcc">
                <AppQrCode :value="url" label="QR-код ссылки для входа ученика" />
            </div>
            <span class="login-link-modal__qr-caption">QR-код для быстрого открытия ссылки</span>
        </div>

        <AppFormActions submit-text="Закрыть" submit-type="button" @submit="close" />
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

.login-link-modal__notice {
    margin: 0;
    font-size: 12px;
    line-height: 1.45;
    color: var(--text-secondary);
}

.login-link-modal__qr-frame {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.login-link-modal__qr-caption {
    font-size: 12px;
    text-align: center;
    color: var(--text-secondary);
}
</style>
