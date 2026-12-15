<script setup>
import { onMounted, onBeforeUnmount } from 'vue'
import {
    setupVirtualKeyboard,
    useVirtualKeyboard
} from '@/shared/lib/plugins/viewportKeyboardPlugin.js'

const { isKeyboardOpen, keyboardHeight, viewportHeight } = useVirtualKeyboard()

let keyboardManager = null

onMounted(() => {
    keyboardManager = setupVirtualKeyboard()
})

onBeforeUnmount(() => {
    keyboardManager?.cleanup()
})

defineExpose({
    isKeyboardOpen,
    keyboardHeight,
    viewportHeight
})
</script>

<template>
    <span class="app-viewport-manager" aria-hidden="true" style="display: none" />
</template>
