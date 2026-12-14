import { defineStore } from 'pinia'
import { ref } from 'vue'

export const useChatUIStore = defineStore('chatUIStore', () => {
    const replyToMessage = ref(null)
    const editingMessage = ref(null)
    const forwardMessage = ref(null)
    const isReplying = ref(false)
    const naturalMediaMeta = ref({})
    const attachmentSelectionState = ref({})

    const setReplyToMessage = (msg) => {
        replyToMessage.value = msg
    }
    const clearReplyToMessage = () => {
        replyToMessage.value = null
    }
    const setEditingMessage = (msg) => {
        editingMessage.value = msg
    }
    const clearEditingMessage = () => {
        editingMessage.value = null
    }
    const setForwardMessage = (msg) => {
        forwardMessage.value = msg
    }
    const clearForwardMessage = () => {
        forwardMessage.value = null
    }

    return {
        replyToMessage,
        editingMessage,
        forwardMessage,
        isReplying,
        naturalMediaMeta,
        attachmentSelectionState,
        setReplyToMessage,
        clearReplyToMessage,
        setEditingMessage,
        clearEditingMessage,
        setForwardMessage,
        clearForwardMessage
    }
})
