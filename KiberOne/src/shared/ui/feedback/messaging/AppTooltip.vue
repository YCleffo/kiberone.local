<template>
    <div
        class="tooltip-container u__s"
        @mouseenter="showTooltip"
        @mouseleave="hideTooltip"
        @mousemove="moveTooltip"
    >
        <slot />
        <transition :name="resolvedTransitionName">
            <div
                v-if="visible"
                ref="tooltipRef"
                :class="['tooltip', placement, { 'tooltip--sm': size === 'sm' }]"
                :style="{
                    top: `${position.y}px`,
                    left: `${position.x}px`
                }"
            >
                {{ text }}
            </div>
        </transition>
    </div>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue'
import { getUiScale } from '@/shared/lib/uiScale.js'
const props = defineProps({
    text: {
        type: String,
        required: true
    },
    placement: {
        type: String,
        default: 'bottom'
    },
    size: {
        type: String,
        default: 'md'
    },
    transitionName: {
        type: String,
        default: ''
    },
    offsetX: {
        type: Number,
        default: null
    },
    offsetY: {
        type: Number,
        default: null
    }
})
const position = ref({ x: 0, y: 0 })
const visible = ref(false)
const tooltipRef = ref(null)
const resolvedTransitionName = computed(() => {
    if (props.transitionName) return props.transitionName
    return props.placement === 'right' ? 'fade-scale-left' : 'fade-scale'
})
const updatePosition = (event) => {
    if (!event) return
    const tooltipElement = tooltipRef.value
    const tooltipWidth = tooltipElement?.offsetWidth || 0
    const tooltipHeight = tooltipElement?.offsetHeight || 0
    const zoom = getUiScale()
    const clientX = event.clientX / zoom
    const clientY = event.clientY / zoom
    let x
    let y
    if (props.placement === 'right') {
        const offX = props.offsetX !== null ? props.offsetX : 40
        const offY = props.offsetY !== null ? props.offsetY : -12
        x = clientX + offX
        y = clientY + offY
    } else {
        const offX = props.offsetX !== null ? props.offsetX : 0
        const offY = props.offsetY !== null ? props.offsetY : 40
        x = clientX - tooltipWidth / 2 + offX
        y = clientY + offY
    }
    const margin = 8
    const maxX = Math.max(margin, window.innerWidth / zoom - tooltipWidth - margin)
    const maxY = Math.max(margin, window.innerHeight / zoom - tooltipHeight - margin)
    position.value = {
        x: Math.min(Math.max(x, margin), maxX),
        y: Math.min(Math.max(y, margin), maxY)
    }
}
const showTooltip = async (event) => {
    if (!props.text?.trim()) {
        visible.value = false
        return
    }
    visible.value = true
    await nextTick()
    updatePosition(event)
}
const hideTooltip = () => {
    visible.value = false
}
const moveTooltip = (event) => {
    updatePosition(event)
}
</script>
<style scoped>
.tooltip-container {
    position: relative;
    display: inline-block;
}

.tooltip {
    position: fixed;
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow:
        0 0 0 2px var(--main-color),
        0 2px 8px 0 var(--black-mutted-4);
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    font-size: var(--font-size-16);
    line-height: 1.2;
    max-width: min(320px, calc(calc(100vw / var(--ui-scale, 1)) - 16px));
    text-align: center;
    overflow-wrap: anywhere;
    pointer-events: none;
    z-index: 10000000000000000;
}

.tooltip--sm {
    padding: var(--padding-4) var(--padding-10);
    border-radius: var(--ui-radius);
    font-size: var(--font-size-12);
    max-width: min(220px, calc(calc(100vw / var(--ui-scale, 1)) - 16px));
    box-shadow:
        0 0 0 1px var(--main-color),
        0 2px 8px 0 var(--black-mutted-4);
}
</style>
