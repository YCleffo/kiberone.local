<script setup>
import { formatMediaTime } from '@/features/media/lib/mediaHelpers.js'

defineOptions({ inheritAttrs: false })

defineProps({
    title: { type: String, default: '' },
    artist: { type: String, default: '' },
    currentTime: { type: Number, default: 0 },
    duration: { type: Number, default: 0 },
    compact: { type: Boolean, default: false },
    global: { type: Boolean, default: false },
    showTime: { type: Boolean, default: true }
})
</script>

<template>
    <div
        v-bind="$attrs"
        class="audio-player-shell"
        :class="{ 'audio-player-shell--compact': compact, 'audio-player-shell--global': global }"
    >
        <div class="audio-player-shell__main f faic g6">
            <slot name="leading" />
            <div class="audio-meta min-w-0">
                <p
                    class="audio-title text-ellipsis m-0"
                    :title="artist ? `${artist} — ${title}` : title"
                >
                    {{ title }}
                </p>
                <p v-if="artist && !global" class="audio-author text-ellipsis m-0">{{ artist }}</p>
            </div>
            <slot />
            <div v-if="showTime" class="audio-time">
                {{ formatMediaTime(currentTime) }} / {{ formatMediaTime(duration) }}
            </div>
            <slot name="trailing" />
        </div>
        <slot name="progress" />
        <slot name="extra" />
    </div>
</template>
