<script setup>
import { computed, ref, watch } from 'vue'
import GameParticipantPicker from '@/features/games/public/GameParticipantPicker.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'

const props = defineProps({ busy: Boolean, initialPlayers: { type: Array, default: () => [] } })
const emit = defineEmits(['start'])
const players = ref(props.initialPlayers.map(player => ({ id: `player-${player.id}`, name: player.name })))
const mafia = ref(1)
const doctor = ref(true)
const sheriff = ref(true)
const automatic = ref(true)
const citizens = computed(() => players.value.length - Number(mafia.value) - Number(doctor.value) - Number(sheriff.value))
const valid = computed(() => players.value.length >= 4 && players.value.length <= 25 && citizens.value >= 1 &&
    Number.isInteger(Number(mafia.value)) && mafia.value >= 1 && mafia.value * 2 < players.value.length)

watch([() => players.value.length, automatic], ([count]) => {
    if (!automatic.value) return
    mafia.value = count <= 10 ? 1 : count <= 14 ? 2 : count <= 18 ? 3 : count <= 22 ? 4 : 5
    doctor.value = true
    sheriff.value = true
}, { immediate: true })

function start() {
    if (!valid.value || props.busy) return
    emit('start', { players: players.value.map(player => player.name),
        role_plan: { mafia: Number(mafia.value), doctor: Number(doctor.value), sheriff: Number(sheriff.value) } })
}
</script>

<template>
    <div class="mafia-host-setup f fdc g24">
        <GameParticipantPicker v-model="players" :limit="25" />
        <div class="mafia-section-head">
            <span>Роли · {{ players.length }} из 25 игроков</span>
            <div class="mafia-actions">
                <AppButton :variant="automatic ? 'primary' : 'secondary'" @click="automatic = true">Автоматически</AppButton>
                <AppButton :variant="!automatic ? 'primary' : 'secondary'" @click="automatic = false">Настроить</AppButton>
            </div>
        </div>
        <div class="mafia-role-settings f faic fw g24">
            <AppInput v-model="mafia" class="mafia-count-field" type="number" label="Мафия" min="1" :max="Math.max(1, Math.floor((players.length - 1) / 2))" :disabled="automatic" />
            <div class="f faic g6"><AppCheckbox v-model="doctor" aria-label="Доктор" :disabled="automatic" /> Доктор</div>
            <div class="f faic g6"><AppCheckbox v-model="sheriff" aria-label="Шериф" :disabled="automatic" /> Шериф</div>
            <span>Мирные жители: {{ Math.max(0, citizens) }}</span>
        </div>
        <div class="mafia-actions">
            <AppButton variant="primary" :disabled="!valid || busy" @click="start">Раздать роли и начать</AppButton>
            <span v-if="players.length < 4">Выберите минимум 4 игроков</span>
            <span v-else-if="!valid">Проверьте количество ролей</span>
        </div>
    </div>
</template>
