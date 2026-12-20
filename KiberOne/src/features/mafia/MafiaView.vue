<script setup>
import { computed } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useMafiaSession } from './useMafiaSession.js'
import MafiaLobby from './MafiaLobby.vue'
import MafiaRound from './MafiaRound.vue'

const {
    isStaff, snapshot, group, game, loading, pollError, actionError, pending,
    act, refresh, chooseGroup, chooseAnotherGroup
} = useMafiaSession()
const confirm = useConfirm()
const busy = computed(() => pending.value || Boolean(pollError.value))
const finished = computed(() => ['ended', 'cancelled'].includes(game.value?.phase))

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
        <header class="mafia-header">
            <div>
                <h1>Мафия</h1>
                <div v-if="group" class="mafia-group-label">
                    <AppIcon name="group" size="20" />
                    <strong>{{ group.name }}</strong>
                    <span v-if="game?.host_name">· Ведущий {{ game.host_name }}</span>
                </div>
            </div>
            <div class="mafia-actions">
                <AppButton v-if="isStaff && group" variant="outline" @click="chooseAnotherGroup">Выбрать группу</AppButton>
                <AppButton v-if="game?.can_cancel" variant="outline" :disabled="busy" @click="cancelGame">Закрыть игру</AppButton>
            </div>
        </header>

        <div v-if="pollError" class="mafia-panel mafia-error" role="alert">
            <span>{{ pollError }} Действия будут доступны после обновления.</span>
            <AppButton variant="outline" @click="refresh">Обновить</AppButton>
        </div>
        <p v-if="actionError" class="mafia-panel mafia-error" role="alert">{{ actionError }}</p>
        <div v-if="loading && !snapshot" class="mafia-panel mafia-empty" role="status">Загружаем игру…</div>
        <div v-else-if="!group && snapshot" class="mafia-panel">
            <h2>{{ isStaff ? 'Выберите группу' : 'У вас пока нет группы' }}</h2>
            <div v-if="isStaff && snapshot.groups?.length" class="mafia-group-grid">
                <AppButton v-for="item in snapshot.groups" :key="item.id" variant="outline" class="mafia-group-tile" @click="chooseGroup(item.id)">
                    <AppIcon name="group" size="28" /> {{ item.name }}
                </AppButton>
            </div>
        </div>
        <div v-else-if="group && !game" class="mafia-panel mafia-empty">
            <span class="mafia-phase-symbol" aria-hidden="true">☾</span>
            <h2>{{ isStaff ? 'Начните игру в своей группе' : 'Ожидайте ведущего' }}</h2>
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
