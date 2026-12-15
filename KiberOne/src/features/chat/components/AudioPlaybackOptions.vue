<script setup>
import MediaButton from '@/features/media/components/core/MediaButton.vue'

defineProps({
    repeatMode: { type: String, default: 'none' },
    playbackRate: { type: Number, default: 1 },
    showSpeedMenu: { type: Boolean, default: false },
    showEqualizer: { type: Boolean, default: false },
    compactLabel: { type: Boolean, default: false },
    speedOptions: { type: Array, default: () => [0.5, 0.75, 1, 1.25, 1.5, 2] }
})

defineEmits(['toggle-repeat', 'toggle-speed-menu', 'set-speed', 'toggle-equalizer'])
</script>

<template>
    <div class="audio-playback-options f faic g12">
        <MediaButton
            button-class="audio-loop-btn pointer f faic fjcc relative"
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

        <div class="audio-speed-control relative">
            <AppButton
                type="button"
                class="audio-speed-btn pointer"
                :class="{ active: showSpeedMenu }"
                title="Скорость воспроизведения"
                @click="$emit('toggle-speed-menu')"
            >
                <span>{{ playbackRate }}x</span>
            </AppButton>
            <transition name="fade">
                <div v-if="showSpeedMenu" class="audio-speed-menu">
                    <AppButton
                        v-for="rate in speedOptions"
                        :key="rate"
                        type="button"
                        class="speed-menu-item pointer"
                        :class="{ active: playbackRate === rate }"
                        @click="$emit('set-speed', rate)"
                    >
                        {{ rate }}x
                    </AppButton>
                </div>
            </transition>
        </div>

        <MediaButton
            button-class="audio-eq-btn pointer f faic fjcc g4"
            icon="audio-equalizer"
            icon-size="14"
            :active="showEqualizer"
            title="Эквалайзер"
            @click="$emit('toggle-equalizer')"
        >
            <span :class="{ 'd-none-mobile': compactLabel }">EQ</span>
        </MediaButton>
    </div>
</template>
