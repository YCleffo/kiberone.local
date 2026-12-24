<template>
    <div ref="root" class="emoji-mart-skin-swatches" @keydown.esc="handleEscape">
        <button
            ref="trigger"
            class="emoji-mart-skin-trigger"
            type="button"
            :aria-label="`Оттенок кожи эмодзи: ${activeTone.label}`"
            :aria-expanded="opened"
            hint-u="Оттенок кожи"
            @click.stop="opened = !opened"
        >
            <span class="emoji-mart-skin" :style="{ backgroundColor: activeTone.color }" />
        </button>
        <div v-if="opened" class="emoji-mart-skin-palette" role="group" aria-label="Оттенки кожи">
            <button
                v-for="tone in skinTones"
                :key="tone.id"
                type="button"
                class="emoji-mart-skin-swatch"
                :class="{ 'emoji-mart-skin-swatch-selected': skin === tone.id }"
                :aria-label="tone.label"
                :aria-pressed="skin === tone.id"
                :hint-u="tone.label"
                @click.stop="selectSkin(tone.id)"
            >
                <span class="emoji-mart-skin" :style="{ backgroundColor: tone.color }" />
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'

const props = defineProps({
    skin: { type: Number, default: 1 }
})
const emit = defineEmits(['change'])
const opened = ref(false)
const root = ref(null)
const trigger = ref(null)

const skinTones = [
    { id: 1, label: 'По умолчанию', color: '#ffc93a' },
    { id: 2, label: 'Светлый', color: '#fadcbc' },
    { id: 3, label: 'Средне-светлый', color: '#e0bb95' },
    { id: 4, label: 'Средний', color: '#bf8f68' },
    { id: 5, label: 'Средне-тёмный', color: '#9b643d' },
    { id: 6, label: 'Тёмный', color: '#594539' }
]
const activeTone = computed(() => skinTones.find((tone) => tone.id === props.skin) || skinTones[0])

function closeWithFocus() {
    opened.value = false
    trigger.value?.focus({ preventScroll: true })
}

function handleEscape(event) {
    if (!opened.value) return
    event.stopPropagation()
    event.preventDefault()
    closeWithFocus()
}

function selectSkin(toneId) {
    if (toneId !== props.skin) emit('change', toneId)
    closeWithFocus()
}

function handleOutside(event) {
    if (!root.value?.contains(event.target)) opened.value = false
}

onMounted(() => document.addEventListener('pointerdown', handleOutside))
onBeforeUnmount(() => document.removeEventListener('pointerdown', handleOutside))
</script>

<style scoped>
.emoji-mart-skin-swatches {
    position: relative;
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
    z-index: 3;
}

.emoji-mart-skin-trigger,
.emoji-mart-skin-swatch {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    padding: 0;
    border: 0;
    border-radius: 100%;
    background: var(--transparent);
    cursor: pointer;
}

.emoji-mart-skin-trigger:hover,
.emoji-mart-skin-swatch:hover {
    background: var(--surface-selected);
}

.emoji-mart-skin-palette {
    position: absolute;
    right: 0;
    bottom: calc(100% + var(--gap-12));
    display: flex;
    gap: var(--gap-4);
    padding: var(--padding-4);
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.emoji-mart-skin {
    display: block;
    width: 17px;
    height: 17px;
    border-radius: 100%;
    box-shadow: inset 0 0 0 1px var(--black-solid-mutted-15);
}

.emoji-mart-skin-trigger .emoji-mart-skin,
.emoji-mart-skin-swatch-selected .emoji-mart-skin {
    outline: 1px solid var(--interactive-color);
    outline-offset: 2px;
}
</style>
