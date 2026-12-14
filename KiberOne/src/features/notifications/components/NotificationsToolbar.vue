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
            class="h-55"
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
}

.notifications-summary {
    min-width: 0;
}

.summary-chip {
    min-width: 120px;
    height: 54px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--white-mutted-1) inset;
    color: var(--blue__white);
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
}

.summary-chip span {
    font-size: 13px;
    font-weight: 600;
    opacity: 0.72;
}

.summary-chip strong {
    font-size: 24px;
    line-height: 1;
}

.summary-chip--unread {
    background: var(--main-color);
    color: var(--white);
}

@media all and (max-width: 768px) {
    .notifications-toolbar {
        align-items: stretch;
    }

    .notifications-summary,
    .notifications-toolbar .btn {
        width: 100%;
    }

    .summary-chip {
        flex: 1;
        min-width: 0;
    }
}
</style>
