<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

// Единая выбираемая карточка игр: режимы, форматы, группы, типы игр.
defineProps({
    icon: { type: String, default: '' },
    title: { type: String, default: '' },
    description: { type: String, default: '' },
    active: Boolean,
    disabled: Boolean,
    tile: Boolean
})
</script>

<template>
    <AppButton
        class="game-card f faic g12 u__s"
        :class="{ 'game-card--active': active, 'game-card--tile': tile, fjcc: tile }"
        :disabled="disabled"
    >
        <AppIcon v-if="icon" :name="icon" size="24" />
        <span class="game-card__copy f fdc falis g4">
            <strong v-if="title">{{ title }}</strong>
            <small v-if="description">{{ description }}</small>
            <slot />
        </span>
        <slot name="trailing" />
    </AppButton>
</template>