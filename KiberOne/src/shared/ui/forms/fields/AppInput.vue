<script setup>
import { ref, computed, useId, useAttrs } from 'vue'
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
    type: {
        type: String,
        default: 'text'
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
        default: undefined
    },
    minlength: {
        type: [String, Number],
        default: undefined
    },
    maxlength: {
        type: [String, Number],
        default: undefined
    },
    passwordToggle: {
        type: Boolean,
        default: true
    },
    inputClass: {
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

const inputRef = ref(null)
const isPasswordVisible = ref(false)
const generatedId = useId()

const computedId = computed(() => props.id || generatedId)
const computedName = computed(() => props.name || props.id || computedId.value)
const errorId = computed(() => `${computedId.value}-error`)
const hintId = computed(() => `${computedId.value}-hint`)
const currentType = computed(() => {
    if (props.type === 'password') {
        return isPasswordVisible.value ? 'text' : 'password'
    }
    return props.type
})

const togglePasswordVisibility = () => {
    isPasswordVisible.value = !isPasswordVisible.value
}

const syncModelFromInput = () => {
    if (!inputRef.value) return
    const value = inputRef.value.value
    if (model.value !== value) {
        model.value = value
    }
}

const handleAutofillAnimation = (event) => {
    if (String(event.animationName || '').startsWith('app-input-autofill')) {
        syncModelFromInput()
    }
}

const effectivePlaceholder = computed(() => {
    if (props.type === 'password') {
        return '********'
    }
    const explicit = String(props.placeholder || '').trim()
    if (explicit) {
        return explicit
    }
    const label = String(props.label || '').trim()
    return label || 'Введите значение'
})

const hasValue = computed(() => {
    const value = model.value
    return value !== '' && value !== null && value !== undefined
})

const attrs = useAttrs()
const forwardedAttrs = computed(() => {
    const rest = { ...attrs }
    delete rest.class
    delete rest.style
    return rest
})

defineExpose({
    inputRef,
    focus: () => inputRef.value?.focus(),
    blur: () => inputRef.value?.blur(),
    select: () => inputRef.value?.select()
})
</script>

<template>
    <FormFieldFrame
        :label="label"
        :error="error"
        :hint="hint"
        :disabled="disabled"
        wrapper-gap-class="g6"
        :wrapper-class="['app-input-wrapper', attrs.class]"
        :style="attrs.style"
    >
        <template #label v-if="label || $slots.label">
            <span class="app-input-label">
                <slot name="label">{{ label }}</slot>
            </span>
        </template>

        <label
            :for="computedId"
            class="w-100 app-input-field relative"
            :class="[fieldClass, { 'has-value': hasValue }]"
        >
            <slot name="prefix" />

            <div class="app-input-control relative">
                <i
                    v-if="effectivePlaceholder"
                    class="app-input-floating-placeholder"
                    aria-hidden="true"
                >
                    {{ effectivePlaceholder }}
                </i>
                <input
                    :id="computedId"
                    ref="inputRef"
                    v-model="model"
                    :type="currentType"
                    :name="computedName"
                    :placeholder="effectivePlaceholder"
                    :autocomplete="autocomplete"
                    :disabled="disabled"
                    :readonly="readonly"
                    :required="required"
                    :min="min"
                    :max="max"
                    :step="step"
                    :minlength="minlength"
                    :maxlength="maxlength"
                    :aria-label="ariaLabel || label || effectivePlaceholder"
                    :aria-invalid="error ? 'true' : undefined"
                    :aria-describedby="error ? errorId : hint ? hintId : undefined"
                    :class="['input w-100 h-44 has-floating-placeholder', inputClass]"
                    @animationstart="handleAutofillAnimation"
                    @change="syncModelFromInput"
                    v-bind="forwardedAttrs"
                />
            </div>

            <slot name="suffix">
                <AppButton
                    v-if="type === 'password' && passwordToggle"
                    type="button"
                    class="eye-btn pointer"
                    :icon="!isPasswordVisible ? 'eye' : 'eye-slash'"
                    :aria-label="isPasswordVisible ? 'Скрыть пароль' : 'Показать пароль'"
                    :disabled="disabled"
                    @click="togglePasswordVisibility"
                />
            </slot>
        </label>

        <template #error v-if="error || $slots.error">
            <span :id="errorId" class="field-error app-input-error">
                <slot name="error">{{ error }}</slot>
            </span>
        </template>
        <template #hint v-else-if="hint || $slots.hint">
            <span :id="hintId" class="app-input-hint">
                <slot name="hint">{{ hint }}</slot>
            </span>
        </template>
    </FormFieldFrame>
</template>

<style scoped>
.app-input-field {
    display: flex;
    align-items: center;
    min-width: 0;
    min-height: var(--control-height-medium);
    color: var(--text-primary);
    background-color: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--border-control);
    border-radius: var(--ui-radius);
    overflow: hidden;
}

.app-input-field:focus-within {
    box-shadow:
        inset 0 0 0 1px var(--focus-ring-color),
        0 0 0 3px var(--surface-selected);
}

.has-error .app-input-field {
    box-shadow: inset 0 0 0 1px var(--status-danger-text);
}

.app-input-label {
    color: var(--text-primary);
}

.app-input-hint {
    color: var(--text-secondary);
}

.app-input-error {
    color: var(--status-danger-text);
}

.app-input-control {
    position: relative;
    display: flex;
    align-items: center;
    flex: 1 1 auto;
    min-width: 0;
    height: 100%;
}

.app-input-floating-placeholder {
    position: absolute;
    font-style: normal;
    left: 0;
    top: 50%;
    transform: translateY(-50%);
    max-width: calc(100% - var(--padding-6));
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--text-secondary);
    font-size: var(--font-size-15);
    line-height: 1;
    pointer-events: none;
    z-index: 1;
    transition:
        transform var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard),
        color var(--motion-duration-standard) var(--motion-ease-standard);
}

.app-input-field:focus-within .app-input-floating-placeholder,
.app-input-field.has-value .app-input-floating-placeholder,
.app-input-field:has(.input:not(:placeholder-shown)) .app-input-floating-placeholder,
.app-input-field:has(.input:is(:autofill, :-webkit-autofill)) .app-input-floating-placeholder {
    transform: translateY(-50%) translateY(-10px) scale(0.92);
    opacity: 0;
}

.input {
    min-width: 0;
    flex: 1 1 auto;
    padding: var(--padding-12);
    background-color: var(--transparent);
    color: var(--text-primary);
    font-size: var(--font-size-15);
    letter-spacing: 0;
    outline: none;
    box-shadow: none;
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        color var(--motion-duration-standard) var(--motion-ease-standard);
}

.input::placeholder {
    color: var(--transparent);
    opacity: 0;
    transition: opacity var(--motion-duration-standard) var(--motion-ease-standard);
}

.white__input {
    padding-inline: var(--padding-12) !important;
    background-color: var(--surface-raised) !important;
    color: var(--text-primary) !important;
}

.input:is(:autofill, :-webkit-autofill) {
    box-shadow: inset 0 0 0 100px var(--autofill-surface);
    -webkit-text-fill-color: var(--text-primary);
    caret-color: var(--text-primary);
    transition: none;
    animation-name: app-input-autofill;
    animation-duration: var(--motion-duration-reduced);
}

@keyframes app-input-autofill {
    from {
        opacity: 1;
    }

    to {
        opacity: 1;
    }
}

.eye-btn {
    display: grid;
    place-items: center;
    flex: 0 0 var(--control-height-medium);
    min-height: var(--control-height-medium);
    color: var(--text-secondary);
}


.eye-btn:focus-visible {
    color: var(--interactive-color);
}

.eye-btn:focus-visible {
    outline-offset: -4px;
    border-radius: var(--ui-radius);
}

@media (prefers-reduced-motion: reduce) {
    .app-input-floating-placeholder,
    .input,
    .input::placeholder {
        transition: none;
    }

    .app-input-field:focus-within .app-input-floating-placeholder,
    .app-input-field.has-value .app-input-floating-placeholder,
    .app-input-field:has(.input:not(:placeholder-shown)) .app-input-floating-placeholder,
    .app-input-field:has(.input:is(:autofill, :-webkit-autofill))
        .app-input-floating-placeholder {
        transform: translateY(-50%);
    }
}
</style>

<style>
.form__title {
    font-size: 16px;
    color: var(--blue__white);
    text-align: left;
}

.form {
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field, .app-select-label) {
    width: 100%;
    cursor: text;
    display: flex;
    align-items: center;
    box-shadow: 0 0 0 2px var(--main-color) inset;
    border-radius: var(--ui-radius);
    min-height: 55px;
    padding: 0 var(--padding-24);
    overflow: hidden;
}

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field, .app-select-label) textarea {
    height: 200px !important;
    position: relative;
    line-height: 30px;
    font-size: 20px;
}

.form .input__label input,
.form .input__label input::placeholder {
    color: var(--white) !important;
}

.form .input__label.avatar__label {
    background-color: var(--interactive-color);
    color: var(--white__gray);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.form .input__label {
    background-color: var(--transparent__gray);
    box-shadow: 0 0 0 2px var(--white) inset;
}

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field, .app-select-label) textarea,
.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field, .app-select-label) input {
    display: block;
    color: var(--blue__white) !important;
    width: 100%;
    font-size: 18px;
    height: 100%;
    outline: none;
    resize: none;
    border-radius: var(--ui-radius);
}

.form
    label:not(.checkbox-wrapper, .btn-radio, .app-input-field, .app-select-label)
    textarea::placeholder,
.form
    label:not(.checkbox-wrapper, .btn-radio, .app-input-field, .app-select-label)
    input::placeholder {
    color: var(--blue__white) !important;
}

.form label.textarea__cont:not(.checkbox-wrapper):not(.btn-radio) {
    display: block;
    padding: 0 !important;
    box-shadow: none !important;
    overflow: visible !important;
}

.textarea__cont textarea {
    display: block;
    width: 100%;
    height: 200px;
    line-height: 30px;
    padding: 0 var(--padding-24);
    resize: none;
    outline: none;
    color: var(--blue__white);
    border-radius: var(--ui-radius) !important;
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    background-color: var(--surface-primary);
    background-image: repeating-linear-gradient(
        var(--transparent) 0px,
        var(--transparent) 29px,
        var(--main-color-mutted-2) 29px,
        var(--main-color-mutted-2) 30px
    );
    background-size: 100% 30px;
    background-attachment: local;
    background-position: 0 0;
}
</style>
