<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import DrawingCanvas from './components/DrawingCanvas.vue'
import { getModeById, getStatusLabel, playersWord } from './public/garticModes.js'
import { validateDrawing, validateTaskText } from './public/garticPayload.js'
import { formatCountdown, millisecondsUntil, serverClockOffset } from './public/garticTime.js'

const props = defineProps({
    game: { type: Object, required: true },
    busy: Boolean
})
const emit = defineEmits(['act', 'browse-lobby'])

const confirm = useConfirm()
const textDraft = ref('')
const textError = ref('')
const drawingDraft = ref([])
const drawingError = ref('')
const clockOffset = ref(0)
const now = ref(Date.now())
let clockTimer = null

const modeInfo = computed(() => getModeById(props.game?.mode))
const stepCount = computed(() => props.game?.steps?.length ?? 0)
const currentStepLabel = computed(() => {
    if (props.game?.status !== 'playing' || !stepCount.value) return ''
    return `Шаг ${Math.min(props.game.current_step + 1, stepCount.value)} из ${stepCount.value}`
})

const myTask = computed(() => {
    const game = props.game
    if (!game || game.status !== 'playing') return null
    const byId = (game.tasks ?? []).find((task) => task.id === game.my_active_task)
    if (byId) return byId
    return (
        (game.tasks ?? []).find(
            (task) =>
                task.assignee_is_me &&
                task.status === 'pending' &&
                task.step_no === game.current_step
        ) ?? null
    )
})

function resetDrafts() {
    textDraft.value = ''
    textError.value = ''
    drawingDraft.value = []
    drawingError.value = ''
}

watch(() => myTask.value?.id, resetDrafts)
watch(() => props.game?.id, resetDrafts)

watch(
    () => props.game?.server_time,
    (value) => {
        clockOffset.value = serverClockOffset(value)
    },
    { immediate: true }
)

const remainingMs = computed(() => {
    const deadline = myTask.value?.deadline_at
    if (!deadline) return null
    return millisecondsUntil(deadline, clockOffset.value, now.value)
})
const timeExpired = computed(
    () => remainingMs.value !== null && remainingMs.value <= 0
)
const countdownLabel = computed(() =>
    remainingMs.value === null ? '' : formatCountdown(remainingMs.value)
)
const canSkip = computed(
    () => Boolean(myTask.value?.deadline_at) && timeExpired.value
)

const waitingNames = computed(() => {
    const game = props.game
    if (!game || game.status !== 'playing') return []
    const names = (game.tasks ?? [])
        .filter(
            (task) =>
                task.step_no === game.current_step &&
                task.status === 'pending' &&
                !task.assignee_is_me
        )
        .map((task) => task.assignee_name)
    return [...new Set(names)]
})

const stepProgress = computed(() => {
    const game = props.game
    if (!game || game.status !== 'playing') return null
    const tasks = (game.tasks ?? []).filter(
        (task) => task.step_no === game.current_step
    )
    return {
        done: tasks.filter((task) => task.status !== 'pending').length,
        total: tasks.length
    }
})

const rankedPlayers = computed(() =>
    [...(props.game?.players ?? [])].sort(
        (a, b) => b.score - a.score || a.seat - b.seat
    )
)

const revealRounds = computed(() => props.game?.reveal ?? [])

function submitText() {
    if (!myTask.value) return
    const check = validateTaskText(textDraft.value)
    if (!check.valid) {
        textError.value = check.error
        return
    }
    textError.value = ''
    emit('act', 'submit', {
        game_id: props.game.id,
        task_id: myTask.value.id,
        text: check.text
    })
}

function submitDrawing() {
    if (!myTask.value) return
    const check = validateDrawing(drawingDraft.value)
    if (!check.valid) {
        drawingError.value = check.error
        return
    }
    drawingError.value = ''
    emit('act', 'submit', {
        game_id: props.game.id,
        task_id: myTask.value.id,
        drawing: check.strokes
    })
}

async function leaveGame() {
    const confirmed = await confirm({
        title: 'Покинуть игру?',
        message:
            props.game.status === 'lobby'
                ? 'Вы выйдете из лобби игры Gartic Phone.'
                : 'Вы выйдете из игры, а ваше задание будет пропущено.',
        confirmText: 'Покинуть игру',
        variant: 'danger'
    })
    if (confirmed) emit('act', 'leave', { game_id: props.game.id })
}

onMounted(() => {
    clockTimer = setInterval(() => {
        now.value = Date.now()
    }, 1000)
})

onBeforeUnmount(() => {
    if (clockTimer !== null) clearInterval(clockTimer)
})
</script>

<template>
    <section class="gartic-room f fdc g24">
        <header class="gartic-room-header f faic g12 fw fjcsb">
            <div class="gartic-room-title f fdc g6">
                <h2>{{ game.mode_label }}</h2>
                <p class="game-muted">
                    {{ getStatusLabel(game.status) }}
                    <template v-if="currentStepLabel"> · {{ currentStepLabel }}</template>
                </p>
            </div>
            <div class="gartic-room-actions f faic g6 fjce">
                <AppButton
                    v-if="game.status === 'lobby' && game.is_host"
                    variant="primary"
                    :disabled="busy || !game.can_start"
                    @click="emit('act', 'start', { game_id: game.id })"
                >
                    Начать игру
                </AppButton>
                <AppButton
                    v-if="game.status === 'lobby'"
                    variant="outline"
                    :disabled="busy"
                    @click="emit('browse-lobby')"
                >
                    К лобби
                </AppButton>
                <AppButton variant="outline" :disabled="busy" @click="leaveGame">
                    {{ game.status === 'lobby' ? 'Выйти из лобби' : 'Покинуть игру' }}
                </AppButton>
            </div>
        </header>

        <div class="gartic-room-grid g24">
            <GamePanel as="aside" class="gartic-players-panel">
                <h3>Игроки</h3>
                <ul class="gartic-players f fdc g6">
                    <li
                        v-for="player in game.players"
                        :key="`${player.actor_type}-${player.actor_id}`"
                        class="gartic-player game-surface-subtle f faic g6"
                        :class="{ 'gartic-player-me': player.is_me }"
                    >
                        <AppAvatar :name="player.name" size="sm" />
                        <span class="gartic-player-name">{{ player.name }}</span>
                        <span v-if="player.is_host" class="gartic-badge">ведущий</span>
                        <span v-if="player.is_me" class="gartic-badge">вы</span>
                        <strong class="gartic-player-score" :aria-label="`Очки: ${player.score}`">
                            {{ player.score }}
                        </strong>
                    </li>
                </ul>
            </GamePanel>

            <GamePanel as="div" class="gartic-stage">
                <template v-if="game.status === 'lobby'">
                    <h3>Лобби</h3>
                    <p class="game-muted">
                        Игроков: {{ game.players.length }}.
                        <template v-if="modeInfo">
                            Минимум для режима «{{ modeInfo.label }}» — {{ modeInfo.minPlayers }}.
                        </template>
                        <template v-if="game.is_host && !game.can_start && modeInfo">
                            Добавьте ещё
                            {{ Math.max(0, modeInfo.minPlayers - game.players.length) }}
                            {{ playersWord(modeInfo.minPlayers - game.players.length) }}, чтобы начать.
                        </template>
                    </p>
                    <div class="gartic-steps game-surface-subtle f fdc g6" aria-label="Порядок шагов">
                        <span
                            v-for="(step, index) in game.steps"
                            :key="`${step.type}-${index}`"
                            class="gartic-step"
                        >
                            {{ index + 1 }}. {{ step.label }}
                            <template v-if="step.time_limit"> · {{ step.time_limit }} c</template>
                        </span>
                    </div>
                    <p v-if="!game.is_host" class="game-muted">
                        Ждём, пока ведущий начнёт игру.
                    </p>
                </template>

                <template v-else-if="game.status === 'playing'">
                    <header class="f faic g12 fjcsb fw">
                        <h3>{{ myTask ? myTask.type_label : 'Ожидание хода' }}</h3>
                        <span
                            v-if="countdownLabel"
                            class="gartic-timer"
                            :class="{ 'gartic-timer-expired': timeExpired }"
                            aria-live="polite"
                        >
                            {{ timeExpired ? 'Время вышло' : countdownLabel }}
                        </span>
                    </header>

                    <template v-if="myTask">
                        <p v-if="myTask.input_text" class="gartic-task-input game-surface-subtle">
                            {{ myTask.input_text }}
                        </p>
                        <DrawingCanvas
                            v-if="myTask.input_drawing"
                            :model-value="myTask.input_drawing"
                            readonly
                        />

                        <template v-if="myTask.type === 'draw'">
                            <DrawingCanvas v-model="drawingDraft" />
                            <p v-if="drawingError" class="game-field-error" role="alert">
                                {{ drawingError }}
                            </p>
                            <AppButton
                                variant="primary"
                                :disabled="busy"
                                @click="submitDrawing"
                            >
                                Отправить рисунок
                            </AppButton>
                        </template>
                        <template v-else>
                            <AppInput
                                v-model="textDraft"
                                :error="textError"
                                :maxlength="500"
                                placeholder="Введите ответ"
                                aria-label="Ваш ответ"
                                @keyup.enter="submitText"
                            />
                            <AppButton variant="primary" :disabled="busy" @click="submitText">
                                Отправить
                            </AppButton>
                        </template>

                        <AppButton
                            v-if="canSkip"
                            variant="outline"
                            :disabled="busy"
                            @click="emit('act', 'skip', { game_id: game.id, task_id: myTask.id })"
                        >
                            Пропустить
                        </AppButton>
                    </template>
                    <p v-else class="game-muted">
                        Вы выполнили своё задание на этом шаге. Ждём остальных игроков.
                    </p>

                    <div v-if="stepProgress" class="game-muted f fdc g6">
                        <span>Готово на шаге: {{ stepProgress.done }} из {{ stepProgress.total }}</span>
                        <span v-if="waitingNames.length">Ожидаем: {{ waitingNames.join(', ') }}</span>
                    </div>
                </template>

                <template v-else>
                    <h3>Итоги игры</h3>
                    <div class="gartic-reveal f fdc g24">
                        <section
                            v-for="(round, roundIndex) in revealRounds"
                            :key="`round-${roundIndex}`"
                            class="gartic-reveal-round game-surface-subtle f fdc g12"
                        >
                            <h4>Раунд {{ roundIndex + 1 }}</h4>
                            <ol class="gartic-reveal-chain f fdc g12">
                                <li
                                    v-for="task in round"
                                    :key="task.id"
                                    class="gartic-reveal-task f fdc g6"
                                >
                                    <div class="f faic g6 fw">
                                        <strong>{{ task.assignee_name }}</strong>
                                        <span class="game-muted">{{ task.type_label }}</span>
                                    </div>
                                    <p v-if="task.input_text" class="gartic-reveal-text">
                                        {{ task.input_text }}
                                    </p>
                                    <DrawingCanvas
                                        v-if="task.input_drawing"
                                        :model-value="task.input_drawing"
                                        readonly
                                    />
                                    <p v-if="task.output_text" class="gartic-reveal-text gartic-reveal-output">
                                        {{ task.output_text }}
                                    </p>
                                    <DrawingCanvas
                                        v-if="task.output_drawing"
                                        :model-value="task.output_drawing"
                                        readonly
                                    />
                                    <span v-if="task.status === 'skipped'" class="game-muted">
                                        Задание пропущено
                                    </span>
                                </li>
                            </ol>
                        </section>
                    </div>

                    <div class="gartic-results f fdc g6">
                        <h3>Очки игроков</h3>
                        <ol class="gartic-results-list f fdc g6">
                            <li
                                v-for="(player, index) in rankedPlayers"
                                :key="`result-${player.actor_type}-${player.actor_id}`"
                                class="gartic-result-row game-surface-subtle f faic g6"
                            >
                                <span class="gartic-result-place">{{ index + 1 }}</span>
                                <span class="gartic-player-name">{{ player.name }}</span>
                                <strong>{{ player.score }}</strong>
                            </li>
                        </ol>
                    </div>

                    <AppButton
                        v-if="game.is_host"
                        variant="primary"
                        :disabled="busy"
                        @click="emit('act', 'play_again', { game_id: game.id })"
                    >
                        Сыграть ещё
                    </AppButton>
                </template>
            </GamePanel>
        </div>
    </section>
</template>