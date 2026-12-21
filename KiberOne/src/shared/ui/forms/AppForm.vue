<script setup>
import { computed, provide, useAttrs, useId } from 'vue'

const emit = defineEmits(['submit'])
const attrs = useAttrs()
const generatedId = `app-form-${useId()}`
const formId = computed(() => attrs.id || generatedId)
provide('app-form-id', formId)
</script>

<template>
    <form :id="formId" class="app-form" @submit.prevent="emit('submit', $event)">
        <slot />
    </form>
</template>
