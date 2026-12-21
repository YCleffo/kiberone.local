<script setup>
defineProps({ visible: { type: Boolean, required: true } })
const running = new WeakMap()

const fade = (positioner, targetOpacity, done) => {
    const element = positioner.firstElementChild
    if (!element) {
        done()
        return
    }
    const style = getComputedStyle(element)
    const startOpacity = Number(style.opacity)
    const seconds = Number.parseFloat(style.animationDuration)
    const duration = seconds * (style.animationDuration.endsWith('ms') ? 1 : 1000)
    const easing = style.animationTimingFunction || 'linear'

    running.get(element)?.cancel()
    running.delete(element)
    element.style.opacity = String(targetOpacity)
    if (!element.animate || !Number.isFinite(duration) || duration <= 1 || startOpacity === targetOpacity) {
        done()
        return
    }

    const animation = element.animate(
        [{ opacity: startOpacity }, { opacity: targetOpacity }],
        { duration, easing, fill: 'both' }
    )
    running.set(element, animation)
    animation.addEventListener('finish', () => {
        if (running.get(element) !== animation) return
        running.delete(element)
        animation.cancel()
        done()
    }, { once: true })
}

const prepare = (positioner) => {
    if (positioner.firstElementChild) positioner.firstElementChild.style.opacity = '0'
}
const enter = (element, done) => fade(element, 1, done)
const leave = (element, done) => fade(element, 0, done)
</script>

<template>
    <Transition :css="false" @before-enter="prepare" @enter="enter" @leave="leave">
        <div v-if="visible" class="app-tooltip-positioner">
            <slot />
        </div>
    </Transition>
</template>
