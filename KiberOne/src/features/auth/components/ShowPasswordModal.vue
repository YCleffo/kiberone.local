<script setup>
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { copyToClipboard as copyTextToClipboard } from '@/shared/lib/clipboard.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    generatedPassword: {
        type: String,
        required: true
    }
})

const toastStore = useToastStore()
const modalStore = useModalStore()

const copyToClipboard = async () => {
    const copied = await copyTextToClipboard(props.generatedPassword)
    if (!copied) return
    toastStore.addToast({ message: 'Скопировано', duration: 1500 })
}

const close = () => {
    modalStore.closeModal()
}
</script>

<template>
    <div class="f fdc g24 form__container form text-left">
        <p class="desc-text password-modal-text">
            Скопируйте и передайте этот временный пароль получателю:
        </p>
        <div class="password-box-container f faic fjcsb p-12">
            <span class="password-text">{{ generatedPassword }}</span>
            <AppButton
                type="button"
                @click="copyToClipboard"
                class="copy-password-btn f faic fjcc pointer"
                title="Скопировать"
            >
                <AppIcon name="edit" size="18" color="var(--white)" />
            </AppButton>
        </div>
        <p
            class="password-modal-warning blue-white-text fs-13 lh-14"
        >
            * Этот пароль больше не будет показан. Пожалуйста, убедитесь, что вы его сохранили или
            передали получателю.
        </p>
        <AppFormActions submit-text="Закрыть" submit-type="button" submit-variant="primary" @submit="close" />
    </div>
</template>
