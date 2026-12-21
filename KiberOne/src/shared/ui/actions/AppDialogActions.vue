<script setup>
import { inject } from 'vue'

defineOptions({ inheritAttrs: false })
const target = inject('app-dialog-actions-target', null)
const formId = inject('app-form-id', null)
</script>

<template>
    <Teleport :to="target || 'body'" :disabled="!target">
        <div v-bind="$attrs">
            <slot :formId="formId" />
        </div>
    </Teleport>
</template>
