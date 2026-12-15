<script setup>
import { computed, useAttrs } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineOptions({ inheritAttrs: false })

defineProps({
    icon: {
        type: String,
        default: ''
    },
    iconSize: {
        type: [String, Number],
        default: 16
    },
    title: {
        type: String,
        default: ''
    },
    buttonClass: {
        type: [String, Array, Object],
        default: ''
    },
    active: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    }
})

const attrs = useAttrs()

const forwardedAttrs = computed(() => {
    return Object.fromEntries(Object.entries(attrs).filter(([key]) => key !== 'class'))
})

const attrsClass = computed(() => attrs.class)
</script>

<template>
    <AppButton
        v-bind="forwardedAttrs"
        type="button"
        :class="[buttonClass, attrsClass, { active }]"
        :disabled="disabled"
        :aria-label="title || undefined"
        :title="title || undefined"
    >
        <AppIcon v-if="icon" :name="icon" :size="iconSize" />
        <slot />
    </AppButton>
</template>
