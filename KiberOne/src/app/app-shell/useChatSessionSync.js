import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useChatPolling } from '@/features/chat/composables/useChatPolling.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'

export function useChatSessionSync() {
    const userStore = useUserStore()
    const parentStore = useParentStore()
    const chatStore = useChatStore()
    const route = useRoute()
    const sessionReady = ref(false)

    const hasChatAuth = computed(() => userStore.isAuthenticated || parentStore.isAuthenticated)

    const ensureChatSession = async (force = false) => {
        if (!hasChatAuth.value) return
        try {
            sessionReady.value = await chatStore.initializeChatSession({ force })
        } catch {
            // empty
        }
    }

    watch(
        hasChatAuth,
        async (isAuth) => {
            if (!isAuth) {
                sessionReady.value = false
                chatStore.stopPresenceTracking()
                return
            }
            await ensureChatSession(false)
        },
        { immediate: true }
    )

    useChatPolling(chatStore, ref(null), () => sessionReady.value && hasChatAuth.value && route.name !== 'chat')

    watch(
        () => parentStore.selectedChild?.id,
        async (newId, oldId) => {
            if (!parentStore.isAuthenticated) return
            if (newId && newId !== oldId) {
                await ensureChatSession(true)
            }
        }
    )
}
