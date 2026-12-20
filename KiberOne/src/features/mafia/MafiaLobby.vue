<script setup>
import { computed } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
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
    <div class="mafia-lobby">
        <section class="mafia-panel mafia-lobby-main">
            <header class="mafia-section-head">
                <div>
                    <h2>Лобби</h2>
                    <p>{{ game.is_host ? 'Ученики открывают раздел «Мафия» в своём кабинете и подтверждают готовность.' : 'Подтверди участие, когда будешь готов к игре.' }}</p>
                </div>
                <div class="mafia-counter" aria-live="polite">
                    <strong>{{ game.ready_count }}</strong>
                    <span>готовы</span>
                </div>
            </header>
            <div class="mafia-progress" role="progressbar" :aria-valuenow="Math.min(game.ready_count, game.min_players)"
                :aria-valuemin="0" :aria-valuemax="game.min_players" aria-label="Готовые игроки для старта">
                <div :style="{ width: Math.min(100, game.ready_count / game.min_players * 100) + '%' }" />
            </div>
            <div class="mafia-section-head">
                <span>Нужно минимум {{ game.min_players }} · до {{ game.max_players }} игроков</span>
                <span v-if="game.is_host">{{ game.roster_count }} учеников в группе</span>
            </div>
            <div class="mafia-roster">
                <article v-for="player in orderedPlayers" :key="player.id" class="mafia-person" :class="{ 'mafia-person-ready': player.ready }">
                    <AppAvatar :name="player.name" size="md" />
                    <div class="mafia-person-copy">
                        <strong>{{ player.name }}</strong>
                        <span>{{ player.ready ? 'Готов' : 'Ожидаем' }}</span>
                    </div>
                    <span v-if="player.ready" class="mafia-ready-dot" aria-hidden="true">✓</span>
                </article>
                <p v-if="!orderedPlayers.length" class="mafia-muted">Ожидаем подключения учеников.</p>
            </div>
        </section>
        <aside class="mafia-panel mafia-lobby-side">
            <h2>Состав ролей</h2>
            <p v-if="!Object.keys(game.role_plan).length">Роли будут розданы автоматически, когда наберётся минимум 6 игроков.</p>
            <div v-else class="mafia-role-plan">
                <div v-for="(count, role) in game.role_plan" :key="role">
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
        </aside>
    </div>
</template>
