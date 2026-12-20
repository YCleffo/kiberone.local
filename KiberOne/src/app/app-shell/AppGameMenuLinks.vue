<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({ mobile: Boolean })
const emit = defineEmits(['navigate'])
const games = [
    { to: '/quiz', label: 'Квиз', icon: 'module' },
    { to: '/mafia', label: 'Мафия', icon: 'group' },
    { to: '/typing', label: 'Тренажёр печати', icon: 'keyboard' },
    { to: '/cps', label: 'Тест скорости кликов', icon: 'cursor-on' }
]
</script>

<template>
    <template v-if="mobile">
        <RouterLink v-for="game in games" :key="game.to" :to="game.to" class="nav__link f faic fjcc" @click="emit('navigate', $event)">
            <span>{{ game.label }}</span>
            <AppIcon :name="game.icon" />
        </RouterLink>
    </template>
    <template v-else>
        <AppButton v-for="game in games" :key="game.to" :to="game.to" variant="outline" class="w-100 h-55 f faic fjcsb g12" @click="emit('navigate', $event)">
            {{ game.label }}
            <AppIcon :name="game.icon" />
        </AppButton>
    </template>
</template>
