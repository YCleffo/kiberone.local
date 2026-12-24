import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useAuthStore } from '@/app/stores/authStore.js'
import {
    getChatIdentityUserId as getSharedChatIdentityUserId,
    setChatIdentityUserId,
    resetChatIdentityUserId
} from './chatIdentityState.js'

export const useChatConnectivityStore = defineStore('chatConnectivityStore', () => {
    const authStore = useAuthStore()

    const chatAuthUserId = ref(null)
    const isOnline = ref(false)
    const isSessionInitialized = ref(false)

    const currentUser = computed(() => {
        if (!authStore.hasValidatedSession) return null
        if (authStore.account?.actor_type === 'parent') return authStore.selectedChildId
        return authStore.account?.id || null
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

    let presenceRevision = 0
    const updateOnlineStatus = async (online) => {
        const revision = presenceRevision
        try {
            await api.post(
                apiConfig.updateLastVisit,
                { online: Boolean(online) },
                {
                    suppressErrorModal: true,
                    skipUnauthorizedLogout: true,
                    timeout: 30000
                }
            )
            if (revision === presenceRevision && authStore.hasValidatedSession) isOnline.value = Boolean(online)
        } catch {
            if (revision === presenceRevision) isOnline.value = false
        }
    }

    let presenceTimer = null
    let tracking = false
    let sending = false
    const heartbeat = async () => {
        if (!tracking || sending || !authStore.hasValidatedSession || document.hidden || navigator.onLine === false) return
        clearTimeout(presenceTimer)
        sending = true
        try {
            await updateOnlineStatus(true)
        } finally {
            sending = false
            if (tracking) presenceTimer = setTimeout(heartbeat, 30000 + Math.random() * 5000)
        }
    }
    const startPresenceTracking = () => {
        if (tracking) return
        tracking = true
        document.addEventListener('visibilitychange', heartbeat)
        window.addEventListener('online', heartbeat)
        window.addEventListener('offline', markDisconnected)
        void heartbeat()
    }
    const markDisconnected = () => {
        presenceRevision++
        isOnline.value = false
        clearTimeout(presenceTimer)
    }
    const stopPresenceTracking = () => {
        tracking = false
        markDisconnected()
        presenceTimer = null
        document.removeEventListener('visibilitychange', heartbeat)
        window.removeEventListener('online', heartbeat)
        window.removeEventListener('offline', markDisconnected)
    }

    const initializeChatSession = async ({ force = false } = {}) => {
        if (!authStore.hasValidatedSession || !authStore.account) return false
        startPresenceTracking()
        if (authStore.account.actor_type === 'parent' || !getChatIdentityUserId()) return false
        if (isSessionInitialized.value && !force) return true
        try {
            const { useChatMessagesStore } = await import('./messagesStore')
            const messagesStore = useChatMessagesStore()
            await messagesStore.fetchChats()
            isSessionInitialized.value = true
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
