<script setup>
import { computed, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import GameEmpty from '@/features/games/public/GameEmpty.vue'
import GameErrorBanner from '@/features/games/public/GameErrorBanner.vue'
import GameScreen from '@/features/games/public/GameScreen.vue'
import { useGarticSession } from './composables/useGarticSession.js'
import GarticLobby from './GarticLobby.vue'
import GarticRoom from './GarticRoom.vue'

const {
    game,
    myGame,
    lobbies,
    recentGames,
    loading,
    pollError,
    actionError,
    pending,
    refresh,
    act,
    dismissActionError
} = useGarticSession()

const busy = computed(() => pending.value || Boolean(pollError.value))
const browsingLobby = ref(false)

// Сменилась игра (или её больше нет) — всегда возвращаемся в комнату.
watch(
    () => myGame.value?.id,
    () => {
        browsingLobby.value = false
    }
)

const showRoom = computed(() => Boolean(game.value) && !browsingLobby.value)

async function handleAct(action, fields = {}) {
    try {
        await act(action, fields)
    } catch {
        // Ошибка уже показана в баннере actionError.
    }
}
</script>

<template>
    <GameScreen title="Gartic Phone" icon="palette" class="app-table-scroll-region">
        <GameErrorBanner v-if="pollError">
            <span>{{ pollError }} Действия станут доступны после обновления.</span>
            <AppButton variant="outline" :disabled="pending" @click="refresh">
                Обновить
            </AppButton>
        </GameErrorBanner>
        <GameErrorBanner v-else-if="actionError">
            <span>{{ actionError }}</span>
            <AppButton
                variant="ghost"
                size="sm"
                aria-label="Скрыть сообщение об ошибке"
                @click="dismissActionError"
            >
                Скрыть
            </AppButton>
        </GameErrorBanner>

        <GameEmpty v-if="loading && !game">
            Загружаем Gartic Phone…
        </GameEmpty>
        <GarticRoom
            v-else-if="showRoom"
            :game="game"
            :busy="busy"
            @act="handleAct"
            @browse-lobby="browsingLobby = true"
        />
        <GarticLobby
            v-else
            :lobbies="lobbies"
            :recent-games="recentGames"
            :my-game="myGame"
            :busy="busy"
            @act="handleAct"
            @resume="browsingLobby = false"
        />
    </GameScreen>
</template>

<style src="./GarticView.css"></style>