<template>
    <div
        class="app-dropdown"
        :class="{
            dropdown__open: isOpen,
            dropdown__closing: isClosing,
            dropdown__absolute: absolute
        }"
        ref="dropdownRef"
    >
        <div class="dropdown__header" @click="toggleDropdown">
            <slot name="header" :is-open="isOpen">
                <AppButton size="lg" class="dropdown__button w-100 f faic fjcsb">
                    <span>{{ label }}</span>
                    <AppIcon name="arrow-down" :class="{ 'rotate-180': isOpen }" size="24" />
                </AppButton>
            </slot>
        </div>

        <component :is="teleport ? 'Teleport' : 'div'" v-bind="teleport ? { to: teleport } : {}">
            <div v-if="!absolute" class="dropdown__menu__wrapper" :class="{ expanded: isOpen }">
                <div
                    :class="['dropdown__menu relative-menu f fdc g6 scrollbar', menuClass]"
                    :style="menuStyle"
                >
                    <slot />
                </div>
            </div>
            <transition v-else name="k-scale" @before-leave="isClosing = true" @after-leave="isClosing = false" @leave-cancelled="isClosing = false">
                <div
                    v-if="isOpen"
                    :class="['dropdown__menu f fdc g6 scrollbar', menuClass]"
                    :style="[defaultMenuStyle, menuStyle]"
                >
                    <slot />
                </div>
            </transition>
        </component>
    </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, computed, watch } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'

const props = defineProps({
    modelValue: { type: Boolean, default: null },
    label: { type: String, default: 'Выберите' },
    absolute: { type: Boolean, default: true },
    menuTop: { type: String, default: 'calc(100% + var(--gap-6))' },
    teleport: { type: String, default: null },
    menuClass: { type: String, default: '' },
    menuStyle: { type: Object, default: () => ({}) }
})

const emit = defineEmits(['update:modelValue'])

const internalOpen = ref(false)
const isOpen = computed({
    get: () => (props.modelValue !== null ? props.modelValue : internalOpen.value),
    set: (val) => {
        if (props.modelValue !== null) emit('update:modelValue', val)
        else internalOpen.value = val
    }
})

const isClosing = ref(false)
let closeTimeout = null

const dropdownRef = ref(null)

watch(isOpen, (open) => {
    clearTimeout(closeTimeout)
    if (open) {
        isClosing.value = false
    } else if (!props.absolute) {
        isClosing.value = true
        closeTimeout = setTimeout(() => { isClosing.value = false }, getAppTransitionDuration())
    }
})

const toggleDropdown = () => { isOpen.value = !isOpen.value }

const closeDropdown = (e) => {
    if (!document.body.contains(e.target)) return
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        if (isOpen.value) {
            isOpen.value = false
        }
    }
}

const defaultMenuStyle = computed(() => ({
    top: props.menuTop
}))

const handleKeydown = (event) => {
    if (event.defaultPrevented || event.key !== 'Escape' || !isOpen.value) return
    isOpen.value = false
}

onMounted(() => {
    document.addEventListener('click', closeDropdown)
    document.addEventListener('keydown', handleKeydown)
})

onUnmounted(() => {
    document.removeEventListener('click', closeDropdown)
    document.removeEventListener('keydown', handleKeydown)
    clearTimeout(closeTimeout)
})

defineExpose({ isOpen, toggleDropdown, dropdownRef })
</script>
<style scoped>
.app-dropdown {
    position: relative;
    width: 100%;
}

.app-dropdown.dropdown__open,
.app-dropdown.dropdown__closing {
    z-index: var(--z-raised);
}

.dropdown__header {
    position: relative;
    z-index: var(--z-content-raised);
}

.dropdown__button {
    cursor: pointer;
}

.dropdown__open .dropdown__button,
.dropdown__open :deep(.dropdown__button) {
    border-radius: var(--ui-radius);
    box-shadow: none;
}

.dropdown__menu {
    position: absolute;
    left: 0;
    width: 100%;
    z-index: 90;
    transform-origin: top;
}

.dropdown__menu.k-scale-enter-active,
.dropdown__menu.k-scale-leave-active {
    transition:
        opacity var(--motion-duration-fast) var(--motion-ease-out),
        transform var(--motion-duration-fast) var(--motion-ease-out);
}

.dropdown__menu__wrapper {
    display: grid;
    grid-template-rows: 0fr;
    transition:
        grid-template-rows var(--app-transition-speed) var(--motion-ease-quint-out),
        opacity var(--app-transition-speed) var(--motion-ease-standard);
    overflow: hidden;
    opacity: 0;
    pointer-events: none;
}

.dropdown__menu__wrapper.expanded {
    grid-template-rows: 1fr;
    opacity: 1;
    pointer-events: auto;
}

.dropdown__menu.relative-menu {
    position: relative;
    z-index: 1;
    min-height: 0;
}

svg {
    transition: none;
}
</style>
