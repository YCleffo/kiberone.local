<template>
    <div
        class="tooltip-container u__s"
        :data-app-tooltip="text?.trim() ? '' : null"
        @mouseenter="showTooltip"
        @mouseleave="hideTooltip"
        @mousemove="moveTooltip"
        @focusin="showFocusedTooltip"
        @focusout="hideTooltip"
        @pointerdown="hideTooltip"
        @keydown.esc="hideTooltip"
    >
        <slot />
        <Teleport to="body">
            <AppTooltipTransition :visible="visible">
                <div
                    ref="tooltipRef"
                    :class="['tooltip', 'app-tooltip', { 'app-tooltip--sm tooltip--sm': size === 'sm' }]"
                    role="tooltip"
                >
                    {{ text }}
                </div>
            </AppTooltipTransition>
        </Teleport>
    </div>
</template>

<script setup>
import { ref, onBeforeUnmount } from 'vue'
import AppTooltipTransition from './AppTooltipTransition.vue'
import { usePointerTooltipPosition, getTooltipAnchor, getTooltipShowDelay } from '@/shared/lib/tooltipPosition.js'
const props = defineProps({
    text: {
        type: String,
        required: true
    },
    size: {
        type: String,
        default: 'md'
    }
})
const visible = ref(false)
const tooltipRef = ref(null)
const { move } = usePointerTooltipPosition(tooltipRef)
let showTimer = null
let lastPoint = null
const showTooltip = (event) => {
    if (!props.text?.trim() || event.sourceCapabilities?.firesTouchEvents) {
        hideTooltip()
        return
    }
    lastPoint = event
    if (visible.value) {
        move(lastPoint)
        return
    }
    clearTimeout(showTimer)
    showTimer = setTimeout(() => {
        showTimer = null
        if (!lastPoint || !props.text?.trim()) return
        move(lastPoint)
        visible.value = true
    }, getTooltipShowDelay())
}
const showFocusedTooltip = (event) => {
    if (event.target.matches?.(':focus-visible')) void showTooltip(getTooltipAnchor(event.target))
}
const hideTooltip = () => {
    clearTimeout(showTimer)
    showTimer = null
    lastPoint = null
    visible.value = false
}
const moveTooltip = (event) => {
    if (showTimer === null && !visible.value) return
    lastPoint = event
    if (visible.value) move(event)
}
onBeforeUnmount(hideTooltip)
</script>
<style scoped>
.tooltip-container {
    position: relative;
    display: inline-block;
}

</style>
