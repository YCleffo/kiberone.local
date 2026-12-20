<script setup>
import { computed, ref } from 'vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { getMediaFileName } from '@/shared/media/fileHelpers.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const chatStore = useChatStore()
const modalStore = useModalStore()

const msg = computed(() => chatStore.forwardMessage)
const isForwarding = ref(false)
const messagePreview = computed(() => {
    const message = msg.value
    if (!message) return 'Нет сообщения для пересылки'

    const text = String(message.text || '').trim()
    if (text) return text

    if (message.media_url && message.media_url !== 'none') {
        return getMediaFileName(message.media_url)
    }

    return 'Нет текста для пересылки'
})

async function forwardTo(chat) {
    if (!msg.value || isForwarding.value) return

    isForwarding.value = true
    try {
        const result = await chatStore.forwardMessageToChat(chat.id, msg.value)
        if (result?.success) {
            chatStore.clearForwardMessage()
            modalStore.closeModal()
            useToastStore().addToast({ message: 'Сообщение переслано' })
        } else {
            useErrorModalStore().openErrorModal(result?.message || 'Не удалось переслать сообщение')
        }
    } catch (error) {
        useErrorModalStore().openErrorModal(error?.message || 'Не удалось переслать сообщение')
    } finally {
        isForwarding.value = false
    }
}
</script>

<template>
    <AppForm class="f fdc g24 form__container form">
        <h2 class="form__title">Текст сообщения</h2>
        <p class="forvard__message">{{ messagePreview }}</p>

        <h2 class="form__title">Выберите чат для пересылки</h2>
        <div class="f fdc g12 over__a__y scrollbar">
            <AppButton
                v-for="chat in chatStore.chats"
                :key="chat.id"
                variant="primary"
                :disabled="isForwarding"
                class="h-44"
                @click="forwardTo(chat)"
            >
                {{ chat.name }}
            </AppButton>
        </div>

        <AppFormActions cancel-text="Отмена" :submit-text="''" @cancel="modalStore.closeModal()" />
    </AppForm>
</template>
<style scoped>
.forvard__message {
    text-align: left;
    font-size: var(--font-size-14);
    white-space: pre-wrap;
}
</style>
