<script setup>
import { computed, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { isNightPhase, phaseMeta, roleInstructions, roleLabels } from './mafiaLabels.js'

const props = defineProps({ game: { type: Object, required: true }, busy: Boolean, isStaff: Boolean })
const emit = defineEmits(['act'])
const confirm = useConfirm()
const roleVisible = ref(false)
const hostRolesVisible = ref(false)
const selectedVoter = ref(null)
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
const hostVoters = computed(() => props.game.host_voters || [])
const votingPlayer = computed(() => hostVoters.value.find(voter => voter.id === selectedVoter.value))
const hostVote = computed(() => props.game.ballots?.find(ballot => ballot.voter === selectedVoter.value)?.target ?? null)
const canChoose = computed(() => props.game.can_vote || Boolean(votingPlayer.value))
const currentVote = computed(() => props.game.hosted ? hostVote.value : props.game.my_vote)
const isTarget = id => (props.game.can_vote && props.game.targets.includes(id)) || Boolean(votingPlayer.value?.targets.includes(id))
const activeNightRole = computed(() => night.value && props.game.can_vote)
const revealRole = computed(() => roleVisible.value || activeNightRole.value || finished.value)
const visibleRole = player => player.role && (props.game.is_host
    ? (!props.game.hosted || hostRolesVisible.value || !player.alive || finished.value)
    : !player.alive || revealRole.value)

function choosePlayer(id) {
    if (props.busy || (id !== 0 && !isTarget(id))) return
    if (props.game.hosted && votingPlayer.value) {
        emit('act', 'vote', { voter_id: selectedVoter.value, target_id: id })
    } else if (props.game.can_vote) emit('act', 'vote', { target_id: id })
}

watch(() => props.game.game_key, () => { roleVisible.value = false })
watch(() => props.game.step, () => { selectedVoter.value = null }, { immediate: true })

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
    <div class="mafia-round f fdc g24">
        <GamePanel class="mafia-phase fjcsb faic" :class="{ 'mafia-phase-night': night }">
            <div class="mafia-phase-heading f g12 faic">
                <span class="mafia-phase-symbol" aria-hidden="true"><AppIcon :name="night ? 'moon' : finished ? 'check' : 'sun'" /></span>
                <div>
                    <span v-if="night || game.day" class="mafia-phase-kicker">{{ night ? `Ночь ${game.night}` : `День ${game.day}` }}</span>
                    <h2>{{ phaseTitle }}</h2>
                    <p v-if="game.is_host && game.phase === 'night_end'" class="game-muted">Решения ночи записаны. Результат появится после пробуждения города.</p>
                    <p v-else-if="waitingForRole && game.my_alive" class="game-muted">Ожидай своего хода или начала дня.</p>
                    <p v-else-if="game.can_vote || game.phase === 'day_discussion'" class="game-muted">{{ meta[2] }}</p>
                    <p v-else-if="!game.my_alive && !isStaff && game.my_role && !finished" class="game-muted">Ты выбыл из игры. Можешь наблюдать за ходом игры.</p>
                    <p v-else-if="!game.my_role && !isStaff && !finished" class="game-muted">Игра уже началась. Ты можешь наблюдать за ней.</p>
                </div>
            </div>
            <div class="mafia-actions f faic g12">
                <div class="mafia-counter f fdc g6 faic"><strong>{{ alive }} / {{ game.players.length }}</strong><span>в игре</span></div>
                <AppButton v-if="game.is_host && !finished" variant="primary" :disabled="busy" @click="advance">{{ meta[1] }}</AppButton>
            </div>
        </GamePanel>

        <GamePanel v-if="game.phase === 'ended'" class="mafia-outcome" role="status">
            <h2>{{ game.winner === 'mafia' ? 'Победила мафия!' : 'Победили мирные жители!' }}</h2>
            <p>Партия завершена. Все роли раскрыты.</p>
        </GamePanel>
        <GamePanel v-else-if="game.phase === 'cancelled'" class="mafia-outcome" role="status">
            <h2>Ведущий закрыл игру</h2><p>Ожидайте следующую партию.</p>
        </GamePanel>

        <GamePanel v-if="game.event" class="mafia-outcome" role="status">
            <h3>{{ game.event.kind === 'night' ? 'Что произошло ночью' : 'Результат голосования' }}</h3>
            <template v-if="game.event.eliminated">
                <strong>{{ game.event.eliminated.name }} выбывает из игры.</strong>
                <span>{{ roleLabels[game.event.eliminated.role] }}</span>
                <span v-if="game.event.kind === 'vote'">Голосов: {{ game.event.count }}</span>
            </template>
            <p v-else-if="game.event.kind === 'night'">{{ game.event.reason === 'saved' ? 'Доктор спас игрока. Этой ночью никто не выбыл.' : 'Этой ночью никто не выбыл.' }}</p>
            <p v-else>{{ game.event.reason === 'tie' ? 'Голоса разделились. Никто не выбывает.' : 'Никто не выбывает по итогам голосования.' }}</p>
        </GamePanel>

        <GamePanel v-if="game.my_role" class="mafia-personal fjcsb faic">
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
        </GamePanel>
        <GamePanel v-if="game.check_result" class="mafia-private-check">
            <h3>Твоя проверка · ночь {{ game.check_result.night }}</h3>
            <strong>{{ game.check_result.name }} — {{ game.check_result.mafia ? 'мафия' : 'не мафия' }}</strong>
        </GamePanel>

        <GamePanel>
            <header class="mafia-section-head f faic fjcsb g12">
                <div>
                    <span v-if="game.can_vote">Твой выбор</span>
                    <p v-if="game.can_vote">{{ game.my_vote === null ? 'Нажми на карточку игрока. Выбор можно изменить до завершения хода.' : 'Выбор принят. Дождись завершения хода.' }}</p>
                    <AppButton v-if="game.hosted && !finished" variant="secondary" @click="hostRolesVisible = !hostRolesVisible">
                        {{ hostRolesVisible ? 'Скрыть роли' : 'Показать роли' }}
                    </AppButton>
                </div>
                <span v-if="game.progress && hasBallots" class="mafia-progress-text" role="status">{{ game.progress.submitted }} из {{ game.progress.total }} проголосовали</span>
            </header>
            <template v-if="hostVoters.length">
                <span>Чей голос учитываем?</span>
                <div class="mafia-actions f faic g12">
                    <AppButton v-for="voter in hostVoters" :key="voter.id" :variant="selectedVoter === voter.id ? 'primary' : 'secondary'"
                        :disabled="busy" @click="selectedVoter = voter.id">
                        {{ playerName(voter.id) }}
                        <AppIcon v-if="game.ballots.some(ballot => ballot.voter === voter.id)" name="check" size="14" />
                    </AppButton>
                </div>
                <span v-if="votingPlayer">Выберите игрока или пропустите ход.</span>
            </template>
            <div v-if="hasBallots" class="mafia-progress" role="progressbar" :aria-valuemin="0" :aria-valuemax="game.progress.total" :aria-valuenow="game.progress.submitted" aria-label="Проголосовали">
                <div :style="{ width: game.progress.submitted / game.progress.total * 100 + '%' }" />
            </div>
            <div class="mafia-roster">
                <component :is="isTarget(player.id) ? AppButton : 'article'" v-for="player in game.players" :key="player.id"
                    class="mafia-person game-surface-subtle mafia-player f faic fjcs g12" :class="{ 'mafia-person-selected': canChoose && currentVote === player.id, 'mafia-person-out': !player.alive }"
                    :disabled="isTarget(player.id) ? busy : undefined"
                    :aria-pressed="isTarget(player.id) ? currentVote === player.id : undefined"
                    @click="choosePlayer(player.id)">
                    <AppAvatar :name="player.name" size="md" />
                    <div class="mafia-person-copy f fdc falis g6">
                        <strong>{{ player.name }}</strong>
                        <span v-if="visibleRole(player)" :class="`mafia-role-${player.role}`">{{ roleLabels[player.role] }}</span>
                        <span v-if="!player.alive">Выбыл</span>
                        <span v-else-if="canChoose && currentVote === player.id">Выбрано <AppIcon name="check" size="14" /></span>
                    </div>
                </component>
            </div>
            <AppButton v-if="canChoose" :variant="currentVote === 0 ? 'primary' : 'outline'" :disabled="busy" @click="choosePlayer(0)">
                {{ currentVote === 0 ? 'Ход пропущен' : 'Пропустить ход' }}
            </AppButton>
        </GamePanel>

        <GamePanel v-if="game.hosted && hostRolesVisible && game.host_checks?.length" class="mafia-private-check">
            <span>Проверка шерифа</span>
            <div v-for="check in game.host_checks" :key="`${check.night}-${check.name}`">
                Ночь {{ check.night }} · {{ check.name }} — {{ check.mafia ? 'мафия' : 'не мафия' }}
            </div>
        </GamePanel>

        <GamePanel v-if="game.is_host && !finished && (game.ballots?.length || (night && (game.night_actions?.attack || game.night_actions?.protect)))" class="mafia-host">
            <strong>Решения игроков</strong>
            <template v-if="night && game.night_actions">
                <div v-if="game.night_actions.attack" class="mafia-host-line f fjcsb g12 faic">
                    <span>Цель мафии</span><strong>{{ playerName(game.night_actions.attack) }}</strong>
                </div>
                <div v-if="game.night_actions.protect" class="mafia-host-line f fjcsb g12 faic">
                    <span>Защита доктора</span><strong>{{ playerName(game.night_actions.protect) }}</strong>
                </div>
            </template>
            <div v-if="game.ballots?.length" class="mafia-ballots g6" aria-label="Голоса (видны ведущему)">
                <div v-for="ballot in game.ballots" :key="ballot.voter" class="mafia-host-line f fjcsb g12 faic">
                    <span>{{ playerName(ballot.voter) }}</span>
                    <strong>{{ playerName(ballot.target) }}</strong>
                </div>
            </div>
        </GamePanel>
    </div>
</template>
