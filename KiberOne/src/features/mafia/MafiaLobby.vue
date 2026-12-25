<script setup>
import { computed } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import { roleLabels } from './mafiaLabels.js'

const props = defineProps({
    game: { type: Object, required: true },
    isStaff: Boolean,
    busy: Boolean
})
const emit = defineEmits(['act'])
const canStart = computed(() => props.game.ready_count >= props.game.min_players)
const orderedPlayers = computed(() => [...props.game.players].sort((a, b) => Number(b.ready) - Number(a.ready)))
</script>

<template>
    <div class="game-lobby-grid">
        <header class="game-stage-head f fdc g6">
            <h2>Лобби «Мафии»</h2>
            <p class="game-muted">{{ game.is_host ? 'Ученики открывают раздел «Мафия» в своём кабинете и подтверждают готовность.' : 'Подтверди участие, когда будешь готов к игре.' }}</p>
        </header>
        <GamePanel class="mafia-lobby-main">
            <header class="mafia-section-head f faic fjcsb g12">
                <span>
                    Нужно минимум {{ game.min_players }} · до {{ game.max_players }} игроков<template v-if="game.is_host"> · {{ game.roster_count }} учеников в группе</template>
                </span>
                <div class="mafia-counter f fdc g6 faic" aria-live="polite">
                    <strong>{{ game.ready_count }}</strong>
                    <span>готовы</span>
                </div>
            </header>
            <div class="mafia-progress" role="progressbar" :aria-valuenow="Math.min(game.ready_count, game.min_players)"
                :aria-valuemin="0" :aria-valuemax="game.min_players" aria-label="Готовые игроки для старта">
                <div :style="{ width: Math.min(100, game.ready_count / game.min_players * 100) + '%' }" />
            </div>
            <div class="mafia-roster g12">
                <article v-for="player in orderedPlayers" :key="player.id" class="mafia-person game-surface-subtle f faic fjcs g12" :class="{ 'mafia-person-ready': player.ready }">
                    <AppAvatar :name="player.name" size="md" />
                    <div class="mafia-person-copy f fdc falis g6">
                        <strong>{{ player.name }}</strong>
                        <span>{{ player.ready ? 'Готов' : 'Ожидаем' }}</span>
                    </div>
                    <AppIcon v-if="player.ready" name="check" size="16" color="var(--status-success-text)" />
                </article>
                <p v-if="!orderedPlayers.length" class="game-muted">Ожидаем подключения учеников.</p>
            </div>
        </GamePanel>
        <GamePanel as="aside" class="mafia-lobby-side">
            <strong>Состав ролей</strong>
            <p v-if="!Object.keys(game.role_plan).length">Роли будут розданы автоматически, когда наберётся минимум 6 игроков.</p>
            <div v-else class="mafia-role-plan g6">
                <div v-for="(count, role) in game.role_plan" :key="role" class="f fjcsb g12 faic">
                    <span>{{ roleLabels[role] }}</span><strong>{{ count }}</strong>
                </div>
            </div>
            <AppButton v-if="game.is_host" variant="primary" :disabled="busy || !canStart" block @click="emit('act', 'start')">
                Начать игру
            </AppButton>
            <AppButton v-else-if="!isStaff" :variant="game.ready ? 'outline' : 'primary'" block :disabled="busy || (!game.ready && game.ready_count >= game.max_players)"
                @click="emit('act', 'ready', { ready: !game.ready })">
                {{ game.ready ? 'Отменить готовность' : 'Я готов играть' }}
            </AppButton>
            <p v-if="!isStaff && game.ready" class="mafia-success">Вы в лобби. Игра начнётся автоматически, когда ведущий раздаст роли.</p>
        </GamePanel>
    </div>
</template>
