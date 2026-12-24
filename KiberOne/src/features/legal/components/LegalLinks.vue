<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({ compact: Boolean })
defineEmits(['click'])
</script>

<template>
    <AppButton
        to="/privacy-policy"
        variant="outline"
        size="lg"
        class="w-100 f faic fjcsb g12"
        aria-label="Юридическая информация"
        :hint-u="compact ? 'Юридическая информация' : undefined"
        @click="$emit('click', $event)"
    >
        <span class="shell-menu-label">Юридическая информация</span>
        <AppIcon name="module" />
    </AppButton>
</template>
