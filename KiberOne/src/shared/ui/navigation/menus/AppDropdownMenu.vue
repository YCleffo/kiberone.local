<template>
    <div
        ref="menuRef"
        class="app-dropdown-menu"
        :class="[
            `app-dropdown-menu--align-${align}`,
            `app-dropdown-menu--direction-${direction}`,
            {
                'app-dropdown-menu--open': isOpen,
                'app-dropdown-menu--disabled': disabled
            }
        ]"
    >
        <slot name="trigger" :is-open="isOpen" :toggle="toggle" :open="open" :close="close">
            <AppButton
                ref="triggerBtnRef"
                type="button"
                :class="['app-dropdown-menu__trigger', triggerClass]"
                :variant="triggerVariant"
                :disabled="disabled"
                :aria-expanded="isOpen"
                :aria-label="ariaLabel"
                aria-haspopup="menu"
                v-vibrate="10"
                @click.stop="toggle"
            >
                <AppIcon :name="triggerIcon" :size="triggerIconSize" />
                <span v-if="triggerLabel" class="app-dropdown-menu__trigger-label">
                    {{ triggerLabel }}
                </span>
            </AppButton>
        </slot>

        <Teleport to="body" :disabled="!teleport">
            <transition name="app-dropdown-menu-fade">
                <div
                    v-if="isOpen"
                    ref="panelRef"
                    class="app-dropdown-menu__panel"
                    :class="[
                        menuClass,
                        {
                            'app-dropdown-menu__panel--teleported': teleport,
                            [`app-dropdown-menu--align-${align}`]: teleport,
                            [`app-dropdown-menu--direction-${direction}`]: teleport
                        }
                    ]"
                    :style="panelStyle"
                    role="menu"
                    :aria-label="ariaLabel"
                    tabindex="-1"
                    @click.stop
                    @keydown="onPanelKeydown"
                >
                    <slot name="header" :close="close" />

                    <slot :is-open="isOpen" :close="close" :items="visibleItems">
                        <div class="app-dropdown-menu__list">
                            <template v-for="(item, index) in visibleItems" :key="index">
                                <hr v-if="item.divider" class="app-dropdown-menu__divider" />

                                <slot
                                    name="item"
                                    v-else
                                    :item="item"
                                    :index="index"
                                    :close="close"
                                    :handle-click="() => handleItemClick(item)"
                                >
                                    <component
                                        :is="item.to ? 'router-link' : item.href ? 'a' : 'button'"
                                        :to="item.to"
                                        :href="item.href"
                                        :type="!item.to && !item.href ? 'button' : undefined"
                                        class="app-dropdown-menu__item"
                                        :class="{
                                            'app-dropdown-menu__item--danger': item.danger,
                                            'app-dropdown-menu__item--disabled': item.disabled,
                                            'app-dropdown-menu__item--active': item.active
                                        }"
                                        :disabled="item.disabled"
                                        role="menuitem"
                                        :aria-disabled="item.disabled"
                                        v-vibrate="item.disabled ? 0 : 15"
                                        @click="handleItemClick(item, $event)"
                                    >
                                        <span v-if="item.icon" class="app-dropdown-menu__item-icon">
                                            <AppIcon
                                                :name="item.icon"
                                                :size="item.iconSize || 18"
                                                :color="item.iconColor"
                                            />
                                        </span>

                                        <div class="app-dropdown-menu__item-text">
                                            <span class="app-dropdown-menu__item-label">{{
                                                item.label
                                            }}</span>
                                            <span
                                                v-if="item.sublabel || item.description"
                                                class="app-dropdown-menu__item-sublabel"
                                            >
                                                {{ item.sublabel || item.description }}
                                            </span>
                                        </div>

                                        <AppBadge
                                            v-if="item.badge !== undefined && item.badge !== null"
                                            :variant="
                                                item.badgeVariant ||
                                                (item.danger ? 'danger' : 'neutral')
                                            "
                                            size="sm"
                                            class="app-dropdown-menu__item-badge"
                                        >
                                            {{ item.badge }}
                                        </AppBadge>
                                    </component>
                                </slot>
                            </template>
                        </div>
                    </slot>

                    <slot name="footer" :close="close" />
                </div>
            </transition>
        </Teleport>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: null
    },
    items: {
        type: Array,
        default: () => []
    },
    align: {
        type: String,
        default: 'right',
        validator: (val) => ['left', 'right'].includes(val)
    },
    direction: {
        type: String,
        default: 'bottom',
        validator: (val) => ['top', 'bottom'].includes(val)
    },
    width: {
        type: String,
        default: ''
    },
    disabled: {
        type: Boolean,
        default: false
    },
    triggerIcon: {
        type: String,
        default: 'dots-horizontal'
    },
    triggerIconSize: {
        type: [Number, String],
        default: 20
    },
    triggerClass: {
        type: String,
        default: ''
    },
    triggerVariant: {
        type: String,
        default: ''
    },
    triggerLabel: {
        type: String,
        default: ''
    },
    ariaLabel: {
        type: String,
        default: 'Меню действий'
    },
    menuClass: {
        type: String,
        default: ''
    },
    closeOnSelect: {
        type: Boolean,
        default: true
    },
    closeOnClickOutside: {
        type: Boolean,
        default: true
    },
    closeOnEscape: {
        type: Boolean,
        default: true
    },
    teleport: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['update:modelValue', 'select', 'open', 'close'])

const menuRef = ref(null)
const panelRef = ref(null)
const triggerBtnRef = ref(null)
const internalOpen = ref(false)
const panelPos = ref({ top: 0, left: 0 })

const isControlled = computed(() => props.modelValue !== null)
const isOpen = computed({
    get: () => (isControlled.value ? props.modelValue : internalOpen.value),
    set: (val) => {
        if (isControlled.value) {
            emit('update:modelValue', val)
        } else {
            internalOpen.value = val
        }
    }
})

const visibleItems = computed(() => {
    return props.items.filter((item) => {
        if (item.hidden === true) return false
        if (typeof item.hidden === 'function' && item.hidden()) return false
        return true
    })
})

const updatePosition = () => {
    if (!props.teleport) return
    const triggerEl = triggerBtnRef.value?.$el || triggerBtnRef.value
    if (!triggerEl) return

    const rect = triggerEl.getBoundingClientRect()
    const gap = 6

    const top = props.direction === 'top' ? rect.top - gap : rect.bottom + gap
    const left = props.align === 'left' ? rect.left : rect.right

    panelPos.value = { top, left }
}

const panelStyle = computed(() => {
    const style = {}
    if (props.width) {
        style.width = props.width
    }
    if (props.teleport) {
        style.position = 'fixed'
        style.top = `${panelPos.value.top}px`
        style.left = `${panelPos.value.left}px`
        if (props.align === 'right') {
            style.transform =
                props.direction === 'top' ? 'translate(-100%, -100%)' : 'translateX(-100%)'
        } else if (props.direction === 'top') {
            style.transform = 'translateY(-100%)'
        }
        style.zIndex = '10000'
    }
    return style
})

const open = () => {
    if (props.disabled) return
    isOpen.value = true
}

const close = () => {
    isOpen.value = false
}

const toggle = () => {
    if (props.disabled) return
    if (isOpen.value) {
        close()
    } else {
        open()
    }
}

const handleItemClick = (item, event) => {
    if (item.disabled) return

    if (typeof item.action === 'function') {
        item.action(item, event)
    }

    emit('select', item)

    if (props.closeOnSelect && !item.keepOpen) {
        close()
    }
}

const onDocumentClick = (e) => {
    if (!props.closeOnClickOutside) return
    if (!isOpen.value) return
    const triggerEl = triggerBtnRef.value?.$el || triggerBtnRef.value
    if (triggerEl && (triggerEl === e.target || triggerEl.contains(e.target))) return
    if (panelRef.value && (panelRef.value === e.target || panelRef.value.contains(e.target))) return
    if (menuRef.value && menuRef.value.contains(e.target)) return
    close()
}

const onDocumentKeydown = (e) => {
    if (e.key === 'Escape' && props.closeOnEscape && isOpen.value) {
        close()
        const triggerEl = triggerBtnRef.value?.$el || triggerBtnRef.value
        triggerEl?.focus?.()
    }
}

const onPanelKeydown = (e) => {
    if (!panelRef.value) return
    const focusableItems = Array.from(
        panelRef.value.querySelectorAll('button:not(:disabled), a:not([aria-disabled="true"])')
    )
    if (focusableItems.length === 0) return

    const currentIndex = focusableItems.indexOf(document.activeElement)

    if (e.key === 'ArrowDown') {
        e.preventDefault()
        const nextIndex = currentIndex < focusableItems.length - 1 ? currentIndex + 1 : 0
        focusableItems[nextIndex]?.focus()
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        const prevIndex = currentIndex > 0 ? currentIndex - 1 : focusableItems.length - 1
        focusableItems[prevIndex]?.focus()
    } else if (e.key === 'Home') {
        e.preventDefault()
        focusableItems[0]?.focus()
    } else if (e.key === 'End') {
        e.preventDefault()
        focusableItems[focusableItems.length - 1]?.focus()
    }
}

watch(isOpen, async (val) => {
    if (val) {
        emit('open')
        updatePosition()
        document.addEventListener('click', onDocumentClick)
        document.addEventListener('keydown', onDocumentKeydown)
        if (props.teleport) {
            window.addEventListener('scroll', updatePosition, true)
            window.addEventListener('resize', updatePosition)
        }
        await nextTick()
        panelRef.value?.focus()
    } else {
        emit('close')
        document.removeEventListener('click', onDocumentClick)
        document.removeEventListener('keydown', onDocumentKeydown)
        if (props.teleport) {
            window.removeEventListener('scroll', updatePosition, true)
            window.removeEventListener('resize', updatePosition)
        }
    }
})

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick)
    document.removeEventListener('keydown', onDocumentKeydown)
    if (props.teleport) {
        window.removeEventListener('scroll', updatePosition, true)
        window.removeEventListener('resize', updatePosition)
    }
})

defineExpose({
    isOpen,
    open,
    close,
    toggle,
    menuRef,
    panelRef
})
</script>
