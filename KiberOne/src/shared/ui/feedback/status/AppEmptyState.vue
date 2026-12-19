<script setup>
defineProps({
    icon: {
        type: String,
        default: null
    },
    iconSize: {
        type: [Number, String],
        default: 48
    },
    iconColor: {
        type: String,
        default: 'var(--interactive-color)'
    },
    title: {
        type: String,
        default: ''
    },
    description: {
        type: String,
        default: ''
    },
    actionText: {
        type: String,
        default: ''
    },
    actionIcon: {
        type: String,
        default: null
    },
    actionVariant: {
        type: String,
        default: 'primary'
    }
})

const emit = defineEmits(['action-click'])
</script>

<template>
    <div class="app-empty-state f fdc faic fjcc g12" role="status">
        <slot name="icon">
            <AppIcon
                v-if="icon"
                :name="icon"
                :size="iconSize"
                :color="iconColor"
                class="app-empty-state__icon"
                aria-hidden="true"
            />
        </slot>

        <slot name="title">
            <h3 v-if="title" class="app-empty-state__title">
                {{ title }}
            </h3>
        </slot>

        <slot name="description">
            <p v-if="description" class="app-empty-state__description">
                {{ description }}
            </p>
        </slot>

        <slot />

        <slot name="action">
            <AppButton
                v-if="actionText"
                :variant="actionVariant"
                :icon="actionIcon"
                class="app-empty-state__action"
                @click="emit('action-click', $event)"
            >
                {{ actionText }}
            </AppButton>
        </slot>
    </div>
</template>

<style scoped></style>
