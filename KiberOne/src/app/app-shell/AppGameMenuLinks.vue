<script setup>
import AppMenuItem from '@/shared/ui/navigation/menus/AppMenuItem.vue'

defineProps({ compact: Boolean })
const emit = defineEmits(['navigate'])
const games = [
    { to: '/quiz', label: 'Квиз', icon: 'quiz' },
    { to: '/mafia', label: 'Мафия', icon: 'mafia' },
    { to: '/gartic', label: 'Gartic Phone', icon: 'palette' },
    { to: '/typing', label: 'Тренажёр печати', icon: 'keyboard' },
    { to: '/cps', label: 'Тест скорости кликов', icon: 'cursor-on' }
]
</script>

<template>
    <AppMenuItem
        v-for="game in games"
        :key="game.to"
        :to="game.to"
        :icon="game.icon"
        :label="game.label"
        :compact="compact"
        @click="emit('navigate', $event)"
    />
</template>
