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
            <AppTooltipPositioner :visible="visible">
                <div
                    ref="tooltipRef"
                    :class="['tooltip', 'app-tooltip', { 'app-tooltip--sm tooltip--sm': size === 'sm' }]"
                    role="tooltip"
                >
                    {{ text }}
                </div>
            </AppTooltipPositioner>
        </Teleport>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import AppTooltipPositioner from './AppTooltipPositioner.vue'
import { usePointerTooltipPosition, getTooltipAnchor } from '@/shared/lib/tooltipPosition.js'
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
const { move, measure } = usePointerTooltipPosition(tooltipRef)
const showTooltip = (event) => {
    if (!props.text?.trim() || event.sourceCapabilities?.firesTouchEvents) {
        hideTooltip()
        return
    }
    move(event)
    visible.value = true
}
const showFocusedTooltip = (event) => {
    if (event.target.matches?.(':focus-visible')) void showTooltip(getTooltipAnchor(event.target))
}
const hideTooltip = () => {
    visible.value = false
}
const moveTooltip = (event) => {
    if (visible.value) move(event)
}
watch(() => props.text, measure, { flush: 'post' })
</script>
<style scoped>
.tooltip-container {
    position: relative;
    display: inline-block;
}

</style>
