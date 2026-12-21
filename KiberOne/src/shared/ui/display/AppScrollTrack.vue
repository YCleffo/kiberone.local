<script setup>
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue'

const props = defineProps({
    target: { type: Object, default: null },
    axis: { type: String, default: 'vertical' },
    label: { type: String, required: true }
})

const maximum = ref(0)
const thumbSize = ref(24)
const track = ref(null)
const inputId = useId()
const horizontal = computed(() => props.axis === 'horizontal')
let observer
let mutations
let observedChildren = new Set()
let frame = null
let geometryDirty = false

function updateGeometry() {
    const target = props.target
    if (!target) return
    const size = horizontal.value ? target.clientWidth : target.clientHeight
    const total = horizontal.value ? target.scrollWidth : target.scrollHeight
    const trackSize = (horizontal.value ? track.value?.clientWidth : track.value?.clientHeight) || size
    maximum.value = Math.max(0, total - size)
    thumbSize.value = Math.min(trackSize, Math.max(24, trackSize * size / Math.max(1, total)))
}

function updatePosition() {
    const target = props.target
    const input = track.value
    if (!target || !input) return
    const position = horizontal.value ? target.scrollLeft : target.scrollTop
    if (Math.abs(input.valueAsNumber - position) >= 0.5) input.value = String(position)
}

function scheduleUpdate() {
    if (frame !== null) return
    frame = requestAnimationFrame(() => {
        frame = null
        if (geometryDirty) {
            geometryDirty = false
            updateGeometry()
        }
        updatePosition()
    })
}

function scheduleGeometry() {
    geometryDirty = true
    scheduleUpdate()
}

function scroll(event) {
    if (!props.target) return
    const value = Number(event.target.value)
    props.target.scrollTo({
        [horizontal.value ? 'left' : 'top']: value,
        behavior: 'instant'
    })
}

function disconnect(target) {
    target?.removeEventListener('scroll', scheduleUpdate)
    observer?.disconnect()
    mutations?.disconnect()
    observedChildren.clear()
    if (frame !== null) cancelAnimationFrame(frame)
    frame = null
    geometryDirty = false
}

watch(() => props.target, (target, previous) => {
    disconnect(previous)
    if (!target) return
    target.addEventListener('scroll', scheduleUpdate, { passive: true })
    if (typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(scheduleGeometry)
        observer.observe(target)
        if (track.value) observer.observe(track.value)
        const syncChildren = () => {
            const children = new Set(target.children)
            for (const child of observedChildren) if (!children.has(child)) observer.unobserve(child)
            for (const child of children) if (!observedChildren.has(child)) observer.observe(child)
            observedChildren = children
            scheduleGeometry()
        }
        syncChildren()
        if (typeof MutationObserver !== 'undefined') {
            mutations = new MutationObserver(syncChildren)
            mutations.observe(target, { childList: true })
        }
    }
    scheduleGeometry()
}, { immediate: true, flush: 'post' })

watch(maximum, scheduleUpdate, { flush: 'post' })

onBeforeUnmount(() => disconnect(props.target))
</script>

<template>
    <input
        ref="track"
        v-show="maximum > 0"
        :id="inputId"
        :name="inputId"
        class="app-scroll-track"
        :class="{ 'app-scroll-track--vertical': !horizontal }"
        :data-scrollable="maximum > 0"
        :style="{ '--scroll-thumb-size': `${thumbSize}px` }"
        type="range"
        min="0"
        :max="maximum"
        value="0"
        :aria-label="label"
        @input="scroll"
    />
</template>

<style scoped>
.app-scroll-track {
    --scroll-thumb-size: 24px;
    appearance: none;
    width: max(0px, calc(100% - 2 * var(--ui-radius)));
    height: var(--scrollbar-size);
    justify-self: center;
    min-width: 0;
    margin: 0;
    padding: 0;
    border: 0;
    background: var(--surface-primary);
    border-radius: var(--ui-pill-radius);
    cursor: pointer;
}

.app-scroll-track--vertical {
    writing-mode: vertical-lr;
    direction: ltr;
    width: var(--scrollbar-size);
    height: max(0px, calc(100% - 2 * var(--ui-radius)));
    align-self: center;
    min-height: 0;
}

.app-scroll-track::-webkit-slider-thumb {
    appearance: none;
    width: var(--scroll-thumb-size);
    height: 6px;
    border-radius: var(--ui-pill-radius);
    background: var(--interactive-color);
}

.app-scroll-track--vertical::-webkit-slider-thumb {
    width: 6px;
    height: var(--scroll-thumb-size);
}

.app-scroll-track::-moz-range-thumb {
    width: var(--scroll-thumb-size);
    height: 6px;
    border: 0;
    border-radius: var(--ui-pill-radius);
    background: var(--interactive-color);
}

.app-scroll-track--vertical::-moz-range-thumb {
    width: 6px;
    height: var(--scroll-thumb-size);
}
</style>
