import { defineStore } from 'pinia'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useChatMessagesStore } from './messagesStore'

export const useChatMediaStore = defineStore('chatMediaStore', () => {
    const searchChatMedia = async (query, limit = 100) => {
        const messagesStore = useChatMessagesStore()

        if (!messagesStore.currentChat?.id || !String(query || '').trim()) return []

        try {
            const response = await api.get(apiConfig.searchChatMedia, {
                params: {
                    chat_id: messagesStore.currentChat.id,
                    q: String(query || '').trim(),
                    limit
                }
            })

            const payload =
                response.data?.success === true && response.data?.data
                    ? response.data.data
                    : response.data
            return Array.isArray(payload?.results) ? payload.results : []
        } catch (error) {
            messagesStore.handleApiError(error, 'Поиск файлов в чате')
            return []
        }
    }

    return {
        searchChatMedia
    }
})
