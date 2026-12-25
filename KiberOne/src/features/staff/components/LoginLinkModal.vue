<script setup>
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import CredentialsModalBody from '@/shared/ui/feedback/dialogs/CredentialsModalBody.vue'
import CredentialCopyRow from '@/shared/ui/feedback/dialogs/CredentialCopyRow.vue'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'
import { formatSchoolDateTime } from '@/shared/lib/dateHelpers.js'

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
const { feedback: copied, copy } = useCopyToClipboard()
const copyLink = () => copy(props.url)

const close = () => {
    modalStore.closeModal()
}
</script>

<template>
    <CredentialsModalBody :qr-value="url" qr-label="QR-код ссылки для входа ученика" @close="close">
        <template #description>
            <p v-if="studentName">Ссылка для ученика {{ studentName }}.</p>
            <p v-if="expiresAt">Действует до {{ formatSchoolDateTime(expiresAt) }}.</p>
        </template>
        <CredentialCopyRow
            label="Одноразовая ссылка"
            :value="url"
            copy-label="Скопировать ссылку"
            copied-label="Ссылка скопирована"
            :copied="Boolean(copied)"
            icon="link"
            @copy="copyLink"
        />
    </CredentialsModalBody>
</template>
