import { onBeforeUnmount, ref, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

const BACKGROUND_FADE_MS = 800

export function useThemeBackground() {
    const modalStore = useModalStore()

    const isThemeBackgroundMounted = ref(modalStore.isBackVideo === true)
    const isBackgroundVisible = ref(false)
    let themeBackgroundUnmountTimer = null

    const syncThemeVideoClass = (isEnabled) => {
        document.body.classList.toggle('theme-video-on', Boolean(isEnabled))
    }

    watch(
        () => modalStore.isBackVideo,
        (enabled) => {
            if (themeBackgroundUnmountTimer) {
                clearTimeout(themeBackgroundUnmountTimer)
                themeBackgroundUnmountTimer = null
            }

            if (enabled) {
                isThemeBackgroundMounted.value = true
                setTimeout(() => {
                    isBackgroundVisible.value = true
                }, 50)
                syncThemeVideoClass(true)
                return
            }

            isBackgroundVisible.value = false
            themeBackgroundUnmountTimer = window.setTimeout(() => {
                isThemeBackgroundMounted.value = false
                syncThemeVideoClass(false)
                themeBackgroundUnmountTimer = null
            }, BACKGROUND_FADE_MS)
        },
        { immediate: true }
    )

    onBeforeUnmount(() => {
        if (themeBackgroundUnmountTimer) {
            clearTimeout(themeBackgroundUnmountTimer)
            themeBackgroundUnmountTimer = null
        }
        document.body.classList.remove('theme-video-on')
    })

    return { isThemeBackgroundMounted, isBackgroundVisible }
}