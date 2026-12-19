<script setup>
import { computed, ref, useAttrs, useId } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: ''
    },
    maxlength: {
        type: Number,
        default: 5
    },
    type: {
        type: String,
        default: 'text'
    },
    placeholder: {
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
    autocomplete: {
        type: String,
        default: 'off'
    },
    ariaLabel: {
        type: String,
        default: ''
    },
    min: {
        type: [String, Number],
        default: undefined
    },
    max: {
        type: [String, Number],
        default: undefined
    },
    step: {
        type: [String, Number],
        default: 1
    },
    controls: {
        type: Boolean,
        default: false
    },
    orientation: {
        type: String,
        default: 'horizontal',
        validator: (value) => ['horizontal', 'vertical'].includes(value)
    },
    label: {
        type: String,
        default: ''
    },
    disabled: {
        type: Boolean,
        default: false
    },
    error: {
        type: String,
        default: ''
    },
    hint: {
        type: String,
        default: ''
    }
})

const emit = defineEmits(['update:modelValue', 'change'])

const attrs = useAttrs()
const inputRef = ref(null)
const isVertical = computed(() => props.orientation === 'vertical')
const generatedId = useId()
const inputId = computed(() => props.id || `input-number-${generatedId}`)
const inputName = computed(() => props.name || inputId.value.replace(/-/g, '_'))
const errorId = computed(() => `${inputId.value}-error`)
const hintId = computed(() => `${inputId.value}-hint`)
const effectivePlaceholder = computed(() => {
    const explicit = String(props.placeholder || '').trim()
    if (explicit) return explicit
    const aria = String(props.ariaLabel || '').trim()
    return aria || '0'
})
const inputAriaLabel = computed(() => props.ariaLabel || props.placeholder || 'Числовое значение')
const inputClass = computed(() => attrs.class)
const inputStyle = computed(() => attrs.style)
const forwardedAttrs = computed(() => {
    const rest = { ...attrs }
    delete rest.class
    delete rest.style
    return rest
})
const numericMin = computed(() => {
    const value = Number(props.min)
    return Number.isFinite(value) ? value : null
})
const numericMax = computed(() => {
    const value = Number(props.max)
    return Number.isFinite(value) ? value : null
})
const numericStep = computed(() => {
    const value = Number(props.step)
    return Number.isFinite(value) && value > 0 ? value : 1
})
const decimalPlaces = computed(() => {
    const step = String(numericStep.value)
    return step.includes('.') ? step.split('.')[1].length : 0
})

const clampValue = (value) => {
    let result = Number(value)
    if (!Number.isFinite(result)) result = numericMin.value ?? 0
    if (numericMin.value !== null) result = Math.max(numericMin.value, result)
    if (numericMax.value !== null) result = Math.min(numericMax.value, result)
    return Number(result.toFixed(decimalPlaces.value))
}

const commitValue = (value) => {
    const normalized = String(value)
    emit('update:modelValue', normalized)
    emit('change', normalized)
}

const onInput = (event) => {
    let value = event.target.value
    value = value.replace(/[^0-9.]/g, '')
    const parts = value.split('.')
    if (parts.length > 2) {
        value = parts[0] + '.' + parts[1]
    }
    if (value.length > props.maxlength) {
        value = value.slice(0, props.maxlength)
    }
    emit('update:modelValue', value || '')
}

const onKeydown = (event) => {
    const allowedKeys = [
        'Backspace',
        'ArrowLeft',
        'ArrowRight',
        'ArrowUp',
        'ArrowDown',
        'Delete',
        'Tab',
        '.',
        'Alt',
        'Control',
        'Shift',
        'Meta'
    ]
    const isCtrlCmd = event.ctrlKey || event.metaKey

    if (isCtrlCmd || (event.shiftKey && event.key === 'Insert')) {
        return
    }

    if (!event.key.match(/^[0-9]$/) && !allowedKeys.includes(event.key)) {
        event.preventDefault()
    }

    if (event.key === '.' && event.target.value.includes('.')) {
        event.preventDefault()
    }
}

const onPaste = (event) => {
    const input = event.target
    const pasted = event.clipboardData.getData('text/plain')
    const value = pasted.trim().replace(',', '.')
    if (!/^\d+(?:\.\d+)?$/.test(value)) {
        event.preventDefault()
        return
    }
    if (value === pasted) return

    event.preventDefault()
    if (input.selectionStart === null) {
        input.value = value
    } else {
        input.setRangeText(value, input.selectionStart, input.selectionEnd, 'end')
    }
    onInput({ target: input })
}

const onBlur = (event) => {
    if (!event.target.value) return
    if (!props.controls && numericMin.value === null && numericMax.value === null) return
    commitValue(clampValue(event.target.value))
}

const changeByStep = (direction) => {
    const current = Number(props.modelValue)
    const base = Number.isFinite(current) ? current : (numericMin.value ?? 0)
    commitValue(clampValue(base + numericStep.value * direction))
    inputRef.value?.focus()
}
</script>

<template>
    <div
        class="app-number-input-area f fdc g6 w-100"
        :class="{
            'app-number-input-area--vertical': isVertical,
            'app-number-input-area--disabled': disabled
        }"
    >
        <span v-if="label" class="app-number-input-label">{{ label }}</span>
        <div
            class="app-number-input f faic"
            :class="{
                'app-number-input--controlled': controls,
                'app-number-input--vertical': isVertical
            }"
        >
            <AppButton
                v-if="controls"
                type="button"
                class="app-number-input__step f faic fjcc pointer"
                :disabled="disabled || (numericMin !== null && Number(modelValue) <= numericMin)"
                :aria-label="`Уменьшить: ${inputAriaLabel}`"
                @click="changeByStep(-1)"
            >
                <AppIcon name="minus" size="16" stroke-width="2" />
            </AppButton>

            <input
                ref="inputRef"
                :id="inputId"
                :name="inputName"
                :type="type"
                :maxlength="maxlength"
                :placeholder="effectivePlaceholder"
                :value="modelValue"
                :autocomplete="autocomplete"
                :aria-label="inputAriaLabel"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? errorId : hint ? hintId : undefined"
                :min="min"
                :max="max"
                :step="step"
                :disabled="disabled"
                inputmode="decimal"
                @input="onInput"
                @keydown="onKeydown"
                @paste="onPaste"
                @blur="onBlur"
                :class="['input w-100', inputClass]"
                :style="inputStyle"
                v-bind="forwardedAttrs"
            />

            <AppButton
                v-if="controls"
                type="button"
                class="app-number-input__step f faic fjcc pointer"
                :disabled="disabled || (numericMax !== null && Number(modelValue) >= numericMax)"
                :aria-label="`Увеличить: ${inputAriaLabel}`"
                @click="changeByStep(1)"
            >
                <AppIcon name="plus" size="16" stroke-width="2" />
            </AppButton>
        </div>
        <span v-if="error" :id="errorId" class="field-error app-number-input-error">{{
            error
        }}</span>
        <span v-else-if="hint" :id="hintId" class="app-number-input-hint">{{ hint }}</span>
    </div>
</template>

<style scoped>
.app-number-input-area {
    min-width: 0;
}

.app-number-input {
    --number-control-height: var(--control-height-standard);
    min-width: 0;
    width: 100%;
}

.app-number-input-error {
    color: var(--status-danger-text);
}

.app-number-input-hint {
    color: var(--text-secondary);
}

.app-number-input-label {
    display: block;
    width: 100%;
    color: var(--text-primary);
    font-size: var(--font-size-12);
    font-weight: 600;
    line-height: 1.2;
    text-align: center;
}

.app-number-input:not(.app-number-input--vertical) .input {
    height: var(--number-control-height);
    min-height: var(--number-control-height);
    color: var(--text-primary);
}

.app-number-input:not(.app-number-input--controlled) .input {
    padding-inline: var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.app-number-input:not(.app-number-input--controlled) .input:focus-visible {
    box-shadow: var(--shadow-focus-ring);
}

.app-number-input--controlled {
    --app-number-input-length: 220px;
    width: min(var(--app-number-input-length), 100%);
    min-width: 156px;
    margin-left: auto;
    height: var(--number-control-height);
    overflow: hidden;
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--text-primary);
    box-shadow: var(--shadow-outline-surface);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

.app-number-input--controlled:focus-within {
    background: var(--surface-primary);
    box-shadow: var(--shadow-focus-ring);
}

.app-number-input--controlled.app-number-input--vertical {
    flex-direction: column-reverse;
    width: var(--number-control-height);
    height: var(--app-number-input-length);
    min-width: 0;
    margin-left: auto;
    margin-right: auto;
    background: var(--surface-subtle);
}

.app-number-input--controlled.app-number-input--vertical:focus-within {
    background: var(--surface-subtle);
    box-shadow: var(--shadow-outline-surface);
}

.app-number-input--controlled .input {
    min-width: 0;
    padding: 0 var(--padding-12);
    background: var(--transparent);
    color: inherit;
    outline: none;
    text-align: center;
    font: inherit;
    font-weight: 600;
    letter-spacing: 0;
    box-shadow: none;
}

.app-number-input--vertical .input {
    flex: 1 1 auto;
    width: 100%;
    height: auto;
    min-height: 0;
    padding: 0 var(--padding-4);
}

.app-number-input--controlled .input:disabled {
    opacity: 0.5;
}

.app-number-input__step {
    width: var(--number-control-height);
    height: var(--number-control-height);
    flex: 0 0 var(--number-control-height);
    background: var(--transparent);
    color: var(--interactive-color);
    box-shadow: none;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard);
}

.app-number-input--vertical .app-number-input__step {
    width: 100%;
    height: auto;
    flex: 0 0 var(--number-control-height);
}

.app-number-input__step:disabled {
    cursor: default;
    opacity: 0.35;
}
</style>
