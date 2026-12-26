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
const input = ref(null)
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
    // Бегунок не делаем «мизерным»: минимум 40px и не меньше 12% трека.
    const ratio = Math.max(size / Math.max(1, total), 0.12)
    thumbSize.value = Math.min(trackSize, Math.max(40, trackSize * ratio))
}

function updatePosition() {
    const target = props.target
    const range = input.value
    if (!target || !range) return
    const position = horizontal.value ? target.scrollLeft : target.scrollTop
    if (Math.abs(range.valueAsNumber - position) >= 0.5) range.value = String(position)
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
    <span
        ref="track"
        v-show="maximum > 0"
        class="app-scroll-track"
        :class="{ 'app-scroll-track--vertical': !horizontal }"
    >
        <input
            ref="input"
            :id="inputId"
            :name="inputId"
            class="app-scroll-track__input"
            :data-scrollable="maximum > 0"
            :style="{ '--scroll-thumb-size': `${thumbSize}px` }"
            type="range"
            min="0"
            :max="maximum"
            value="0"
            :aria-label="label"
            @input="scroll"
        />
    </span>
</template>

<style scoped>
/* Обёртка задаёт геометрию оверлея: абсолютное позиционирование от краёв
   контейнера и полный размер по оси. Инпут внутри растянут на 100%, поэтому
   полоса всегда на полный размер, а не по внутреннему содержимому. */
.app-scroll-track {
    --scroll-thumb-size: 24px;
    position: absolute;
    z-index: 40;
    display: block;
    opacity: 0;
    pointer-events: none;
    transition: opacity var(--motion-duration-moderate) var(--motion-ease-standard);
}

.app-scroll-track--vertical {
    top: 0;
    bottom: 0;
    right: 0;
    width: var(--scrollbar-size);
    height: auto;
}

.app-scroll-track:not(.app-scroll-track--vertical) {
    left: 0;
    right: 0;
    bottom: 0;
    width: auto;
    height: var(--scrollbar-size);
}

.app-scroll-track__input {
    appearance: none;
    transition: none;
    display: block;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
    margin: 0;
    padding: 0;
    border: 0;
    background: var(--transparent);
    border-radius: var(--ui-pill-radius);
    cursor: pointer;
}

.app-scroll-track--vertical .app-scroll-track__input {
    writing-mode: vertical-lr;
    direction: ltr;
}

.app-scroll-track__input::-webkit-slider-thumb {
    appearance: none;
    width: var(--scroll-thumb-size);
    height: 6px;
    border-radius: var(--ui-pill-radius);
    background: var(--interactive-color);
}

.app-scroll-track--vertical .app-scroll-track__input::-webkit-slider-thumb {
    width: 6px;
    height: var(--scroll-thumb-size);
}

.app-scroll-track__input::-moz-range-thumb {
    width: var(--scroll-thumb-size);
    height: 6px;
    border: 0;
    border-radius: var(--ui-pill-radius);
    background: var(--interactive-color);
}

.app-scroll-track--vertical .app-scroll-track__input::-moz-range-thumb {
    width: 6px;
    height: var(--scroll-thumb-size);
}
</style>
