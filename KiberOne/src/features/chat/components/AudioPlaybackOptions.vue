<script setup>
import { computed } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const props = defineProps({
    repeatMode: { type: String, default: 'none' },
    playbackRate: { type: Number, default: 1 },
    showEqualizer: { type: Boolean, default: false },
    showRepeat: { type: Boolean, default: true },
    speedOptions: { type: Array, default: () => [0.5, 0.75, 1, 1.25, 1.5, 2] }
})

const emit = defineEmits(['toggle-repeat', 'set-speed', 'toggle-equalizer'])
const repeatLabel = computed(() => ({
    none: 'Без повтора',
    all: 'Повтор очереди',
    one: 'Повтор трека'
})[props.repeatMode])

const cycleSpeed = () => {
    const options = Array.isArray(props.speedOptions) && props.speedOptions.length
        ? props.speedOptions
        : [0.5, 0.75, 1, 1.25, 1.5, 2]
    const currentIndex = options.findIndex((rate) => Number(rate) === Number(props.playbackRate))
    const next = options[(currentIndex + 1) % options.length]
    emit('set-speed', next)
}
</script>

<template>
    <div class="audio-playback-options f faic g6">
        <AppButton
            v-if="showRepeat"
            variant="ghost"
            size="sm"
            icon-only
            class="relative"
            :class="{ 'repeat-one': repeatMode === 'one', active: repeatMode !== 'none' }"
            :icon="repeatMode === 'one' ? 'audio-repeat-one' : 'audio-repeat'"
            icon-size="14"
            :hint-u="repeatLabel"
            :aria-label="repeatLabel"
            @click="$emit('toggle-repeat')"
        />

        <AppButton
            type="button"
            variant="ghost"
            size="sm"
            :hint-u="`Скорость воспроизведения: ${playbackRate}x`"
            :aria-label="`Скорость воспроизведения: ${playbackRate}x`"
            @click="cycleSpeed"
        >
            <span>{{ playbackRate }}x</span>
        </AppButton>

        <AppButton
            variant="ghost"
            size="sm"
            icon-only
            icon="audio-equalizer"
            icon-size="14"
            class="audio-eq-toggle"
            :class="{ active: showEqualizer }"
            hint-u="Эквалайзер"
            aria-label="Эквалайзер"
            @click="$emit('toggle-equalizer')"
        />
    </div>
</template>
