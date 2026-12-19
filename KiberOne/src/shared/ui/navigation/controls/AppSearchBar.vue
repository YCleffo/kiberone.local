<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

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
                color="var(--interactive-color)"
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

        <AppButton
            v-if="clearable && hasValue && !disabled && !readonly"
            type="button"
            class="clear-btn pointer"
            title="Очистить поиск"
            aria-label="Очистить поиск"
            @click="handleClear"
        >
            <slot name="clear-icon">
                <AppIcon name="cross" color="var(--interactive-color)" :size="clearIconSize" />
            </slot>
        </AppButton>

        <slot name="actions" />
        <slot name="suffix" />
    </label>
</template>

<style scoped>
.app-search-bar {
    cursor: text;
    min-width: 200px;
    padding: 0 var(--padding-4);
    border-radius: 0;
    background-color: var(--transparent);
    box-shadow: none;
}

.app-search-bar input::placeholder {
    color: var(--text-muted);
    opacity: 0.85;
}

.app-search-bar:focus-within {
    box-shadow: none;
    background-color: var(--transparent);
}

.app-search-bar--disabled {
    opacity: 0.6;
    pointer-events: none;
}

.app-search-bar__icon {
    flex-shrink: 0;
    margin-right: var(--padding-8);
    color: var(--interactive-color);
}

.app-search-bar__input {
    flex: 1;
    min-width: 0;
    height: var(--search-control-height, var(--control-height-standard));
    min-height: var(--search-control-height, var(--control-height-standard));
    background: var(--transparent);
    box-shadow: none;
    outline: none;
    padding: 0;
    color: var(--text-primary);
    font-size: var(--font-size-14);
}

.app-search-bar__input::-webkit-search-decoration,
.app-search-bar__input::-webkit-search-cancel-button,
.app-search-bar__input::-webkit-search-results-button,
.app-search-bar__input::-webkit-search-results-decoration {
    display: none;
}
</style>
