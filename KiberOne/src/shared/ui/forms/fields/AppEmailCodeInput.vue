<script setup>
import { computed, nextTick, ref, watch } from 'vue'

const props = defineProps({
    modelValue: {
        type: String,
        default: ''
    },
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    label: {
        type: String,
        default: 'Код из письма'
    },
    disabled: {
        type: Boolean,
        default: false
    },
    error: {
        type: String,
        default: ''
    },
    autocomplete: {
        type: String,
        default: 'one-time-code'
    }
})

const emit = defineEmits(['update:modelValue', 'complete'])

const LENGTH = 6
const digits = ref(Array.from({ length: LENGTH }, () => ''))
const inputs = ref([])

const normalize = (value) =>
    String(value ?? '')
        .replace(/\D+/g, '')
        .slice(0, LENGTH)

const syncFromModel = (value) => {
    const clean = normalize(value)
    digits.value = Array.from({ length: LENGTH }, (_, index) => clean[index] || '')
}

watch(
    () => props.modelValue,
    (value) => {
        if (normalize(value) !== digits.value.join('')) syncFromModel(value)
    },
    { immediate: true }
)

const emitCode = () => {
    const code = digits.value.join('')
    emit('update:modelValue', code)
    if (code.length === LENGTH) emit('complete', code)
}

const focusBox = (index) => {
    const targetIndex = Math.max(0, Math.min(LENGTH - 1, index))
    void nextTick(() => {
        const input = inputs.value[targetIndex]
        if (input) {
            input.focus()
            input.select?.()
        }
    })
}

const setDigit = (index, value) => {
    const next = [...digits.value]
    next[index] = value
    digits.value = next
}

const handleInput = (index, event) => {
    if (props.disabled) return
    const raw = normalize(event.target.value)
    if (!raw) {
        setDigit(index, '')
        event.target.value = ''
        emitCode()
        return
    }
    if (raw.length > 1) {
        const start = raw.length >= LENGTH ? 0 : index
        const next = [...digits.value]
        for (let offset = 0; offset < raw.length && start + offset < LENGTH; offset += 1) {
            next[start + offset] = raw[offset]
        }
        digits.value = next
        event.target.value = digits.value[index]
        emitCode()
        focusBox(Math.min(LENGTH - 1, start + raw.length))
        return
    }
    setDigit(index, raw)
    event.target.value = raw
    emitCode()
    if (index < LENGTH - 1) focusBox(index + 1)
}

const handleKeydown = (index, event) => {
    if (props.disabled) return
    if (event.key === 'Backspace') {
        event.preventDefault()
        const next = [...digits.value]
        if (next[index]) {
            next[index] = ''
            digits.value = next
            emitCode()
        } else if (index > 0) {
            next[index - 1] = ''
            digits.value = next
            emitCode()
            focusBox(index - 1)
        }
        return
    }
    if (event.key === 'Delete') {
        event.preventDefault()
        setDigit(index, '')
        emitCode()
        return
    }
    if (event.key === 'ArrowLeft' && index > 0) {
        event.preventDefault()
        focusBox(index - 1)
    } else if (event.key === 'ArrowRight' && index < LENGTH - 1) {
        event.preventDefault()
        focusBox(index + 1)
    }
}

const handlePaste = (index, event) => {
    if (props.disabled) return
    const text = normalize(event.clipboardData?.getData('text') || '')
    if (!text) return
    event.preventDefault()
    const start = text.length >= LENGTH ? 0 : index
    const next = [...digits.value]
    for (let offset = 0; offset < text.length && start + offset < LENGTH; offset += 1) {
        next[start + offset] = text[offset]
    }
    digits.value = next
    emitCode()
    focusBox(Math.min(LENGTH - 1, start + text.length))
}

const boxId = (index) => {
    if (!props.id) return undefined
    return index === 0 ? props.id : `${props.id}-${index}`
}

const boxName = (index) => {
    if (!props.name) return undefined
    return `${props.name}-${index}`
}

const fieldErrorId = computed(() => (props.id ? `${props.id}-error` : undefined))
</script>

<template>
    <div class="email-code-input" :class="{ 'email-code-input--error': Boolean(error) }">
        <span v-if="label" class="email-code-input__label">{{ label }}</span>
        <div class="email-code-input__boxes" role="group" :aria-label="label">
            <input
                v-for="(_, index) in LENGTH"
                :key="index"
                :ref="(el) => (inputs[index] = el)"
                :id="boxId(index)"
                :name="boxName(index)"
                :value="digits[index]"
                class="email-code-input__box"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="1"
                :autocomplete="index === 0 ? autocomplete : 'off'"
                :disabled="disabled"
                :aria-label="`${label || 'Код'}: цифра ${index + 1}`"
                :aria-invalid="Boolean(error)"
                :aria-describedby="error ? fieldErrorId : undefined"
                @input="handleInput(index, $event)"
                @keydown="handleKeydown(index, $event)"
                @paste="handlePaste(index, $event)"
                @focus="$event.target.select?.()"
            />
        </div>
        <span v-if="error" :id="fieldErrorId" class="email-code-input__error" role="alert">
            {{ error }}
        </span>
    </div>
</template>

<style scoped>
.email-code-input {
    display: flex;
    flex-direction: column;
    gap: var(--gap-8);
    width: 100%;
}

.email-code-input__label {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    font-weight: 600;
}

.email-code-input__boxes {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: clamp(var(--gap-4), calc(1.8vw / var(--ui-scale, 1)), var(--gap-10));
    width: 100%;
}

.email-code-input__box {
    width: 100%;
    min-width: 0;
    max-width: 62px;
    height: 62px;
    padding: 0;
    border: none;
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--border-color-input);
    color: var(--text-primary);
    font-family: inherit;
    font-size: var(--font-size-26);
    font-weight: 700;
    line-height: 1;
    text-align: center;
    caret-color: var(--interactive-color);
    outline: none;
    transition:
        box-shadow var(--motion-duration-fast) var(--motion-ease-standard),
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        transform var(--motion-duration-fast) var(--motion-ease-standard);
}

.email-code-input__box:focus {
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 2px var(--interactive-color);
    transform: translateY(-1px);
}

.email-code-input__box:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.email-code-input--error .email-code-input__box {
    box-shadow: inset 0 0 0 1px var(--red);
}

.email-code-input__error {
    color: var(--status-danger-text);
    font-size: var(--font-size-12);
    line-height: 1.35;
}

@media (max-width: 420px) {
    .email-code-input__box {
        height: 52px;
        border-radius: var(--ui-radius);
        font-size: var(--font-size-22);
    }
}
</style>
