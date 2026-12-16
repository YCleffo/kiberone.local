<script setup>
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    generatedPassword: {
        type: String,
        required: true
    }
})

const successModalStore = useSuccessModalStore()
const modalStore = useModalStore()

const copyToClipboard = () => {
    if (!props.generatedPassword) return
    navigator.clipboard.writeText(props.generatedPassword)
    successModalStore.opensuccessModal('Скопировано', 'Пароль скопирован в буфер обмена.', 1500)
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
            class="password-modal-warning"
            style="color: var(--blue__white); font-size: 13px; line-height: 1.4"
        >
            * Этот пароль больше не будет показан. Пожалуйста, убедитесь, что вы его сохранили или
            передали получателю.
        </p>
        <AppFormActions submit-text="Закрыть" submit-type="button" submit-variant="primary" @submit="close" />
    </div>
</template>
