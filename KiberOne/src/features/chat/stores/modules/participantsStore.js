import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData, isSuccessfulResponse } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { useChatConnectivityStore } from './connectivityStore'

export const useChatParticipantsStore = defineStore('chatParticipantsStore', () => {
    const students = ref([])
    const isLoadingUsers = ref(false)
    const companionId = ref(null)
    const usersLastVisit = ref({})

    const updateUserLastVisit = (userId, last_visit, is_online) => {
        if (!userId) return

        usersLastVisit.value = {
            ...usersLastVisit.value,
            [userId]: {
                last_visit: last_visit || null,
                is_online: Boolean(is_online)
            }
        }
    }

    const loadStudents = async ({ query = '', role = 'all', limit = 100 } = {}) => {
        const connectivityStore = useChatConnectivityStore()
        isLoadingUsers.value = true
        try {
            const response = await api.get(apiConfig.getSudents, {
                params: {
                    q: String(query || '').trim(),
                    role,
                    limit
                }
            })

            students.value = Array.isArray(response.data?.data) ? response.data.data : []
            if (response.data?.me_id) {
                connectivityStore.applyChatIdentityUserId(response.data.me_id, {
                    reconnectIfConnected: true
                })
            }
        } catch (error) {
            void error
            students.value = []
        } finally {
            isLoadingUsers.value = false
        }
    }

    const fetchChatParticipants = async (chatId) => {
        const connectivityStore = useChatConnectivityStore()
        const myId = connectivityStore.getChatIdentityUserId()
        if (!myId) return null

        try {
            const response = await api.get(apiConfig.companion, {
                params: { id: chatId, userId: myId }
            })
            return response.data.id || null
        } catch (error) {
            void error
            return null
        }
    }

    const fetchCompanionLastVisit = async (userId) => {
        if (!userId) return null
        const connectivityStore = useChatConnectivityStore()
        const myId = connectivityStore.getChatIdentityUserId()
        if (!myId) return null

        try {
            const response = await api.get(apiConfig.getLastVisit, {
                params: { user_id: userId }
            })
            if (isSuccessfulResponse(response)) {
                const payload = unwrapApiData(response)
                const { last_visit, is_online } = payload
                updateUserLastVisit(userId, last_visit, is_online)
                return { last_visit: last_visit, is_online: is_online }
            }
        } catch (error) {
            void error
        }
        return null
    }

    return {
        students,
        isLoadingUsers,
        companionId,
        usersLastVisit,
        updateUserLastVisit,
        loadStudents,
        fetchChatParticipants,
        fetchCompanionLastVisit
    }
})
