<template>
    <div class="tooltip-container u__s" @mouseenter="showTooltip" @mouseleave="hideTooltip" @mousemove="moveTooltip">
        <slot />
        <transition :name="resolvedTransitionName">
            <div v-if="visible" ref="tooltipRef" :class="['tooltip', placement]" :style="{
                top: `${position.y}px`,
                left: `${position.x}px`
            }">
                {{ text }}
                <span class="tooltip-arrow" />
            </div>
        </transition>
    </div>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue'
const props = defineProps({
    text: {
        type: String,
        required: true
    },
    placement: {
        type: String,
        default: 'bottom'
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
const showTooltip = async () => {
    visible.value = true
    await nextTick()
    const tooltipElement = tooltipRef.value
    if (tooltipElement) {
        tooltipElement.dataset.width = tooltipElement.offsetWidth
    }
}
const hideTooltip = () => {
    visible.value = false
}
const moveTooltip = (event) => {
    const tooltipWidth = Number(
        tooltipRef.value?.dataset.width || 0
    )
    let x
    let y
    if (props.placement === 'right') {
        const offX = props.offsetX !== null
            ? props.offsetX
            : 40
        const offY = props.offsetY !== null
            ? props.offsetY
            : -12
        x = event.clientX + offX
        y = event.clientY + offY
    } else {
        const offX = props.offsetX !== null
            ? props.offsetX
            : 0
        const offY = props.offsetY !== null
            ? props.offsetY
            : 40
        x = event.clientX - tooltipWidth / 2 + offX
        y = event.clientY + offY
    }
    position.value = { x, y }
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
    color: var(--blue__white);
    box-shadow:
        0 0 0 2px var(--main-color),
        0 2px 8px 0 var(--black-mutted-4);
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-30);
    font-size: 16px;
    white-space: nowrap;
    pointer-events: none;
    z-index: 10000000000000000;
}

.tooltip-arrow {
    position: absolute;
    display: block;
    pointer-events: none;
    background: var(--main-color);
}

.tooltip-arrow::after {
    content: '';
    position: absolute;
    display: block;
    background: var(--surface-primary);
}

.tooltip.right .tooltip-arrow {
    left: -10px;
    top: 50%;
    width: 12px;
    height: 22px;
    transform: translateY(-50%);
    clip-path: polygon(0 50%, 100% 0, 100% 100%);
}

.tooltip.right .tooltip-arrow::after {
    left: 3px;
    top: 2px;
    width: 10px;
    height: 18px;
    clip-path: polygon(0 50%, 100% 0, 100% 100%);
}

.tooltip.bottom .tooltip-arrow {
    top: -12px;
    left: 50%;
    width: 20px;
    height: 12px;
    transform: translateX(-50%);
    clip-path: polygon(50% 0, 100% 100%, 0 100%);
}

.tooltip.bottom .tooltip-arrow::after {
    left: 2px;
    top: 3px;
    width: 16px;
    height: 10px;
    clip-path: polygon(50% 0, 100% 100%, 0 100%);
}
</style>
