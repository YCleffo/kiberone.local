<script setup>
import { ref, computed, onBeforeUnmount, watch, nextTick } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: null
    },
    options: {
        type: Array,
        required: true
    },
    label: {
        type: String,
        default: 'Выберите значение'
    },
    userId: {
        type: [String, Number],
        required: true
    },
    zIndex: {
        type: Number,
        default: 999999
    },
    dropdownClass: {
        type: String,
        default: ''
    },
    disabled: {
        type: Boolean,
        default: false
    },
    showBack: {
        type: Boolean,
        default: false
    },
    backLabel: {
        type: String,
        default: 'Назад'
    },
    showSelectedIcon: {
        type: Boolean,
        default: true
    },
    compact: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['update:modelValue', 'trainer-selected', 'back'])

const isOpen = ref(false)
const headerRef = ref(null)
const dropdownRef = ref(null)
const dropdownStyle = ref({})
const scrollListenerAdded = ref(false)

const normalizedOptions = computed(() =>
    props.options.map((option) => {
        if (!option || typeof option !== 'object') {
            return { value: option, label: option }
        }

        return {
            ...option,
            value: option.value ?? option.id,
            label: option.label ?? option.name ?? option.value ?? option.id ?? ''
        }
    })
)

const selectedLabel = computed(() => {
    const selected = normalizedOptions.value.find(
        (option) => String(option.value ?? '') === String(props.modelValue ?? '')
    )
    return selected ? selected.label : props.modelValue
})

const isSelectedOption = (value) => String(value ?? '') === String(props.modelValue ?? '')

const toggleDropdown = () => {
    if (props.disabled) return
    isOpen.value = !isOpen.value
}

const closeFromBack = () => {
    isOpen.value = false
    emit('back')
}

const selectOption = (value) => {
    if (props.disabled) return
    emit('update:modelValue', value)
    emit('trainer-selected', { trainerId: value, userId: props.userId })
    isOpen.value = false
}

const adjustDropdownPosition = async () => {
    if (!headerRef.value) return
    const rect = headerRef.value.getBoundingClientRect()
    const width = props.compact ? Math.max(rect.width, 240) : rect.width
    const left = props.compact
        ? Math.min(
              Math.max(8, rect.left + rect.width - width),
              Math.max(8, window.innerWidth - width - 8)
          )
        : rect.left
    dropdownStyle.value = {
        position: 'fixed',
        zIndex: props.zIndex,
        width: `${width}px`,
        left: `${left}px`,
        top: `${rect.bottom + 6}px`
    }

    await nextTick()

    if (dropdownRef.value) {
        const dropdownHeight = dropdownRef.value.offsetHeight
        if (rect.bottom + 6 + dropdownHeight > window.innerHeight) {
            dropdownStyle.value = {
                ...dropdownStyle.value,
                top: `${rect.top - dropdownHeight - 6}px`
            }
        }
    }
}

const closeDropdownOnScroll = (event) => {
    if (dropdownRef.value && dropdownRef.value.contains(event.target)) return
    isOpen.value = false
}

const closeDropdownOnClickOutside = (event) => {
    if (!document.body.contains(event.target)) return
    if (headerRef.value && !headerRef.value.contains(event.target)) {
        if (dropdownRef.value && dropdownRef.value.contains(event.target)) return
        isOpen.value = false
    }
}

watch(isOpen, async (newVal) => {
    if (newVal) {
        adjustDropdownPosition()
        document.addEventListener('click', closeDropdownOnClickOutside, { capture: true })
        document.addEventListener('scroll', closeDropdownOnScroll, true)
        scrollListenerAdded.value = true
    } else {
        document.removeEventListener('click', closeDropdownOnClickOutside, { capture: true })
        if (scrollListenerAdded.value) {
            document.removeEventListener('scroll', closeDropdownOnScroll, true)
            scrollListenerAdded.value = false
        }
    }
})

onBeforeUnmount(() => {
    document.removeEventListener('click', closeDropdownOnClickOutside, { capture: true })
    if (scrollListenerAdded.value) {
        document.removeEventListener('scroll', closeDropdownOnScroll, true)
    }
})
</script>

<template>
    <div
        class="select-wrapper w-100 u__s"
        :class="{ 'select-wrapper--compact': compact }"
        @click.stop
    >
        <div
            class="select-header h-44 f faic pointer"
            :class="[
                compact ? 'fjcc g6 select-header--compact' : 'fjcsb g12',
                { active: isOpen, disabled }
            ]"
            ref="headerRef"
            role="button"
            tabindex="0"
            :aria-label="selectedLabel || label"
            :aria-expanded="isOpen"
            :title="selectedLabel || label"
            @click="toggleDropdown"
            @keydown.enter.prevent="toggleDropdown"
            @keydown.space.prevent="toggleDropdown"
        >
            <span v-if="!compact" class="select-label">{{ selectedLabel || label }}</span>
            <span v-else class="select-compact-icon">
                <AppIcon name="list" size="20" color="currentColor" />
            </span>
            <span class="select-icon" :class="{ 'select-icon--open': isOpen }">
                <AppIcon
                    name="arrow-down"
                    :size="compact ? 18 : 24"
                    :color="compact ? 'currentColor' : 'var(--blue__white)'"
                />
            </span>
        </div>

        <Teleport to="body">
            <transition name="dropdown-fade">
                <ul
                    :class="['select-dropdown f fdc g6 u__s scrollbar', dropdownClass]"
                    :style="dropdownStyle"
                    v-if="isOpen"
                    ref="dropdownRef"
                >
                    <li
                        v-if="showBack"
                        class="select-option select-option--back f faic pointer"
                        @click.stop="closeFromBack"
                    >
                        <AppIcon
                            name="arrow-down"
                            size="18"
                            color="currentColor"
                            style="transform: rotate(90deg)"
                        />
                        <span>{{ backLabel }}</span>
                    </li>
                    <li
                        v-for="option in normalizedOptions"
                        :key="option.value"
                        :class="{ selected: isSelectedOption(option.value) }"
                        class="select-option f faic fjcsb pointer"
                        @click.stop="selectOption(option.value)"
                    >
                        <span>{{ option.label }}</span>
                        <AppIcon
                            v-if="showSelectedIcon && isSelectedOption(option.value)"
                            name="check"
                            size="18"
                            color="currentColor"
                        />
                    </li>
                </ul>
            </transition>
        </Teleport>
    </div>
</template>
<style scoped>
.white__select .select-header {
    background-color: var(--surface-primary);
}

.select-header {
    background-color: var(--transparent);
    border-radius: var(--border-radius-30);
    padding: 0 var(--padding-24);
    height: 44px;
    min-height: 44px;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

.select-header.active {
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.select-header.disabled {
    opacity: 0.55;
    cursor: not-allowed;
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
}

.select-header--compact {
    padding: 0 var(--padding-12);
}

.select-wrapper--compact {
    width: auto;
    min-width: 0;
}

.select-compact-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.select-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.select-icon .icon {
    transition: transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.select-icon--open .icon {
    transform: scaleY(-1);
}

.select-label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.select-option {
    gap: var(--gap-12);
}

.select-option > span {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.select-option svg {
    flex: 0 0 auto;
}

.select-option--back {
    font-weight: 700;
    box-shadow: 0 -1px 0 0 var(--blue__white-mutted-2) inset;
}
</style>
