<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import GameCard from '@/features/games/public/GameCard.vue'
import GameEmpty from '@/features/games/public/GameEmpty.vue'
import GameErrorBanner from '@/features/games/public/GameErrorBanner.vue'
import GameScreen from '@/features/games/public/GameScreen.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useMafiaSession } from './useMafiaSession.js'
import MafiaLobby from './MafiaLobby.vue'
import MafiaRound from './MafiaRound.vue'
import MafiaHostSetup from './MafiaHostSetup.vue'

const {
    isStaff, hosted, snapshot, group, game, loading, pollError, actionError, pending,
    canTakeHost, act, refresh, takeHost, chooseGroup, chooseAnotherGroup, chooseHosted
} = useMafiaSession()
const confirm = useConfirm()
const busy = computed(() => pending.value || Boolean(pollError.value))
const finished = computed(() => ['ended', 'cancelled'].includes(game.value?.phase))
const newHostedGame = ref(false)
const showGroups = ref(false)

async function startHosted(fields) {
    if (await act('create', fields)) newHostedGame.value = false
}

async function cancelGame() {
    if (await confirm({
        title: 'Закрыть игру?',
        message: 'Текущая партия завершится для всех участников.',
        confirmText: 'Закрыть игру'
    })) await act('cancel')
}

async function takeHostGame() {
    if (await confirm({
        title: 'Забрать игру себе?',
        message: 'Вы станете ведущим этой партии, а текущий ведущий потеряет управление.',
        confirmText: 'Забрать игру'
    })) await takeHost()
}
</script>

<template>
    <GameScreen title="Мафия" icon="mafia" class="app-table-scroll-region">
        <template #actions>
            <div v-if="group || hosted || game?.can_cancel" class="mafia-header f faic g12 fjce">
                <div v-if="group || hosted" class="mafia-group-label f faic g12">
                    <AppIcon name="group" size="20" />
                    <strong>{{ hosted ? 'Очная игра' : group.name }}</strong>
                    <span v-if="game?.host_name">· Ведущий {{ game.host_name }}</span>
                </div>
                <div class="mafia-actions f faic g12 fw">
                    <AppButton v-if="canTakeHost" variant="outline" :disabled="busy" @click="takeHostGame">Забрать игру себе</AppButton>
                    <AppButton v-if="isStaff && (group || hosted)" variant="outline" :disabled="pending" @click="chooseAnotherGroup">Другой формат игры</AppButton>
                    <AppButton v-if="game?.can_cancel" variant="outline" :disabled="busy" @click="cancelGame">Закрыть игру</AppButton>
                </div>
            </div>
        </template>

        <GameErrorBanner v-if="pollError">
            <span>{{ pollError }} Действия будут доступны после обновления.</span>
            <AppButton variant="outline" @click="refresh">Обновить</AppButton>
        </GameErrorBanner>
        <GameErrorBanner v-if="actionError">{{ actionError }}</GameErrorBanner>
        <GameEmpty v-if="loading && !snapshot">Загружаем игру…</GameEmpty>
        <template v-else-if="hosted && snapshot">
            <MafiaHostSetup v-if="!game || (finished && newHostedGame)" :key="game?.game_key || 'new'"
                :initial-players="game?.players || []" :busy="busy" @start="startHosted" />
            <template v-else>
                <MafiaRound :key="game.game_key" :game="game" :is-staff="isStaff" :busy="busy" @act="act" />
                <div class="game-actions f faic">
                    <AppButton v-if="finished" variant="primary" @click="newHostedGame = true">Новая игра</AppButton>
                </div>
            </template>
        </template>
        <GamePanel v-else-if="!group && snapshot">
            <div v-if="isStaff" class="mafia-format-options game-card-grid g12">
                <GameCard
                    icon="group"
                    title="Очная игра"
                    description="Ученики, друзья и гости. Ходами управляет ведущий."
                    @click="chooseHosted"
                />
                <GameCard
                    icon="monitor"
                    title="Через личные кабинеты"
                    description="Учебная группа, каждый играет со своего устройства."
                    :active="showGroups"
                    :aria-pressed="showGroups"
                    @click="showGroups = !showGroups"
                />
            </div>
            <GameEmpty v-if="!isStaff">У вас пока нет группы</GameEmpty>
            <GameEmpty v-else-if="showGroups && !snapshot.groups?.length">Нет доступных учебных групп</GameEmpty>
            <div v-else-if="showGroups && snapshot.groups?.length" class="mafia-group-grid game-card-grid g12">
                <GameCard
                    v-for="item in snapshot.groups"
                    :key="item.id"
                    tile
                    icon="group"
                    :title="item.name"
                    @click="chooseGroup(item.id)"
                />
            </div>
        </GamePanel>
        <GameEmpty v-else-if="group && !game">
            <span class="mafia-phase-symbol" aria-hidden="true"><AppIcon name="moon" /></span>
            <strong>{{ isStaff ? 'Начните игру в группе' : 'Ожидайте ведущего' }}</strong>
            <p>{{ isStaff ? 'Откройте лобби. Ученики присоединятся из своего личного кабинета.' : 'Когда ведущий откроет лобби, оно появится здесь автоматически.' }}</p>
            <AppButton v-if="snapshot.can_create" variant="primary" :disabled="busy" @click="act('create')">Создать лобби</AppButton>
        </GameEmpty>
        <MafiaLobby v-else-if="game?.phase === 'lobby'" :game="game" :is-staff="isStaff" :busy="busy" @act="act" />
        <template v-else-if="game">
            <MafiaRound :key="game.game_key" :game="game" :is-staff="isStaff" :busy="busy" @act="act" />
            <div class="game-actions f faic">
                <AppButton v-if="finished && snapshot.can_create" variant="primary" :disabled="busy" @click="act('create')">Новая игра</AppButton>
            </div>
        </template>
    </GameScreen>
</template>

<style src="./MafiaView.css"></style>
