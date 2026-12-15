<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue'

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: ''
    },
    placeholder: {
        type: String,
        default: 'Поиск...'
    },
    clearable: {
        type: Boolean,
        default: true
    },
    debounce: {
        type: [Number, String],
        default: 0
    },
    id: {
        type: String,
        default: null
    },
    name: {
        type: String,
        default: null
    },
    ariaLabel: {
        type: String,
        default: null
    },
    disabled: {
        type: Boolean,
        default: false
    },
    readonly: {
        type: Boolean,
        default: false
    },
    autocomplete: {
        type: String,
        default: 'off'
    },
    autofocus: {
        type: Boolean,
        default: false
    },
    maxlength: {
        type: [Number, String],
        default: null
    },
    iconSize: {
        type: [Number, String],
        default: 18
    },
    clearIconSize: {
        type: [Number, String],
        default: 24
    },
    loading: {
        type: Boolean,
        default: false
    },
    inputClass: {
        type: [String, Array, Object],
        default: ''
    },
    containerClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits([
    'update:modelValue',
    'search',
    'clear',
    'input',
    'focus',
    'blur',
    'keydown'
])

const inputRef = ref(null)
const localValue = ref(props.modelValue ?? '')
let debounceTimer = null

const randomId = 'search-input-' + Math.random().toString(36).slice(2, 9)
const computedId = computed(() => props.id || randomId)
const computedName = computed(
    () => props.name || (props.id ? props.id.replaceAll('-', '_') : undefined)
)
const computedAriaLabel = computed(() => props.ariaLabel || props.placeholder || 'Поиск')
const hasValue = computed(() => String(localValue.value ?? '').length > 0)

watch(
    () => props.modelValue,
    (newVal) => {
        localValue.value = newVal ?? ''
    }
)

const clearTimer = () => {
    if (debounceTimer) {
        clearTimeout(debounceTimer)
        debounceTimer = null
    }
}

onBeforeUnmount(() => {
    clearTimer()
})

const handleInput = (event) => {
    const val = event.target.value
    localValue.value = val
    emit('input', event)

    const debounceMs = Number(props.debounce) || 0
    if (debounceMs > 0) {
        clearTimer()
        debounceTimer = setTimeout(() => {
            emit('update:modelValue', val)
            emit('search', val)
        }, debounceMs)
    } else {
        emit('update:modelValue', val)
        emit('search', val)
    }
}

const handleKeydown = (event) => {
    emit('keydown', event)
    if (event.key === 'Enter') {
        clearTimer()
        emit('update:modelValue', localValue.value)
        emit('search', localValue.value)
    }
}

const handleClear = () => {
    clearTimer()
    localValue.value = ''
    emit('update:modelValue', '')
    emit('clear')
    emit('search', '')
    inputRef.value?.focus()
}

defineExpose({
    focus: () => inputRef.value?.focus(),
    blur: () => inputRef.value?.blur(),
    clear: handleClear,
    input: inputRef
})
</script>

<template>
    <label
        class="app-search-bar relative w-100 f faic"
        :class="[containerClass, disabled ? 'app-search-bar--disabled' : '']"
    >
        <slot name="prefix">
            <AppSpinner v-if="loading" :size="iconSize" class="app-search-bar__icon" />
            <AppIcon
                v-else
                name="search"
                :size="iconSize"
                class="app-search-bar__icon"
                color="var(--blue__white)"
            />
        </slot>

        <input
            :id="computedId"
            ref="inputRef"
            :value="localValue"
            :name="computedName"
            type="search"
            :placeholder="placeholder"
            :aria-label="computedAriaLabel"
            :disabled="disabled"
            :readonly="readonly"
            :autocomplete="autocomplete"
            :autofocus="autofocus"
            :maxlength="maxlength"
            class="app-search-bar__input input"
            :class="inputClass"
            @input="handleInput"
            @keydown="handleKeydown"
            @focus="emit('focus', $event)"
            @blur="emit('blur', $event)"
        />

        <button
            v-if="clearable && hasValue && !disabled && !readonly"
            type="button"
            class="clear-btn pointer"
            title="Очистить поиск"
            aria-label="Очистить поиск"
            @click="handleClear"
        >
            <slot name="clear-icon">
                <AppIcon name="cross" color="var(--blue__white)" :size="clearIconSize" />
            </slot>
        </button>

        <slot name="actions" />
        <slot name="suffix" />
    </label>
</template>

<style scoped>
.app-search-bar {
    cursor: text;
    min-width: 200px;
    padding: 0 var(--padding-12) 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    background-color: var(--transparent__gray);
    box-shadow: 0 0 0 1px var(--blue__white-mutted-2) inset;
    transition:
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.app-search-bar input::placeholder {
    color: var(--blue__white);
    opacity: 0.7;
}

.app-search-bar:focus-within {
    box-shadow: 0 0 0 1px var(--blue__white) inset;
    background-color: var(--surface-primary);
}

.app-search-bar--disabled {
    opacity: 0.6;
    pointer-events: none;
}

.app-search-bar__icon {
    flex-shrink: 0;
    margin-right: 8px;
    color: var(--blue__white);
}

.app-search-bar__input {
    flex: 1;
    min-width: 0;
    height: 44px;
    background: var(--transparent) !important;
    box-shadow: none !important;
    outline: none !important;
    padding: 0 !important;
    color: var(--white);
    font-size: 14px;
}

.app-search-bar__input::-webkit-search-decoration,
.app-search-bar__input::-webkit-search-cancel-button,
.app-search-bar__input::-webkit-search-results-button,
.app-search-bar__input::-webkit-search-results-decoration {
    display: none;
}
</style>
