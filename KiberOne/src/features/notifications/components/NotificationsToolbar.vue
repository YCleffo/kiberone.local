<script setup>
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
    <div class="notifications-toolbar f fjcsb faic g12 fw-w">
        <div class="notifications-summary f faic g6 fw-w">
            <div class="summary-chip if faic fjcsb g12">
                <span>Всего</span>
                <strong>{{ total }}</strong>
            </div>
            <div class="summary-chip summary-chip--unread if faic fjcsb g12">
                <span>Новые</span>
                <strong>{{ unread }}</strong>
            </div>
        </div>

        <AppButton
            variant="primary"
            class="h-40 px-16 f-s-11 notifications-read-all"
            :disabled="unread === 0"
            @click="emit('mark-all')"
        >
            Прочитать все
        </AppButton>
    </div>
</template>

<style scoped>
.notifications-toolbar {
    width: 100%;
    padding: 10px 12px;
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    align-items: center;
}

.notifications-summary {
    min-width: 0;
    gap: 6px;
}

.summary-chip {
    min-width: 0;
    height: 40px;
    padding: 0 12px;
    border-radius: 999px;
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    color: var(--blue__white);
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.summary-chip span {
    font-size: 11px;
    font-weight: 600;
    opacity: 0.8;
}

.summary-chip strong {
    font-size: 16px;
    line-height: 1;
    font-weight: 700;
}

.summary-chip--unread {
    background: var(--main-color);
    box-shadow: none;
    color: var(--white);
}

@media all and (max-width: 768px) {
    .notifications-toolbar {
        padding: 8px 10px;
        gap: 8px;
        border-radius: 24px;
    }

    .notifications-read-all {
        height: 36px !important;
        min-height: 36px;
        padding: 0 12px;
        font-size: 10px;
    }

    .summary-chip {
        height: 36px;
        padding: 0 10px;
        gap: 8px;
    }

    .summary-chip span {
        font-size: 10px;
    }

    .summary-chip strong {
        font-size: 14px;
    }
}
</style>
