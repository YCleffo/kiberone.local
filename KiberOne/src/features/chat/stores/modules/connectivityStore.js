import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useChatMessagesStore } from './messagesStore'

export const useChatConnectivityStore = defineStore('chatConnectivityStore', () => {
    const authStore = useAuthStore()
    const userStore = useUserStore()
    const parentStore = useParentStore()

    const chatAuthUserId = ref(null)
    const isConnected = ref(false)
    const isConnecting = ref(false)
    const isChatRealtimeActive = ref(false)
    const isRealtimeInitialized = ref(false)
    const retryCount = ref(0)
    const nextRetrySeconds = ref(0)
    const joinedRooms = ref(new Set())
    const socket = { connected: false, active: false, emit: () => {}, disconnect: () => {} }

    const currentUser = computed(() => {
        if (authStore.account?.actor_type === 'parent')
            return authStore.selectedChildId || parentStore.selectedChild?.id || null
        if (authStore.account?.id) return authStore.account.id
        if (userStore.user) return userStore.user.id
        return null
    })

    const getChatIdentityUserId = () => {
        const mapped = Number(chatAuthUserId.value)
        if (Number.isFinite(mapped) && mapped > 0) return mapped
        const fallback = Number(currentUser.value)
        if (Number.isFinite(fallback) && fallback > 0) return fallback
        return null
    }

    const applyChatIdentityUserId = (userId) => {
        const normalized = Number(userId)
        if (!Number.isFinite(normalized) || normalized <= 0) return
        chatAuthUserId.value = normalized
    }

    const subscribeToKnownChats = () => {}
    const joinChatRoom = (chatId) => {
        if (chatId) joinedRooms.value.add(String(chatId))
    }

    const setUserOnlineStatus = async (online) => {
        isConnected.value = Boolean(online)
        try {
            await api.post(apiConfig.updateLastVisit, { online: Boolean(online) }, {
                suppressErrorModal: true,
                skipUnauthorizedLogout: true,
                timeout: 5000
            })
        } catch {
            // Presence is best-effort; chat works over HTTP polling regardless.
        }
    }

    let presenceTimer = null
    const startPresenceTracking = () => {
        if (presenceTimer) return
        void setUserOnlineStatus(true)
        presenceTimer = setInterval(() => {
            if (typeof document !== 'undefined' && !document.hidden) {
                void setUserOnlineStatus(true)
            }
        }, 30000)
    }
    const stopPresenceTracking = () => {
        if (presenceTimer) clearInterval(presenceTimer)
        presenceTimer = null
    }

    const initializeRealtime = async ({ force = false } = {}) => {
        if (!getChatIdentityUserId()) return false
        if (isRealtimeInitialized.value && !force) return true
        isConnecting.value = true
        try {
            const messagesStore = useChatMessagesStore()
            await messagesStore.fetchChats()
            startPresenceTracking()
            isRealtimeInitialized.value = true
            isConnected.value = true
            nextRetrySeconds.value = 0
            return true
        } catch {
            isConnected.value = false
            return false
        } finally {
            isConnecting.value = false
        }
    }

    const activateRealtime = () => { isChatRealtimeActive.value = true }
    const deactivateRealtime = () => {
        isChatRealtimeActive.value = false
        stopPresenceTracking()
    }
    const initSocket = async () => {
        const messagesStore = useChatMessagesStore()
        await messagesStore.fetchChats()
        return true
    }
    const reconnect = () => { void initializeRealtime({ force: true }) }
    const resetStore = () => {
        stopPresenceTracking()
        chatAuthUserId.value = null
        isConnected.value = false
        isConnecting.value = false
        isChatRealtimeActive.value = false
        isRealtimeInitialized.value = false
        retryCount.value = 0
        nextRetrySeconds.value = 0
        joinedRooms.value.clear()
    }

    return {
        currentUser,
        chatAuthUserId,
        isConnected,
        isConnecting,
        isChatRealtimeActive,
        isRealtimeInitialized,
        retryCount,
        nextRetrySeconds,
        joinedRooms,
        socket,
        getChatIdentityUserId,
        applyChatIdentityUserId,
        subscribeToKnownChats,
        joinChatRoom,
        initSocket,
        initializeRealtime,
        setUserOnlineStatus,
        startPresenceTracking,
        stopPresenceTracking,
        reconnect,
        activateRealtime,
        deactivateRealtime,
        resetStore
    }
})
