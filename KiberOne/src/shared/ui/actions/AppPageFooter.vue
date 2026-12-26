<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({
    submitText: { type: String, default: '' },
    shortText: { type: String, default: '' },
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
            <span class="page-save__label">{{ submitText }}</span>
            <span v-if="shortText" class="page-save__short">{{ shortText }}</span>
        </AppButton>
    </footer>
</template>

<style scoped>
.page-footer {
    container: page-footer / inline-size;
    --pager-size: var(--quick-action-size);
    --pager-gap: var(--gap-8);
    --pager-field-width: 92px;
    --side-space: calc(var(--quick-action-size) + var(--padding-24));
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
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
    max-width: 100%;
}

.page-save:only-child {
    grid-column: 2;
    justify-self: center;
}

.page-save__short {
    display: none;
}

@container page (max-width: 768px) {
    .page-footer {
        --pager-gap: var(--gap-6);
        --pager-field-width: 56px;
        --side-space: calc(var(--quick-action-size) + var(--gap-8));
    }

    .page-save {
        --control-padding-inline: var(--padding-12);
    }

    .page-save:not(:only-child) { justify-self: end; }
}

@container page-footer (width < 252px) {
    .page-save:has(.page-save__short) .page-save__label { display: none; }
    .page-save__short { display: inline; }
}

@container page-footer (width < 440px) {
    .page-save:not(:only-child) {
        --control-padding-inline: var(--padding-8);
    }

    .page-save:not(:only-child) :deep(.btn__icon) { display: none; }
}

@container page-footer (width < 348px) {
    .page-save:not(:only-child) {
        --control-padding-inline: 0px;
        width: var(--pager-size);
        padding: 0;
    }

    .page-save:not(:only-child) span { display: none; }
    .page-save:not(:only-child) :deep(.btn__icon) { display: block; }
}

@container page-footer (width < 164px) {
    .page-save:only-child :deep(.btn__icon) { display: none; }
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
