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
const currentType = computed(() => {
    if (props.type === 'password') {
        return isPasswordVisible.value ? 'text' : 'password'
    }
    return props.type
})

const togglePasswordVisibility = () => {
    isPasswordVisible.value = !isPasswordVisible.value
}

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

        <label :for="computedId" class="w-100 app-input-field relative" :class="fieldClass">
            <slot name="prefix" />

            <input
                :id="computedId"
                ref="inputRef"
                v-model="model"
                :type="currentType"
                :name="computedName"
                :placeholder="placeholder"
                :autocomplete="autocomplete"
                :disabled="disabled"
                :readonly="readonly"
                :required="required"
                :min="min"
                :max="max"
                :step="step"
                :minlength="minlength"
                :maxlength="maxlength"
                :aria-label="ariaLabel || label || placeholder"
                :class="['input w-100 h-44', inputClass]"
                v-bind="forwardedAttrs"
            />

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
            <span class="field-error app-input-error">
                <slot name="error">{{ error }}</slot>
            </span>
        </template>
        <template #hint v-else-if="hint || $slots.hint">
            <span class="app-input-hint">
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
    border-radius: var(--control-radius);
    overflow: hidden;
}

.app-input-field:focus-within {
    box-shadow: inset 0 0 0 1px var(--focus-ring-color), 0 0 0 3px var(--surface-selected);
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

.input {
    min-width: 0;
    flex: 1 1 auto;
    padding: var(--padding-12);
    background-color: var(--transparent);
    color: var(--text-primary);
    font-size: 15px;
    letter-spacing: 0;
    outline: none;
    box-shadow: none;
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        color var(--motion-duration-standard) var(--motion-ease-standard);
}

.input::placeholder {
    color: var(--text-secondary);
    transition: color var(--motion-duration-standard) var(--motion-ease-standard);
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
}

.eye-btn {
    display: grid;
    place-items: center;
    flex: 0 0 var(--control-height-medium);
    min-height: var(--control-height-medium);
    color: var(--text-secondary);
}

.eye-btn:hover,
.eye-btn:focus-visible {
    color: var(--interactive-color);
}

.eye-btn:focus-visible {
    outline-offset: -4px;
    border-radius: var(--control-radius);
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

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field) {
    width: 100%;
    cursor: text;
    display: flex;
    align-items: center;
    box-shadow: 0 0 0 2px var(--main-color) inset;
    border-radius: var(--border-radius-30);
    min-height: 55px;
    padding: 0 var(--padding-24);
    overflow: hidden;
}

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field) textarea {
    height: 200px !important;
    position: relative;
    line-height: 30px;
    font-size: 20px;
}

.form .input__label input,
.form .input__label input::placeholder {
    color: var(--white) !important;
}

.form .input__label:hover.avatar__label {
    background-color: var(--surface-primary);
    color: var(--blue__white);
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

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field) textarea,
.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field) input {
    display: block;
    color: var(--blue__white) !important;
    width: 100%;
    font-size: 18px;
    height: 100%;
    outline: none;
    resize: none;
    border-radius: var(--border-radius-10);
}

.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field) textarea::placeholder,
.form label:not(.checkbox-wrapper, .btn-radio, .app-input-field) input::placeholder {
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
    border-radius: var(--border-radius-30) !important;
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    background-color: var(--surface-primary);
    background-image: repeating-linear-gradient(var(--transparent) 0px,
            var(--transparent) 29px,
            var(--main-color-mutted-2) 29px,
            var(--main-color-mutted-2) 30px);
    background-size: 100% 30px;
    background-attachment: local;
    background-position: 0 0;
}
</style>
