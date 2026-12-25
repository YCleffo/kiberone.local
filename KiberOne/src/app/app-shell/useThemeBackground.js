import { onBeforeUnmount, ref, watch } from 'vue'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'

export function useThemeBackground() {
    const preferences = useUiPreferencesStore()

    const isThemeBackgroundMounted = ref(preferences.isBackVideo === true)
    const isBackgroundVisible = ref(false)
    let themeBackgroundUnmountTimer = null
    let themeBackgroundShowTimer = null

    const syncThemeVideoClass = (isEnabled) => {
        document.body.classList.toggle('theme-video-on', Boolean(isEnabled))
    }

    watch(
        () => preferences.isBackVideo,
        (enabled) => {
            clearTimeout(themeBackgroundShowTimer)
            if (themeBackgroundUnmountTimer) {
                clearTimeout(themeBackgroundUnmountTimer)
                themeBackgroundUnmountTimer = null
            }

            if (enabled) {
                isThemeBackgroundMounted.value = true
                themeBackgroundShowTimer = setTimeout(() => {
                    isBackgroundVisible.value = true
                }, getAppTransitionDuration(1 / 6))
                syncThemeVideoClass(true)
                return
            }

            isBackgroundVisible.value = false
            themeBackgroundUnmountTimer = window.setTimeout(() => {
                isThemeBackgroundMounted.value = false
                syncThemeVideoClass(false)
                themeBackgroundUnmountTimer = null
            }, getAppTransitionDuration(8 / 3))
        },
        { immediate: true }
    )

    onBeforeUnmount(() => {
        clearTimeout(themeBackgroundShowTimer)
        if (themeBackgroundUnmountTimer) {
            clearTimeout(themeBackgroundUnmountTimer)
            themeBackgroundUnmountTimer = null
        }
        document.body.classList.remove('theme-video-on')
    })

    return { isThemeBackgroundMounted, isBackgroundVisible }
}
