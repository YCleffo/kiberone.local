<script setup>
import { computed, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import GameCard from '@/features/games/public/GameCard.vue'
import GameStep from '@/features/games/public/GameStep.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import GameParticipantPicker from '@/features/games/public/GameParticipantPicker.vue'
import DrawingCanvas from './components/DrawingCanvas.vue'
import { GARTIC_MODES, MAX_PLAYERS, getModeById, playersWord } from './public/garticModes.js'
import { participantsToActors } from './public/garticPayload.js'

const props = defineProps({
    lobbies: { type: Array, default: () => [] },
    recentGames: { type: Array, default: () => [] },
    myGame: { type: Object, default: null },
    busy: Boolean
})
const emit = defineEmits(['act', 'resume'])

const auth = useAuthStore()
// Ученики могут присоединяться к комнатам и создавать игры на одного.
const isStaff = computed(() => auth.account?.actor_type === 'staff')
const step = ref('home')
const availableModes = computed(() =>
    isStaff.value ? GARTIC_MODES : GARTIC_MODES.filter(item => item.minPlayers === 1)
)
const gameKind = ref('free')
const mode = ref('normal')
const participants = ref([])
const isOpenRoom = ref(false)
const createError = ref('')

const selectedMode = computed(() => getModeById(mode.value) ?? GARTIC_MODES[0])
const actors = computed(() => participantsToActors(participants.value))
const openLobbies = computed(() =>
    (props.lobbies ?? []).filter((lobby) => lobby.can_join)
)
const historyGames = computed(() =>
    (props.recentGames ?? []).filter((game) => game?.drawing).slice(0, 6)
)
const formatFinishedAt = (value) => {
    const date = new Date(String(value ?? '').replace(' ', 'T'))
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString('ru-RU')
}
const kindLabel = computed(() =>
    gameKind.value === 'group' ? 'Игра для группы' : 'Свободная игра'
)

const includesMe = computed(() => {
    const account = auth.account
    if (!account?.id) return false
    const actorType = account.actor_type === 'staff' ? 'staff' : 'student'
    return actors.value.some(
        (actor) => actor.actor_type === actorType && actor.actor_id === account.id
    )
})
const totalPlayers = computed(() => actors.value.length + (includesMe.value ? 0 : 1))

watch(
    () => props.myGame?.id,
    (id) => {
        if (id) step.value = 'home'
    }
)

function chooseKind(kind) {
    gameKind.value = kind
    if (!availableModes.value.some(item => item.id === mode.value)) mode.value = availableModes.value[0].id
    step.value = 'mode'
}

function goBack() {
    step.value = step.value === 'players' ? 'mode' : 'home'
}

function createGame() {
    createError.value = ''
    const min = selectedMode.value.minPlayers
    if (totalPlayers.value < min) {
        createError.value = `Для режима «${selectedMode.value.label}» нужно минимум ${min} ${playersWord(min)} (с учётом вас).`
        return
    }
    if (totalPlayers.value > MAX_PLAYERS) {
        createError.value = `Слишком много игроков: максимум ${MAX_PLAYERS}.`
        return
    }
    emit('act', 'create', {
        mode: mode.value,
        players: actors.value,
        is_open: isOpenRoom.value
    })
}
</script>

<template>
    <section class="gartic-lobby f fdc g24">
        <GamePanel v-if="myGame" class="gartic-active-game faic fw fjcsb">
            <div class="f fdc g6">
                <strong>Ваша активная игра</strong>
                <span class="game-muted">
                    {{ myGame.mode_label }} ·
                    {{ myGame.players?.length ?? 0 }} {{ playersWord(myGame.players?.length ?? 0) }}
                </span>
            </div>
            <AppButton variant="primary" @click="emit('resume')">Вернуться</AppButton>
        </GamePanel>

        <div
            v-if="step === 'home'"
            class="game-lobby-grid"
            :class="{ 'gartic-lobby-grid--single': !openLobbies.length }"
        >
            <GamePanel class="gartic-lobby-create">
                <div class="gartic-kind-grid game-card-grid g12">
                    <GameCard
                        v-if="isStaff"
                        icon="group"
                        title="Создать игру для группы"
                        description="Выберите группу и пригласите её учеников"
                        :disabled="busy"
                        @click="chooseKind('group')"
                    />
                    <GameCard
                        icon="palette"
                        title="Свободная игра"
                        :description="isStaff ? 'Выберите учеников для игры' : 'Рисуйте самостоятельно'"
                        :disabled="busy"
                        @click="chooseKind('free')"
                    />
                </div>
            </GamePanel>

            <GamePanel v-if="openLobbies.length" class="gartic-lobby-join">
                <h3>Открытые игры</h3>
                <ul class="gartic-lobby-list f fdc g6">
                    <li
                        v-for="lobby in openLobbies"
                        :key="lobby.id"
                        class="gartic-lobby-row game-surface-subtle f faic g12 fw fjcsb"
                    >
                        <div class="f fdc g6">
                            <strong>{{ lobby.mode_label }}</strong>
                            <span class="game-muted">
                                {{ lobby.players_count }}/{{ lobby.max_players }} ·
                                минимум {{ lobby.min_players }}
                            </span>
                        </div>
                        <AppButton
                            variant="secondary"
                            :disabled="busy || !lobby.can_join"
                            @click="emit('act', 'join', { game_id: lobby.id })"
                        >
                            Войти
                        </AppButton>
                    </li>
                </ul>
            </GamePanel>
        </div>

        <GamePanel
            v-if="step === 'home' && historyGames.length"
            class="gartic-history"
        >
            <h3>История игр</h3>
            <div class="gartic-history-grid game-card-grid g12">
                <article
                    v-for="game in historyGames"
                    :key="game.id"
                    class="gartic-history-card game-surface-subtle f fdc g6"
                >
                    <DrawingCanvas :model-value="game.drawing" readonly />
                    <div class="f faic g6 fw">
                        <strong>{{ game.mode_label }}</strong>
                        <span class="game-muted">
                            {{ game.players_count }} {{ playersWord(game.players_count) }}
                            <template v-if="formatFinishedAt(game.finished_at)">
                                · {{ formatFinishedAt(game.finished_at) }}
                            </template>
                        </span>
                    </div>
                </article>
            </div>
        </GamePanel>

        <GameStep v-if="step === 'mode'" :title="`Режим игры · ${kindLabel}`" description="Режим задаёт минимальное число игроков и лимиты времени на шаги.">
            <div class="gartic-mode-grid game-card-grid g12" role="radiogroup" aria-label="Режим игры">
                <GameCard
                    v-for="item in availableModes"
                    :key="item.id"
                    role="radio"
                    :aria-checked="mode === item.id"
                    :title="item.label"
                    :description="item.description"
                    :active="mode === item.id"
                    @click="mode = item.id"
                >
                    <small class="game-muted">
                        от {{ item.minPlayers }} {{ playersWord(item.minPlayers) }}
                    </small>
                </GameCard>
            </div>
            <template #actions>
                <AppButton variant="secondary" :disabled="busy" @click="goBack">Назад</AppButton>
                <AppButton v-if="isStaff" variant="primary" :disabled="busy" @click="step = 'players'">
                    Далее
                </AppButton>
                <AppButton v-else variant="primary" :disabled="busy" @click="createGame">
                    Создать комнату
                </AppButton>
            </template>
        </GameStep>

        <GameStep v-else-if="step === 'players'" :title="`Пригласить игроков · ${kindLabel}`" description="Выберите участников партии. Вы уже в игре.">
            <GameParticipantPicker
                v-model="participants"
                :limit="MAX_PLAYERS - 1"
                :allow-guests="false"
                :group-select="gameKind === 'group'"
            />

            <div class="f faic g6">
                <AppCheckbox
                    :model-value="isOpenRoom"
                    aria-label="Открытая комната"
                    @update:model-value="isOpenRoom = $event"
                />
                <span
                    class="game-muted u__s"
                    @click="isOpenRoom = !isOpenRoom"
                >
                    Открытая комната (присоединяться может любой)
                </span>
            </div>

            <p v-if="createError" class="game-field-error" role="alert">{{ createError }}</p>
            <template #actions>
                <AppButton variant="secondary" :disabled="busy" @click="goBack">Назад</AppButton>
                <AppButton variant="primary" :disabled="busy" @click="createGame">
                    Создать комнату
                </AppButton>
            </template>
        </GameStep>
    </section>
</template>