import { computed } from 'vue'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import ActiveSessionsPanel from '@/features/profile/components/ActiveSessionsPanel.vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import api from '@/shared/lib/http/axios.js'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

export function useProfileSessions(logContext = 'профиля') {
    const authStore = useAuthStore()
    const modalStore = useModalStore()

    const activeSessionsCount = computed(() => authStore.activeSessionsCount)

    const handleProfileKeyDown = (event) => {
        if (event.key === 'Escape' && modalStore.isModalVisible) {
            modalStore.closeModal()
        }
    }

    const loadSessionsCount = async () => {
        try {
            const response = await api.get(apiConfig.authSessionsV1)
            const payload = unwrapApiData(response)
            if (payload.sessions) {
                authStore.setActiveSessionsCount(payload.sessions.length)
            }
        } catch (error) {
            schoolConsole.error(`Не удалось загрузить активные сессии ${logContext}`, error)
        }
    }

    const openSessionsModal = () => {
        modalStore.openModal('Активные сессии', ActiveSessionsPanel, {
            isModalMode: true,
            modalClass: 'profile-modal profile-sessions-modal'
        })
    }

    return {
        activeSessionsCount,
        handleProfileKeyDown,
        loadSessionsCount,
        openSessionsModal
    }
}
