<template>
    <div
        class="emoji-mart-skin-swatches"
        :class="{ 'emoji-mart-skin-swatches-opened': opened }"
        @mouseenter="opened = true"
        @mouseleave="opened = false"
    >
        <span
            v-for="tone in skinTones"
            :key="tone.id"
            class="emoji-mart-skin-swatch"
            :class="{ 'emoji-mart-skin-swatch-selected': skin === tone.id }"
            :title="tone.label"
            @click.stop="selectSkin(tone.id)"
        >
            <span class="emoji-mart-skin" :style="{ backgroundColor: tone.color }"></span>
        </span>
    </div>
</template>

<script setup>
import { ref } from 'vue'

const props = defineProps({
    skin: {
        type: Number,
        default: 1
    }
})

const emit = defineEmits(['change'])

const opened = ref(false)

const skinTones = [
    { id: 1, label: 'По умолчанию', color: '#ffc93a' },
    { id: 2, label: 'Светлый', color: '#fadcbc' },
    { id: 3, label: 'Средне-светлый', color: '#e0bb95' },
    { id: 4, label: 'Средний', color: '#bf8f68' },
    { id: 5, label: 'Средне-тёмный', color: '#9b643d' },
    { id: 6, label: 'Тёмный', color: '#594539' }
]

const selectSkin = (toneId) => {
    if (opened.value) {
        if (toneId !== props.skin) {
            emit('change', toneId)
        }
        opened.value = false
    } else {
        opened.value = true
    }
}
</script>

<style scoped>
.emoji-mart-skin-swatches {
    position: relative;
    display: inline-flex;
    align-items: center;
    padding: var(--padding-2) var(--padding-4);
    border-radius: var(--ui-radius);
    background: var(--white__gray, #f0f3f6);
    border: 1px solid var(--blue__white-mutted-2, rgba(0, 0, 0, 0.08));
    cursor: pointer;
    user-select: none;
    z-index: 10;
    transition:
        background-color 0.2s ease,
        box-shadow 0.2s ease;
}

.emoji-mart-skin-swatches:hover {
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
}

.emoji-mart-skin-swatch {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 0;
    padding: 0;
    opacity: 0;
    pointer-events: none;
    transition:
        width 0.15s ease,
        padding 0.15s ease,
        opacity 0.15s ease;
}

.emoji-mart-skin-swatch-selected {
    width: 20px;
    padding: 0 var(--padding-2);
    opacity: 1;
    pointer-events: auto;
}

.emoji-mart-skin-swatches-opened .emoji-mart-skin-swatch {
    width: 20px;
    padding: 0 var(--padding-2);
    opacity: 1;
    pointer-events: auto;
}

.emoji-mart-skin {
    display: block;
    width: 15px;
    height: 15px;
    border-radius: 100%;
    border: 1px solid rgba(0, 0, 0, 0.12);
    box-sizing: border-box;
    transition: transform var(--motion-duration-fast) var(--motion-ease-standard);
}

.emoji-mart-skin-swatch:hover .emoji-mart-skin {
    transform: scale(1.2);
}

.emoji-mart-skin-swatch-selected .emoji-mart-skin {
    box-shadow:
        0 0 0 2px #fff,
        0 0 0 3px var(--blue, #3b82f6);
}
</style>
