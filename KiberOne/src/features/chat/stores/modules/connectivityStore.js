import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import {
    getChatIdentityUserId as getSharedChatIdentityUserId,
    setChatIdentityUserId,
    resetChatIdentityUserId
} from './chatIdentityState.js'

export const useChatConnectivityStore = defineStore('chatConnectivityStore', () => {
    const authStore = useAuthStore()
    const userStore = useUserStore()
    const parentStore = useParentStore()

    const chatAuthUserId = ref(null)
    const isOnline = ref(false)
    const isSessionInitialized = ref(false)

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
        const shared = getSharedChatIdentityUserId()
        if (shared) return shared
        const fallback = Number(currentUser.value)
        if (Number.isFinite(fallback) && fallback > 0) return fallback
        return null
    }

    const applyChatIdentityUserId = (userId) => {
        const normalized = Number(userId)
        if (!Number.isFinite(normalized) || normalized <= 0) return
        chatAuthUserId.value = normalized
        setChatIdentityUserId(normalized)
    }

    const updateOnlineStatus = async (online) => {
        isOnline.value = Boolean(online)
        try {
            await api.post(
                apiConfig.updateLastVisit,
                { online: Boolean(online) },
                {
                    suppressErrorModal: true,
                    skipUnauthorizedLogout: true,
                    timeout: 5000
                }
            )
        } catch {
            // Best-effort presence update; chat still works via HTTP polling.
        }
    }

    let presenceTimer = null
    const startPresenceTracking = () => {
        if (presenceTimer) return
        void updateOnlineStatus(true)
        presenceTimer = setInterval(() => {
            if (typeof document !== 'undefined' && !document.hidden) {
                void updateOnlineStatus(true)
            }
        }, 30000)
    }
    const stopPresenceTracking = () => {
        if (presenceTimer) clearInterval(presenceTimer)
        presenceTimer = null
    }

    const initializeChatSession = async ({ force = false } = {}) => {
        if (!getChatIdentityUserId()) return false
        if (isSessionInitialized.value && !force) return true
        try {
            const { useChatMessagesStore } = await import('./messagesStore')
            const messagesStore = useChatMessagesStore()
            await messagesStore.fetchChats()
            startPresenceTracking()
            isSessionInitialized.value = true
            isOnline.value = true
            return true
        } catch {
            isOnline.value = false
            return false
        }
    }

    const resetStore = () => {
        stopPresenceTracking()
        chatAuthUserId.value = null
        isOnline.value = false
        isSessionInitialized.value = false
        resetChatIdentityUserId()
    }

    return {
        currentUser,
        chatAuthUserId,
        isOnline,
        getChatIdentityUserId,
        applyChatIdentityUserId,
        updateOnlineStatus,
        startPresenceTracking,
        stopPresenceTracking,
        initializeChatSession,
        resetStore
    }
})
