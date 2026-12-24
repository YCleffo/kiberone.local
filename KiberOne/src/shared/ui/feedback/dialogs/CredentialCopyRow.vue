<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({
    label: { type: String, default: '' },
    value: { type: String, required: true },
    secret: { type: Boolean, default: false },
    copyLabel: { type: String, default: '' },
    copiedLabel: { type: String, default: 'Скопировано' },
    copied: Boolean,
    icon: { type: String, default: 'edit' }
})
const emit = defineEmits(['copy'])
</script>

<template>
    <div class="credential-copy-row f fdc g6">
        <span v-if="label" class="credential-copy-row__label">{{ label }}</span>
        <div class="f faic fjcsb g12 fwrap">
            <component
                :is="secret ? 'code' : 'span'"
                class="credential-copy-row__value"
                :class="{ 'credential-copy-row__value--secret': secret }"
                >{{ value }}</component
            >
            <slot />
            <AppButton
                v-if="copyLabel"
                type="button"
                variant="primary"
                size="md"
                class="px-12 f faic g6"
                :aria-label="copied ? copiedLabel : copyLabel"
                @click="emit('copy')"
            >
                <AppIcon :name="icon" size="18" color="var(--text-on-interactive)" />
                <span>{{ copied ? 'Скопировано' : 'Копировать' }}</span>
            </AppButton>
        </div>
    </div>
</template>

<style scoped>
.credential-copy-row__label {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    font-weight: 600;
}
.credential-copy-row__value {
    min-width: 0;
    max-width: 100%;
    color: var(--text-primary);
    font-size: var(--font-size-15);
    font-weight: 600;
    overflow-wrap: anywhere;
    user-select: all;
}
.credential-copy-row__value--secret {
    font-size: var(--font-size-20);
    letter-spacing: 0.04em;
    font-weight: 700;
}
</style>
