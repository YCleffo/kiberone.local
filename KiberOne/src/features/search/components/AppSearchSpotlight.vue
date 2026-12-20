<script setup>
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import AppDialogSurface from '@/shared/ui/feedback/dialogs/AppDialogSurface.vue'
import AppModalHeader from '@/shared/ui/feedback/dialogs/AppModalHeader.vue'
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import SearchSpotlightResults from '@/features/search/components/SearchSpotlightResults.vue'
import { useStaffSearch } from '@/features/search/composables/useStaffSearch.js'
import { useSearchNavigation } from '@/shared/lib/composables/useSearchNavigation.js'

const props = defineProps({
    isOpen: {
        type: Boolean,
        default: true
    }
})

const emit = defineEmits(['close'])

const router = useRouter()
const { query, results, hasMore, isLoading, errorMessage, reset } = useStaffSearch({
    debounceMs: 200
})
const selectedIndex = ref(-1)

const { selectResult } = useSearchNavigation({
    router,
    onSelect: () => close()
})

watch(
    () => props.isOpen,
    (newVal) => {
        if (!newVal) {
            reset()
            selectedIndex.value = -1
        }
    }
)

watch(results, () => {
    selectedIndex.value = -1
})

const close = () => {
    reset()
    emit('close')
}

const showAllResults = () => {
    const searchText = query.value.trim()
    if (searchText.length >= 2) {
        router.push({ name: 'search', query: { q: searchText } })
    }
    close()
}

const handleKeydown = (e) => {
    if (e.target?.id !== 'global-search-query' || e.isComposing) return
    if (e.key === 'Enter' && query.value.trim().length >= 2 && selectedIndex.value === -1) {
        e.preventDefault()
        showAllResults()
        return
    }
    if (results.value.length === 0 || isLoading.value) return

    if (e.key === 'ArrowDown') {
        e.preventDefault()
        selectedIndex.value = (selectedIndex.value + 1) % results.value.length
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        selectedIndex.value =
            selectedIndex.value <= 0 ? results.value.length - 1 : selectedIndex.value - 1
    } else if (e.key === 'Enter') {
        e.preventDefault()
        if (selectedIndex.value >= 0 && selectedIndex.value < results.value.length) {
            selectResult(results.value[selectedIndex.value])
        } else if (query.value.trim().length >= 2) {
            showAllResults()
        }
    }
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
                            :clearable="false"
                            :icon-size="24"
                            container-class="search-spotlight-search"
                            input-class="search-spotlight-input"
                        />
                    </template>
                </AppModalHeader>

                <SearchSpotlightResults
                    v-if="results.length > 0 || isLoading || errorMessage"
                    :results="results"
                    :selected-index="selectedIndex"
                    :is-loading="isLoading"
                    :error-message="errorMessage"
                    :has-more="hasMore"
                    @hover="selectedIndex = $event"
                    @close="close"
                    @show-all="showAllResults"
                />
                <AppEmptyState
                    v-else-if="query.trim().length >= 2"
                    title="Ничего не найдено"
                    class="search-spotlight-empty p-24"
                />
            </AppDialogSurface>
        </Transition>
    </teleport>
</template>

<style scoped>
.search-spotlight-header {
    padding: var(--padding-12) var(--padding-24);
    box-shadow: 0 1px 0 var(--border__line);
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
    font-size: var(--font-size-18);
    color: var(--interactive-color);
    outline: none;
}

.search-spotlight-search :deep(.search-spotlight-input::placeholder) {
    color: var(--text-second-color);
}

.p-24 {
    padding: var(--padding-24);
}
</style>
