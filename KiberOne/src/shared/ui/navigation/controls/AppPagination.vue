<script setup>
import { computed, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import { calculatePaginationPages } from '@/shared/lib/composables/usePagination.js'

const props = defineProps({
    currentPage: { type: Number, required: true },
    totalPages: { type: Number, required: true },
    maxVisible: { type: Number, default: 7 }
})
const emit = defineEmits(['update:currentPage', 'change'])

const pageInput = ref('')
const pages = computed(() => calculatePaginationPages(props.currentPage, props.totalPages, props.maxVisible))
const pageLinks = computed(() => {
    const index = pages.value.indexOf(props.currentPage)
    return {
        before: pages.value.slice(0, index),
        after: pages.value.slice(index + 1)
    }
})

const resetInput = () => {
    pageInput.value = String(props.currentPage)
}
watch([() => props.currentPage, () => props.totalPages], resetInput, { immediate: true })

const goToPage = page => {
    const target = Math.max(1, Math.min(props.totalPages, page))
    pageInput.value = String(target)
    if (target === props.currentPage) return
    emit('update:currentPage', target)
    emit('change', target)
}

const commitInput = () => {
    const value = pageInput.value.trim()
    if (!/^\d+$/.test(value)) {
        resetInput()
        return
    }
    goToPage(Number(value))
}
</script>

<template>
    <div
        v-if="totalPages > 1"
        class="pagination-container"
        :class="{ 'pagination-compact': totalPages <= 3 }"
        role="navigation"
        aria-label="Пагинация"
    >
        <template v-for="side in ['before', 'after']" :key="side">
            <div class="pagination-side">
                <AppButton
                    v-if="side === 'before'"
                    type="button"
                    variant="secondary"
                    class="pagination-btn pagination-prev"
                    :disabled="currentPage <= 1"
                    aria-label="Предыдущая страница"
                    icon="arrow-down"
                    :icon-size="20"
                    @click="goToPage(currentPage - 1)"
                />
                <template v-for="page in pageLinks[side]" :key="page">
                    <span v-if="page === '...'" class="pagination-ellipsis" aria-hidden="true">…</span>
                    <AppButton
                        v-else
                        type="button"
                        variant="secondary"
                        class="pagination-btn pagination-page-btn"
                        @click="goToPage(page)"
                    >
                        {{ page }}
                    </AppButton>
                </template>
                <AppButton
                    v-if="side === 'after'"
                    type="button"
                    variant="secondary"
                    class="pagination-btn pagination-next"
                    :disabled="currentPage >= totalPages"
                    aria-label="Следующая страница"
                    icon="arrow-down"
                    :icon-size="20"
                    @click="goToPage(currentPage + 1)"
                />
            </div>

            <AppInput
                v-if="side === 'before'"
                v-model="pageInput"
                class="pagination-input"
                inputmode="numeric"
                enterkeyhint="go"
                autocomplete="off"
                name="page_number"
                :aria-label="'Номер страницы из ' + totalPages"
                :hint-u="'Номер страницы из ' + totalPages"
                aria-current="page"
                @focus="$event.target.select()"
                @keydown.enter.prevent.stop="commitInput"
                @keydown.esc.prevent.stop="resetInput"
                @blur="commitInput"
            >
                <template #suffix>
                    <span class="pagination-total" aria-hidden="true">/ {{ totalPages }}</span>
                </template>
            </AppInput>
        </template>
    </div>
</template>

<style scoped>
.pagination-container {
    --control-height-medium: var(--pager-size, var(--quick-action-size));
    --control-padding-inline: 0px;
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: var(--pager-gap, var(--gap-8));
    min-width: 0;
    flex: none;
}

.pagination-side {
    display: flex;
    align-items: center;
    gap: inherit;
}

.pagination-side:first-child { justify-content: flex-end; }

.pagination-btn {
    width: var(--control-height-medium);
    height: var(--control-height-medium);
    padding: 0;
    flex: none;
    font-size: var(--font-size-14);
}

.pagination-prev :deep(.btn__icon) { transform: rotate(90deg); }
.pagination-next :deep(.btn__icon) { transform: rotate(-90deg); }

.pagination-ellipsis {
    padding-inline: var(--padding-4);
    color: var(--text-secondary);
}

.pagination-input {
    flex: none;
    width: var(--pager-field-width, 100px);
    --control-height-standard: var(--control-height-medium);
}

.pagination-input :deep(.app-input-field) {
    padding-inline: var(--padding-12);
    gap: var(--gap-4);
    --app-input-border: var(--interactive-color);
    background-color: var(--surface-selected);
}

.pagination-input :deep(.input) {
    text-align: center;
    color: var(--interactive-color);
    font-weight: 600;
    font-size: var(--font-size-16);
}

.pagination-input :deep(.app-input-floating-placeholder) { display: none; }

.pagination-total {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    white-space: nowrap;
}

.pagination-compact .pagination-page-btn { display: none; }

@container page (max-width: 1040px) {
    .pagination-container .pagination-page-btn,
    .pagination-container .pagination-ellipsis { display: none; }
}

@container page (max-width: 768px) {
    .pagination-input :deep(.app-input-field) {
        flex-direction: column;
        justify-content: center;
        padding-inline: var(--padding-4);
        gap: 0;
    }

    .pagination-input :deep(.app-input-control) {
        width: 100%;
        height: auto;
        flex: none;
    }

    .pagination-input :deep(.input) {
        height: auto;
        line-height: 1.2;
    }

    .pagination-total {
        font-size: var(--font-size-11);
        line-height: 1.2;
    }
}
</style>
