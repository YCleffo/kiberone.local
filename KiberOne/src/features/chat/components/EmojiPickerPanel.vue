<script setup>
import { onMounted, ref, shallowRef } from 'vue'
import { Picker } from '@/vendor/emoji-mart/src'
import { loadEmojiIndex } from '@/features/chat/lib/emojiIndex.js'
import '@/vendor/emoji-mart/css/emoji-mart.css'

const emit = defineEmits(['select'])
const emojiIndex = shallowRef(null)
const failed = ref(false)

const load = async () => {
    failed.value = false
    try {
        emojiIndex.value = await loadEmojiIndex()
    } catch {
        failed.value = true
    }
}
onMounted(load)
</script>

<template>
    <Picker v-if="emojiIndex" :data="emojiIndex" set="apple" @select="emit('select', $event)" />
    <div v-else class="emoji-picker-loading f fdc faic fjcc g12 p-3" role="status">
        <p>{{ failed ? 'Не удалось загрузить эмодзи' : 'Загрузка эмодзи…' }}</p>
        <AppButton v-if="failed" variant="secondary" @click="load">Повторить</AppButton>
    </div>
</template>
