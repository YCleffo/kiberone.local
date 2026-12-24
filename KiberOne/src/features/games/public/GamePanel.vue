<script setup>
// Единая surface-панель для экранов игр (Gartic, Mafia и др.).
defineProps({
    as: { type: String, default: 'section' }
})
</script>

<template>
    <component :is="as" class="game-panel f fdc g12" v-bind="$attrs">
        <slot />
    </component>
</template>