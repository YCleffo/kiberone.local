<script setup>
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'
import CredentialsModalBody from '@/shared/ui/feedback/dialogs/CredentialsModalBody.vue'
import CredentialCopyRow from '@/shared/ui/feedback/dialogs/CredentialCopyRow.vue'

const props = defineProps({
    generatedPassword: {
        type: String,
        required: true
    }
})

const toastStore = useToastStore()
const modalStore = useModalStore()

const { copy, feedback } = useCopyToClipboard()

const copyToClipboard = async () => {
    const copied = await copy(props.generatedPassword)
    if (!copied) return
    toastStore.addToast({ message: 'Скопировано', duration: 1500 })
}

const close = () => {
    modalStore.closeModal()
}
</script>

<template>
    <CredentialsModalBody @close="close">
        <template #description
            ><p class="desc-text password-modal-text">
                Скопируйте и передайте этот временный пароль получателю:
            </p></template
        >
        <CredentialCopyRow
            :value="generatedPassword"
            secret
            copy-label="Скопировать"
            :copied="Boolean(feedback)"
            @copy="copyToClipboard"
        />
        <template #notice
            ><p class="password-modal-warning blue-white-text fs-13 lh-14">
                * Этот пароль больше не будет показан. Пожалуйста, убедитесь, что вы его сохранили
                или передали получателю.
            </p></template
        >
    </CredentialsModalBody>
</template>
