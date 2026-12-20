<script setup>
import { computed, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { isNightPhase, phaseMeta, roleInstructions, roleLabels } from './mafiaLabels.js'

const props = defineProps({ game: { type: Object, required: true }, busy: Boolean, isStaff: Boolean })
const emit = defineEmits(['act'])
const confirm = useConfirm()
const roleVisible = ref(false)
const night = computed(() => isNightPhase(props.game.phase))
const finished = computed(() => ['ended', 'cancelled'].includes(props.game.phase))
const meta = computed(() => phaseMeta[props.game.phase] || ['', '', ''])
const alive = computed(() => props.game.players.filter(player => player.alive).length)
const waitingForRole = computed(() => night.value && !props.game.is_host && !props.game.can_vote)
const playerMap = computed(() => new Map(props.game.players.map(player => [player.id, player])))
const playerName = id => playerMap.value.get(Number(id))?.name || 'Пропуск'
const hasBallots = computed(() => (props.game.progress?.total || 0) > 0)
const voteLimitReached = computed(() => !hasBallots.value || props.game.progress.submitted === props.game.progress.total)
const phaseTitle = computed(() => waitingForRole.value ? 'Город спит' : meta.value[0])
const isTarget = id => props.game.can_vote && props.game.targets.includes(id)
const activeNightRole = computed(() => night.value && props.game.can_vote)
const revealRole = computed(() => roleVisible.value || activeNightRole.value || finished.value)
const visibleRole = player => player.role && (props.game.is_host || !player.alive || revealRole.value)

function choosePlayer(id) {
    if (!props.busy && isTarget(id)) emit('act', 'vote', { target_id: id })
}

watch(() => props.game.game_key, () => { roleVisible.value = false })

async function advance() {
    if (!voteLimitReached.value) {
        const { submitted, total } = props.game.progress
        if (!await confirm({
            title: 'Завершить голосование?',
            message: `Ответили ${submitted} из ${total}. Остальные голоса не будут учитываться.`,
            confirmText: 'Продолжить'
        })) return
    }
    emit('act', 'advance')
}
</script>

<template>
    <div class="mafia-round">
        <section class="mafia-panel mafia-phase" :class="{ 'mafia-phase-night': night }">
            <div class="mafia-phase-heading">
                <span class="mafia-phase-symbol" aria-hidden="true">{{ night ? '☾' : finished ? '✓' : '☀' }}</span>
                <div>
                    <span class="mafia-phase-kicker">{{ night ? `Ночь ${game.night}` : game.day ? `День ${game.day}` : 'Мафия' }}</span>
                    <h2>{{ phaseTitle }}</h2>
                    <p v-if="game.is_host && game.phase === 'night_end'">Решения ночи записаны. Результат появится после пробуждения города.</p>
                    <p v-else-if="waitingForRole && game.my_alive">Ожидай своего хода или начала дня.</p>
                    <p v-else-if="game.can_vote || game.phase === 'day_discussion'">{{ meta[2] }}</p>
                    <p v-else-if="!game.my_alive && !isStaff && game.my_role && !finished">Ты выбыл из игры. Можешь наблюдать за ходом игры.</p>
                    <p v-else-if="!game.my_role && !isStaff && !finished">Игра уже началась. Ты можешь наблюдать за ней.</p>
                </div>
            </div>
            <div class="mafia-actions">
                <div class="mafia-counter"><strong>{{ alive }} / {{ game.players.length }}</strong><span>в игре</span></div>
                <AppButton v-if="game.is_host && !finished" variant="primary" :disabled="busy" @click="advance">{{ meta[1] }}</AppButton>
            </div>
        </section>

        <section v-if="game.phase === 'ended'" class="mafia-panel mafia-outcome" role="status">
            <h2>{{ game.winner === 'mafia' ? 'Победила мафия!' : 'Победили мирные жители!' }}</h2>
            <p>Партия завершена. Все роли раскрыты.</p>
        </section>
        <section v-else-if="game.phase === 'cancelled'" class="mafia-panel mafia-outcome" role="status">
            <h2>Ведущий закрыл игру</h2><p>Ожидайте следующую партию.</p>
        </section>

        <section v-if="game.event" class="mafia-panel mafia-outcome" role="status">
            <h3>{{ game.event.kind === 'night' ? 'Что произошло ночью' : 'Результат голосования' }}</h3>
            <template v-if="game.event.eliminated">
                <strong>{{ game.event.eliminated.name }} выбывает из игры.</strong>
                <span>{{ roleLabels[game.event.eliminated.role] }}</span>
                <span v-if="game.event.kind === 'vote'">Голосов: {{ game.event.count }}</span>
            </template>
            <p v-else-if="game.event.kind === 'night'">{{ game.event.reason === 'saved' ? 'Доктор спас игрока. Этой ночью никто не выбыл.' : 'Этой ночью никто не выбыл.' }}</p>
            <p v-else>{{ game.event.reason === 'tie' ? 'Голоса разделились. Никто не выбывает.' : 'Никто не выбывает по итогам голосования.' }}</p>
        </section>

        <section v-if="game.my_role" class="mafia-panel mafia-personal">
            <div>
                <h3>Твоя роль</h3>
                <template v-if="revealRole">
                    <strong>{{ roleLabels[game.my_role] }}</strong>
                    <p>{{ roleInstructions[game.my_role] }}</p>
                </template>
            </div>
            <AppButton v-if="!activeNightRole && !finished" variant="outline" @click="roleVisible = !roleVisible">
                {{ roleVisible ? 'Скрыть' : 'Показать роль' }}
            </AppButton>
        </section>
        <section v-if="game.check_result" class="mafia-panel mafia-private-check">
            <h3>Твоя проверка · ночь {{ game.check_result.night }}</h3>
            <strong>{{ game.check_result.name }} — {{ game.check_result.mafia ? 'мафия' : 'не мафия' }}</strong>
        </section>

        <section class="mafia-panel">
            <header class="mafia-section-head">
                <div><h2>{{ game.can_vote ? 'Твой выбор' : 'Игроки' }}</h2>
                    <p v-if="game.can_vote">{{ game.my_vote === null ? 'Нажми на карточку игрока. Выбор можно изменить до завершения хода.' : 'Выбор принят. Дождись завершения хода.' }}</p>
                </div>
                <span v-if="game.progress && hasBallots" class="mafia-progress-text" role="status">{{ game.progress.submitted }} из {{ game.progress.total }} проголосовали</span>
            </header>
            <div v-if="hasBallots" class="mafia-progress" role="progressbar" :aria-valuemin="0" :aria-valuemax="game.progress.total" :aria-valuenow="game.progress.submitted" aria-label="Проголосовали">
                <div :style="{ width: game.progress.submitted / game.progress.total * 100 + '%' }" />
            </div>
            <div class="mafia-roster">
                <component :is="isTarget(player.id) ? AppButton : 'article'" v-for="player in game.players" :key="player.id"
                    class="mafia-person mafia-player" :class="{ 'mafia-person-selected': game.can_vote && game.my_vote === player.id, 'mafia-person-out': !player.alive }"
                    :disabled="isTarget(player.id) ? busy : undefined"
                    :aria-pressed="isTarget(player.id) ? game.my_vote === player.id : undefined"
                    @click="choosePlayer(player.id)">
                    <AppAvatar :name="player.name" size="md" />
                    <div class="mafia-person-copy">
                        <strong>{{ player.name }}</strong>
                        <span v-if="visibleRole(player)" :class="`mafia-role-${player.role}`">{{ roleLabels[player.role] }}</span>
                        <span v-if="!player.alive">Выбыл</span>
                        <span v-else-if="game.can_vote && game.my_vote === player.id">Выбрано ✓</span>
                    </div>
                </component>
            </div>
            <AppButton v-if="game.can_vote" :variant="game.my_vote === 0 ? 'primary' : 'outline'" :disabled="busy" @click="emit('act', 'vote', { target_id: 0 })">
                {{ game.my_vote === 0 ? 'Ход пропущен' : 'Пропустить ход' }}
            </AppButton>
        </section>

        <section v-if="game.is_host && !finished && (game.ballots?.length || (night && (game.night_actions?.attack || game.night_actions?.protect)))" class="mafia-panel mafia-host">
            <h2>Решения игроков</h2>
            <template v-if="night && game.night_actions">
                <div v-if="game.night_actions.attack" class="mafia-host-line">
                    <span>Цель мафии</span><strong>{{ playerName(game.night_actions.attack) }}</strong>
                </div>
                <div v-if="game.night_actions.protect" class="mafia-host-line">
                    <span>Защита доктора</span><strong>{{ playerName(game.night_actions.protect) }}</strong>
                </div>
            </template>
            <div v-if="game.ballots?.length" class="mafia-ballots" aria-label="Голоса (видны ведущему)">
                <div v-for="ballot in game.ballots" :key="ballot.voter" class="mafia-host-line">
                    <span>{{ playerName(ballot.voter) }}</span>
                    <strong>{{ playerName(ballot.target) }}</strong>
                </div>
            </div>
        </section>
    </div>
</template>
