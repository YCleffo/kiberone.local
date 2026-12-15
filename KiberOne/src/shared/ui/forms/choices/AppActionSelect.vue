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
    dropdownStyle.value = {
        position: 'fixed',
        zIndex: props.zIndex,
        width: `${rect.width}px`,
        left: `${rect.left}px`,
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
    <div class="select-wrapper w-100 u__s" @click.stop>
        <div
            class="select-header h-44 f faic fjcsb g12 pointer"
            :class="{ active: isOpen, disabled }"
            ref="headerRef"
            @click="toggleDropdown"
        >
            <span class="select-label">{{ selectedLabel || label }}</span>
            <span class="select-icon">
                <AppIcon
                    name="arrow-down"
                    color="var(--blue__white)"
                    :style="{ transform: isOpen ? 'scaleY(-1)' : 'none' }"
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
