<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({
    label: { type: String, required: true },
    icon: { type: String, default: '' },
    compact: Boolean,
    to: { type: String, default: null },
    href: { type: String, default: null }
})
</script>

<template>
    <AppButton
        :to="to"
        :href="href"
        :target="href ? '_blank' : undefined"
        :rel="href ? 'noopener noreferrer' : undefined"
        class="menu-item"
        :class="{ nav__link: to || href }"
        :aria-label="label"
        :hint-u="compact ? label : undefined"
    >
        <span class="menu-icon">
            <slot name="icon"><AppIcon :name="icon" /></slot>
        </span>
        <span class="shell-menu-label">{{ label }}</span>
    </AppButton>
</template>
