<script setup>
import { computed, ref, watch, nextTick, onMounted, onBeforeUnmount, useId } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const props = defineProps({
    modelValue: {
        type: String,
        default: '12:00'
    },
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    error: {
        type: String,
        default: ''
    },
    hint: {
        type: String,
        default: ''
    },
    ariaLabel: {
        type: String,
        default: 'Время'
    }
})

const emit = defineEmits(['update:modelValue'])

const ROW_HEIGHT = 40

const hoursWheel = ref(null)
const minutesWheel = ref(null)
const hoursValues = Array.from({ length: 24 }, (_, index) => index)
const minutesValues = Array.from({ length: 60 }, (_, index) => index)

const generatedId = useId()
const inputId = computed(() => props.id || `time-picker-${generatedId}`)
const inputName = computed(() => props.name || inputId.value.replace(/-/g, '_'))
const errorId = computed(() => `${inputId.value}-error`)
const hintId = computed(() => `${inputId.value}-hint`)
const groupLabel = computed(() => props.ariaLabel || 'Время')

const parsedTime = computed(() => {
    const [rawHours, rawMinutes] = String(props.modelValue || '12:00')
        .split(':')
        .map(Number)
    const hours = Number.isFinite(rawHours) ? Math.min(23, Math.max(0, rawHours)) : 12
    const minutes = Number.isFinite(rawMinutes) ? Math.min(59, Math.max(0, rawMinutes)) : 0
    return { hours, minutes }
})

const pad = (value) => String(value).padStart(2, '0')
const formattedTime = computed(
    () => `${pad(parsedTime.value.hours)}:${pad(parsedTime.value.minutes)}`
)

let hoursSettle
let minutesSettle

const centerWheel = (wheel, value, values) => {
    if (!wheel) return
    const index = values.indexOf(value)
    if (index < 0) return
    const target = index * ROW_HEIGHT
    if (Math.abs(wheel.scrollTop - target) > 1) {
        wheel.scrollTop = target
    }
}

const centerHours = () => centerWheel(hoursWheel.value, parsedTime.value.hours, hoursValues)
const centerMinutes = () => centerWheel(minutesWheel.value, parsedTime.value.minutes, minutesValues)

const chooseHours = (value) => {
    if (!hoursValues.includes(value)) return
    emit('update:modelValue', `${pad(value)}:${pad(parsedTime.value.minutes)}`)
    nextTick(centerHours)
}

const chooseMinutes = (value) => {
    if (!minutesValues.includes(value)) return
    emit('update:modelValue', `${pad(parsedTime.value.hours)}:${pad(value)}`)
    nextTick(centerMinutes)
}

const handleScroll = (wheel, values, current, choose, clearTimer, setTimer) => {
    if (clearTimer) clearTimeout(clearTimer)
    const timer = setTimeout(() => {
        if (!wheel) return
        const index = Math.round(wheel.scrollTop / ROW_HEIGHT)
        const value = values[index]
        if (value !== undefined && value !== current) choose(value)
    }, 100)
    setTimer(timer)
}

const scrollHours = () => {
    handleScroll(
        hoursWheel.value,
        hoursValues,
        parsedTime.value.hours,
        chooseHours,
        hoursSettle,
        (timer) => {
            hoursSettle = timer
        }
    )
}

const scrollMinutes = () => {
    handleScroll(
        minutesWheel.value,
        minutesValues,
        parsedTime.value.minutes,
        chooseMinutes,
        minutesSettle,
        (timer) => {
            minutesSettle = timer
        }
    )
}

const mouseWheel = (event, wheel, values, current, choose) => {
    if (event.ctrlKey || !event.deltaY || Math.abs(event.deltaX) > Math.abs(event.deltaY)) return
    event.preventDefault()
    if (!wheel || !values.length) return
    const index = Math.round(wheel.scrollTop / ROW_HEIGHT)
    const nextIndex = Math.max(0, Math.min(values.length - 1, index + Math.sign(event.deltaY)))
    const value = values[nextIndex]
    if (value === undefined) return
    wheel.scrollTop = nextIndex * ROW_HEIGHT
    if (value !== current) choose(value)
}

const handleWheelHours = (event) => {
    if (hoursSettle) clearTimeout(hoursSettle)
    mouseWheel(event, hoursWheel.value, hoursValues, parsedTime.value.hours, chooseHours)
}

const handleWheelMinutes = (event) => {
    if (minutesSettle) clearTimeout(minutesSettle)
    mouseWheel(event, minutesWheel.value, minutesValues, parsedTime.value.minutes, chooseMinutes)
}

const handleKeys = (event, values, current, choose) => {
    const index = values.indexOf(current)
    const next =
        event.key === 'Home'
            ? 0
            : event.key === 'End'
              ? values.length - 1
              : event.key === 'ArrowUp'
                ? index - 1
                : event.key === 'ArrowDown'
                  ? index + 1
                  : null
    if (next === null) return
    event.preventDefault()
    const value = values[Math.max(0, Math.min(values.length - 1, next))]
    if (value !== undefined) choose(value)
}

const keysHours = (event) => handleKeys(event, hoursValues, parsedTime.value.hours, chooseHours)
const keysMinutes = (event) =>
    handleKeys(event, minutesValues, parsedTime.value.minutes, chooseMinutes)

const observeWheel = (element, center) => {
    if (!element || typeof ResizeObserver === 'undefined') return undefined
    let wasVisible = false
    const centerOnReveal = () => {
        const visible = element.clientHeight > 0
        if (visible && !wasVisible && element.scrollTop === 0) center()
        wasVisible = visible
    }
    const observer = new ResizeObserver(centerOnReveal)
    observer.observe(element)
    centerOnReveal()
    return () => observer.disconnect()
}

let disconnectHours
let disconnectMinutes

onMounted(() => {
    nextTick(() => {
        centerHours()
        centerMinutes()
    })
    disconnectHours = observeWheel(hoursWheel.value, centerHours)
    disconnectMinutes = observeWheel(minutesWheel.value, centerMinutes)
})

watch(hoursWheel, (element) => {
    if (disconnectHours) disconnectHours()
    disconnectHours = element ? observeWheel(element, centerHours) : undefined
})

watch(minutesWheel, (element) => {
    if (disconnectMinutes) disconnectMinutes()
    disconnectMinutes = element ? observeWheel(element, centerMinutes) : undefined
})

watch(
    parsedTime,
    () => {
        nextTick(() => {
            centerHours()
            centerMinutes()
        })
    },
    { flush: 'post' }
)

onBeforeUnmount(() => {
    if (hoursSettle) clearTimeout(hoursSettle)
    if (minutesSettle) clearTimeout(minutesSettle)
    if (disconnectHours) disconnectHours()
    if (disconnectMinutes) disconnectMinutes()
})
</script>

<template>
    <div class="time-picker-wrapper f fdc g6 w-100">
        <input type="hidden" :id="inputId" :name="inputName" :value="formattedTime" />
        <div
            class="time-picker-wheels f faic fjcc w-100 u__s"
            role="group"
            :aria-label="groupLabel"
        >
            <div class="time-wheel-col f fdc faic g6">
                <div class="time-wheel-shell">
                    <div class="time-wheel-highlight" aria-hidden="true" />
                    <div
                        ref="hoursWheel"
                        class="time-wheel scrollbar--hidden"
                        role="group"
                        aria-label="Часы"
                        tabindex="0"
                        @scroll.passive="scrollHours"
                        @wheel="handleWheelHours"
                        @keydown="keysHours"
                    >
                        <AppButton
                            v-for="item in hoursValues"
                            :key="item"
                            type="button"
                            :aria-label="pad(item) + ' часов'"
                            :aria-pressed="item === parsedTime.hours"
                            :data-wheel-value="item"
                            tabindex="-1"
                            @click="chooseHours(item)"
                        >
                            {{ pad(item) }}
                        </AppButton>
                    </div>
                </div>
                <span class="time-wheel-suffix">Часы</span>
            </div>

            <span class="time-picker-separator f faic">:</span>

            <div class="time-wheel-col f fdc faic g6">
                <div class="time-wheel-shell">
                    <div class="time-wheel-highlight" aria-hidden="true" />
                    <div
                        ref="minutesWheel"
                        class="time-wheel scrollbar--hidden"
                        role="group"
                        aria-label="Минуты"
                        tabindex="0"
                        @scroll.passive="scrollMinutes"
                        @wheel="handleWheelMinutes"
                        @keydown="keysMinutes"
                    >
                        <AppButton
                            v-for="item in minutesValues"
                            :key="item"
                            type="button"
                            :aria-label="pad(item) + ' минут'"
                            :aria-pressed="item === parsedTime.minutes"
                            :data-wheel-value="item"
                            tabindex="-1"
                            @click="chooseMinutes(item)"
                        >
                            {{ pad(item) }}
                        </AppButton>
                    </div>
                </div>
                <span class="time-wheel-suffix">Минуты</span>
            </div>
        </div>
        <span v-if="error" :id="errorId" class="field-error time-picker-error">{{ error }}</span>
        <span v-else-if="hint" :id="hintId" class="time-picker-hint">{{ hint }}</span>
    </div>
</template>

<style scoped>
.time-picker-wheels {
    gap: var(--gap-12);
}

.time-wheel-col {
    gap: var(--gap-4);
}

.time-wheel-shell {
    position: relative;
    min-width: 0;
    isolation: isolate;
}

.time-wheel {
    position: relative;
    width: 72px;
    height: 200px;
    overflow-y: auto;
    overscroll-behavior-y: contain;
    scroll-snap-type: y mandatory;
    padding-block: var(--padding-80);
    box-sizing: border-box;
    touch-action: pan-y;
    border-radius: var(--ui-radius);
    mask-image: linear-gradient(
        var(--transparent),
        var(--text-primary) 25%,
        var(--text-primary) 75%,
        var(--transparent)
    );
}


.time-wheel button {
    display: block;
    width: 100%;
    height: var(--control-height-small);
    min-height: var(--control-height-small);
    padding: 0;
    border: 0;
    border-radius: var(--ui-radius);
    scroll-snap-align: center;
    font-size: var(--font-size-18);
    font-weight: 500;
    color: var(--text-secondary);
    font-variant-numeric: tabular-nums;
    transition: color var(--app-transition-speed);
    cursor: pointer;
    background: var(--transparent);
}

.time-wheel button[aria-pressed='true'] {
    color: var(--interactive-color);
    font-weight: 700;
}

.time-wheel-highlight {
    position: absolute;
    top: 80px;
    height: var(--control-height-small);
    inset-inline: 4px;
    background-color: var(--surface-selected);
    border-radius: var(--ui-radius);
    pointer-events: none;
    z-index: -1;
}

.time-picker-separator {
    font-size: var(--font-size-26);
    font-weight: 800;
    color: var(--interactive-color);
    padding-bottom: var(--padding-18);
}

.time-wheel-suffix {
    font-size: var(--font-size-11);
    color: var(--text-secondary);
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.time-picker-error {
    color: var(--status-danger-text);
}

.time-picker-hint {
    color: var(--text-secondary);
}

@media (prefers-reduced-motion: reduce) {
    .time-wheel button {
        transition: none;
    }
}

@media (max-width: 768px) {
    .time-wheel {
        width: 64px;
        height: 176px;
        padding-block: var(--padding-68);
    }

    .time-wheel-highlight {
        top: 68px;
    }
}
</style>
