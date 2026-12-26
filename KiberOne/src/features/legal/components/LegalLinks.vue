<script setup>
import AppMenuItem from '@/shared/ui/navigation/menus/AppMenuItem.vue'

defineProps({ compact: Boolean })
defineEmits(['click'])
</script>

<template>
    <AppMenuItem
        to="/privacy-policy"
        icon="security"
        label="Юридическая информация"
        :compact="compact"
        @click="$emit('click', $event)"
    />
</template>
