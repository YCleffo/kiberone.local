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
                <AppButton class="dropdown__button w-100 h-80 f faic fjcsb">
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
            <transition v-else name="k-scale">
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
import { ref, onMounted, onUnmounted, computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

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

const toggleDropdown = () => {
    isOpen.value = !isOpen.value
    if (!isOpen.value) {
        isClosing.value = true
        clearTimeout(closeTimeout)
        closeTimeout = setTimeout(() => {
            isClosing.value = false
        }, 300)
    } else {
        isClosing.value = false
        clearTimeout(closeTimeout)
    }
}

const closeDropdown = (e) => {
    if (!document.body.contains(e.target)) return
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        if (isOpen.value) {
            isOpen.value = false
            isClosing.value = true
            clearTimeout(closeTimeout)
            closeTimeout = setTimeout(() => {
                isClosing.value = false
            }, 300)
        }
    }
}

const defaultMenuStyle = computed(() => ({
    top: props.menuTop
}))

const handleKeydown = (event) => {
    if (event.key !== 'Escape' || !isOpen.value) return
    isOpen.value = false
    isClosing.value = true
    clearTimeout(closeTimeout)
    closeTimeout = setTimeout(() => {
        isClosing.value = false
    }, 300)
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
    z-index: 1000;
}

.dropdown__header {
    position: relative;
    z-index: 100;
}

.dropdown__button {
    background-color: var(--interactive-color);
    color: var(--white);
    border-radius: var(--ui-radius);
    padding: 0 var(--padding-12);
    cursor: pointer;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        border-radius var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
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
    background-color: var(--surface-primary);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
    transform-origin: top;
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
<style>
.dropdown {
    background-color: var(--surface-primary);
    border-radius: var(--ui-radius);
    cursor: default;
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        transform var(--app-transition-speed),
        border-radius var(--app-transition-speed),
        box-shadow var(--app-transition-speed);
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.dropdown .dropdown__menu__iteam.iteam {
    background-color: var(--surface-raised);
}

.dropdown__button > svg:nth-last-child(1),
.dropdown__button > :last-child > svg:nth-last-child(1) {
    transition: transform var(--app-transition-speed);
}

.dropdown__button:active > svg:nth-last-child(1),
.dropdown__button:active > :last-child > svg:nth-last-child(1) {
    transform: scale(0.96) translateY(3px);
}

.dropdown__open .dropdown__button > svg:nth-last-child(1),
.dropdown__open .dropdown__button > :last-child > svg:nth-last-child(1) {
    transform: scale(1, -1);
}

.dropdown__button > div {
    text-align: left;
    width: 100%;
    overflow: hidden;
}

.dropdown__open .dropdown__button {
    border-radius: var(--ui-radius) var(--ui-radius) 0 0;
    box-shadow: 0 -1px 0 0 var(--white) inset;
}

.dropdown__absolute .dropdown__button {
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        transform var(--app-transition-speed),
        border-radius var(--app-transition-speed),
        box-shadow var(--app-transition-speed);
}

.dropdown__button {
    background-color: var(--interactive-color);
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    overflow: hidden;
    white-space: nowrap;
    font-size: var(--font-size-20);
    color: var(--white);
    cursor: pointer;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--ui-radius);
    transition: background-color var(--app-transition-speed);
}

.scroll__dropdown {
    display: none;
    overflow-y: auto;
    border-radius: var(--ui-radius);
}

.filtered__mobile {
    z-index: 9;
    background-color: var(--surface-primary);
    padding: 0;
    box-shadow: none;
    margin-bottom: 0;
    width: 100%;
}

.dropdown__absolute.dropdown {
    transition: none;
}

.dropdown__absolute.dropdown__open .dropdown__button {
    border-radius: var(--ui-radius) var(--ui-radius) 0 0;
    box-shadow: 0 -1px 0 0 var(--white) inset !important;
}

.dropdown__menu__scroll {
    max-height: calc(50dvh / var(--ui-scale, 1));
    overflow-y: auto;
    overflow-x: hidden;
    width: 100%;
    border-radius: var(--ui-radius);
}

.dropdown__absolute .dropdown__menu {
    position: absolute;
    width: 100%;
    max-height: calc(60dvh / var(--ui-scale, 1));
    overflow: auto;
    z-index: 140;
    left: 0;
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
    box-shadow: 0 2px 8px 0 var(--black-mutted-4);
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        padding var(--app-transition-speed),
        transform var(--app-transition-speed),
        border-radius var(--app-transition-speed),
        height var(--app-transition-speed),
        width var(--app-transition-speed),
        opacity var(--app-transition-speed);
}

.no-modules-message {
    background-color: var(--surface-primary);
    text-align: center;
    color: var(--text-primary);
    font-size: var(--font-size-24);
    padding: var(--padding-24);
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
}

.dropdown__iteam__module {
    padding: var(--padding-24);
    font-size: var(--font-size-17);
}

.nav__mobile__head .dropdown__menu {
    border-radius: var(--ui-radius) var(--ui-radius) 0 0;
}

.nav__mobile__head .dropdown.dropdown__open .dropdown__button {
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
}

.filter-calendar .dropdown__menu {
    box-shadow: none;
}

.dropdown__menu {
    padding: var(--padding-12);
    background-color: var(--surface-primary);
    color: var(--text-primary);
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
    transition:
        background-color var(--app-transition-speed),
        border-radius var(--app-transition-speed),
        color var(--app-transition-speed),
        opacity var(--app-transition-speed),
        transform var(--app-transition-speed);
}

.dropdown__menu.has-scroll {
    padding: var(--padding-12) var(--padding-6) var(--padding-12) var(--padding-12);
}

.dropdown__menu__iteam__cont .group__del .btn {
    border-radius: 0 var(--ui-radius) var(--ui-radius) 0 !important;
}

.dropdown__menu__iteam__cont .dropdown__menu__iteam__white {
    transition:
        background-color var(--app-transition-speed),
        color var(--app-transition-speed),
        transform var(--app-transition-speed),
        box-shadow var(--app-transition-speed) !important;
}

.dropdown__menu__iteam__cont .dropdown__menu__iteam__white.active {
    border-radius: var(--ui-radius) 0 0 var(--ui-radius) !important;
}

.dropdown__menu__iteam__cont .group__del .btn:nth-child(2) {
    display: none;
}

.dropdown__menu .header {
    padding: 0 !important;
}

.dropdown__menu .dropdown__menu__iteam.paddings {
    padding: var(--padding-12);
}

.dropdown__menu .dropdown__menu__iteam__white:active {
    transform: translateY(2px);
}

.dropdown__menu .dropdown__menu__iteam__white .large__font__24 {
    -webkit-line-clamp: 2;
    line-clamp: 2;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    overflow: hidden;
    white-space: pre-wrap;
    text-align: center;
}

.dropdown__menu .dropdown__menu__iteam__white {
    flex-shrink: 0;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    white-space: nowrap;
}

.students__view .dropdown__menu {
    border-radius: var(--ui-radius) !important;
    box-shadow: none !important;
    margin-top: 0;
    background-color: var(--surface-primary);
}

.mobile__group__dropdown {
    background-color: var(--surface-primary);
}

.mobile__group__dropdown .dropdown {
    padding: 0;
    border-radius: var(--ui-radius) !important;
    overflow: hidden;
}

.mobile__group__dropdown .dropdown__button {
    border-radius: var(--ui-radius) !important;
    box-shadow: inset 0 -1px 0 var(--divider-color) !important;
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    font-size: var(--font-size-17);
    padding: var(--padding-12) var(--padding-12) var(--padding-12) var(--padding-24) !important;
}

.mobile__group__dropdown:last-child .dropdown__button,
.mobile__group__dropdown:last-child .dropdown__menu {
    box-shadow: none !important;
}

.mobile__group__dropdown .dropdown__open > .dropdown__button {
    border-radius: var(--ui-radius) var(--ui-radius) 0 0 !important;
}

.mobile__group__dropdown .dropdown__open > .dropdown__menu {
    border-radius: 0 0 var(--ui-radius) var(--ui-radius) !important;
}

.mobile__group__dropdown .dropdown__button .checkbox-wrapper {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    flex: 0 0 24px;
    width: 24px;
    height: 24px;
    margin: 0;
}

.mobile__group__dropdown .dropdown__button .checkbox-container {
    width: 18px;
    height: 18px;
}

.mobile__group__dropdown .dropdown__button .checkbox-container svg {
    width: 18px;
    height: 18px;
}

.attendance-status-dot {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 100%;
    margin-right: 4px;
}

.attendance-status-dot.present {
    background-color: var(--status-success) !important;
}

.attendance-status-dot.absent {
    background-color: var(--status-danger) !important;
}

.mobile__group__dropdown .dropdown__menu {
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 -1px 0 var(--divider-color) !important;
    border-radius: var(--ui-radius) !important;
}

.mobile__group__dropdown .dropdown__menu__iteam a {
    color: var(--interactive-color);
    background-color: var(--surface-primary);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
}

.mobile__group__dropdown .dropdown__menu__iteam {
    padding: 0 var(--padding-6);
    border-radius: var(--ui-radius);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
}

.attendance__modile .record {
    white-space: nowrap;
    min-width: 120px;
}

.mobile__group__dropdown .dropdown__menu .btn {
    border-radius: var(--ui-radius) !important;
    overflow: hidden;
}

.mobile__group__dropdown .dropdown__menu .btn--secondary {
    color: var(--interactive-color) !important;
    background-color: var(--surface-raised) !important;
    box-shadow: inset 0 0 0 1.5px var(--main-color) !important;
}

.mobile__group__dropdown .dropdown__menu .btn--primary {
    color: var(--white) !important;
    background-color: var(--interactive-color) !important;
}

.mobile__group__dropdown .dropdown__menu .btn--danger {
    color: var(--white) !important;
}

@media (max-width: 1040px) {
    .scroll__dropdown {
        display: flex;
        border-radius: var(--ui-radius);
    }

    .mobile__group__dropdown {
        display: block !important;
    }

    .scroll__dropdown.full__screen {
        padding: var(--padding-6);
    }
}

@media (max-width: 768px) {
    .dropdown__menu__iteam__cont .group__del {
        width: 100%;
    }

    .dropdown__menu__iteam__cont .group__del .btn:nth-child(1) {
        border-radius: var(--ui-radius) 0 0 var(--ui-radius) !important;
    }

    .dropdown__menu__iteam__cont .group__del .btn:nth-child(2) {
        display: flex;
    }
}
</style>
