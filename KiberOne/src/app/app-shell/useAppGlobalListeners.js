import { onBeforeUnmount, onMounted, onUnmounted, ref } from 'vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useCalendarNotifications } from '@/features/notifications/composables/useCalendarNotifications.js'

export function useAppGlobalListeners() {
    const modalStore = useModalStore()
    const { startListening, stopListening, requestPermission, permissionStatus } =
        useCalendarNotifications()

    const handleFirstUserInteraction = async () => {
        if (permissionStatus.value === 'default') {
            await requestPermission()
        }
        window.removeEventListener('click', handleFirstUserInteraction)
        window.removeEventListener('focus', handleFirstUserInteraction)
    }

    const closeRightMenu = () => {
        modalStore.closeSetting('isMenuOpenRight')
    }

    const mediaQuery = window.matchMedia('(max-width: 768px)')
    const customCursorMediaQuery = window.matchMedia('(any-pointer: fine)')
    const isCustomCursorAllowed = ref(customCursorMediaQuery.matches)

    const handleCustomCursorMediaChange = (e) => {
        isCustomCursorAllowed.value = e.matches
    }

    const handleScreenChange = (e) => {
        if (e.matches) {
            closeRightMenu()
        }
    }

    const updateGlobalMousePosition = (e) => {
        window.lastMouseX = e.clientX
        window.lastMouseY = e.clientY
    }

    onMounted(() => {
        window.addEventListener('mousemove', updateGlobalMousePosition)
        mediaQuery.addEventListener('change', handleScreenChange)
        customCursorMediaQuery.addEventListener('change', handleCustomCursorMediaChange)
        if (mediaQuery.matches) {
            closeRightMenu()
        }

        startListening()

        window.addEventListener('click', handleFirstUserInteraction)
        window.addEventListener('focus', handleFirstUserInteraction)
    })

    onUnmounted(() => {
        window.removeEventListener('mousemove', updateGlobalMousePosition)
        mediaQuery.removeEventListener('change', handleScreenChange)
        customCursorMediaQuery.removeEventListener('change', handleCustomCursorMediaChange)
    })

    onBeforeUnmount(() => {
        window.removeEventListener('click', handleFirstUserInteraction)
        window.removeEventListener('focus', handleFirstUserInteraction)
        stopListening()
    })

    return { isCustomCursorAllowed }
}