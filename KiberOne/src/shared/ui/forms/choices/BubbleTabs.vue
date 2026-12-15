<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'

const props = defineProps({
    modelValue: {
        type: [String, Number, Boolean],
        required: true
    },
    options: {
        type: Array,
        required: true // Array of { value, label, icon? }
    },
    size: {
        type: String,
        default: 'md' // sm | md | lg
    },
    disabled: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['update:modelValue'])

const containerRef = ref(null)
const bubbleStyle = ref({})
let resizeObserver = null

const selectedIndex = computed(() => props.options.findIndex((o) => o.value === props.modelValue))

const updateBubble = async () => {
    await nextTick()
    if (!containerRef.value) return
    const idx = selectedIndex.value < 0 ? 0 : selectedIndex.value
    const tabs = containerRef.value.querySelectorAll('.app-tab-item')
    const tab = tabs[idx]
    if (!tab) return
    const containerRect = containerRef.value.getBoundingClientRect()
    const tabRect = tab.getBoundingClientRect()
    bubbleStyle.value = {
        width: tabRect.width + 'px',
        transform: `translateX(${tabRect.left - containerRect.left}px)`
    }
}

watch(() => props.modelValue, updateBubble)
watch(() => props.options, updateBubble, { deep: true })

onMounted(() => {
    updateBubble()
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(updateBubble)
        if (containerRef.value) resizeObserver.observe(containerRef.value)
    }
})

onUnmounted(() => {
    resizeObserver?.disconnect()
})

const select = (value, option) => {
    if (props.disabled || option?.disabled) return
    emit('update:modelValue', value)
}
</script>

<template>
    <div
        ref="containerRef"
        class="app-tabs-container"
        :class="[`app-tabs--${size}`]"
        role="radiogroup"
    >
        <div class="app-tabs-bubble" :style="bubbleStyle" aria-hidden="true" />

        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="modelValue === option.value"
            :disabled="disabled || option.disabled"
            :data-value="option.value"
            class="app-tab-item"
            :class="{ 'app-tab-item--active': modelValue === option.value }"
            @click="select(option.value, option)"
        >
            <span v-if="option.icon" class="app-tab-icon">
                <svg
                    class="icon"
                    :class="`icon-${option.icon}`"
                    width="16"
                    height="16"
                    viewBox="0 0 24 24"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg"
                >
                    <use :href="`#icon-${option.icon}`" />
                </svg>
            </span>
            <span class="app-tab-label">{{ option.label }}</span>
        </button>
    </div>
</template>

<style scoped>
.app-tabs-container {
    position: relative;
    display: flex;
    align-items: stretch;
    background: var(--main-color-mutted-1);
    border-radius: var(--border-radius-30);
    padding: 3px;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
    overflow: hidden;
    width: 100%;
}

.app-tabs-bubble {
    position: absolute;
    top: 3px;
    bottom: 3px;
    left: 0;
    border-radius: var(--border-radius-30);
    background: var(--main-color-mutted-2);
    box-shadow:
        0 1px 6px var(--main-color-mutted-1),
        inset 0 0 0 1px var(--main-color-mutted-3);
    transition:
        transform var(--motion-duration-standard) var(--motion-ease-material),
        width var(--motion-duration-standard) var(--motion-ease-material);
    pointer-events: none;
    z-index: 0;
}

.app-tab-item {
    position: relative;
    z-index: 1;
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: var(--padding-6) var(--padding-12);
    background: var(--transparent);
    cursor: pointer;
    border-radius: var(--border-radius-30);
    color: var(--interactive-color);
    font-size: 12px;
    font-weight: 500;
    font-family: inherit;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    white-space: nowrap;
    min-height: 34px;
    transition:
        color var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard);
    opacity: 0.55;
    line-height: 1.2;
    -webkit-user-select: none;
    user-select: none;
}

.app-tab-item:hover:not(.app-tab-item--active, :disabled) {
    opacity: 0.8;
}

.app-tab-item:disabled {
    cursor: default;
}

.app-tab-item--active {
    color: var(--interactive-color);
    opacity: 1;
    font-weight: 600;
}

.app-tab-icon {
    display: flex;
    align-items: center;
    flex-shrink: 0;
}

.app-tab-icon .icon {
    width: 14px;
    height: 14px;
    stroke: currentColor;
    stroke-width: 1.5;
    fill: none;
}

.app-tabs--sm .app-tab-item {
    font-size: 11px;
    min-height: 28px;
    padding: 4px 8px;
}

.app-tabs--lg .app-tab-item {
    font-size: 13px;
    min-height: 40px;
    padding: var(--padding-6) var(--padding-16);
}
</style>
