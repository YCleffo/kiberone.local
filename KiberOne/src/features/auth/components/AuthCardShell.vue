<template>
    <div class="restore-page f faic fjcc">
        <AppForm
            class="restore-card f fdc g24 w-100"
            :aria-labelledby="titleId"
            @submit="emit('submit', $event)"
        >
            <div class="restore-heading f fdc g6">
                <span v-if="kicker" class="restore-kicker">{{ kicker }}</span>
                <h2 :id="titleId">{{ title }}</h2>
                <p v-if="description">{{ description }}</p>
            </div>

            <slot />

            <slot name="messages">
                <p v-if="mismatch" class="restore-message restore-message-error" role="alert">
                    {{ mismatchText }}
                </p>
                <p v-if="error" class="restore-message restore-message-error" role="alert">
                    {{ error }}
                </p>
                <p v-if="success" class="restore-message restore-message-success" role="status">
                    {{ success }}
                </p>
            </slot>

            <div class="restore-actions f fdc g12">
                <slot name="actions" />
            </div>
        </AppForm>
    </div>
</template>

<script setup>
import { useId } from 'vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'

defineProps({
    title: {
        type: String,
        required: true
    },
    description: {
        type: String,
        default: ''
    },
    kicker: {
        type: String,
        default: 'KiberOne'
    },
    error: {
        type: String,
        default: ''
    },
    success: {
        type: String,
        default: ''
    },
    mismatch: {
        type: Boolean,
        default: false
    },
    mismatchText: {
        type: String,
        default: 'Пароли не совпадают.'
    }
})

const emit = defineEmits(['submit'])
const titleId = useId()
</script>

<style scoped>
.restore-page {
    height: 100%;
    overflow: auto;
    align-items: flex-start;
    padding: clamp(var(--padding-4), var(--padding-2vw), var(--padding-24));
    color: var(--text-primary);
}

.restore-card {
    flex: 0 1 488px;
    min-width: 0;
    margin-block: auto;
    padding: clamp(var(--padding-16), var(--padding-4vw), var(--padding-34));
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    box-shadow: var(--shadow-elevation-large);
    color: var(--text-primary);
}

.restore-kicker {
    color: var(--interactive-color);
    font-size: var(--font-size-14);
    font-weight: 700;
}

.restore-heading h2 {
    color: var(--text-primary);
    font-size: clamp(var(--font-size-24), calc(4vw / var(--ui-scale, 1)), var(--font-size-30));
    line-height: 1.2;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.restore-heading p {
    color: var(--text-secondary);
    line-height: 1.5;
}

.restore-message {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    line-height: 1.4;
}

.restore-message-error {
    color: var(--status-danger-text);
    background: var(--status-danger-soft-09);
}

.restore-message-success {
    color: var(--status-success-text);
    background: var(--status-success-soft);
}
.restore-actions :deep(.btn) {
    min-height: var(--control-height-standard);
    height: var(--control-height-standard);
    font-size: var(--font-size-15);
    text-transform: none;
}
</style>
