<script setup>
import AppSectionHeader from '@/shared/ui/display/AppSectionHeader.vue'
defineProps({
    total: {
        type: Number,
        default: 0
    },
    unread: {
        type: Number,
        default: 0
    }
})

const emit = defineEmits(['mark-all'])
</script>

<template>
    <AppSectionHeader class="notifications-toolbar">
        <template #heading>
            <div class="notifications-summary f faic g6 fw-w min-w-0">
                <div class="summary-chip if faic fjcsb g12">
                    <span>Всего</span>
                    <strong>{{ total }}</strong>
                </div>
                <div class="summary-chip summary-chip--unread if faic fjcsb g12">
                    <span>Новые</span>
                    <strong>{{ unread }}</strong>
                </div>
            </div>
        </template>
        <template #actions>
            <AppButton
                variant="primary"
                size="sm"
                class="notifications-read-all"
                :disabled="unread === 0"
                @click="emit('mark-all')"
            >
                Прочитать все
            </AppButton>
        </template>
    </AppSectionHeader>
</template>

<style scoped>
.notifications-toolbar {
    width: 100%;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.summary-chip {
    min-width: 0;
    height: 40px;
    padding: 0 var(--padding-12);
    border-radius: var(--ui-pill-radius);
    background: var(--surface-control);
    box-shadow: var(--shadow-outline-surface);
    color: var(--interactive-color);
    gap: var(--gap-10);
}

.summary-chip span {
    font-size: var(--font-size-11);
    font-weight: 600;
    opacity: 0.8;
}

.summary-chip strong {
    font-size: var(--font-size-16);
    line-height: 1;
    font-weight: 700;
}

.summary-chip--unread {
    background: var(--surface-selected);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    color: var(--text-primary);
}

@media (max-width: 768px) {
    .notifications-toolbar {
        padding: var(--padding-8) var(--padding-10);
        gap: var(--gap-8);
        border-radius: var(--ui-radius);
    }

    .summary-chip {
        height: 36px;
        padding: 0 var(--padding-10);
        gap: var(--gap-8);
    }

    .summary-chip span {
        font-size: var(--font-size-10);
    }

    .summary-chip strong {
        font-size: var(--font-size-14);
    }
}
</style>
