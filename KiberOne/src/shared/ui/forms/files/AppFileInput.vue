<script setup>
import { computed, ref, useId } from 'vue'

const props = defineProps({
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    accept: {
        type: String,
        default: ''
    },
    multiple: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    },
    ariaLabel: {
        type: String,
        default: ''
    }
})

const emit = defineEmits(['change'])

const inputRef = ref(null)
const generatedId = useId()
const inputId = computed(() => props.id || `app-file-input-${generatedId}`)
const inputName = computed(() => props.name || inputId.value.replace(/-/g, '_'))

const clear = () => {
    if (inputRef.value) inputRef.value.value = ''
}

defineExpose({
    inputRef,
    click: () => inputRef.value?.click(),
    focus: () => inputRef.value?.focus(),
    clear
})
</script>

<template>
    <input
        ref="inputRef"
        :id="inputId"
        :name="inputName"
        type="file"
        :accept="accept || undefined"
        :multiple="multiple"
        :disabled="disabled"
        :aria-label="ariaLabel || undefined"
        @change="emit('change', $event)"
    />
</template>
