<script setup>
import { ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'

defineProps({
    repeatMode: { type: String, default: 'none' },
    playbackRate: { type: Number, default: 1 },
    showEqualizer: { type: Boolean, default: false },
    compactLabel: { type: Boolean, default: false },
    speedOptions: { type: Array, default: () => [0.5, 0.75, 1, 1.25, 1.5, 2] }
})

const emit = defineEmits(['toggle-repeat', 'set-speed', 'toggle-equalizer'])

const speedMenuOpen = ref(false)

const selectSpeed = (rate) => {
    speedMenuOpen.value = false
    emit('set-speed', rate)
}
</script>

<template>
    <div class="audio-playback-options f faic g12">
        <AppButton
            class="audio-loop-btn pointer f faic fjcc relative"
            :class="{ 'repeat-one': repeatMode === 'one' }"
            :active="repeatMode !== 'none'"
            :icon="repeatMode === 'one' ? 'audio-repeat-one' : 'audio-repeat'"
            icon-size="14"
            :title="
                repeatMode === 'none'
                    ? 'Без повтора'
                    : repeatMode === 'all'
                      ? 'Повтор очереди'
                      : 'Повтор трека'
            "
            @click="$emit('toggle-repeat')"
        />

        <AppDropdown
            v-model="speedMenuOpen"
            class="audio-speed-control"
            menu-class="audio-speed-menu"
        >
            <template #header="{ isOpen }">
                <AppButton
                    type="button"
                    class="audio-speed-btn pointer"
                    :class="{ active: isOpen }"
                    title="Скорость воспроизведения"
                >
                    <span>{{ playbackRate }}x</span>
                </AppButton>
            </template>
            <AppButton
                v-for="rate in speedOptions"
                :key="rate"
                type="button"
                class="speed-menu-item pointer"
                :class="{ active: playbackRate === rate }"
                @click="selectSpeed(rate)"
            >
                {{ rate }}x
            </AppButton>
        </AppDropdown>

        <AppButton
            class="audio-eq-btn pointer f faic fjcc g4"
            icon="audio-equalizer"
            icon-size="14"
            :active="showEqualizer"
            title="Эквалайзер"
            @click="$emit('toggle-equalizer')"
        >
            <span :class="{ 'd-none-mobile': compactLabel }">EQ</span>
        </AppButton>
    </div>
</template>
