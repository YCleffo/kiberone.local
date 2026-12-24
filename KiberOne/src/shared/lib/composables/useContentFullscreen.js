import { onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * Состояние полноэкранного режима контента. Singleton-модуль: пункт меню
 * быстрых действий использует одно состояние.
 */
const active = ref(false)
let requestedNative = false

function reset() {
    active.value = false
    requestedNative = false
    document.body.classList.remove('app-content-fullscreen')
}

function onFullscreenChange() {
    if (active.value && requestedNative && !document.fullscreenElement) reset()
}

async function exit() {
    const shouldExitNative = requestedNative && document.fullscreenElement === document.documentElement
    reset()
    if (shouldExitNative) await document.exitFullscreen().catch(() => {})
}

async function toggle() {
    if (active.value) return exit()
    active.value = true
    document.body.classList.add('app-content-fullscreen')
    if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
        requestedNative = true
        try {
            await document.documentElement.requestFullscreen()
        } catch {
            requestedNative = false
        }
    }
}

function onKeydown(event) {
    if (active.value && event.key === 'Escape' && !document.fullscreenElement && !event.defaultPrevented) reset()
}

export function useContentFullscreen() {
    onMounted(() => {
        document.addEventListener('fullscreenchange', onFullscreenChange)
        window.addEventListener('keydown', onKeydown)
    })
    onBeforeUnmount(() => {
        document.removeEventListener('fullscreenchange', onFullscreenChange)
        window.removeEventListener('keydown', onKeydown)
        if (active.value) void exit()
    })
    return { active, toggle, exit }
}