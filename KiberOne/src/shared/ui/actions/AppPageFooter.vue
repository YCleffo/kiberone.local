<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({
    submitText: { type: String, default: '' },
    disabled: Boolean
})
</script>

<template>
    <footer class="page-footer">
        <slot />
        <AppButton
            v-if="submitText"
            type="submit"
            variant="primary"
            class="page-save"
            :aria-label="submitText"
            :hint-u="submitText"
            :disabled="disabled"
            icon="check"
            :icon-size="20"
        >
            <span>{{ submitText }}</span>
        </AppButton>
    </footer>
</template>

<style scoped>
.page-footer {
    --pager-size: var(--quick-action-size);
    --pager-gap: var(--gap-8);
    --pager-field-width: 92px;
    --side-space: calc(var(--quick-action-size) + var(--padding-24));
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    justify-items: center;
    width: 100%;
    flex: none;
    min-width: 0;
    padding-inline: var(--side-space);
    column-gap: var(--pager-gap);
    min-height: var(--quick-action-size);
}

.page-footer :deep(.pagination-container) { grid-column: 2; }

.page-save {
    grid-column: 3;
    justify-self: start;
    height: var(--pager-size);
    --control-height-medium: var(--pager-size);
    min-height: var(--pager-size);
    --control-padding-inline: var(--padding-24);
}

.page-save:only-child {
    grid-column: 2;
    justify-self: center;
}

@container page (max-width: 768px) {
    .page-footer {
        --pager-gap: var(--gap-6);
        --pager-field-width: 56px;
        --side-space: calc(var(--quick-action-size) + var(--gap-8));
    }

    .page-save {
        --control-padding-inline: 0px;
        width: var(--pager-size);
        padding: 0;
    }

    .page-save span { display: none; }
    .page-save:not(:only-child) { justify-self: end; }
}

@container page (max-width: 360px) {
    .page-footer {
        --pager-size: var(--control-height-small);
        --pager-field-width: 52px;
        --side-space: calc(var(--quick-action-size) + var(--gap-6));
    }
}

@container page (max-width: 320px) {
    .page-footer {
        --pager-size: calc(var(--control-height-small) - var(--padding-4));
        --pager-gap: var(--gap-4);
        --pager-field-width: 40px;
        --side-space: calc(var(--quick-action-size) + var(--gap-4));
    }
}
</style>
