<script setup>
import { computed } from 'vue'
import { Picker, EmojiIndex } from '@/vendor/emoji-mart/src'
import data from '@/vendor/emoji-mart/data/all.json'
import '@/vendor/emoji-mart/css/emoji-mart.css'

const emit = defineEmits(['select'])

const emojiIndex = computed(() => new EmojiIndex(data))

const handleSelect = (emoji) => {
    emit('select', emoji)
}
</script>

<template>
    <Picker :data="emojiIndex" set="apple" @select="handleSelect" />
</template>
