<script setup>
import { onMounted, onBeforeUnmount, ref } from 'vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
    modelValue: Boolean,
    target: { type: String, required: true },
    panelClass: { type: [String, Array, Object], default: '' }
})
const emit = defineEmits(['update:modelValue'])
const root = ref(null)
const close = () => emit('update:modelValue', false)
const toggle = () => emit('update:modelValue', !props.modelValue)

const containsTarget = (target) => {
    if (!(target instanceof Element) || !root.value) return false
    if (root.value.contains(target)) return true
    // A select within the popup can render its listbox in a body teleport.
    const selectPanel = target.closest('.app-select-dropdown')
    const listbox = selectPanel?.querySelector('[role="listbox"]')
    const trigger = listbox && document.getElementById(listbox.getAttribute('aria-labelledby'))
    return Boolean(trigger && root.value.contains(trigger))
}
const handleOutside = (event) => {
    if (props.modelValue && !containsTarget(event.target)) close()
}
const handleKeydown = (event) => {
    if (!props.modelValue || event.key !== 'Escape' || event.defaultPrevented) return
    close()
    root.value?.querySelector('button')?.focus()
}
const handleVisibility = (event) => {
    if (props.modelValue && event.detail?.visible === false) close()
}

onMounted(() => {
    document.addEventListener('click', handleOutside, true)
    document.addEventListener('keydown', handleKeydown)
    window.addEventListener('app-floating-actions:visibility', handleVisibility)
})
onBeforeUnmount(() => {
    document.removeEventListener('click', handleOutside, true)
    document.removeEventListener('keydown', handleKeydown)
    window.removeEventListener('app-floating-actions:visibility', handleVisibility)
})
</script>

<template>
    <Teleport :to="target">
        <div ref="root" class="app-floating-popover" v-bind="$attrs">
            <slot name="trigger" :open="modelValue" :toggle="toggle" />
            <Transition name="k-scale">
                <div
                    v-if="modelValue"
                    class="app-floating-popover__panel"
                    :class="panelClass"
                    @click.stop
                >
                    <slot :close="close" />
                </div>
            </Transition>
        </div>
    </Teleport>
</template>

<style scoped>
.app-floating-popover {
    position: relative;
    pointer-events: auto;
}
.app-floating-popover__panel {
    position: absolute;
    right: var(--floating-popover-right, 0);
    left: var(--floating-popover-left, auto);
    bottom: var(--floating-popover-bottom, calc(100% + var(--gap-10)));
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    box-shadow: var(--floating-popover-shadow, var(--shadow-elevation-medium));
    transform-origin: bottom right;
    z-index: var(--floating-popover-z-index, 1100);
}
</style>
