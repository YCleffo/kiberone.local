<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import AppButton from './AppButton.vue'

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

onMounted(() => {
    document.addEventListener('fullscreenchange', onFullscreenChange)
    window.addEventListener('keydown', onKeydown)
})
onBeforeUnmount(() => {
    document.removeEventListener('fullscreenchange', onFullscreenChange)
    window.removeEventListener('keydown', onKeydown)
    if (active.value) void exit()
})
</script>

<template>
    <AppButton
        :icon="active ? 'fullscreen-off' : 'fullscreen-on'"
        icon-only
        :aria-label="active ? 'Выйти из полноэкранного режима' : 'На полный экран'"
        :hint-u="active ? 'Выйти из полноэкранного режима' : 'На полный экран'"
        :aria-pressed="active"
        @click="toggle"
    />
</template>
