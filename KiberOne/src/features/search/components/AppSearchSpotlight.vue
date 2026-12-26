<script setup>
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import AppDialogSurface from '@/shared/ui/feedback/dialogs/AppDialogSurface.vue'
import AppModalHeader from '@/shared/ui/feedback/dialogs/AppModalHeader.vue'
import { ref, watch } from 'vue'
import SearchFilters from '@/features/search/components/SearchFilters.vue'
import { useRouter } from 'vue-router'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import SearchSpotlightResults from '@/features/search/components/SearchSpotlightResults.vue'
import { useStaffSearch } from '@/features/search/composables/useStaffSearch.js'

const props = defineProps({
    isOpen: {
        type: Boolean,
        default: true
    }
})

const emit = defineEmits(['close'])

const router = useRouter()
const { query, text, type, canSearch, results, isLoading, errorMessage, searchNow, reset } = useStaffSearch()
const searchBar = ref(null)
const preview = ref(null)

watch(() => props.isOpen, open => {
    if (!open) reset()
})

const close = () => emit('close')

const showAllResults = () => {
    if (!canSearch.value) return
    router.push({ name: 'search', query: { q: text.value, type: type.value || undefined } })
    close()
}

const handleKeydown = event => {
    if (event.isComposing || event.altKey || event.ctrlKey || event.metaKey) return
    const inInput = event.target.id === 'global-search-query'
    if (inInput && event.key === 'Enter') {
        event.preventDefault()
        showAllResults()
        return
    }
    if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return
    const rows = preview.value?.rows() || []
    const current = rows.indexOf(event.target)
    if (!rows.length || (!inInput && current < 0)) return
    event.preventDefault()
    const next = event.key === 'ArrowDown' ? current + 1 : inInput ? rows.length - 1 : current - 1
    if (rows[next]) rows[next].focus()
    else searchBar.value?.focus()
}
</script>

<template>
    <teleport :to="getDialogPortalTarget()">
        <Transition name="k-modal">
            <AppDialogSurface
                v-if="isOpen"
                class="search-spotlight-overlay"
                variant="search"
                role="dialog"
                label="Поиск по сайту"
                width="650px"
                card-class="search-spotlight-container"
                close-on-backdrop
                @backdrop="close"
                @escape="close"
                @keydown="handleKeydown"
            >
                <AppModalHeader class="search-spotlight-header" :sticky="false" @close="close">
                    <template #title>
                        <AppSearchBar
                            v-model="query"
                            id="global-search-query"
                            name="global_search_query"
                            placeholder="Имя, название, почта или телефон"
                            aria-label="Поиск по сайту"
                            :maxlength="100"
                            ref="searchBar"
                            autofocus
                            :clearable="false"
                            :icon-size="24"
                            container-class="search-spotlight-search"
                            input-class="search-spotlight-input"
                        />
                    </template>
                </AppModalHeader>

                <div class="spotlight-filters">
                    <SearchFilters v-model="type" />
                </div>
                <SearchSpotlightResults
                    ref="preview"
                    :results="results"
                    :query="text"
                    :is-loading="isLoading"
                    :error-message="errorMessage"
                    @close="close"
                    @retry="searchNow"
                />
                <div v-if="canSearch" class="spotlight-footer">
                    <AppButton variant="ghost" block @click="showAllResults">
                        Открыть страницу поиска
                        <kbd>Enter</kbd>
                    </AppButton>
                </div>
            </AppDialogSurface>
        </Transition>
    </teleport>
</template>

<style scoped>
.search-spotlight-header {
    padding: var(--padding-6) var(--padding-12);
}

.search-spotlight-header :deep(.app-modal-header__main),
.search-spotlight-header :deep(.app-modal-header__titles) {
    flex: 1;
}

.search-spotlight-search {
    flex: 1;
    min-width: 0;
}

.search-spotlight-search :deep(.search-spotlight-input) {
    background: var(--transparent);
    font-size: var(--font-size-14);
    color: var(--interactive-color);
    outline: none;
}

.search-spotlight-search :deep(.search-spotlight-input::placeholder) {
    color: var(--text-second-color);
}

.spotlight-filters,
.spotlight-footer {
    padding: var(--padding-6) var(--padding-12);
    flex-shrink: 0;
}

.spotlight-footer {
    box-shadow: inset 0 1px 0 var(--divider-color);
}

.spotlight-footer kbd {
    font: inherit;
    font-size: var(--font-size-12);
    padding: var(--padding-3) var(--padding-8);
    border-radius: var(--ui-radius);
    background-color: var(--surface-subtle);
}

@media (max-width: 768px) {
    .spotlight-footer kbd { display: none; }
}
</style>
