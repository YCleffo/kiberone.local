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

const currentLength = computed(() => String(model.value || '').length)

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

        <div class="relative textarea__cont__container w-100 app-textarea-field" :class="fieldClass">
            <label :for="computedId" class="textarea__cont w-100">
                <textarea
                    :id="computedId"
                    ref="textareaRef"
                    v-model="model"
                    :name="computedName"
                    :placeholder="placeholder"
                    :autocomplete="autocomplete"
                    :disabled="disabled"
                    :readonly="readonly"
                    :required="required"
                    :rows="rows"
                    :cols="cols"
                    :minlength="minlength"
                    :maxlength="maxlength"
                    :aria-label="ariaLabel || label || placeholder"
                    :class="['input w-100 scroll', textareaClass]"
                    v-bind="forwardedAttrs"
                    @input="handleInput"
                />
            </label>
        </div>

        <template #error v-if="error || $slots.error">
            <span class="field-error app-textarea-error">
                <slot name="error">{{ error }}</slot>
            </span>
        </template>
        <template #hint v-else-if="hint || $slots.hint">
            <span class="app-textarea-hint">
                <slot name="hint">{{ hint }}</slot>
            </span>
        </template>
    </FormFieldFrame>
</template>

<style scoped>

</style>
