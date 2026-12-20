<script setup>
import { ref, computed, useId, useAttrs, nextTick } from 'vue'
import FormFieldFrame from './FormFieldFrame.vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
    label: {
        type: String,
        default: ''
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
    rows: {
        type: [String, Number],
        default: 4
    },
    cols: {
        type: [String, Number],
        default: undefined
    },
    autocomplete: {
        type: String,
        default: 'off'
    },
    disabled: {
        type: Boolean,
        default: false
    },
    readonly: {
        type: Boolean,
        default: false
    },
    required: {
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
    },
    ariaLabel: {
        type: String,
        default: ''
    },
    minlength: {
        type: [String, Number],
        default: undefined
    },
    maxlength: {
        type: [String, Number],
        default: undefined
    },
    showCounter: {
        type: Boolean,
        default: false
    },
    autoResize: {
        type: Boolean,
        default: false
    },
    textareaClass: {
        type: [String, Array, Object],
        default: ''
    },
    fieldClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const model = defineModel({
    type: [String, Number],
    default: ''
})

const textareaRef = ref(null)
const generatedId = useId()

const computedId = computed(() => props.id || generatedId)
const computedName = computed(() => props.name || props.id || computedId.value)
const errorId = computed(() => `${computedId.value}-error`)
const hintId = computed(() => `${computedId.value}-hint`)

const effectivePlaceholder = computed(() => {
    const explicit = String(props.placeholder || '').trim()
    if (explicit) return explicit
    const label = String(props.label || '').trim()
    return label || 'Введите текст'
})

const hasValue = computed(() => {
    const value = model.value
    return value !== '' && value !== null && value !== undefined
})

const currentLength = computed(() => String(model.value || '').length)

const syncModelFromInput = () => {
    if (!textareaRef.value) return
    const value = textareaRef.value.value
    if (model.value !== value) {
        model.value = value
    }
}

const handleAutofillAnimation = (event) => {
    if (String(event.animationName || '').startsWith('k-autofill')) {
        syncModelFromInput()
    }
}

const handleInput = () => {
    if (props.autoResize && textareaRef.value) {
        nextTick(() => {
            if (!textareaRef.value) return
            textareaRef.value.style.height = 'auto'
            textareaRef.value.style.height = `${textareaRef.value.scrollHeight}px`
        })
    }
}

const attrs = useAttrs()
const forwardedAttrs = computed(() => {
    const rest = { ...attrs }
    delete rest.class
    delete rest.style
    return rest
})

defineExpose({
    textareaRef,
    focus: () => textareaRef.value?.focus(),
    blur: () => textareaRef.value?.blur(),
    select: () => textareaRef.value?.select()
})
</script>

<template>
    <FormFieldFrame
        :label="label"
        :error="error"
        :hint="hint"
        :disabled="disabled"
        wrapper-gap-class="g12"
        :wrapper-class="['app-textarea-wrapper', attrs.class]"
        :style="attrs.style"
    >
        <template #label v-if="label || $slots.label">
            <span class="app-textarea-label">
                <slot name="label">{{ label }}</slot>
            </span>
        </template>
        <template #headerExtra v-if="showCounter && maxlength">
            <span class="app-textarea-counter text-muted">
                {{ currentLength }} / {{ maxlength }}
            </span>
        </template>

        <div
            class="relative textarea__cont__container w-100 app-textarea-field"
            :class="fieldClass"
        >
            <label
                :for="computedId"
                class="textarea__cont w-100 relative"
                :class="{ 'has-value': hasValue }"
            >
                <i
                    v-if="effectivePlaceholder"
                    class="app-textarea-floating-placeholder"
                    aria-hidden="true"
                >
                    {{ effectivePlaceholder }}
                </i>
                <textarea
                    :id="computedId"
                    ref="textareaRef"
                    v-model="model"
                    :name="computedName"
                    :placeholder="effectivePlaceholder"
                    :autocomplete="autocomplete"
                    :disabled="disabled"
                    :readonly="readonly"
                    :required="required"
                    :rows="rows"
                    :cols="cols"
                    :minlength="minlength"
                    :maxlength="maxlength"
                    :aria-label="ariaLabel || label || effectivePlaceholder"
                    :aria-invalid="error ? 'true' : undefined"
                    :aria-describedby="error ? errorId : hint ? hintId : undefined"
                    :class="['input w-100 scrollbar has-floating-placeholder', textareaClass]"
                    v-bind="forwardedAttrs"
                    @input="handleInput"
                    @change="syncModelFromInput"
                    @animationstart="handleAutofillAnimation"
                />
            </label>
        </div>

        <template #error v-if="error || $slots.error">
            <span :id="errorId" class="field-error app-textarea-error">
                <slot name="error">{{ error }}</slot>
            </span>
        </template>
        <template #hint v-else-if="hint || $slots.hint">
            <span :id="hintId" class="app-textarea-hint">
                <slot name="hint">{{ hint }}</slot>
            </span>
        </template>
    </FormFieldFrame>
</template>

<style scoped>
.textarea__cont {
    display: block;
    background: var(--transparent);
}

.textarea__cont .input {
    display: block;
    width: 100%;
    min-height: var(--textarea-min-height-field);
    padding: var(--padding-12) var(--padding-16);
    border-radius: var(--ui-radius);
    --app-textarea-border: var(--border-control);
    --app-textarea-focus-shadow: 0 0 0 0 var(--transparent);
    box-shadow: inset 0 0 0 1px var(--app-textarea-border), var(--app-textarea-focus-shadow);
    background: var(--surface-control);
    color: var(--text-primary);
    line-height: 1.5;
    font-size: var(--font-size-15);
    resize: vertical;
    outline: none;
}

.textarea__cont .input::placeholder {
    color: var(--transparent);
    opacity: 0;
}

.textarea__cont .input:focus {
    --app-textarea-border: var(--focus-ring-color);
    --app-textarea-focus-shadow: 0 0 0 3px var(--surface-selected);
}

.has-error .textarea__cont .input {
    --app-textarea-border: var(--status-danger-text);
    --app-textarea-focus-shadow: 0 0 0 0 var(--transparent);
}

.app-textarea-floating-placeholder {
    position: absolute;
    font-style: normal;
    left: var(--padding-16);
    top: var(--padding-12);
    max-width: calc(100% - var(--padding-24));
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--text-secondary);
    font-size: var(--font-size-15);
    line-height: 1.5;
    pointer-events: none;
    z-index: 1;
    transition:
        transform var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard),
        color var(--motion-duration-standard) var(--motion-ease-standard);
}

.textarea__cont:focus-within .app-textarea-floating-placeholder,
.textarea__cont.has-value .app-textarea-floating-placeholder,
.textarea__cont:has(.input:not(:placeholder-shown)) .app-textarea-floating-placeholder,
.textarea__cont:has(.input:is(:autofill, :-webkit-autofill)) .app-textarea-floating-placeholder {
    transform: translateY(-8px) scale(0.96);
    opacity: 0;
}

.textarea__cont .input:is(:autofill, :-webkit-autofill) {
    box-shadow:
        inset 0 0 0 1px var(--app-textarea-border),
        inset 0 0 0 100px var(--autofill-surface),
        var(--app-textarea-focus-shadow);
    -webkit-text-fill-color: var(--text-primary);
    caret-color: var(--text-primary);
    transition: none;
    animation-name: k-autofill;
    animation-duration: var(--motion-duration-reduced);
}

@media (prefers-reduced-motion: reduce) {
    .app-textarea-floating-placeholder {
        transition: none;
    }

    .textarea__cont:focus-within .app-textarea-floating-placeholder,
    .textarea__cont.has-value .app-textarea-floating-placeholder,
    .textarea__cont:has(.input:not(:placeholder-shown)) .app-textarea-floating-placeholder,
    .textarea__cont:has(.input:is(:autofill, :-webkit-autofill)) .app-textarea-floating-placeholder {
        transform: none;
    }
}
</style>
