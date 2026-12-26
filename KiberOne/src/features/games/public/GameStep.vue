<script setup>
import GamePanel from './GamePanel.vue'

defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' }
})
</script>

<template>
    <GamePanel class="game-step">
        <header class="game-stage-head f fdc g6">
            <h3>{{ title }}</h3>
            <p v-if="description" class="game-muted">{{ description }}</p>
        </header>
        <slot />
        <footer v-if="$slots.actions" class="game-actions f faic g12 fw">
            <slot name="actions" />
        </footer>
    </GamePanel>
</template>
