import { computed, watch } from 'vue'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'

export function useChatSessionSync() {
    const userStore = useUserStore()
    const parentStore = useParentStore()
    const chatStore = useChatStore()

    const hasChatAuth = computed(() => userStore.isAuthenticated || parentStore.isAuthenticated)

    const ensureChatSession = async (force = false) => {
        if (!hasChatAuth.value) return
        try {
            await chatStore.initializeChatSession({ force })
        } catch {
            // empty
        }
    }

    watch(
        hasChatAuth,
        async (isAuth) => {
            if (!isAuth) {
                return
            }
            await ensureChatSession(false)
        },
        { immediate: true }
    )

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