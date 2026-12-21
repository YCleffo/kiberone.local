<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useMafiaSession } from './useMafiaSession.js'
import MafiaLobby from './MafiaLobby.vue'
import MafiaRound from './MafiaRound.vue'
import MafiaHostSetup from './MafiaHostSetup.vue'

const {
    isStaff, hosted, snapshot, group, game, loading, pollError, actionError, pending,
    act, refresh, chooseGroup, chooseAnotherGroup, chooseHosted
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
</script>

<template>
    <section class="mafia-view">
        <div v-if="group || hosted || game?.can_cancel" class="mafia-header">
                <div v-if="group || hosted" class="mafia-group-label">
                    <AppIcon name="group" size="20" />
                    <strong>{{ hosted ? 'Очная игра' : group.name }}</strong>
                    <span v-if="game?.host_name">· Ведущий {{ game.host_name }}</span>
                </div>
            <div class="mafia-actions">
                <AppButton v-if="isStaff && (group || hosted)" variant="outline" :disabled="pending" @click="chooseAnotherGroup">Другой формат игры</AppButton>
                <AppButton v-if="game?.can_cancel" variant="outline" :disabled="busy" @click="cancelGame">Закрыть игру</AppButton>
            </div>
        </div>

        <div v-if="pollError" class="mafia-panel mafia-error" role="alert">
            <span>{{ pollError }} Действия будут доступны после обновления.</span>
            <AppButton variant="outline" @click="refresh">Обновить</AppButton>
        </div>
        <p v-if="actionError" class="mafia-panel mafia-error" role="alert">{{ actionError }}</p>
        <div v-if="loading && !snapshot" class="mafia-panel mafia-empty" role="status">Загружаем игру…</div>
        <template v-else-if="hosted && snapshot">
            <MafiaHostSetup v-if="!game || (finished && newHostedGame)" :key="game?.game_key || 'new'"
                :initial-players="game?.players || []" :busy="busy" @start="startHosted" />
            <template v-else>
                <MafiaRound :key="game.game_key" :game="game" :is-staff="isStaff" :busy="busy" @act="act" />
                <AppButton v-if="finished" variant="primary" @click="newHostedGame = true">Новая игра</AppButton>
            </template>
        </template>
        <div v-else-if="!group && snapshot" class="mafia-choose f fdc g24">
            <div v-if="isStaff" class="mafia-format-options">
                <AppButton class="mafia-format" @click="chooseHosted">
                    <AppIcon name="group" size="28" />
                    <span><strong>Очная игра</strong><small>Ученики, друзья и гости. Ходами управляет ведущий.</small></span>
                </AppButton>
                <AppButton class="mafia-format" :class="{ 'mafia-format-active': showGroups }" :aria-pressed="showGroups" @click="showGroups = !showGroups">
                    <AppIcon name="monitor" size="28" />
                    <span><strong>Через личные кабинеты</strong><small>Учебная группа, каждый играет со своего устройства.</small></span>
                </AppButton>
            </div>
            <span v-if="!isStaff">У вас пока нет группы</span>
            <span v-else-if="showGroups && !snapshot.groups?.length">Нет доступных учебных групп</span>
            <div v-else-if="showGroups && snapshot.groups?.length" class="mafia-group-grid">
                <AppButton v-for="item in snapshot.groups" :key="item.id" class="mafia-group-tile" @click="chooseGroup(item.id)">
                    <AppIcon name="group" size="28" /> {{ item.name }}
                </AppButton>
            </div>
        </div>
        <div v-else-if="group && !game" class="mafia-panel mafia-empty">
            <span class="mafia-phase-symbol" aria-hidden="true">☾</span>
            <strong>{{ isStaff ? 'Начните игру в группе' : 'Ожидайте ведущего' }}</strong>
            <p>{{ isStaff ? 'Откройте лобби. Ученики присоединятся из своего личного кабинета.' : 'Когда ведущий откроет лобби, оно появится здесь автоматически.' }}</p>
            <AppButton v-if="snapshot.can_create" variant="primary" :disabled="busy" @click="act('create')">Создать лобби</AppButton>
        </div>
        <MafiaLobby v-else-if="game?.phase === 'lobby'" :game="game" :is-staff="isStaff" :busy="busy" @act="act" />
        <template v-else-if="game">
            <MafiaRound :key="game.game_key" :game="game" :is-staff="isStaff" :busy="busy" @act="act" />
            <AppButton v-if="finished && snapshot.can_create" variant="primary" :disabled="busy" @click="act('create')">Новая игра</AppButton>
        </template>
    </section>
</template>

<style src="./MafiaView.css"></style>
